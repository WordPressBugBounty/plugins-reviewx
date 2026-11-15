<?php

namespace ReviewX\Shortcodes\Products;

use ReviewX\Shortcodes\ShortcodeNotice;
use ReviewX\Utilities\StorefrontAssets;
use ReviewX\WPDrill\Contracts\ShortcodeContract;
use ReviewX\Utilities\Helper;
use ReviewX\Form\StorefrontConfig;
use ReviewX\Form\ReviewFormHelper;
use ReviewX\WPDrill\Facades\View;
class ReviewListShortcode implements ShortcodeContract
{
    use ShortcodeNotice;
    protected $reviewFormHelper;
    public function render(array $attrs, ?string $content = null) : string
    {
        StorefrontAssets::ensure();
        $postType = $this->getPostType($attrs);
        $settings = \get_option('_rvx_settings_' . $postType, []);
        $default_per_page = $settings['setting']['review_settings']['reviews']['per_page_reviews'] ?? 10;
        $attrs = \shortcode_atts([
            'title' => null,
            'theme' => null,
            // auto | light | dark; left out = the post type's widget setting
            'post_type' => null,
            'post_id' => null,
            'product_id' => null,
            'sort_by' => null,
            'attachment' => null,
            'rating' => null,
            'filter' => 'on',
            'graph' => 'on',
            'product' => 'on',
            'list' => 'on',
            'per_page' => $default_per_page,
        ], $attrs);
        // post_type="all" = every enabled post type (same as leaving it out).
        if (\strtolower((string) $attrs['post_type']) === 'all') {
            $attrs['post_type'] = null;
        }
        // Check if both product_id and post_id are provided.
        if (!$this->synced()) {
            return $this->notice(\__('Please complete the synchronization process of ReviewX.', 'reviewx'));
        }
        // If both product_id and post_id are provided, return an error.
        if (!empty($attrs['product_id']) && !empty($attrs['post_id'])) {
            return $this->notice(\__('Please use only one of `product_id` or `post_id` in the shortcode.', 'reviewx'));
        }
        // If post_type provided with product_id and/or post_id, return an error
        if (!empty($attrs['post_type']) && (!empty($attrs['product_id']) || !empty($attrs['post_id']))) {
            return $this->notice(\__('Post type can\'t be used with `product_id` and/or `post_id` in the shortcode.', 'reviewx'));
        }
        if (!empty($attrs['product_id']) || !empty($attrs['post_id'])) {
            $title = \esc_attr($attrs['title']) ?: 'true';
            $type_name_id = !empty($attrs['product_id']) ? ' product_id="' . \esc_attr($attrs['product_id']) . '"' : (!empty($attrs['post_id']) ? ' post_id="' . \esc_attr($attrs['post_id']) . '"' : '');
            $graph = \strtolower((string) ($attrs['graph'] ?? 'on')) === 'off' ? 'off' : 'on';
            return \do_shortcode('[rvx-review-form title="' . $title . '" filter="' . \esc_attr($attrs['filter']) . '" ' . $type_name_id . ' graph="' . $graph . '" list="on" form="off"' . \ReviewX\Appearance\ColorMode::themeAttribute($attrs['theme'] ?? '') . ']');
        }
        if (!empty($attrs['post_type']) || empty($attrs['product_id']) && empty($attrs['post_id'])) {
            $this->reviewFormHelper = new ReviewFormHelper();
            $data = $this->attributesData($attrs);
            if ($data['post_type_enabled'] == \false && !empty(\esc_attr($attrs['post_type']))) {
                return $this->notice(\__('This post type isn\'t enabled in ReviewX.', 'reviewx'));
            }
            global $post;
            $postTitle = \is_singular() || !empty($post) ? (string) \get_the_title($post) : '';
            if (($attrs['title'] ?? '') === 'false' || empty($attrs['title'])) {
                $title = 'false';
            } elseif (($attrs['title'] ?? '') === 'true') {
                $title = !empty($postTitle) ? $postTitle : 'false';
            } else {
                $title = \wp_strip_all_tags((string) $attrs['title']);
            }
            $config = StorefrontConfig::build([
                'mode' => 'all',
                'params' => $data['params'],
                'show' => ['graph' => $data['graph'], 'filter' => $data['filter'], 'product' => $data['product'], 'list' => $data['list']],
                'forceFilters' => \true,
                // Without the post type the storefront loaded product criteria and the
                // product layout for a custom post type feed.
                'product' => ['id' => 0, 'postType' => $postType !== 'rvx_no_post_type' && !empty($attrs['post_type']) ? $postType : 'product', 'postTitle' => ''],
            ]);
            return View::render('storefront/shortcode/reviewList', ['color_mode' => \ReviewX\Appearance\ColorMode::sanitizeTheme($attrs['theme'] ?? ''), 'title' => $title, 'data' => $data, 'config' => $config]);
        }
        return $this->notice(\__('Please, make sure you have provided necessary parameter\'(s) in the shortcode. Please, follow documentation.', 'reviewx'));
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
            return $postObj && !empty($postObj->post_type) ? \strtolower($postObj->post_type) : 'rvx_no_post_type';
        }
        if (\is_singular() && empty($attrs['post_id']) && empty($attrs['product_id'])) {
            return $post && !empty($post->post_type) ? \strtolower($post->post_type) : 'rvx_no_post_type';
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
            if (isset($enabled_post_types[$currentPostType]) && \is_string($enabled_post_types[$currentPostType]) && \strtolower($enabled_post_types[$currentPostType]) == $currentPostType) {
                $postTypeEnable = 1;
            }
        }
        $attributes = [
            'post_type_enabled' => $postTypeEnable,
            'filter' => !empty($attrs['filter']) ? \esc_attr($attrs['filter']) : 'off',
            'graph' => \strtolower((string) ($attrs['graph'] ?? 'on')) === 'off' ? 'off' : 'on',
            'product' => \strtolower((string) ($attrs['product'] ?? 'on')) === 'off' ? 'off' : 'on',
            // list="off" → graph only (the feed is neither rendered nor fetched)
            'list' => \strtolower((string) ($attrs['list'] ?? 'on')) === 'off' ? 'off' : 'on',
            'params' => ['post_type' => $postType, 'sort_by' => !empty($attrs['sort_by']) ? \esc_attr($attrs['sort_by']) : '', 'attachment' => !empty($attrs['attachment']) ? \esc_attr($attrs['attachment']) : '', 'rating' => !empty($attrs['rating']) ? \esc_attr($attrs['rating']) : '', 'per_page' => !empty($attrs['per_page']) ? \absint($attrs['per_page']) : 10],
            'domain' => ['baseDomain' => Helper::domainSupport(), 'baseRestUrl' => Helper::getRestAPIurl()],
        ];
        return $attributes;
    }
}
