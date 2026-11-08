<?php

namespace ReviewX\Shortcodes\Products;

use ReviewX\Shortcodes\ShortcodeNotice;
use ReviewX\Utilities\StorefrontAssets;
use ReviewX\Form\ReviewFormHelper;
use ReviewX\Services\SettingService;
use ReviewX\Utilities\Helper;
use ReviewX\WPDrill\Contracts\ShortcodeContract;
use ReviewX\WPDrill\Facades\View;
class ReviewStarCountShortcode implements ShortcodeContract
{
    use ShortcodeNotice;
    public function render(array $attrs, ?string $content = null) : string
    {
        StorefrontAssets::ensure();
        $attrs = \shortcode_atts([
            'title' => null,
            'theme' => null,
            // auto | light | dark; left out = the post type's widget setting
            'product_id' => null,
            'post_id' => null,
            'post_type' => null,
            // "all" or a post type → whole-site count instead of one post
            'info' => 'default',
        ], $attrs);
        // Ensure ReviewX sync is complete
        if (!$this->synced()) {
            return $this->notice(\__('Please complete the synchronization process of ReviewX.', 'reviewx'));
        }
        $productId = !empty($attrs['product_id']) ? (int) $attrs['product_id'] : 0;
        $postId = !empty($attrs['post_id']) ? (int) $attrs['post_id'] : 0;
        // Prevent both IDs at once
        if ($productId && $postId) {
            return $this->notice(\__('Please use only one of "product_id" or "post_id" in the shortcode.', 'reviewx'));
        }
        // Site-wide: sum of every synced post's review count, count-weighted average.
        if (!empty($attrs['post_type']) && !$productId && !$postId) {
            $type = \strtolower(\sanitize_key($attrs['post_type']));
            $data = $this->getSiteReviewsData($type === 'all' ? null : $type);
            $widget = (new SettingService())->getWidgetSettings();
            return View::render('storefront/shortcode/reviewsStarCount', ['color_mode' => \ReviewX\Appearance\ColorMode::sanitizeTheme($attrs['theme'] ?? ''), 'title' => ($attrs['title'] ?? '') === 'false' || empty($attrs['title']) ? 'false' : \wp_strip_all_tags((string) $attrs['title']), 'starColor' => $widget['star_color_code'] ?? '#FCCE08', 'data' => $data, 'info' => !empty($attrs['info']) ? $attrs['info'] : 'default', 'postType' => $type === 'all' ? 'product' : $type]);
        }
        // Determine the final ID to use
        $id = $productId ?: $postId;
        // Auto-detect from global post if neither ID provided
        if (!$productId && !$postId) {
            global $post;
        } else {
            $post = \get_post($id);
        }
        if (!$post) {
            return $this->notice(\__('No post or product found!', 'reviewx'));
        }
        $data = $this->getReviewsData($post);
        if (!$data['post_type_enabled']) {
            return $this->notice(\__('This post type isn\'t enabled in ReviewX.', 'reviewx'));
        }
        // Title handling
        // No title unless one is asked for: the badge is meant to sit inline next to a
        // product title, and that is how 2.5.x rendered it. title="true" opts into the
        // post title, anything else is used as written.
        if (($attrs['title'] ?? '') === 'true') {
            $title = !empty($data['postTitle']) ? (string) $data['postTitle'] : 'false';
        } elseif (($attrs['title'] ?? '') === 'false' || empty($attrs['title'])) {
            $title = 'false';
        } else {
            $title = \wp_strip_all_tags((string) $attrs['title']);
        }
        $widget = (new SettingService())->getWidgetSettings();
        return View::render('storefront/shortcode/reviewsStarCount', ['color_mode' => \ReviewX\Appearance\ColorMode::sanitizeTheme($attrs['theme'] ?? ''), 'title' => $title, 'starColor' => $widget['star_color_code'] ?? '#FCCE08', 'data' => $data, 'info' => !empty($attrs['info']) ? $attrs['info'] : 'default', 'postType' => $data['postType']]);
    }
    private function getReviewsData($post) : array
    {
        $id = $post->ID ?? 0;
        // Check enabled post types even if $post is null
        $enabledPostTypes = (new ReviewFormHelper())->rvxEnabledPostTypes();
        $postTypeEnabled = 0;
        if ($post && !empty($post->post_type)) {
            $postTypeEnabled = isset($enabledPostTypes[\strtolower((string) $post->post_type)]) ? 1 : 0;
        }
        // Default data
        $defaultData = ['product' => ['id' => $id, 'post' => $id], 'starCount' => 0.0, 'reviewsCount' => 0, 'post_type_enabled' => $postTypeEnabled, 'postTitle' => $post->post_title ?? '', 'postType' => $post->post_type ?? '', 'domain' => ['baseDomain' => Helper::domainSupport(), 'baseRestUrl' => Helper::getRestAPIurl()]];
        if (!$post) {
            return $defaultData;
        }
        if (\ReviewX\Handlers\ShortcodePreviewHandler::active()) {
            return \array_merge($defaultData, \ReviewX\Handlers\ShortcodePreviewHandler::demoStarCount());
        }
        // Get actual star/review counts
        if ($post->post_type === 'product') {
            $defaultData['starCount'] = (float) \get_post_meta($id, '_wc_average_rating', \true);
            $defaultData['reviewsCount'] = (int) \get_post_meta($id, '_wc_review_count', \true);
        } else {
            $defaultData['starCount'] = (float) \get_post_meta($id, 'rvx_avg_rating', \true);
            $defaultData['reviewsCount'] = (int) \get_post_meta($id, 'rvx_total_reviews', \true);
            // Fallback to comment_count if meta is not set yet
            if (!$defaultData['reviewsCount']) {
                $defaultData['reviewsCount'] = (int) $post->comment_count;
            }
        }
        return $defaultData;
    }
    /**
     * Whole-site (or one post type) rating from the per-post meta ReviewX
     * maintains: WooCommerce keys for products, rvx_* for every other type.
     * Cached in the storefront cache group (flushed with every review change).
     *
     * @return array{starCount: float, reviewsCount: int, postType: ?string, postTitle: string, post_type_enabled: bool}
     */
    public function getSiteReviewsData(?string $postType) : array
    {
        if (\ReviewX\Handlers\ShortcodePreviewHandler::active()) {
            return \ReviewX\Handlers\ShortcodePreviewHandler::demoStarCount() + ['postType' => $postType, 'postTitle' => '', 'post_type_enabled' => \true];
        }
        $types = $postType ? [$postType] : \array_values((new \ReviewX\CPT\CptHelper())->enabledCPT());
        $key = 'star_count:' . \md5(\implode(',', $types));
        $cached = \ReviewX\Cache\Store::get($key, \ReviewX\Cache\Store::STOREFRONT);
        if (\is_array($cached)) {
            return $cached;
        }
        global $wpdb;
        $count = 0;
        $weighted = 0.0;
        foreach ($types as $type) {
            [$countKey, $avgKey] = $type === 'product' ? ['_wc_review_count', '_wc_average_rating'] : ['rvx_total_reviews', 'rvx_avg_rating'];
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- aggregate, cached above
            $row = $wpdb->get_row($wpdb->prepare("SELECT SUM(c.meta_value + 0) AS total, SUM((c.meta_value + 0) * (a.meta_value + 0)) AS weighted\n                 FROM {$wpdb->posts} p\n                 INNER JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = %s\n                 LEFT JOIN {$wpdb->postmeta} a ON a.post_id = p.ID AND a.meta_key = %s\n                 WHERE p.post_type = %s AND p.post_status = 'publish'", $countKey, $avgKey, $type));
            $count += (int) ($row->total ?? 0);
            $weighted += (float) ($row->weighted ?? 0);
        }
        $data = ['starCount' => $count > 0 ? \round($weighted / $count, 2) : 0.0, 'reviewsCount' => $count, 'postType' => $postType, 'postTitle' => '', 'post_type_enabled' => \true];
        \ReviewX\Cache\Store::set($key, $data, \HOUR_IN_SECONDS, \ReviewX\Cache\Store::STOREFRONT);
        return $data;
    }
}
