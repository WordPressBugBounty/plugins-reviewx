<?php

namespace ReviewX\Utilities;

\defined('ABSPATH') || exit;
use ReviewX\CPT\CptHelper;
use ReviewX\Utilities\Auth\Client;
/**
 * Loads the storefront bundle (Alpine, widget JS, widget CSS, fonts, localized
 * strings) only on pages that render ReviewX output. Previously every front-end
 * request paid for ~250 KB of assets plus the translation payload.
 *
 * Two layers:
 *  1. {@see maybeDequeue()} runs late on wp_enqueue_scripts and drops the bundle
 *     unless {@see predictNeeded()} says the page will show ReviewX markup (so
 *     styles still land in <head> and there is no flash of unstyled widget).
 *  2. {@see ensure()} is called by every renderer (comments template, shortcodes,
 *     My Account form). If the prediction missed — a shortcode inside a widget
 *     area, a page builder module, a theme calling do_shortcode() — the assets
 *     are enqueued on demand and WordPress prints them in the footer.
 */
class StorefrontAssets
{
    public const SCRIPTS = ['reviewx-helper', 'reviewx-storefront', 'alpine-js'];
    public const STYLES = ['reviewx-store-front-font-css', 'reviewx-store-front-css'];
    private const SHORTCODE_TAGS = ['rvx-reviews', 'rvx-review-list', 'rvx-criteria-graph', 'rvx-summary', 'rvx-stats', 'rvx-star-count', 'rvx-google-review', 'rvx-review-form', 'rvx-woo-reviews'];
    private const WIDGET_IDS = ['rvx_review_list_widget', 'rvx_google_reviews_widget', 'rvx_review_form_widget', 'rvx_reviews_with_ids_widget', 'rvx_review_star_count_widget', 'rvx_review_stats_widget', 'rvx_review_graph_widget', 'rvx_review_summary_widget'];
    private static bool $ensured = \false;
    public static function boot() : void
    {
        // The framework enqueues on priority 10; decide after it has run.
        \add_action('wp_enqueue_scripts', [self::class, 'maybeDequeue'], 100);
        self::protectFromOptimisers();
    }
    /**
     * Keep JS/CSS optimiser plugins from delaying, deferring, combining or
     * "unused-CSS"-purging the storefront bundle.
     *
     * Delay-until-interaction (WP Rocket, LiteSpeed, Perfmatters, Flying
     * Scripts) leaves the widget empty until the shopper moves the mouse;
     * combining reorders helper.js → storefront → alpine.js; RUCSS/UCSS strips
     * classes only present in Alpine-rendered markup. Each optimiser honours
     * a tag attribute and/or an exclusion filter; both are set.
     */
    private static function protectFromOptimisers() : void
    {
        $scripts = \array_merge(self::SCRIPTS, [\ReviewX\Qa\Assets::SCRIPT]);
        $styles = self::STYLES;
        $needles = ['reviewx-saas-wp/resources/js/', 'reviewx-saas-wp/resources/assets/', 'alpine.js', 'reviewx-storefront.js', 'reviewx-questions.js', 'helper.js', 'widget.css'];
        \add_filter('script_loader_tag', static function ($tag, $handle) use($scripts) {
            if (!\in_array($handle, $scripts, \true) || \str_contains($tag, 'data-no-optimize')) {
                return $tag;
            }
            // nowprocket: WP Rocket · data-no-optimize/data-no-defer: LiteSpeed, Autoptimize,
            // Perfmatters · data-cfasync: Cloudflare Rocket Loader · data-pagespeed-no-defer: PageSpeed.
            return \str_replace('<script ', '<script data-no-optimize="1" data-no-defer="1" data-no-minify="1" nowprocket data-cfasync="false" data-pagespeed-no-defer ', $tag);
        }, 10, 2);
        \add_filter('style_loader_tag', static function ($tag, $handle) use($styles) {
            if (!\in_array($handle, $styles, \true) || \str_contains($tag, 'data-no-optimize')) {
                return $tag;
            }
            return \str_replace('<link ', '<link data-no-optimize="1" data-noptimize="1" nowprocket ', $tag);
        }, 10, 2);
        $merge = static fn(array $list = []) => \array_values(\array_unique(\array_merge(\is_array($list) ? $list : [], $needles)));
        foreach ([
            // WP Rocket
            'rocket_delay_js_exclusions',
            'rocket_exclude_defer_js',
            'rocket_exclude_js',
            'rocket_exclude_css',
            'rocket_rucss_safelist',
            'rocket_minify_excluded_external_js',
            // LiteSpeed Cache
            'litespeed_optimize_js_excludes',
            'litespeed_optm_js_defer_exc',
            'litespeed_optimize_css_excludes',
            'litespeed_ucss_whitelist',
            'litespeed_optm_gm_js_exc',
            // Autoptimize
            'autoptimize_filter_js_exclude',
            'autoptimize_filter_css_exclude',
            // Perfmatters
            'perfmatters_delay_js_exclusions',
            'perfmatters_defer_js_exclusions',
            'perfmatters_minify_js_exclusions',
            'perfmatters_minify_css_exclusions',
            'perfmatters_rucss_excluded_selectors',
            // WP-Optimize / SG Optimizer / Flying Scripts / Breeze / Hummingbird
            'wp-optimize-minify-default-exclusions',
            'sgo_js_minify_exclude',
            'sgo_js_async_exclude',
            'sgo_css_combine_exclude',
            'flying_scripts_exclude_keywords',
            'breeze_filter_js_exclude',
            'wphb_minify_resource',
            'wphb_combine_resource',
        ] as $filter) {
            \add_filter($filter, static function ($list) use($merge, $filter) {
                // Autoptimize expects a comma-separated string; everything else arrays.
                if (\is_string($list)) {
                    return \rtrim($list, ', ') . ',' . \implode(',', $merge([]));
                }
                if (\in_array($filter, ['wphb_minify_resource', 'wphb_combine_resource'], \true)) {
                    return $list;
                }
                return $merge(\is_array($list) ? $list : []);
            }, 20);
        }
        // Hummingbird passes (bool, handle, type): never minify/combine ours.
        foreach (['wphb_minify_resource', 'wphb_combine_resource'] as $filter) {
            \add_filter($filter, static function ($value, $handle) use($scripts, $styles) {
                return \in_array($handle, $scripts, \true) || \in_array($handle, $styles, \true) ? \false : $value;
            }, 30, 2);
        }
        // RUCSS/UCSS safelists: keep every storefront class (Alpine renders them after load).
        foreach (['rocket_rucss_safelist', 'litespeed_ucss_whitelist', 'perfmatters_rucss_excluded_selectors'] as $filter) {
            \add_filter($filter, static function ($list) {
                $list = \is_array($list) ? $list : [];
                $list[] = '.rvx-storefront';
                $list[] = '.rvx-storefront *';
                $list[] = '[class*="rvx-"]';
                return \array_values(\array_unique($list));
            }, 30);
        }
    }
    public static function maybeDequeue() : void
    {
        if (self::$ensured || self::predictNeeded()) {
            return;
        }
        foreach (self::SCRIPTS as $handle) {
            \wp_dequeue_script($handle);
        }
        // Questions (Qa\Assets) use the same styles without the review scripts.
        if (\apply_filters('reviewx_storefront_styles_needed', \false)) {
            return;
        }
        foreach (self::STYLES as $handle) {
            \wp_dequeue_style($handle);
        }
    }
    /** Called by renderers: guarantees the bundle is queued for this request. */
    public static function ensure() : void
    {
        if (self::$ensured || \is_admin()) {
            return;
        }
        self::$ensured = \true;
        foreach (self::STYLES as $handle) {
            if (\wp_style_is($handle, 'registered') && !\wp_style_is($handle, 'enqueued')) {
                \wp_enqueue_style($handle);
            }
        }
        foreach (self::SCRIPTS as $handle) {
            if (\wp_script_is($handle, 'registered') && !\wp_script_is($handle, 'enqueued')) {
                \wp_enqueue_script($handle);
            }
        }
        // Late renderers (builders, AJAX templates) get the customizer CSS inlined.
        \do_action('reviewx_storefront_assets_ensured');
    }
    public static function predictNeeded() : bool
    {
        if (!Client::getSync()) {
            return (bool) \apply_filters('reviewx_storefront_assets_needed', \false);
        }
        $needed = self::isEnabledSingular() || self::isAccountPage() || self::contentHasReviewx() || self::hasActiveWidget() || self::isBuilderPreview();
        return (bool) \apply_filters('reviewx_storefront_assets_needed', $needed);
    }
    private static function isEnabledSingular() : bool
    {
        $types = \array_keys((new CptHelper())->enabledCPT());
        return $types !== [] && \is_singular($types);
    }
    private static function isAccountPage() : bool
    {
        return \function_exists('is_account_page') && \is_account_page() && CptHelper::productReviewsEnabled();
    }
    private static function contentHasReviewx() : bool
    {
        if (!\is_singular()) {
            return \false;
        }
        $post = \get_post();
        if (!$post) {
            return \false;
        }
        $content = (string) $post->post_content;
        foreach (self::SHORTCODE_TAGS as $tag) {
            if (\has_shortcode($content, $tag)) {
                return \true;
            }
        }
        return \function_exists('has_block') && \strpos($content, '<!-- wp:reviewx/') !== \false;
    }
    private static function hasActiveWidget() : bool
    {
        foreach (self::WIDGET_IDS as $id) {
            if (\is_active_widget(\false, \false, $id, \true)) {
                return \true;
            }
        }
        return \false;
    }
    private static function isBuilderPreview() : bool
    {
        // Read-only detection of Elementor's preview frame; nothing is written, so there
        // is no nonce to check.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (isset($_GET['elementor-preview']) || isset($_GET['elementor_library'])) {
            return \true;
        }
        if (\class_exists('\\Elementor\\Plugin') && isset(\Elementor\Plugin::$instance->preview) && \Elementor\Plugin::$instance->preview->is_preview_mode()) {
            return \true;
        }
        return \function_exists('is_customize_preview') && \is_customize_preview();
    }
    /** @var array<string, int> instances rendered per root id in this request */
    private static array $roots = [];
    /** First instance of `$name` keeps the plain id, later ones become `name-2`, `name-3`, … */
    public static function rootId(string $name) : string
    {
        $n = self::$roots[$name] = (self::$roots[$name] ?? 0) + 1;
        return $n === 1 ? $name : $name . '-' . $n;
    }
}
