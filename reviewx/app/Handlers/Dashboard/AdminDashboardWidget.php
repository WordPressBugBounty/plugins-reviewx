<?php

namespace ReviewX\Handlers\Dashboard;

\defined('ABSPATH') || exit;
use ReviewX\CPT\CptHelper;
use ReviewX\Services\CacheServices;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Plan;
/**
 * "ReviewX at a glance" panel on the WordPress dashboard (index.php).
 *
 * Rendered entirely server side from the local database: no admin bundle, no
 * cloud round trip. The wp-admin dashboard is the first screen most shop owners
 * land on and it loads many widgets at once, so this one must never wait on the
 * network — the numbers it shows (per-post rating meta, comment ratings, the
 * cached pending-review summary) are all already on the site.
 */
final class AdminDashboardWidget
{
    public const WIDGET_ID = 'reviewx_at_a_glance';
    public const INSIGHT_HOOK = 'reviewx_refresh_review_insight';
    private const CACHE_KEY = 'rvx_dashboard_widget_stats';
    private const INSIGHT_KEY = 'rvx_dashboard_widget_insight';
    private const CACHE_TTL = 5 * \MINUTE_IN_SECONDS;
    private const INSIGHT_TTL = 6 * \HOUR_IN_SECONDS;
    public static function boot() : void
    {
        \add_action('wp_dashboard_setup', [self::class, 'register']);
        \add_action(self::INSIGHT_HOOK, [self::class, 'refreshInsight']);
    }
    /**
     * Keep the cloud's own review aggregation — the exact numbers the ReviewX
     * Dashboard and Reviews screens show. Called from the dashboard API proxy, so
     * visiting ReviewX keeps this warm.
     *
     * Counting locally instead would disagree with the rest of the plugin: ReviewX
     * counts every published review, while a review imported or migrated without a
     * star rating contributes to no rating bucket.
     */
    public static function rememberInsight($aggregations) : void
    {
        if (!\is_array($aggregations) || !isset($aggregations['total_reviews'])) {
            return;
        }
        // Kept for hours, so not while a change is still reaching the cloud (Cache\Freshness):
        // the figures would be the old ones. The next visit after the window keeps them.
        if (!\ReviewX\Cache\Freshness::mayStore(\ReviewX\Cache\Freshness::REVIEWS)) {
            return;
        }
        $buckets = [];
        foreach (['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5] as $word => $star) {
            $buckets[$star] = (int) ($aggregations[$word]['total'] ?? 0);
        }
        \set_transient(self::INSIGHT_KEY, ['total' => (int) $aggregations['total_reviews'], 'average' => \round((float) ($aggregations['total_avg_review'] ?? 0), 2), 'breakdown' => $buckets], self::INSIGHT_TTL);
    }
    /**
     * The cloud aggregation, or null when nothing has been cached yet. A miss queues
     * a background fetch instead of calling the cloud while the dashboard renders.
     *
     * @return array{total: int, average: float, breakdown: array<int, int>}|null
     */
    private static function insight() : ?array
    {
        $insight = \get_transient(self::INSIGHT_KEY);
        if (\is_array($insight)) {
            return $insight;
        }
        if (Client::has() && !\wp_next_scheduled(self::INSIGHT_HOOK)) {
            \wp_schedule_single_event(\time() + 30, self::INSIGHT_HOOK);
        }
        return null;
    }
    /** Fetch the review aggregation from the cloud (cron only). */
    public static function refreshInsight() : void
    {
        if (!Client::has()) {
            return;
        }
        try {
            $response = (new \ReviewX\Services\DashboardServices())->insight();
            if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
                return;
            }
            $data = $response->getApiData();
            self::rememberInsight(\is_array($data) ? $data['aggregations'] ?? null : null);
        } catch (\Throwable $e) {
            // Falls back to the local count below; nothing breaks.
        }
    }
    public static function register() : void
    {
        if (!Client::has() || !(new CacheServices())->currentUserCanAccessReviewx()) {
            return;
        }
        \wp_add_dashboard_widget(self::WIDGET_ID, \__('ReviewX at a glance', 'reviewx'), [self::class, 'render']);
    }
    /**
     * Rating spread, review totals and the shortcuts an admin reaches for most.
     */
    public static function render() : void
    {
        // Prefer the cloud aggregation so this panel always agrees with the ReviewX
        // Dashboard and Reviews screens; the local scan is the cold-cache fallback.
        $stats = self::insight() ?? self::stats();
        $pending = (int) ((new CacheServices())->pendingReviewNoticeSummaryFromCache()['pending'] ?? 0);
        $total = (int) $stats['total'];
        $rated = \array_sum($stats['breakdown']);
        self::styles();
        echo '<div class="rvx-glance">';
        // Headline: average rating + how many reviews it is based on.
        \printf('<div class="rvx-glance__head"><span class="rvx-glance__score">%s</span><span class="rvx-glance__out">%s</span>%s<p class="rvx-glance__total">%s</p></div>', \esc_html(\number_format_i18n($stats['average'], 2)), \esc_html__('out of 5', 'reviewx'), \wp_kses_post(self::starsMarkup((float) $stats['average'])), \esc_html(\sprintf(
            /* translators: %s: number of published reviews. */
            \_n('Based on %s published review', 'Based on %s published reviews', $total, 'reviewx'),
            \number_format_i18n($total)
        )));
        // Distribution, 5 stars down to 1.
        if ($total > 0) {
            echo '<ul class="rvx-glance__bars">';
            for ($star = 5; $star >= 1; $star--) {
                $count = (int) ($stats['breakdown'][$star] ?? 0);
                $percent = \round($count / $total * 100);
                \printf('<li><span class="rvx-glance__star">%1$s</span><span class="rvx-glance__track"><span class="rvx-glance__fill" style="width:%2$d%%"></span></span><span class="rvx-glance__count">%3$s</span></li>', \esc_html(\sprintf(
                    /* translators: %s: star rating, 1-5. */
                    \__('%s★', 'reviewx'),
                    \number_format_i18n($star)
                )), (int) $percent, \esc_html(\number_format_i18n($count)));
            }
            echo '</ul>';
            // Reviews with no star rating (older imports, migrated 1.x data) count
            // towards the total but sit in no bucket — say so rather than let the
            // bars look like they are missing rows.
            if ($rated < $total) {
                \printf('<p class="rvx-glance__note">%s</p>', \esc_html(\sprintf(
                    /* translators: %s: number of reviews submitted without a star rating. */
                    \_n('%s review has no star rating.', '%s reviews have no star rating.', $total - $rated, 'reviewx'),
                    \number_format_i18n($total - $rated)
                )));
            }
        } else {
            \printf('<p class="rvx-glance__empty">%s</p>', \esc_html__('No published reviews yet. They appear here as soon as customers start leaving feedback.', 'reviewx'));
        }
        // Anything needing attention comes before the plain shortcuts.
        if ($pending > 0) {
            \printf('<a class="rvx-glance__pending" href="%1$s"><strong>%2$s</strong> %3$s</a>', \esc_url(\admin_url('admin.php?page=reviewx_reviews&status=pending')), \esc_html(\number_format_i18n($pending)), \esc_html(\_n('review is waiting for approval', 'reviews are waiting for approval', $pending, 'reviewx')));
        }
        // Free plans get a standing upgrade route: this panel is on the screen every
        // time the shop owner opens wp-admin, which is where the limits are felt.
        if (Plan::isFree()) {
            \printf('<div class="rvx-glance__upgrade"><div><strong>%1$s</strong><span>%2$s</span></div><a class="button button-primary" href="%3$s" target="_blank" rel="noopener noreferrer">%4$s</a></div>', \esc_html__('You are on the free plan', 'reviewx'), \esc_html__('Unlock photo reviews, reminders, discounts and more.', 'reviewx'), \esc_url(Plan::PRICING_URL), \esc_html__('Upgrade', 'reviewx'));
        }
        echo '<ul class="rvx-glance__links">';
        foreach (self::links() as $link) {
            \printf('<li><a href="%1$s"><span class="dashicons %2$s" aria-hidden="true"></span>%3$s</a></li>', \esc_url($link['url']), \esc_attr($link['icon']), \esc_html($link['label']));
        }
        echo '</ul>';
        echo '</div>';
    }
    /**
     * Shortcuts to the ReviewX screens an admin opens from the dashboard.
     *
     * @return array<int, array{label: string, url: string, icon: string}>
     */
    private static function links() : array
    {
        $page = static fn(string $slug): string => \admin_url('admin.php?page=' . $slug);
        return [['label' => \__('All reviews', 'reviewx'), 'url' => $page('reviewx_reviews'), 'icon' => 'dashicons-star-filled'], ['label' => \__('Questions', 'reviewx') . (($waiting = \ReviewX\Qa\Counts::waiting()) > 0 ? ' (' . \number_format_i18n($waiting) . ')' : ''), 'url' => $page('reviewx_questions'), 'icon' => 'dashicons-format-chat'], ['label' => \__('Dashboard', 'reviewx'), 'url' => $page('reviewx'), 'icon' => 'dashicons-chart-area'], ['label' => \__('Custom post reviews', 'reviewx'), 'url' => $page('reviewx_cpt_review'), 'icon' => 'dashicons-admin-post'], ['label' => \__('Review reminder', 'reviewx'), 'url' => $page('reviewx_review_reminder'), 'icon' => 'dashicons-email-alt'], ['label' => \__('Discount for review', 'reviewx'), 'url' => $page('reviewx_discount_for_review'), 'icon' => 'dashicons-tickets-alt'], ['label' => \__('Shortcodes', 'reviewx'), 'url' => $page('reviewx_shortcodes'), 'icon' => 'dashicons-shortcode'], ['label' => \__('Settings', 'reviewx'), 'url' => $page('reviewx_settings'), 'icon' => 'dashicons-admin-generic'], ['label' => \__('Tools', 'reviewx'), 'url' => $page('reviewx_tools'), 'icon' => 'dashicons-admin-tools']];
    }
    /**
     * Average, total and 1-5 spread across every post type reviews are enabled for.
     *
     * One grouped query over the comment ratings, cached briefly: the dashboard is
     * reloaded often and this number does not need to be to-the-second accurate.
     *
     * @return array{average: float, total: int, breakdown: array<int, int>}
     */
    public static function stats() : array
    {
        $cached = \get_transient(self::CACHE_KEY);
        if (\is_array($cached)) {
            return $cached;
        }
        $types = \array_values((new CptHelper())->enabledCPT());
        $stats = ['average' => 0.0, 'total' => 0, 'breakdown' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0]];
        if ($types) {
            global $wpdb;
            $placeholders = \implode(', ', \array_fill(0, \count($types), '%s'));
            // Table names come from $wpdb and the post types go in as placeholders, so the
            // query is prepared; the sniffs only see the interpolated string.
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- aggregate over plugin data, cached below
            $rows = $wpdb->get_results($wpdb->prepare("SELECT ROUND(m.meta_value + 0) AS star, COUNT(*) AS total\n                 FROM {$wpdb->comments} c\n                 INNER JOIN {$wpdb->commentmeta} m ON m.comment_id = c.comment_ID AND m.meta_key = 'rating'\n                 INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID\n                 WHERE c.comment_approved = '1'\n                   AND c.comment_parent = 0\n                   AND p.post_type IN ({$placeholders})\n                   AND m.meta_value + 0 BETWEEN 1 AND 5\n                 GROUP BY star", ...$types));
            $weighted = 0.0;
            foreach ((array) $rows as $row) {
                $star = (int) $row->star;
                $count = (int) $row->total;
                if ($star < 1 || $star > 5) {
                    continue;
                }
                $stats['breakdown'][$star] = $count;
                $stats['total'] += $count;
                $weighted += $star * $count;
            }
            $stats['average'] = $stats['total'] > 0 ? \round($weighted / $stats['total'], 2) : 0.0;
        }
        \set_transient(self::CACHE_KEY, $stats, self::CACHE_TTL);
        return $stats;
    }
    /** Drop the cached numbers so the next dashboard view is current. */
    public static function forget() : void
    {
        \delete_transient(self::CACHE_KEY);
        \delete_transient(self::INSIGHT_KEY);
    }
    /** Five stars filled to the nearest half, as plain spans (no icon font needed). */
    private static function starsMarkup(float $average) : string
    {
        $out = '<span class="rvx-glance__stars" aria-hidden="true">';
        // Each star is filled to the exact fraction of the average (4.44 → four
        // full stars and 44% of the fifth), as a clipped overlay over an empty star.
        for ($i = 1; $i <= 5; $i++) {
            $fill = (int) \round(\max(0.0, \min(1.0, $average - ($i - 1))) * 100);
            $out .= \sprintf('<span class="rvx-glance__star-icon">★<span class="rvx-glance__star-fill" style="width:%d%%">★</span></span>', $fill);
        }
        return $out . '</span>';
    }
    /**
     * Scoped to the widget: the ReviewX admin stylesheet is only enqueued on
     * ReviewX screens, and the dashboard is not one of them.
     */
    private static function styles() : void
    {
        static $printed = \false;
        if ($printed) {
            return;
        }
        $printed = \true;
        echo '<style>
        #' . \esc_attr(self::WIDGET_ID) . ' .rvx-glance { font-size: 13px; }
        .rvx-glance__head { display: flex; align-items: baseline; flex-wrap: wrap; gap: 6px; }
        .rvx-glance__score { font-size: 28px; font-weight: 700; line-height: 1.1; color: #1d2327; }
        .rvx-glance__out { color: #646970; }
        .rvx-glance__stars { margin-inline-start: 6px; font-size: 26px; line-height: 1; }
        .rvx-glance__star-icon { position: relative; display: inline-block; margin-inline-end: 2px; color: #dcdcde; }
        .rvx-glance__star-fill { position: absolute; top: 0; bottom: 0; inset-inline-start: 0; overflow: hidden; white-space: nowrap; color: #fac600; }
        .rvx-glance__total { flex-basis: 100%; margin: 2px 0 0; color: #646970; }
        .rvx-glance__bars { margin: 12px 0 0; }
        .rvx-glance__bars li { display: flex; align-items: center; gap: 8px; margin: 0 0 4px; }
        .rvx-glance__star { width: 28px; color: #646970; }
        .rvx-glance__track { flex: 1; height: 8px; border-radius: 999px; background: #f0f0f1; overflow: hidden; }
        .rvx-glance__fill { display: block; height: 100%; border-radius: 999px; background: #0043dd; }
        .rvx-glance__count { min-width: 32px; text-align: end; color: #646970; font-variant-numeric: tabular-nums; }
        .rvx-glance__empty { margin: 12px 0 0; color: #646970; }
        .rvx-glance__note { margin: 8px 0 0; color: #646970; font-size: 12px; }
        .rvx-glance__upgrade { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin: 14px 0 0; padding: 12px; border-radius: 4px; background: #eef3ff; border: 1px solid #ccdbff; }
        .rvx-glance__upgrade strong { display: block; color: #1d2327; }
        .rvx-glance__upgrade span { display: block; color: #50575e; }
        .rvx-glance__pending { display: block; margin: 12px 0 0; padding: 8px 10px; border-radius: 4px; border-left: 4px solid #dba617; background: #fcf9e8; color: #1d2327; text-decoration: none; }
        .rvx-glance__pending:hover { background: #f8f1d4; }
        .rvx-glance__links { display: flex; flex-wrap: wrap; gap: 6px 14px; margin: 14px 0 0; padding-top: 10px; border-top: 1px solid #f0f0f1; }
        .rvx-glance__links li { margin: 0; }
        .rvx-glance__links a { display: inline-flex; align-items: center; gap: 4px; text-decoration: none; }
        .rvx-glance__links .dashicons { font-size: 16px; width: 16px; height: 16px; }
        </style>';
    }
}
