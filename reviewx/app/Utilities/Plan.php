<?php

namespace ReviewX\Utilities;

\defined('ABSPATH') || exit;
use ReviewX\Api\SettingApi;
use ReviewX\Utilities\Auth\Client;
/**
 * The site's ReviewX subscription, cached locally.
 *
 * The plan lives in ReviewX Cloud, but parts of wp-admin that are not ReviewX
 * screens — the dashboard widget, admin notices — need to know whether the shop
 * is on the free tier before they render. Those places must never wait on the
 * network, so they read this cache; it is refreshed whenever the admin app asks
 * the cloud for the plan, and otherwise topped up by a one-off cron event.
 */
final class Plan
{
    public const TRANSIENT = 'rvx_current_plan';
    public const REFRESH_HOOK = 'reviewx_refresh_plan_cache';
    public const RECURRING_HOOK = 'reviewx_refresh_plan_cache_recurring';
    private const TTL = 12 * \HOUR_IN_SECONDS;
    /** App\Enums\PlanType on the cloud. */
    private const TYPE_FREE = 1;
    public const PRICING_URL = 'https://reviewx.io/pricing';
    public static function boot() : void
    {
        \add_action(self::REFRESH_HOOK, [self::class, 'refresh']);
        // RVX-NOTICES: billing notices arrive with the plan; keep both fresh every hour
        \add_action(self::RECURRING_HOOK, [self::class, 'refresh']);
        \add_action('admin_init', [self::class, 'keepScheduled']);
    }
    /** Hourly refresh while the site is connected; none once it is not. */
    public static function keepScheduled() : void
    {
        if (\wp_doing_ajax() || \wp_doing_cron()) {
            return;
        }
        $next = \wp_next_scheduled(self::RECURRING_HOOK);
        if (Client::has() && !$next) {
            \wp_schedule_event(\time() + 60, 'hourly', self::RECURRING_HOOK);
        } elseif (!Client::has() && $next) {
            \wp_clear_scheduled_hook(self::RECURRING_HOOK);
        }
    }
    /** Store what the cloud answered to the plan call: the plan and the billing notices. */
    public static function rememberResponse($data) : void
    {
        self::remember(\is_array($data) ? $data['plan'] ?? null : null);
        \ReviewX\Utilities\BillingNotices::remember(\is_array($data) ? $data['billing_notices'] ?? null : null);
    }
    /** The site was disconnected, switched account or the plugin was deactivated: drop everything cached. */
    public static function forgetAll() : void
    {
        \wp_clear_scheduled_hook(self::RECURRING_HOOK);
        \wp_clear_scheduled_hook(self::REFRESH_HOOK);
        self::forget();
        \ReviewX\Utilities\BillingNotices::forget();
        \ReviewX\Utilities\StoreTransfers::forget();
        \ReviewX\Qa\Settings::forget();
    }
    /**
     * Store the plan the cloud just returned. Called from the admin API proxy, so the
     * cache stays warm as a side effect of normal use.
     */
    public static function remember($plan) : void
    {
        if (!\is_array($plan)) {
            return;
        }
        $new = ['title' => (string) ($plan['title'] ?? ''), 'type' => isset($plan['type']) ? (int) $plan['type'] : null, 'processor_product_id' => (string) ($plan['processor_product_id'] ?? '')];
        $old = \get_transient(self::TRANSIENT);
        \set_transient(self::TRANSIENT, $new, self::TTL);
        if (\is_array($old) && $old != $new) {
            \do_action('reviewx_plan_changed', $new, $old);
        }
    }
    /**
     * The cached plan, or null when nothing is known yet. A miss queues a single
     * background refresh rather than calling the cloud inline.
     *
     * @return array{title: string, type: int|null, processor_product_id: string}|null
     */
    public static function get() : ?array
    {
        $plan = \get_transient(self::TRANSIENT);
        if (\is_array($plan)) {
            return $plan;
        }
        if (Client::has() && !\wp_next_scheduled(self::REFRESH_HOOK)) {
            \wp_schedule_single_event(\time() + 30, self::REFRESH_HOOK);
        }
        return null;
    }
    /**
     * Whether the shop is on the free tier. Unknown plans are treated as paid so an
     * upgrade prompt is never shown to a customer who already pays.
     */
    public static function isFree() : bool
    {
        $plan = self::get();
        if (!$plan) {
            return \false;
        }
        if ($plan['type'] !== null) {
            return $plan['type'] === self::TYPE_FREE;
        }
        // Clouds that predate `type` in the payload.
        return $plan['processor_product_id'] === 'free' || \strcasecmp($plan['title'], 'free') === 0;
    }
    /** "REVIEWX_AGENCY_YEARLY_5" → "Reviewx agency yearly 5" */
    public static function label() : string
    {
        $plan = self::get();
        $title = \trim((string) ($plan['title'] ?? ''));
        return $title === '' ? '' : \ucfirst(\strtolower(\str_replace('_', ' ', $title)));
    }
    /** Fetch the plan from the cloud (cron only). */
    public static function refresh() : void
    {
        if (!Client::has()) {
            return;
        }
        try {
            $response = (new SettingApi())->userCurrentPlan();
            if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
                return;
            }
            $data = $response->getApiData();
            self::rememberResponse($data);
        } catch (\Throwable $e) {
            // The cache simply stays cold; nothing user-facing depends on it being present.
        }
    }
    public static function forget() : void
    {
        \delete_transient(self::TRANSIENT);
    }
}
