<?php

namespace ReviewX\Shortcodes\Products;

use ReviewX\Shortcodes\ShortcodeNotice;
use ReviewX\Utilities\StorefrontAssets;
use ReviewX\Utilities\Helper;
use ReviewX\Form\StorefrontConfig;
use ReviewX\WPDrill\Contracts\ShortcodeContract;
use ReviewX\WPDrill\Facades\View;
class ReviewShowWIthIdsShortcode implements ShortcodeContract
{
    use ShortcodeNotice;
    public function render(array $attrs, ?string $content = null) : string
    {
        StorefrontAssets::ensure();
        $attrs = \shortcode_atts([
            'title' => null,
            'theme' => null,
            // auto | light | dark; left out = the post type's widget setting
            'review_ids' => null,
            // Attribute for multiple review IDs
            'product' => 'on',
        ], $attrs);
        // Check if both product_id and post_id are provided.
        if (!$this->synced()) {
            return $this->notice(\__('Please complete the synchronization process of ReviewX.', 'reviewx'));
        }
        // If review_ids is not provided, return an error.
        if (empty($attrs['review_ids'])) {
            return $this->notice(\__('Please provide "review_ids" in the shortcode.', 'reviewx'));
        }
        $reviewsIds = $attrs['review_ids'];
        $productIdArray = [];
        // If review_ids is not null, process it
        if ($reviewsIds) {
            // Split review_ids by commas and trim whitespace
            $productIdArray = \array_map('trim', \explode(',', $reviewsIds));
            // Send multiple product IDs to the JavaScript variable
            $data = $this->reviewsWiseReviewShow($productIdArray);
            global $post;
            $postTitle = \is_singular() || !empty($post) ? (string) \get_the_title($post) : '';
            if (($attrs['title'] ?? '') === 'false' || empty($attrs['title'])) {
                $title = 'false';
            } elseif (($attrs['title'] ?? '') === 'true') {
                $title = !empty($postTitle) ? $postTitle : 'false';
            } else {
                $title = \wp_strip_all_tags((string) $attrs['title']);
            }
            // Return the view (empty or simplified, as no review data is required)
            return View::render('storefront/shortcode/reviewShowWIthIds', ['color_mode' => \ReviewX\Appearance\ColorMode::sanitizeTheme($attrs['theme'] ?? ''), 'title' => $title, 'config' => StorefrontConfig::build(['mode' => 'ids', 'ids' => $productIdArray, 'show' => ['product' => \strtolower((string) $attrs['product']) === 'off' ? 'off' : 'on']])]);
        }
        return '';
    }
    public function reviewsWiseReviewShow($reviewsIds) : array
    {
        $attributes = ['ids' => $reviewsIds, 'domain' => ['baseDomain' => Helper::domainSupport(), 'baseRestUrl' => Helper::getRestAPIurl()]];
        return $attributes;
    }
}
