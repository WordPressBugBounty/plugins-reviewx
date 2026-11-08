<?php

namespace ReviewX\Cache;

\defined('ABSPATH') || exit;
/**
 * Which copies of the cloud's data a change makes stale, and for how long a
 * rebuilt copy can not be trusted.
 *
 * The plugin keeps copies of what ReviewX Cloud holds: the Reviews screen's
 * lists, the storefront's review widgets, the coupon codes of Review Discount.
 * The cloud applies a live-sync upsert in a background job, so right after a
 * change there are two ways to show old data: a copy nobody cleared, and a copy
 * that was cleared and then rebuilt from the cloud *before the job ran*. The
 * second one is the worse (it stays for an hour, the storefront's for a week),
 * and clearing alone never prevents it.
 *
 * A change therefore does three things:
 *  1. clears the groups it can affect (plan() says which, nothing more),
 *  2. opens a short settling window for each: while it is open the groups are
 *     served straight from the cloud and what comes back is either not stored
 *     (mayStore(): admin lists, coupons) or stored for a few seconds only (ttl():
 *     the storefront, where many visitors share a page), so the first rebuild
 *     after it is made from settled data,
 *  3. tells the admin screens which kinds of data are in flight (pending()),
 *     so they can ask again until the cloud has caught up.
 *
 * Orders, line items and customers feed only lists that are read from the
 * cloud on every request (Review Reminder orders, request emails, customer
 * pickers): nothing here has to be cleared for them, they only count as pending.
 */
