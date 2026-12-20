<?php

namespace ReviewX\Qa;

\defined('ABSPATH') || exit;
use ReviewX\Api\QaApi;
use ReviewX\Cache\Purger;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Plan;
use ReviewX\Utilities\SiteMove;
/**
 * The store's Q&A settings and what its plan allows, mirrored from ReviewX Cloud.
 *
 * Pages read this copy only and never wait for the cloud. It is read again when the cloud says
 * something changed (POST qa/changed), when the plan changes, and every 12 hours.
 */
final class Settings
{
    public const OPTION = 'rvx_qa_settings';
    public const REFRESH_HOOK = 'reviewx_refresh_qa_settings';
    private const MAX_AGE = 12 * \HOUR_IN_SECONDS;
    private const TRIED = 'rvx_qa_settings_tried';
    private const DEFAULTS = ['enabled' => \false, 'post_types' => [], 'posts' => ['on' => [], 'off' => []], 'title' => 'Questions', 'who_can_ask' => 'everyone', 'who_can_answer' => 'store', 'approve_questions' => \true, 'approve_answers' => \true, 'per_page' => 5, 'max_width' => 0, 'show_stats' => \true, 'style' => 'accordion'];
    public static function boot() : void
    {
        \add_action(self::REFRESH_HOOK, [self::class, 'refresh']);
        \add_action(Plan::RECURRING_HOOK, [self::class, 'refreshWhenOld']);
        \add_action('admin_init', [self::class, 'keepScheduled']);
        \add_action('reviewx_plan_changed', [self::class, 'planChanged']);
    }
    /** @return array{available: bool, at: int, settings: array, features: array} */
    private static function stored() : array
    {
        $stored = \get_option(self::OPTION);
        return (\is_array($stored) ? $stored : []) + ['available' => \false, 'at' => 0, 'settings' => [], 'features' => []];
    }
    /** Q&A is switched on, the plan and the cloud allow it, and the store is connected. */
    public static function active() : bool
    {
        $stored = self::stored();
        return $stored['available'] && !empty($stored['settings']['enabled']) && Client::has() && !SiteMove::isMoved();
    }
    /** Unsaved values the settings preview shows; empty everywhere else. */
    private static $preview = [];
    public static function all() : array
    {
        return self::$preview + self::stored()['settings'] + self::DEFAULTS;
    }
    /**
     * Show values that are not saved yet, for one preview render. Only display options are taken.
     *
     * @param array $values max_width, show_stats, style; an empty array ends the preview
     */
    public static function preview(array $values) : void
    {
        self::$preview = \array_intersect_key($values, ['max_width' => 0, 'show_stats' => 0, 'style' => 0]);
    }
    /** @return mixed */
    public static function get(string $key)
    {
        return self::all()[$key] ?? null;
    }
    /** What the plan allows. The cloud checks the same, so this only decides what is offered. */
    public static function can(string $feature) : bool
    {
        return !empty(self::stored()['features'][$feature]);
    }
    public static function maxDepth() : int
    {
        return \max(2, (int) (self::stored()['features']['max_depth'] ?? 2));
    }
    /** The section title: the owner's text, or our translated word while it is the default one. */
    public static function title() : string
    {
        $title = \trim((string) self::get('title'));
        return $title === '' || $title === self::DEFAULTS['title'] ? \__('Questions', 'reviewx') : $title;
    }
    public static function typeEnabled(string $postType) : bool
    {
        return !empty(self::get('post_types')[$postType]['enabled']);
    }
    /** tab | after_content | manual. Only products have tabs. */
    public static function placement(string $postType) : string
    {
        $default = $postType === 'product' ? 'tab' : 'after_content';
        $placement = (string) (self::get('post_types')[$postType]['placement'] ?? $default);
        return $placement === 'tab' && $postType !== 'product' ? 'after_content' : $placement;
    }
    /** Read the settings from the cloud and, when they differ, drop everything built with the old ones. */
    public static function refresh() : void
    {
        if (!Client::has()) {
            return;
        }
        \set_transient(self::TRIED, 1, 5 * \MINUTE_IN_SECONDS);
        try {
            $response = (new QaApi())->fetch('settings');
            $status = (int) $response->getStatusCode();
            $data = $response->getApiData();
        } catch (\Throwable $e) {
            return;
        }
        if ($status === 200 && isset($data['effective'])) {
            self::store((array) $data['effective'], (array) ($data['features'] ?? []));
        } elseif (\in_array($status, [403, 404], \true) && isset(\json_decode((string) $response, \true)['status'])) {
            // Switched off for this store, or a cloud without Q&A. A firewall's own error page says nothing about either.
            self::unavailable();
        }
    }
    public static function store(array $settings, array $features) : void
    {
        self::write(['available' => \true, 'settings' => $settings, 'features' => $features]);
        \ReviewX\Qa\PostSwitch::pushWhenDifferent((array) ($settings['posts'] ?? []));
    }
    public static function unavailable() : void
    {
        self::write(['available' => \false, 'settings' => [], 'features' => []]);
    }
    private static function write(array $new) : void
    {
        $old = self::stored();
        $shown = self::active();
        \update_option(self::OPTION, $new + ['at' => \time()], \true);
        unset($old['at']);
        // Loose comparison: the order of the keys means nothing.
        if ($old != $new) {
            \ReviewX\Qa\Snapshots::flush();
            \ReviewX\Qa\Scope::reset();
            if ($shown || self::active()) {
                Purger::all();
            }
        }
    }
    public static function refreshWhenOld() : void
    {
        if (self::stored()['at'] < \time() - self::MAX_AGE) {
            self::refresh();
        }
    }
    /** After an update or a fresh connect there is no copy yet, and cron may never have run. */
    public static function keepScheduled() : void
    {
        if (\wp_doing_ajax() || !Client::has() || self::stored()['at'] > \time() - self::MAX_AGE || \get_transient(self::TRIED) || \wp_next_scheduled(self::REFRESH_HOOK)) {
            return;
        }
        \wp_schedule_single_event(\time(), self::REFRESH_HOOK);
    }
    public static function planChanged() : void
    {
        \ReviewX\Qa\Snapshots::flush();
        if (!\wp_next_scheduled(self::REFRESH_HOOK)) {
            \wp_schedule_single_event(\time(), self::REFRESH_HOOK);
        }
    }
    /** The store was disconnected, moved to another account, or the plugin was removed. */
    public static function forget() : void
    {
        \wp_clear_scheduled_hook(self::REFRESH_HOOK);
        \delete_option(self::OPTION);
        \delete_transient(self::TRIED);
        \ReviewX\Qa\Counts::forget();
        \ReviewX\Qa\Snapshots::flush();
        \ReviewX\Qa\Scope::reset();
    }
}
