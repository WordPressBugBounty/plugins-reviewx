<?php

namespace ReviewX\Handlers;

\defined('ABSPATH') || exit;
use ReviewX\Form\StorefrontConfig;
use ReviewX\Services\SettingService;
use ReviewX\WPDrill\Facades\View;
/**
 * Live preview for Reviews → Widget settings.
 *
 * Serves the REAL storefront templates and bundle in an iframe (admin-ajax,
 * nonce + capability gated) with demo data instead of SaaS calls. The admin
 * app pushes unsaved settings into it with postMessage, so what the merchant
 * sees while editing is byte-for-byte what shoppers get — no second Vue
 * re-implementation to keep in sync.
 */
class StorefrontPreviewHandler
{
    public const ACTION = 'rvx_storefront_preview';
    public const NONCE = 'reviewx_storefront_preview';
    public static function boot() : void
    {
        \add_action('wp_ajax_' . self::ACTION, [new self(), 'render']);
    }
    public static function url() : string
    {
        return \add_query_arg(['action' => self::ACTION, '_wpnonce' => \wp_create_nonce(self::NONCE)], \admin_url('admin-ajax.php'));
    }
    public function render() : void
    {
        if (!\current_user_can('manage_options') && !\current_user_can('manage_woocommerce')) {
            \wp_die(\esc_html__('You are not allowed to preview the review widget.', 'reviewx'), 403);
        }
        \check_ajax_referer(self::NONCE);
        $postType = isset($_GET['cpt_type']) ? \sanitize_key(\wp_unslash($_GET['cpt_type'])) : 'product';
        $settings = (new SettingService())->getSettingsData($postType);
        $setting = \is_array($settings) ? $settings['setting'] ?? [] : [];
        unset($setting['security_settings']['google_recaptcha']['secret_key']);
        $config = StorefrontConfig::build(['mode' => 'preview', 'product' => ['id' => 0, 'postType' => $postType, 'postTitle' => \__('Sample product', 'reviewx')]]);
        $config['canReview'] = \true;
        $config['userInfo'] = ['isLoggedIn' => \false, 'id' => 0, 'name' => '', 'email' => ''];
        $config['preview'] = ['settings' => $setting, 'demo' => self::demo()];
        $plugin = REVIEWX_URL;
        $ver = static fn(string $file) => \file_exists(REVIEWX_DIR_PATH . $file) ? (string) \filemtime(REVIEWX_DIR_PATH . $file) : REVIEWX_VERSION;
        \ReviewX\Cache\Headers::send();
        \header('Content-Type: text/html; charset=' . \get_option('blog_charset'));
        \header('X-Frame-Options: SAMEORIGIN');
        // Twig escapes the values it renders. The ignore has to sit on its own line:
        // php-scoper reformats the build and moves a trailing comment onto the next
        // line, where it suppresses nothing.
        $page = View::render('storefront/preview', [
            'config' => $config,
            'eligibility' => ['can_review' => \true, 'reason' => null],
            'login_url' => '#',
            'register_url' => '#',
            'registration_enabled' => \false,
            'assets' => ['css' => [$plugin . 'resources/assets/font.css?ver=' . $ver('resources/assets/font.css'), $plugin . 'resources/assets/widget.css?ver=' . $ver('resources/assets/widget.css')], 'js' => [$plugin . 'resources/js/helper.js?ver=' . $ver('resources/js/helper.js'), $plugin . 'resources/js/reviewx-storefront.js?ver=' . $ver('resources/js/reviewx-storefront.js'), $plugin . 'resources/js/alpine.js?ver=' . $ver('resources/js/alpine.js')]],
            'customizer_css' => \ReviewX\Appearance\Output::compile(),
            // Light / dark detection, so the preview shows the mode being edited.
            'color_mode_js' => \ReviewX\Appearance\ColorMode::script(),
            // "Dark page": a dark theme page (html.dark) behind the widget.
            'page_mode' => isset($_GET['page_mode']) && \sanitize_key(\wp_unslash($_GET['page_mode'])) === 'dark' ? 'dark' : 'light',
            'dir' => \is_rtl() ? 'rtl' : 'ltr',
            'lang' => \get_bloginfo('language'),
        ]);
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- full HTML page rendered by Twig with autoescape
        echo $page;
        exit;
    }
    /** Demo aggregation + reviews for the preview (no SaaS round-trip). */
    public static function demo() : array
    {
        $img = static function (string $a, string $b) : string {
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="480"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . $a . '"/><stop offset="1" stop-color="' . $b . '"/></linearGradient></defs><rect width="640" height="480" fill="url(#g)"/></svg>';
            return 'data:image/svg+xml;base64,' . \base64_encode($svg);
        };
        $now = \current_time('timestamp');
        $date = static fn(int $daysAgo) => \date_i18n('M d, Y h:i A', $now - $daysAgo * \DAY_IN_SECONDS);
        $reviews = [['name' => 'Amelia Stone', 'rating' => 5, 'title' => \__('Exactly as pictured', 'reviewx'), 'feedback' => \__('Fits true to size and the fabric feels premium. Washed it twice already and it still looks new.', 'reviewx'), 'verified' => \true, 'attachments' => [$img('#ffb199', '#ff0844')], 'likes' => 12, 'dislikes' => 1, 'days' => 2, 'criterias' => ['a' => 5, 'b' => 4, 'c' => 5]], ['name' => 'Jamal Wright', 'rating' => 4, 'title' => \__('Great value', 'reviewx'), 'feedback' => \__('Good quality for the price. Delivery took a couple of days longer than expected, but the product itself is solid.', 'reviewx'), 'verified' => \true, 'attachments' => [], 'likes' => 5, 'dislikes' => 0, 'days' => 6, 'reply' => \__('Thanks for the feedback - we are working with our courier to speed things up.', 'reviewx'), 'criterias' => ['a' => 4, 'b' => 3, 'c' => 5]], ['name' => 'Chandra Iyer', 'rating' => 5, 'title' => \__('Would buy again', 'reviewx'), 'feedback' => \__('Second time ordering. Consistent quality and the colours match the photos.', 'reviewx'), 'verified' => \false, 'attachments' => [$img('#a1c4fd', '#c2e9fb'), $img('#d4fc79', '#96e6a1')], 'likes' => 3, 'dislikes' => 0, 'days' => 12, 'criterias' => ['a' => 5, 'b' => 5, 'c' => 4]], ['name' => 'Dara O\'Neil', 'rating' => 3, 'title' => \__('Decent, not perfect', 'reviewx'), 'feedback' => \__('Comfortable, but the stitching on one seam came loose after a month.', 'reviewx'), 'verified' => \true, 'attachments' => [], 'likes' => 1, 'dislikes' => 2, 'days' => 20, 'anonymous' => \true, 'criterias' => ['a' => 3, 'b' => 4, 'c' => 3]], ['name' => 'Eli Nakamura', 'rating' => 5, 'title' => \__('Perfect gift', 'reviewx'), 'feedback' => \__('Bought this for my partner and they loved it. Packaging was lovely too.', 'reviewx'), 'verified' => \true, 'attachments' => [$img('#fbc2eb', '#a6c1ee')], 'likes' => 8, 'dislikes' => 0, 'days' => 31, 'criterias' => ['a' => 5, 'b' => 5, 'c' => 5]], ['name' => 'Farah Haddad', 'rating' => 4, 'title' => \__('Nice everyday piece', 'reviewx'), 'feedback' => \__('Lightweight and easy to style. Runs slightly large, so consider sizing down.', 'reviewx'), 'verified' => \false, 'attachments' => [], 'likes' => 2, 'dislikes' => 0, 'days' => 45, 'criterias' => ['a' => 4, 'b' => 4, 'c' => 4]]];
        $items = [];
        foreach ($reviews as $i => $r) {
            $items[] = ['wp_id' => 1000 + $i, 'wp_unique_id' => 'preview-' . (1000 + $i), 'title' => $r['title'], 'feedback' => $r['feedback'], 'reviewer_name' => $r['name'], 'product_title' => \__('Sample product', 'reviewx'), 'product_wp_id' => 0, 'attachments' => $r['attachments'], 'rating' => $r['rating'], 'is_verified' => $r['verified'], 'is_customer_verified' => \false, 'is_anonymous' => !empty($r['anonymous']), 'is_highlighted' => $i === 0, 'status' => 'Published', 'likes' => $r['likes'], 'dislikes' => $r['dislikes'], 'reply' => $r['reply'] ?? null, 'replied_at' => isset($r['reply']) ? $date($r['days'] - 1) : null, 'created_at' => $date($r['days']), 'preference' => null, 'criterias' => $r['criterias'] + ['d' => 0, 'e' => 0, 'f' => 0, 'g' => 0, 'h' => 0, 'i' => 0, 'j' => 0], 'customer' => ['avatar' => null], 'reviewer_country_short_name' => $i % 2 === 0 ? 'US' : null, 'reviewer_flag' => $i % 2 === 0 ? 'https://flagcdn.com/w40/us.png' : null, 'socials' => null, 'shop_icon_url' => null];
        }
        return ['insight' => ['aggregation' => ['total_avg_review' => 4.5, 'total_reviews' => 160, 'recommendation_count' => 148, 'recommendation_percentage' => 93, 'five' => ['total' => 98, 'percentage' => 61.3], 'four' => ['total' => 41, 'percentage' => 25.6], 'three' => ['total' => 12, 'percentage' => 7.5], 'two' => ['total' => 6, 'percentage' => 3.8], 'one' => ['total' => 3, 'percentage' => 1.9]], 'criteria_stats' => ['a' => 4.6, 'b' => 4.1, 'c' => 4.4, 'd' => 4.2, 'e' => 4.0, 'f' => 4.3, 'g' => 4.1, 'h' => 4.5, 'i' => 4.2, 'j' => 4.0], 'product' => ['wp_id' => 0, 'title' => \__('Sample product', 'reviewx'), 'image' => $img('#e0c3fc', '#8ec5fc')]], 'reviews' => $items, 'meta' => ['per_page' => 10, 'next_cursor' => null]];
    }
}
