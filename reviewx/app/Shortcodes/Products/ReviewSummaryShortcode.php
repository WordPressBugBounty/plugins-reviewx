<?php

namespace ReviewX\Shortcodes\Products;

use ReviewX\Shortcodes\ShortcodeNotice;
use ReviewX\Utilities\StorefrontAssets;
use ReviewX\Utilities\Helper;
use ReviewX\Form\StorefrontConfig;
use ReviewX\WPDrill\Contracts\ShortcodeContract;
use ReviewX\WPDrill\Facades\View;
class ReviewSummaryShortcode implements ShortcodeContract
{
    use ShortcodeNotice;
    public function render(array $attrs, ?string $content = null) : string
    {
        StorefrontAssets::ensure();
        // Define default attributes to accept both product_id and post_id.
        $attrs = \shortcode_atts([
            'title' => null,
            'theme' => null,
            // auto | light | dark; left out = the post type's widget setting
            'product_id' => null,
            'post_id' => null,
        ], $attrs);
        // Check if both product_id and post_id are provided.
        if (!$this->synced()) {
            return $this->notice(\__('Please complete the synchronization process of ReviewX.', 'reviewx'));
        }
        // If both IDs are provided, return an error.
        if (!empty($attrs['product_id']) && !empty($attrs['post_id'])) {
            return $this->notice(\__('Please use only one of "product_id" or "post_id" in the shortcode.', 'reviewx'));
        }
        // Determine the type and set the ID.
        $isProduct = !empty($attrs['product_id']);
        $id = $isProduct ? (int) $attrs['product_id'] : (int) $attrs['post_id'];
        if (!$id && \is_singular()) {
            $id = (int) \get_the_ID();
            $isProduct = 'product' === \get_post_type($id);
        }
        // Prepare the data.
        $data = $this->productWiseReviewShow($id, $isProduct);
        // Title handling
        if (($attrs['title'] ?? '') === 'false') {
            $title = 'false';
        } elseif (($attrs['title'] ?? '') === 'true' || empty($attrs['title'])) {
            $title = !empty($data['postTitle']) ? (string) $data['postTitle'] : '';
        } else {
            $title = \wp_strip_all_tags((string) $attrs['title']);
        }
        return View::render('storefront/shortcode/reviewSummary', ['color_mode' => \ReviewX\Appearance\ColorMode::sanitizeTheme($attrs['theme'] ?? ''), 'title' => $title, 'config' => StorefrontConfig::build(['mode' => 'stats', 'product' => ['id' => $id, 'postType' => (string) ($data['postType'] ?: 'product'), 'postTitle' => (string) $data['postTitle']]])]);
    }
    /**
     * Build the data structure for the review summary.
     *
     * @param int  $id
     * @param bool $isProduct
     * @return string JSON encoded attributes.
     */
    public function productWiseReviewShow($id, $isProduct) : array
    {
        $post = \get_post($id);
        $attributes = ['product' => ['id' => $id], 'postTitle' => $post ? $post->post_title : \false, 'postType' => $post ? $post->post_type : '', 'domain' => ['baseDomain' => Helper::domainSupport(), 'baseRestUrl' => Helper::getRestAPIurl()]];
        return $attributes;
    }
}
