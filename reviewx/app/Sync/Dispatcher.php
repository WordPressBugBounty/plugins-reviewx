<?php

namespace ReviewX\Sync;

\defined('ABSPATH') || exit;
use ReviewX\Api\BaseApi;
use ReviewX\Api\SyncApi;
use ReviewX\Cache\Freshness;
use ReviewX\CPT\CptHelper;
use ReviewX\Sync\Payload\Line;
use ReviewX\Utilities\Auth\Client;
/**
 * Live sync.
 *
 * Hooks call `enqueue()`; nothing leaves WordPress until the request ends.
 * That matters because WordPress fires many hooks for one logical change
 * (save_post, then meta writes, then term writes, then WooCommerce's own
 * prop hooks): coalescing per (entity, id, op) means one API call with one
 * final payload instead of a dozen half-finished ones, and the payload is
 * built at shutdown, when prices, thumbnails and terms are actually saved.
 *
 * The batch is sent after the response is flushed where the server allows
 * it, so the shopper never waits for ReviewX. A batch that cannot be
 * delivered goes to a retry queue with a growing backoff instead of being
 * lost (the handlers written for API v1 call it inline and swallow every failure).
 */
final class Dispatcher
{
    public const QUEUE_OPTION = 'rvx_sync_queue';
    public const RETRY_HOOK = 'reviewx_sync_retry';
    /** Re-sends one order as a full row (see ordersToRefresh). */
    public const ORDER_REFRESH_HOOK = 'reviewx_sync_order_refresh';
    /** Two upserts of one order this many seconds apart may reach the cloud out of order. */
    public const ORDER_BURST_WINDOW = 60;
    /** Seconds before the re-send: past the window, so the re-send does not schedule another. */
    public const ORDER_REFRESH_DELAY = 90;
    public const MAX_PER_REQUEST = 200;
    public const QUEUE_LIMIT = 50;
    // batches kept; older ones are dropped with a log entry
    /** Backoff between delivery attempts. */
    public const BACKOFF = [60, 300, 1800, 7200, 43200];
    /** @var array<string, array{entity:string, op:string, id:int|string, ctx:array}> pending, keyed for coalescing */
    private static array $pending = [];
    private static bool $booted = \false;
    private static bool $suspended = \false;
    public static function boot() : void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = \true;
        \add_action('shutdown', [self::class, 'flush'], 5);
        \add_action(self::RETRY_HOOK, [self::class, 'drainQueue']);
        \add_action(self::ORDER_REFRESH_HOOK, [self::class, 'refreshOrder']);
        // Also drain on a normal admin request: hosts with WP-Cron disabled would
        // otherwise keep failed batches forever.
        \add_action('admin_init', [self::class, 'maybeDrainQueue']);
    }
    /**
     * Ignore hook noise we caused ourselves (applying a SaaS-side change back
     * into WordPress) so a change cannot bounce between the two systems.
     */
    public static function suspend() : void
    {
        self::$suspended = \true;
    }
    public static function resume() : void
    {
        self::$suspended = \false;
    }
    public static function suspended() : bool
    {
        return self::$suspended;
    }
    /**
     * Record a change. `$op` is one of upsert|delete|trash|restore|status|refund|merge.
     * The last enqueue for a key wins, except that a delete always beats an upsert.
     */
    public static function enqueue(string $entity, $id, string $op = 'upsert', array $ctx = []) : void
    {
        /**
         * Filter: switch live sync off (staging clones, migrations, imports).
         * Default: on once the site is connected to ReviewX Cloud.
         *
         * @param bool   $enabled
         * @param string $entity
         * @param string $op
         */
        if (self::$suspended || !\apply_filters('reviewx_live_sync_enabled', (bool) Client::getSync(), $entity, $op)) {
            return;
        }
        self::boot();
        // What this change makes stale is stale from now, not from shutdown: the response can be
        // read, and the screen reloaded, before the batch is built. A cloud known to lack the live
        // sync is skipped; its API v1 handlers clear their own caches.
        if (!\ReviewX\Sync\Bulk\Transport::knownWithoutLiveSync()) {
            Freshness::expect($entity, $op);
        }
        $key = $entity . ':' . $id . ':' . ($op === 'upsert' ? 'upsert' : 'state');
        if (isset(self::$pending[$key]) && $op !== 'upsert' && self::$pending[$key]['op'] === 'delete') {
            return;
            // nothing outranks a delete
        }
        if ($op === 'delete') {
            unset(self::$pending[$entity . ':' . $id . ':upsert']);
            // no point upserting a row we are deleting
        }
        self::$pending[$key] = ['entity' => $entity, 'op' => $op, 'id' => $id, 'ctx' => $ctx];
        // A bulk operation (importer, bulk edit, WP-CLI) would turn into a huge
        // batch of single events; a full export of that type is both cheaper and
        // more accurate, so hand it over and stop collecting.
        if (\count(self::$pending) > self::MAX_PER_REQUEST) {
            self::$pending = [];
            self::$suspended = \true;
            self::scheduleBulk($ctx['post_type'] ?? null);
        }
    }
    /** The changes queued so far, to come back to if the database work that follows is rolled back. */
    public static function checkpoint() : array
    {
        return self::$pending;
    }
    /**
     * Forget what was queued since checkpoint(): those writes were rolled back, and sending them
     * would create rows in the cloud that no longer exist in WordPress (the object cache still
     * returns a rolled-back comment, so its payload would build fine at shutdown).
     */
    public static function restore(array $checkpoint) : void
    {
        self::$pending = $checkpoint;
    }
    /** True while this request has changes waiting (used by tests and the admin notice). */
    public static function pendingCount() : int
    {
        return \count(self::$pending);
    }
    /** Build the payloads and send. Runs on `shutdown`, after the response where possible. */
    public static function flush() : void
    {
        if (!self::$pending) {
            return;
        }
        $pending = self::$pending;
        self::$pending = [];
        if (\function_exists('fastcgi_finish_request') && !\defined('DOING_CRON')) {
            @\fastcgi_finish_request();
        }
        // A cloud without the live sync of API v2: the API v1 handlers did the work during
        // this request, so there is nothing to send (and v2 payloads would not
        // be understood anyway).
        if (!self::handlesLive()) {
            return;
        }
        $events = [];
        foreach ($pending as $item) {
            $event = \ReviewX\Sync\Events::build($item['entity'], $item['id'], $item['op'], $item['ctx']);
            if ($event !== null) {
                $events[] = $event;
            }
        }
        if (!$events) {
            return;
        }
        // A change that reaches the cloud also changed what this site shows. The plan is made
        // once: whether a product's upsert changed anything a copy shows is remembered per
        // product, so asking again after the send would say "no".
        $plan = Freshness::plan($events, [Freshness::class, 'productViewChanged']);
        self::settle($plan);
        self::send($events, $plan);
    }
    /**
     * @param array<int, array> $events
     * @param array|null $plan what these events make stale (Freshness::plan); worked out here when omitted
     */
    public static function send(array $events, ?array $plan = null) : void
    {
        try {
            $response = (new SyncApi())->events($events);
            $code = (int) $response->getStatusCode();
            if (BaseApi::isV2Missing($response)) {
                // Cloud without live v2: the bulk sync still carries these changes.
                return;
            }
            if ($code >= 200 && $code < 300) {
                // The cloud has them. Anything rebuilt from it while it was still catching up
                // is old again, and the settling window starts from now.
                self::settle($plan ?? Freshness::plan($events));
                self::retryFailed($events, $response, $code);
                self::refreshOrders($events, self::resultsOf($response));
                return;
            }
            if ($code === 422 || $code === 400) {
                // Malformed for this cloud — retrying cannot help.
                self::log('rejected', $code, $events);
                return;
            }
        } catch (\Throwable $e) {
            self::log('error', 0, $events, $e->getMessage());
        }
        self::queue($events);
    }
    /**
     * Clearing caches must never cost the batch: a failure here is not a failed delivery.
     *
     * @param array{groups?: string[], entities?: string[]} $plan
     */
    private static function settle(array $plan) : void
    {
        try {
            Freshness::apply($plan);
        } catch (\Throwable $e) {
            self::log('cache', 0, [], $e->getMessage());
        }
    }
    /**
     * The cloud answers for every event on its own: a batch can be accepted (2xx) and still
     * lose a row. Only those rows go back to the queue; the rest is delivered.
     *
     * @param array<int, array> $events
     */
    private static function retryFailed(array $events, $response, int $code) : void
    {
        try {
            $failed = self::failedEvents($events, self::resultsOf($response));
            if ($failed) {
                self::log('partial', $code, $failed);
                self::queue($failed);
            }
        } catch (\Throwable $e) {
            self::log('error', $code, $events, $e->getMessage());
        }
    }
    /**
     * The per-event answers of `sync/events`.
     *
     * @return array<int, array{id?: mixed, status?: string, reason?: string}>
     */
    private static function resultsOf($response) : array
    {
        try {
            $body = \method_exists($response, 'autoParse') ? $response->autoParse() : \json_decode((string) $response->getBody(), \true);
        } catch (\Throwable $e) {
            return [];
        }
        $results = \is_array($body) ? $body['data']['results'] ?? $body['results'] ?? [] : [];
        return \is_array($results) ? \array_values(\array_filter($results, 'is_array')) : [];
    }
    /**
     * The events the cloud answered "failed" for. "skipped" is an answer too (a delete of a row
     * it never had, an upsert it can not use): sending those again changes nothing.
     *
     * @param array<int, array> $events
     * @param array<int, array> $results
     * @return array<int, array>
     */
    public static function failedEvents(array $events, array $results) : array
    {
        $failed = [];
        foreach ($results as $result) {
            if (($result['status'] ?? '') === 'failed' && isset($result['id'])) {
                $failed[(string) $result['id']] = \true;
            }
        }
        if (!$failed) {
            return [];
        }
        return \array_values(\array_filter($events, static function ($event) use($failed) : bool {
            return isset($failed[(string) ($event['id'] ?? '')]);
        }));
    }
    /**
     * Orders the cloud may be holding in an old state.
     *
     * The cloud applies order upserts in queued jobs, several at a time, so two upserts of one
     * order sent seconds apart (checkout, then a payment gateway or a shop manager moving the
     * order on) can land in either order. When the older one lands last the cloud keeps the
     * earlier status, and a `completed` order never gets its review request. A refund or
     * restore of an order whose first upsert is still queued comes back `skipped`/`not_found`
     * the same way. One more upsert of the order, once the queue has caught up, sets both right;
     * an upsert changes nothing the cloud has already sent (the bulk sync sends them all again).
     *
     * @param array<int, array> $events delivered events
     * @param array<int, array> $results the cloud's answer per event
     * @param array<int, bool> $recent order ids whose previous upsert went out within ORDER_BURST_WINDOW
     * @return int[] order ids
     */
    public static function ordersToRefresh(array $events, array $results, array $recent) : array
    {
        $missing = [];
        foreach ($results as $result) {
            if (($result['status'] ?? '') === 'skipped' && ($result['reason'] ?? '') === 'not_found' && isset($result['id'])) {
                $missing[(string) $result['id']] = \true;
            }
        }
        $upserted = [];
        foreach ($events as $event) {
            if (($event['entity'] ?? '') === 'Order' && ($event['op'] ?? '') === 'upsert') {
                $upserted[self::orderIdOf($event)] = \true;
            }
        }
        $ids = [];
        foreach ($events as $event) {
            if (($event['entity'] ?? '') !== 'Order') {
                continue;
            }
            $orderId = self::orderIdOf($event);
            $op = (string) ($event['op'] ?? '');
            $refresh = $op === 'upsert' ? isset($recent[$orderId]) : \in_array($op, ['status', 'refund', 'restore'], \true) && isset($missing[(string) ($event['id'] ?? '')]) && !isset($upserted[$orderId]);
            if ($orderId > 0 && $refresh) {
                $ids[$orderId] = $orderId;
            }
        }
        return \array_values($ids);
    }
    private static function orderIdOf(array $event) : int
    {
        $orderId = (int) ($event['payload']['wp_id'] ?? 0);
        if ($orderId <= 0 && \preg_match('/^order-(\\d+)-/', (string) ($event['id'] ?? ''), $m)) {
            $orderId = (int) $m[1];
        }
        return $orderId;
    }
    /**
     * @param array<int, array> $events
     * @param array<int, array> $results
     */
    private static function refreshOrders(array $events, array $results) : void
    {
        try {
            $recent = [];
            foreach ($events as $event) {
                if (($event['entity'] ?? '') !== 'Order' || ($event['op'] ?? '') !== 'upsert') {
                    continue;
                }
                $orderId = self::orderIdOf($event);
                if ($orderId <= 0) {
                    continue;
                }
                $key = 'rvx_sync_order_sent_' . $orderId;
                if (\get_transient($key)) {
                    $recent[$orderId] = \true;
                }
                \set_transient($key, \time(), self::ORDER_BURST_WINDOW);
            }
            foreach (self::ordersToRefresh($events, $results, $recent) as $orderId) {
                if (!\wp_next_scheduled(self::ORDER_REFRESH_HOOK, [$orderId])) {
                    \wp_schedule_single_event(\time() + self::ORDER_REFRESH_DELAY, self::ORDER_REFRESH_HOOK, [$orderId]);
                }
            }
        } catch (\Throwable $e) {
            self::log('error', 0, $events, $e->getMessage());
        }
    }
    /** Cron: send one order as a full row, built now. */
    public static function refreshOrder($orderId) : void
    {
        $orderId = (int) $orderId;
        if ($orderId > 0) {
            self::enqueue('Order', $orderId, 'upsert');
        }
    }
    /* ---- retry queue ---------------------------------------------------- */
    /** @param array<int, array> $events */
    private static function queue(array $events, int $attempts = 0) : void
    {
        $queue = self::queued();
        $queue[] = ['events' => $events, 'attempts' => $attempts, 'next_at' => \time() + (self::BACKOFF[$attempts] ?? self::BACKOFF[\count(self::BACKOFF) - 1]), 'queued_at' => \time()];
        if (\count($queue) > self::QUEUE_LIMIT) {
            $queue = \array_slice($queue, -self::QUEUE_LIMIT);
        }
        \update_option(self::QUEUE_OPTION, $queue, \false);
        self::scheduleRetry();
    }
    /** @return array<int, array> */
    public static function queued() : array
    {
        $queue = \get_option(self::QUEUE_OPTION, []);
        return \is_array($queue) ? \array_values($queue) : [];
    }
    public static function scheduleRetry() : void
    {
        $queue = self::queued();
        if (!$queue) {
            return;
        }
        $next = \min(\array_map(static fn($b) => (int) $b['next_at'], $queue));
        if (!\wp_next_scheduled(self::RETRY_HOOK)) {
            \wp_schedule_single_event(\max($next, \time() + 30), self::RETRY_HOOK);
        }
    }
    public static function maybeDrainQueue() : void
    {
        if (\ReviewX\Utilities\SiteMove::isMoved()) {
            return;
        }
        $queue = self::queued();
        if (!$queue) {
            return;
        }
        $due = \array_filter($queue, static fn($b) => (int) $b['next_at'] <= \time());
        if ($due) {
            self::drainQueue();
        }
    }
    /** Re-send every batch whose backoff has elapsed. */
    public static function drainQueue() : void
    {
        if (\ReviewX\Utilities\SiteMove::isMoved()) {
            return;
            // queued for the old cloud site; cleared on resync
        }
        $queue = self::queued();
        if (!$queue) {
            return;
        }
        $keep = [];
        foreach ($queue as $batch) {
            if ((int) $batch['next_at'] > \time()) {
                $keep[] = $batch;
                continue;
            }
            $attempts = (int) $batch['attempts'] + 1;
            $ok = \false;
            $failed = [];
            try {
                $response = (new SyncApi())->events($batch['events']);
                $code = (int) $response->getStatusCode();
                $delivered = $code >= 200 && $code < 300;
                $ok = BaseApi::isV2Missing($response) || $delivered || $code === 422;
                if ($delivered) {
                    // Late, but it got there: whatever this site shows from the cloud is old now.
                    self::settle(Freshness::plan($batch['events']));
                    $results = self::resultsOf($response);
                    $failed = self::failedEvents($batch['events'], $results);
                    self::refreshOrders($batch['events'], $results);
                }
            } catch (\Throwable $e) {
                $ok = \false;
            }
            if ($ok && !$failed) {
                continue;
            }
            if ($failed) {
                // Only the rows the cloud could not apply go round again.
                $batch['events'] = $failed;
            }
            if ($attempts >= \count(self::BACKOFF)) {
                // Out of attempts: a full sync of the affected types is the reliable
                // way back to a correct cloud copy.
                self::log('gave_up', 0, $batch['events']);
                self::scheduleBulk(null);
                continue;
            }
            $batch['attempts'] = $attempts;
            $batch['next_at'] = \time() + (self::BACKOFF[$attempts] ?? self::BACKOFF[\count(self::BACKOFF) - 1]);
            $keep[] = $batch;
        }
        if ($keep) {
            \update_option(self::QUEUE_OPTION, \array_values($keep), \false);
            self::scheduleRetry();
        } else {
            \delete_option(self::QUEUE_OPTION);
        }
    }
    /** Drop everything waiting (Tools → Data sync). */
    public static function clearQueue() : int
    {
        $n = \count(self::queued());
        \delete_option(self::QUEUE_OPTION);
        $next = \wp_next_scheduled(self::RETRY_HOOK);
        if ($next) {
            \wp_unschedule_event($next, self::RETRY_HOOK);
        }
        return $n;
    }
    private static function scheduleBulk(?string $postType) : void
    {
        $service = new \ReviewX\Services\DataSyncService();
        if ($postType && $postType !== 'product') {
            $service->scheduleDataSync('live_fallback', $postType, 60);
            return;
        }
        $service->scheduleInitialDataSync('live_fallback', 'live_fallback', 60);
    }
    private static function log(string $what, int $code, array $events, string $error = '') : void
    {
        if (!\function_exists('error_log')) {
            return;
        }
        $first = $events[0] ?? [];
        \ReviewX\Utilities\Helper::rvxLog(\sprintf('ReviewX live sync %s (%d) for %d event(s), first %s/%s%s', $what, $code, \count($events), (string) ($first['entity'] ?? '?'), (string) ($first['op'] ?? '?'), $error ? ': ' . $error : ''));
    }
    /** Post types whose data the cloud keeps (data tier — independent of the UI toggle). */
    public static function syncedPostTypes() : array
    {
        static $types = null;
        if ($types === null) {
            $types = \array_values((new CptHelper())->usedCPTOnSync('used'));
        }
        return $types;
    }
    public static function isSyncedPostType(?string $postType) : bool
    {
        return $postType !== null && \in_array($postType, self::syncedPostTypes(), \true);
    }
    /**
     * True when this cloud serves the live sync of API v2, i.e. the dispatcher
     * owns live updates and the handlers written for API v1 must not also call
     * their endpoints. Against a cloud without API v2 this is false and those
     * handlers keep working.
     */
    public static function handlesLive() : bool
    {
        return self::schema() >= Line::SCHEMA_V2;
    }
    public static function schema() : int
    {
        return \ReviewX\Sync\Bulk\Transport::schema();
    }
    /** Render a payload for the schema this cloud accepts (API v1 or v2 — unrelated to the plugin's own version). */
    public static function shape(array $row) : array
    {
        return Line::shape($row, self::schema());
    }
}
