<?php

namespace ReviewX\Shortcodes\Products;

use ReviewX\Shortcodes\ShortcodeNotice;
use ReviewX\Utilities\StorefrontAssets;
use ReviewX\Utilities\Helper;
use ReviewX\Form\StorefrontConfig;
use ReviewX\WPDrill\Contracts\ShortcodeContract;
use ReviewX\WPDrill\Facades\View;
class ReviewGraphShortcode implements ShortcodeContract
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
        ], $attrs);
        // Check if both product_id and post_id are provided.
        if (!$this->synced()) {
            return $this->notice(\__('Please complete the synchronization process of ReviewX.', 'reviewx'));
        }
        // Check if both product_id and post_id are provided.
        if (!empty($attrs['product_id']) && !empty($attrs['post_id'])) {
            return $this->notice(\__('Please use only one of "product_id" or "post_id" in the shortcode.', 'reviewx'));
        }
        // Determine whether we're dealing with a product or a post.
        // Site-wide: [rvx-criteria-graph post_type="all"] / post_type="post"
        if (!empty($attrs['post_type']) && empty($attrs['product_id']) && empty($attrs['post_id'])) {
            $type = \strtolower(\sanitize_key($attrs['post_type']));
            $type = $type === 'all' ? '' : $type;
            return View::render('storefront/shortcode/reviewGraph', ['color_mode' => \ReviewX\Appearance\ColorMode::sanitizeTheme($attrs['theme'] ?? ''), 'title' => ($attrs['title'] ?? '') === 'false' || empty($attrs['title']) ? 'false' : \wp_strip_all_tags((string) $attrs['title']), 'config' => StorefrontConfig::build(['mode' => 'stats', 'params' => ['post_type' => $type ?: null], 'product' => ['id' => 0, 'postType' => $type ?: 'product', 'postTitle' => '']])]);
        }
        $isProduct = !empty($attrs['product_id']);
        $id = $isProduct ? (int) $attrs['product_id'] : (int) $attrs['post_id'];
        if (!$id && \is_singular()) {
            $id = (int) \get_the_ID();
            $isProduct = 'product' === \get_post_type($id);
        }
        $data = $this->productWiseReviewShow($id, $isProduct);
        // Title handling
        if (($attrs['title'] ?? '') === 'false') {
            $title = 'false';
        } elseif (($attrs['title'] ?? '') === 'true' || empty($attrs['title'])) {
            $title = !empty($data['postTitle']) ? (string) $data['postTitle'] : '';
        } else {
            $title = \wp_strip_all_tags((string) $attrs['title']);
        }
        return View::render('storefront/shortcode/reviewGraph', ['color_mode' => \ReviewX\Appearance\ColorMode::sanitizeTheme($attrs['theme'] ?? ''), 'title' => $title, 'config' => StorefrontConfig::build(['mode' => 'stats', 'product' => ['id' => $id, 'postType' => (string) ($data['postType'] ?: 'product'), 'postTitle' => (string) $data['postTitle']]])]);
    }
    public function productWiseReviewShow($id, bool $isProduct) : array
    {
        $post = \get_post($id);
        $attributes = ['product' => ['id' => $id], 'postTitle' => $post ? $post->post_title : \false, 'postType' => $post ? $post->post_type : '', 'domain' => ['baseDomain' => Helper::domainSupport(), 'baseRestUrl' => Helper::getRestAPIurl()]];
        return $attributes;
    }
}
