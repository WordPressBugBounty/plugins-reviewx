<?php

namespace ReviewX\Shortcodes\Products;

use ReviewX\WPDrill\Contracts\ShortcodeContract;
use ReviewX\Utilities\Helper;
use ReviewX\Form\ReviewFormHelper;
use ReviewX\Utilities\Auth\Client;
use ReviewX\WPDrill\Facades\View;
class ReviewListShortcode implements ShortcodeContract
{
    protected $reviewFormHelper;
    public function render(array $attrs, ?string $content = null) : string
    {
        $postType = $this->getPostType($attrs);
        $settings = \get_option('_rvx_settings_' . $postType, []);
        $default_per_page = $settings['setting']['review_settings']['reviews']['per_page_reviews'] ?? 10;
        $attrs = shortcode_atts(['title' => null, 'post_type' => null, 'post_id' => null, 'product_id' => null, 'sort_by' => null, 'attachment' => null, 'rating' => null, 'filter' => 'on', 'per_page' => $default_per_page], $attrs);
        // Check if both product_id and post_id are provided.
        if (!Client::getSync()) {
            return '<div class="warning">Error: Please complete the synchronization process of ReviewX.</div>';
        }
        // If both product_id and post_id are provided, return an error.
        if (!empty($attrs['product_id']) && !empty($attrs['post_id'])) {
            return '<div class="warning notice notice-error"><b>Error:</b> Please use only one of `product_id` or `post_id` in the shortcode.</div>';
        }
        // If post_type provided with product_id and/or post_id, return an error
        if (!empty($attrs['post_type']) && (!empty($attrs['product_id']) || !empty($attrs['post_id']))) {
            return '<div class="warning notice notice-error"><b>Error:</b> Post type can\'t be used with `product_id` and/or `post_id` in the shortcode.</div>';
        }
        if (!empty($attrs['product_id']) || !empty($attrs['post_id'])) {
            $title = \esc_attr($attrs['title']) ?: 'true';
            $type_name_id = !empty($attrs['product_id']) ? ' product_id="' . \esc_attr($attrs['product_id']) . '"' : (!empty($attrs['post_id']) ? ' post_id="' . \esc_attr($attrs['post_id']) . '"' : '');
            return do_shortcode('[rvx-review-form title="' . $title . '" filter="' . \esc_attr($attrs['filter']) . '" ' . $type_name_id . ' graph="off" list="on" form="off"]');
        }
        if (!empty($attrs['post_type']) || empty($attrs['product_id']) && empty($attrs['post_id'])) {
            $this->reviewFormHelper = new ReviewFormHelper();
            $data = $this->attributesData($attrs);
            if ($data['post_type_enabled'] == \false && !empty(\esc_attr($attrs['post_type']))) {
                return '<div class="warning notice notice-error"><b>Error:</b> This post type isn\'t enabled in ReviewX.</div>';
            }
            $title = !isset($attrs['title']) || $attrs['title'] === 'false' ? 'false' : \esc_html($attrs['title']);
            return View::render('storefront/shortcode/reviewList', ['title' => $title, 'data' => $data]);
        }
        return '<div class="warning notice notice-error"><b>Error:</b> Please, make sure you have provided necessary parameter\'(s) in the shortcode. Please, follow documentation.</div>';
    }
    private function getPostType(array $attrs) : string
    {
        global $post;
        if (!empty($attrs['post_type'])) {
            return \esc_attr($attrs['post_type']);
        }
        if (!empty($attrs['post_id']) || !empty($attrs['product_id'])) {
            $id = !empty($attrs['post_id']) ? (int) $attrs['post_id'] : (int) $attrs['product_id'];
            $postObj = \get_post($id);
            return $postObj ? \strtolower($postObj->post_type) : 'rvx_no_post_type';
        }
        if (is_singular() && empty($attrs['post_id']) && empty($attrs['product_id'])) {
            return $post && $post->post_type ? \strtolower($post->post_type) : 'rvx_no_post_type';
        }
        return 'rvx_no_post_type';
    }
    public function attributesData(array $attrs) : array
    {
        $postTypeEnable = 0;
        $postType = null;
        if (!empty($attrs['post_type'])) {
            $enabled_post_types = $this->reviewFormHelper->rvxEnabledPostTypes();
            $currentPostType = \esc_attr($attrs['post_type']) ?: 'rvx_no_post_type';
            $postType = \esc_attr($attrs['post_type']) ?: null;
            if (isset($enabled_post_types[$currentPostType]) && \strtolower($enabled_post_types[$currentPostType]) == $currentPostType) {
                $postTypeEnable = 1;
            }
        }
        $attributes = ['post_type_enabled' => $postTypeEnable, 'filter' => \esc_attr($attrs['filter']) ?: 'off', 'params' => ['post_type' => $postType, 'sort_by' => \esc_attr($attrs['sort_by']) ?: '', 'attachment' => \esc_attr($attrs['attachment']) ?: '', 'rating' => \esc_attr($attrs['rating']) ?: '', 'per_page' => !empty($attrs['per_page']) ? \absint($attrs['per_page']) : 10], 'domain' => ['baseDomain' => Helper::domainSupport(), 'baseRestUrl' => Helper::getRestAPIurl()]];
        return $attributes;
    }
}
