<?php

namespace ReviewX\Qa;

\defined('ABSPATH') || exit;
use ReviewX\Api\QaApi;
/**
 * How many questions wait for the store: the menu badge and the dashboard.
 *
 * Admin pages print the last known numbers and never wait for the cloud. The numbers are read again
 * in the background after every message that went through this site, and every 15 minutes while
 * somebody uses wp-admin. The Questions screen itself always reads live.
 */
final class Counts
{
    public const REFRESH_HOOK = 'reviewx_refresh_qa_counts';
    private const KEY = 'rvx_qa_counts';
    private const MAX_AGE = 15 * \MINUTE_IN_SECONDS;
    public static function boot() : void
    {
        \add_action(self::REFRESH_HOOK, [self::class, 'refresh']);
        \add_action('admin_init', [self::class, 'refreshWhenOld']);
    }
    /** @return array<string, int> */
    public static function known() : array
    {
        $stored = \get_transient(self::KEY);
        return \is_array($stored) && \ReviewX\Qa\Settings::active() ? \array_map('intval', $stored['counts']) : [];
    }
    public static function waiting() : int
    {
        return (int) (self::known()['attention'] ?? 0);
    }
    public static function remember(array $counts) : void
    {
        \set_transient(self::KEY, ['counts' => $counts, 'at' => \time()], \DAY_IN_SECONDS);
    }
    public static function refresh() : void
    {
        if (!\ReviewX\Qa\Settings::active()) {
            return;
        }
        try {
            $response = (new QaApi())->fetch('counts');
            $data = (int) $response->getStatusCode() === 200 ? $response->getApiData() : [];
        } catch (\Throwable $e) {
            return;
        }
        if (isset($data['counts'])) {
            self::remember((array) $data['counts']);
        }
    }
    /** A message came in: read the numbers again soon. */
    public static function outdated() : void
    {
        if (!\wp_next_scheduled(self::REFRESH_HOOK)) {
            \wp_schedule_single_event(\time(), self::REFRESH_HOOK);
        }
    }
    public static function refreshWhenOld() : void
    {
        $stored = \get_transient(self::KEY);
        if (!\wp_doing_ajax() && \ReviewX\Qa\Settings::active() && (int) ($stored['at'] ?? 0) < \time() - self::MAX_AGE) {
            self::outdated();
        }
    }
    public static function forget() : void
    {
        \wp_clear_scheduled_hook(self::REFRESH_HOOK);
        \delete_transient(self::KEY);
    }
}
