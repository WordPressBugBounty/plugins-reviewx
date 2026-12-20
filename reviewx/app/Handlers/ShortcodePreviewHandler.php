<?php

namespace ReviewX\Handlers;

\defined('ABSPATH') || exit;
use ReviewX\CPT\CptHelper;
use ReviewX\Qa\Scope;
use ReviewX\Services\SettingService;
use ReviewX\WPDrill\Facades\View;
/**
 * Live preview for ReviewX → Shortcodes.
 *
 * Runs the REAL shortcode (do_shortcode, same Twig templates and storefront
 * bundle the shop uses) inside a standalone document served by admin-ajax, but
 * with sample reviews instead of the shop's data: while a preview renders,
 * every storefront root gets a `demo` payload (see demoConfig()) that the
 * storefront script reads instead of calling the API, and the server-rendered
 * shortcodes (star count, Google reviews) use sample numbers too.
 *
 * Capability and nonce gated; only ReviewX's own shortcodes are rendered.
 */
class ShortcodePreviewHandler
{
    public const ACTION = 'rvx_shortcode_preview';
    public const POSTS_ACTION = 'rvx_shortcode_posts';
    public const NONCE = 'reviewx_shortcode_preview';
    /** Shortcodes the configurator can preview. */
    public const TAGS = ['rvx-review-form', 'rvx-review-list', 'rvx-reviews', 'rvx-summary', 'rvx-stats', 'rvx-criteria-graph', 'rvx-star-count', 'rvx-google-review', 'rvx-woo-reviews', ...self::QUESTION_TAGS];
    /** These are for every post type that can show questions, also those without reviews. */
    private const QUESTION_TAGS = ['rvx-questions', 'rvx-question-form', 'rvx-question-list', 'rvx-question-count'];
    private static bool $active = \false;
    public static function boot() : void
    {
        \add_action('wp_ajax_' . self::ACTION, [new self(), 'render']);
        \add_action('wp_ajax_' . self::POSTS_ACTION, [new self(), 'posts']);
    }
    /** True while a preview is being rendered: shortcodes use sample data. */
    public static function active() : bool
    {
        return self::$active;
    }
    public static function url() : string
    {
        return \add_query_arg(['action' => self::ACTION, '_wpnonce' => \wp_create_nonce(self::NONCE)], \admin_url('admin-ajax.php'));
    }
    public static function postsUrl() : string
    {
        return \add_query_arg(['action' => self::POSTS_ACTION, '_wpnonce' => \wp_create_nonce(self::NONCE)], \admin_url('admin-ajax.php'));
    }
    /** Post types ReviewX is enabled for, as [type => label]. */
    public static function postTypes() : array
    {
        $types = [];
        foreach (\array_values((new CptHelper())->enabledCPT()) as $type) {
            $type = (string) $type;
            $object = \get_post_type_object($type);
            $types[$type] = $object ? (string) $object->labels->singular_name : $type;
        }
        if (!$types && \post_type_exists('product')) {
            $types['product'] = \__('Product', 'reviewx');
        }
        return $types;
    }
    private static function allowed() : bool
    {
        return \current_user_can('manage_options') || \current_user_can('manage_woocommerce');
    }
    /** Published posts of the enabled post types, for the configurator's post picker. */
    public function posts() : void
    {
        if (!self::allowed()) {
            \wp_send_json_error(null, 403);
        }
        \check_ajax_referer(self::NONCE);
        $search = isset($_GET['search']) ? \sanitize_text_field(\wp_unslash($_GET['search'])) : '';
        $labels = isset($_GET['for']) && \sanitize_key(\wp_unslash($_GET['for'])) === 'questions' ? Scope::labels() : self::postTypes();
        $types = \array_keys($labels);
        $type = isset($_GET['post_type']) ? \sanitize_key(\wp_unslash($_GET['post_type'])) : '';
        if ($type && \in_array($type, $types, \true)) {
            $types = [$type];
        }
        $page = \max(1, isset($_GET['page']) ? (int) $_GET['page'] : 1);
        $per_page = \min(50, \max(1, isset($_GET['per_page']) ? (int) $_GET['per_page'] : 20));
        $args = ['post_type' => $types ?: ['product'], 'post_status' => 'publish', 'posts_per_page' => $per_page, 'paged' => $page, 'orderby' => $search ? 'relevance' : 'date', 'order' => 'DESC', 'suppress_filters' => \false];
        if ($search !== '') {
            $clean_search = \ltrim($search, '#');
            if (\ctype_digit($clean_search)) {
                $args['p'] = (int) $clean_search;
            } else {
                $args['s'] = $search;
            }
        }
        $query = new \WP_Query($args);
        $items = \array_map(static function (\WP_Post $post) use($labels) {
            $thumb_id = \get_post_thumbnail_id($post->ID);
            $image = $thumb_id ? (string) \wp_get_attachment_image_url($thumb_id, [64, 64]) : '';
            return ['id' => (int) $post->ID, 'title' => \ReviewX\Sync\Text::plain(\get_the_title($post)), 'type' => $post->post_type, 'typeLabel' => $labels[$post->post_type] ?? $post->post_type, 'image' => $image ?: null];
        }, $query->posts);
        \wp_send_json_success(['items' => $items, 'pagination' => ['page' => $page, 'per_page' => $per_page, 'total' => (int) $query->found_posts, 'total_pages' => (int) $query->max_num_pages, 'has_more' => $page < (int) $query->max_num_pages]]);
    }
    /**
     * Widget settings not saved yet (width, summary), so the preview follows the form as it changes.
     *
     * @param int|null $width qa_width, null when not sent
     * @param string|null $stats qa_stats ('1' or '0'), null when not sent
     * @param string|null $style qa_style (list, grid, accordion), null when not sent
     */
    private static function questionDraft(?int $width, ?string $stats, ?string $style = null) : array
    {
        $draft = [];
        if ($width !== null) {
            $draft['max_width'] = $width >= 320 ? \min(3000, $width) : 0;
        }
        if ($stats !== null) {
            $draft['show_stats'] = $stats === '1';
        }
        if ($style !== null && \in_array($style, \ReviewX\Qa\View::STYLES, \true)) {
            $draft['style'] = $style;
        }
        return $draft;
    }
    public function render() : void
    {
        if (!self::allowed()) {
            \wp_die(\esc_html__('You are not allowed to preview shortcodes.', 'reviewx'), 403);
        }
        \check_ajax_referer(self::NONCE);
        $raw = isset($_GET['shortcode']) ? \trim(\sanitize_text_field(\wp_unslash($_GET['shortcode']))) : '';
        $shortcode = self::normalize($raw);
        $questions = $shortcode !== null && \preg_match('/^\\[(' . \implode('|', self::QUESTION_TAGS) . ')[ \\]]/', $shortcode) === 1;
        $html = '';
        if ($shortcode === null) {
            $html = '<p style="font:14px/1.5 system-ui,sans-serif;color:#b91c1c">' . \esc_html__('This is not a ReviewX shortcode.', 'reviewx') . '</p>';
        } else {
            $type = isset($_GET['context_type']) ? \sanitize_key(\wp_unslash($_GET['context_type'])) : '';
            $types = $questions ? \array_keys(Scope::labels()) : \array_keys(self::postTypes());
            $this->emulatePost(isset($_GET['context']) ? \absint($_GET['context']) : 0, \in_array($type, $types, \true) ? [$type] : $types);
            self::$active = \true;
            \add_filter('reviewx_storefront_config', [self::class, 'demoConfig'], 10, 1);
            if ($questions) {
                \ReviewX\Qa\Settings::preview(self::questionDraft(isset($_GET['qa_width']) ? \absint($_GET['qa_width']) : null, isset($_GET['qa_stats']) ? \sanitize_key(\wp_unslash($_GET['qa_stats'])) : null, isset($_GET['qa_style']) ? \sanitize_key(\wp_unslash($_GET['qa_style'])) : null));
            }
            try {
                $html = \do_shortcode($shortcode);
            } finally {
                \remove_filter('reviewx_storefront_config', [self::class, 'demoConfig'], 10);
                \ReviewX\Qa\Settings::preview([]);
                self::$active = \false;
            }
        }
        $plugin = REVIEWX_URL;
        $ver = static fn(string $file) => \file_exists(REVIEWX_DIR_PATH . $file) ? (string) \filemtime(REVIEWX_DIR_PATH . $file) : REVIEWX_VERSION;
        \ReviewX\Cache\Headers::send();
        \header('Content-Type: text/html; charset=' . \get_option('blog_charset'));
        \header('X-Frame-Options: SAMEORIGIN');
        // Twig escapes the values it renders, and $html is our own shortcode output.
        // The ignore has to sit on its own line: php-scoper reformats the build and
        // moves a trailing comment onto the next line, where it suppresses nothing.
        $page = View::render('storefront/shortcode-preview', [
            'html' => $html,
            'assets' => ['css' => [$plugin . 'resources/assets/font.css?ver=' . $ver('resources/assets/font.css'), $plugin . 'resources/assets/widget.css?ver=' . $ver('resources/assets/widget.css')], 'js' => $questions ? [$plugin . 'resources/js/reviewx-questions.js?ver=' . $ver('resources/js/reviewx-questions.js')] : [$plugin . 'resources/js/helper.js?ver=' . $ver('resources/js/helper.js'), $plugin . 'resources/js/reviewx-storefront.js?ver=' . $ver('resources/js/reviewx-storefront.js'), $plugin . 'resources/js/alpine.js?ver=' . $ver('resources/js/alpine.js')]],
            'config_js' => $questions ? \ReviewX\Qa\Assets::config(\true) : '',
            'customizer_css' => \ReviewX\Appearance\Output::compile(),
            'color_mode_js' => \ReviewX\Appearance\ColorMode::script(),
            // "Preview on a dark page": a dark theme page (html.dark), to try theme="auto".
            'page_mode' => isset($_GET['page_mode']) && \sanitize_key(\wp_unslash($_GET['page_mode'])) === 'dark' ? 'dark' : 'light',
            'dir' => \is_rtl() ? 'rtl' : 'ltr',
            'lang' => \get_bloginfo('language'),
        ]);
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- full HTML page rendered by Twig with autoescape
        echo $page;
        exit;
    }
    /**
     * Accept exactly one ReviewX shortcode and rebuild it from its parsed
     * attributes, so nothing else (other shortcodes, markup) is executed.
     */
    public static function normalize(string $raw) : ?string
    {
        if (!\preg_match('/^\\[([a-z0-9-]+)((?:\\s[^\\[\\]]*)?)\\]$/i', $raw, $m)) {
            return null;
        }
        $tag = \strtolower($m[1]);
        if (!\in_array($tag, self::TAGS, \true)) {
            return null;
        }
        $atts = \shortcode_parse_atts(\trim($m[2]));
        $out = '[' . $tag;
        foreach (\is_array($atts) ? $atts : [] as $key => $value) {
            if (!\is_string($key) || !\preg_match('/^[a-z_]+$/', $key)) {
                continue;
            }
            $value = \str_replace(['"', '[', ']'], '', (string) $value);
            $out .= ' ' . $key . '="' . $value . '"';
        }
        return $out . ']';
    }
    /**
     * Shortcodes placed without an id show the page they sit on. In the preview
     * that page is the post the merchant picked as context, or the most recent
     * published post of an enabled type.
     */
    private function emulatePost(int $postId, array $types) : void
    {
        if (!$postId) {
            $ids = \get_posts(['post_type' => $types ?: ['product'], 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => \true]);
            $postId = $ids ? (int) $ids[0] : 0;
        }
        $post = $postId ? \get_post($postId) : null;
        if (!$post) {
            return;
        }
        global $wp_query;
        $wp_query = new \WP_Query(['p' => $post->ID, 'post_type' => $post->post_type]);
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- isolated preview request
        $GLOBALS['wp_the_query'] = $wp_query;
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $GLOBALS['post'] = $post;
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        \setup_postdata($post);
    }
    /** reviewx_storefront_config filter: sample data for every root in the preview. */
    public static function demoConfig(array $config) : array
    {
        $postType = ((string) ($config['product']['postType'] ?? '') ?: (string) ($config['params']['post_type'] ?? '')) ?: 'product';
        $settings = (new SettingService())->getSettingsData($postType);
        $setting = \is_array($settings) ? $settings['setting'] ?? [] : [];
        unset($setting['security_settings']['google_recaptcha']['secret_key']);
        $config['canReview'] = \true;
        $config['demo'] = ['settings' => $setting, 'data' => \ReviewX\Handlers\StorefrontPreviewHandler::demo()];
        return $config;
    }
    /** Sample star count for [rvx-star-count]. */
    public static function demoStarCount() : array
    {
        $aggregation = \ReviewX\Handlers\StorefrontPreviewHandler::demo()['insight']['aggregation'];
        return ['starCount' => (float) $aggregation['total_avg_review'], 'reviewsCount' => (int) $aggregation['total_reviews']];
    }
    /** Sample Google reviews for [rvx-google-review]. */
    public static function demoGoogleReviews() : array
    {
        $reviews = [['Olivia Bennett', 5, \__('2 weeks ago', 'reviewx'), \__('Friendly staff and quick delivery. The order arrived well packed and exactly as described.', 'reviewx')], ['Marcus Lee', 5, \__('a month ago', 'reviewx'), \__('Great selection and fair prices. Support answered my sizing question within the hour.', 'reviewx')], ['Priya Nair', 4, \__('a month ago', 'reviewx'), \__('Good quality products. Shipping took a little longer than expected, but everything was fine.', 'reviewx')], ['Tom Fischer', 5, \__('2 months ago', 'reviewx'), \__('Second order here and just as happy as the first time. Will recommend to friends.', 'reviewx')], ['Sofia Rossi', 4, \__('3 months ago', 'reviewx'), \__('Easy checkout and helpful follow-up emails. Would shop again.', 'reviewx')], ['Daniel Kim', 5, \__('4 months ago', 'reviewx'), \__('Excellent service from start to finish. The team clearly cares about their customers and it shows in every detail of the experience.', 'reviewx')]];
        return ['reviews' => \array_map(static fn(array $r, int $i) => ['uid' => 'preview-google-' . $i, 'reviewer_name' => $r[0], 'rating' => $r[1], 'relative_time_description' => $r[2], 'feedback' => $r[3], 'avatar' => ''], $reviews, \array_keys($reviews))];
    }
}