final class Freshness
{
    /** The Reviews screen: list, per-status lists, aggregation, dashboard figures. */
    public const REVIEWS = 'reviews';
    /** The storefront: per-product reviews and insight, site-wide lists, shortcodes. */
    public const STOREFRONT = 'storefront';
    /** The coupon codes of Review Discount. */
    public const COUPONS = 'coupons';
    /** Seconds a cleared group is not rebuilt from the cloud (it applies upserts in background jobs). */
    public const SETTLE = 120;
    /** Seconds after a change during which the admin screens are told to keep asking. */
    public const POLL = 45;
    /** Longest a copy made while its group settles is kept: a burst of visitors shares one cloud call. */
    public const SETTLING_TTL = 10;
    private const WINDOW_PREFIX = 'rvx_fresh_';
    private const PENDING_KEY = 'rvx_sync_pending';
    private const VIEW_META = '_rvx_view_sig';
    /** @var array<string, bool> changes already announced during this request */
    private static array $announced = [];
    /**
     * What a batch of changes makes stale.
     *
     * @param array<int, array{entity?: string, op?: string, payload?: array}> $events
     * @param callable|null $productViewChanged fn(array $event): bool, true when a product's upsert changed
     *                                          something a copy shows; null counts every product upsert
     * @return array{groups: string[], entities: string[]}
     */
    public static function plan(array $events, ?callable $productViewChanged = null) : array
    {
        $groups = [];
        $entities = [];
        foreach ($events as $event) {
            $entity = (string) ($event['entity'] ?? '');
            $op = (string) ($event['op'] ?? 'upsert');
            if ($entity === '') {
                continue;
            }
            $entities[$entity] = \true;
            switch ($entity) {
                case 'Review':
                    // Any review change, replies and status moves included.
                    $groups[self::REVIEWS] = $groups[self::STOREFRONT] = \true;
                    break;
                case 'Product':
                    // A price or a stock count is shown by no copy; the title, image, link, status
                    // and rating figures are. Deleting, trashing or restoring always counts.
                    if ($op !== 'upsert' || $productViewChanged === null || $productViewChanged($event)) {
                        $groups[self::REVIEWS] = $groups[self::STOREFRONT] = \true;
                    }
                    break;
                case 'Customer':
                    // A guest merged into an account (or a deleted customer) re-homes their reviews.
                    // A renamed customer does not: every review row carries its own reviewer name.
                    if (\in_array($op, ['merge', 'delete', 'trash'], \true)) {
                        $groups[self::REVIEWS] = \true;
                    }
                    break;
                case 'Discount':
                    $groups[self::COUPONS] = \true;
                    break;
                default:
                    // Order, LineItem: no copy depends on them.
                    break;
            }
        }
        return ['groups' => \array_keys($groups), 'entities' => \array_keys($entities)];
    }
    /**
     * Clear what the plan names, open its settling windows and mark its entities pending.
     * Never throws: this runs inside other people's hooks (a coupon save, a review post),
     * and a cache that could not be cleared must not fail them.
     */
    public static function apply(array $plan) : void
    {
        self::touch((array) ($plan['entities'] ?? []));
        foreach ((array) ($plan['groups'] ?? []) as $group) {
            // Window first: a reader that comes in between must already see it.
            \set_transient(self::WINDOW_PREFIX . $group, 1, self::SETTLE);
            try {
                self::clear((string) $group);
            } catch (\Throwable $e) {
                \ReviewX\Utilities\Helper::rvxLog('ReviewX: could not clear the "' . $group . '" cache: ' . $e->getMessage(), 'warning');
            }
        }
    }
    /**
     * A change was just recorded in this request. The response may be read, and
     * the page reloaded, before `shutdown` sends it to the cloud, so what is already
     * known to be stale goes now. Once per kind of change and request.
     *
     * A product upsert is left to the dispatcher: whether anything shown changed
     * is only known once its payload is built at shutdown.
     */
    public static function expect(string $entity, string $op = 'upsert') : void
    {
        $key = $entity . ':' . ($op === 'upsert' ? 'upsert' : 'state');
        if (isset(self::$announced[$key])) {
            return;
        }
        self::$announced[$key] = \true;
        self::apply(self::plan([['entity' => $entity, 'op' => $op]], static function () : bool {
            return \false;
        }));
    }
    /** A full sync (initial, fallback, tools) rewrote the cloud's copy: nothing can be trusted. */
    public static function bulkFinished() : void
    {
        self::apply(['groups' => [self::REVIEWS, self::STOREFRONT, self::COUPONS], 'entities' => ['Review', 'Product', 'Order', 'LineItem', 'Customer', 'Discount']]);
    }
    /** True while a group is settling: read it from the cloud, do not keep what comes back. */
    public static function open(string $group) : bool
    {
        return (bool) \get_transient(self::WINDOW_PREFIX . $group);
    }
    public static function mayStore(string $group) : bool
    {
        return !self::open($group);
    }
    /**
     * How long to keep a copy built from the cloud right now. Normally `$ttl`; while the group
     * settles a few seconds only: a storefront page seen by a hundred visitors a minute would
     * otherwise call the cloud for every one of them for two minutes, and a copy made from the
     * old data is gone before anyone can mind it.
     */
    public static function ttl(int $ttl, string $group) : int
    {
        return self::open($group) ? \min($ttl, self::SETTLING_TTL) : $ttl;
    }
    /** @param string[] $entities */
    public static function touch(array $entities) : void
    {
        if (!$entities) {
            return;
        }
        $map = self::pendingMap();
        $now = \time();
        foreach ($entities as $entity) {
            $map[(string) $entity] = $now;
        }
        \set_transient(self::PENDING_KEY, $map, self::POLL);
    }
    /**
     * Entities changed in the last POLL seconds, as the admin screens read them
     * from the X-RVX-Sync-Pending response header.
     *
     * @return string[]
     */
    public static function pending() : array
    {
        return \array_keys(self::pendingMap());
    }
    /**
     * Whether a product upsert changed anything a copy shows (everything the cloud
     * keeps for it except the money fields). Remembers what it last saw per product,
     * so a stock or price update does not empty the review caches.
     *
     * @param array{payload?: array} $event
     */
    public static function productViewChanged(array $event) : bool
    {
        $payload = (array) ($event['payload'] ?? []);
        $id = (int) ($payload['wp_id'] ?? 0);
        if ($id <= 0) {
            return \true;
        }
        $signature = self::viewSignature($payload);
        if (\get_post_meta($id, self::VIEW_META, \true) === $signature) {
            return \false;
        }
        \update_post_meta($id, self::VIEW_META, $signature);
        return \true;
    }
    public static function viewSignature(array $payload) : string
    {
        $view = [];
        foreach (['post_type', 'title', 'slug', 'url', 'image', 'status', 'avg_rating', 'total_reviews', 'stars'] as $field) {
            $view[$field] = $payload[$field] ?? null;
        }
        return \md5((string) \wp_json_encode($view));
    }
    /** Forget what this request announced (long-running workers, tests). */
    public static function reset() : void
    {
        self::$announced = [];
    }
    private static function clear(string $group) : void
    {
        switch ($group) {
            case self::REVIEWS:
                (new \ReviewX\Services\CacheServices())->removeCache();
                break;
            case self::STOREFRONT:
                (new \ReviewX\Services\CacheServices())->removeAllStorefrontReviewCache();
                break;
            case self::COUPONS:
                (new \ReviewX\Services\DiscountService())->clearCouponCodesCache();
                break;
        }
    }
    /** @return array<string, int> entity => when it was last changed, only the ones still within POLL */
    private static function pendingMap() : array
    {
        $map = \get_transient(self::PENDING_KEY);
        if (!\is_array($map)) {
            return [];
        }
        $oldest = \time() - self::POLL;
        return \array_filter($map, static function ($at) use($oldest) : bool {
            return (int) $at > $oldest;
        });
    }
}
