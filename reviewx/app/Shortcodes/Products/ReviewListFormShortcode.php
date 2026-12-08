<?php

namespace ReviewX\Shortcodes\Products;

use ReviewX\Shortcodes\ShortcodeNotice;
use ReviewX\Utilities\StorefrontAssets;
use ReviewX\Utilities\Helper;
use ReviewX\Form\ReviewFormHelper;
use ReviewX\Form\StorefrontConfig;
use ReviewX\Services\StorefrontSubmissionGuard;
use ReviewX\WPDrill\Contracts\ShortcodeContract;
use ReviewX\WPDrill\Facades\View;
class ReviewListFormShortcode implements ShortcodeContract
{
    use ShortcodeNotice;
    protected ReviewFormHelper $reviewFormHelper;
    public function render(array $attrs, ?string $content = null) : string
    {
        StorefrontAssets::ensure();
        // A shop's own review page ([rvx-review-form] or [rvx-woo-reviews] with no product)
        // opened from a review email: the product comes from the order line in the link
        // (rvx_item). On a product or post page the page's own post wins.
        $ownPost = \is_singular() && !is_page();
        if (empty($attrs['post_id']) && empty($attrs['product_id']) && !$ownPost) {
            $linked = self::productFromReviewLink();
            if ($linked > 0) {
                $attrs['product_id'] = $linked;
            }
        }
        $postType = $this->getPostType($attrs);
        $settings = \get_option('_rvx_settings_' . $postType, []);
        $default_per_page = $settings['setting']['review_settings']['reviews']['per_page_reviews'] ?? 10;
        $attrs = \shortcode_atts([
            'title' => null,
            'theme' => null,
            // auto | light | dark; left out = the post type's widget setting
            'post_id' => null,
            'product_id' => null,
            'graph' => 'off',
            'filter' => 'off',
            'list' => 'off',
            'form' => 'on',
            'sort_by' => 'on',
            'rating' => 'on',
            'attachment' => 'on',
            'per_page' => $default_per_page,
            'designer_id' => null,
        ], $attrs);
        // Validate attributes (early exit on errors)
        if ($error = $this->validateAttributes($attrs)) {
            return $error;
        }
        $this->reviewFormHelper = new ReviewFormHelper();
        $data = $this->attributesData($attrs);
        if (!$data['postTypeEnabled']) {
            return $this->notice(\__('This post type isn\'t enabled in ReviewX.', 'reviewx'));
        }
        if (empty($data['product'])) {
            return $this->notice(\__('Unable to determine the `post type` and `id`. Please provide one parameter `post_id` or `product_id`.', 'reviewx'));
        }
        $attributes = $this->sanitizeAttributes($attrs);
        $title = $this->resolveTitle($attrs['title'], $data['product']['postTitle']);
        $postId = (int) ($data['product']['id'] ?? 0);
        $config = StorefrontConfig::build(['mode' => 'product', 'product' => $data['product'], 'show' => $attributes]);
        return View::render('storefront/shortcode/reviewListForm', ['color_mode' => \ReviewX\Appearance\ColorMode::sanitizeTheme($attrs['theme'] ?? ''), 'title' => $title, 'config' => $config, 'attributes' => $attributes, 'eligibility' => StorefrontConfig::eligibility($postId), 'login_url' => \wp_login_url(\esc_url_raw(\wp_unslash($_SERVER['REQUEST_URI'] ?? ''))), 'register_url' => \wp_registration_url(), 'registration_enabled' => (bool) \get_option('users_can_register')]);
    }
    /**
     * The product of the order line in a review-email link (?rvx_item={site uid}-{item id}), or 0.
     * Only the product id is read here; who the customer is stays out of the page (it may be
     * cached) and is checked in the browser (Rest\Controllers\ReviewLinkController).
     */
    private static function productFromReviewLink() : int
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, a public link parameter
        $item = isset($_GET['rvx_item']) ? \sanitize_text_field(\wp_unslash($_GET['rvx_item'])) : '';
        $uid = \ReviewX\Utilities\Auth\Client::getUid();
        if ($item === '' || $uid === '' || !\preg_match('/^' . \preg_quote($uid, '/') . '-(\\d+)$/', $item, $m) || !\function_exists('wc_get_order_id_by_order_item_id')) {
            return 0;
        }
        $order = \wc_get_order((int) \wc_get_order_id_by_order_item_id((int) $m[1]));
        $orderItem = $order ? $order->get_item((int) $m[1]) : null;
        return $orderItem && \method_exists($orderItem, 'get_product_id') ? (int) $orderItem->get_product_id() : 0;
    }
    private function getPostType(array $attrs) : string
    {
        global $post;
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
    private function validateAttributes(array $attrs) : ?string
    {
        if (!$this->synced()) {
            return $this->notice(\__('Please complete the synchronization process of ReviewX.', 'reviewx'));
        }
        if (($attrs['graph'] ?? '') === 'off' && ($attrs['list'] ?? '') === 'off' && ($attrs['form'] ?? '') === 'off') {
            return $this->notice(\__('Please provide one parameter (graph, list, form) value as `on` in the shortcode.', 'reviewx'));
        }
        if (!empty($attrs['post_id']) && !empty($attrs['product_id'])) {
            return $this->notice(\__('Please provide either `post_id` or `product_id`. Both are not supported.', 'reviewx'));
        }
        return null;
    }
    private function sanitizeAttributes(array $attrs) : array
    {
        $attributes = [];
        foreach (['graph', 'filter', 'list', 'form', 'sort_by', 'rating', 'attachment'] as $toggle) {
            $attributes[$toggle] = !empty($attrs[$toggle]) ? \esc_attr($attrs[$toggle]) : 'off';
        }
        $attributes['designer_id'] = !empty($attrs['designer_id']) ? \esc_attr($attrs['designer_id']) : null;
        $attributes['per_page'] = !empty($attrs['per_page']) ? \absint($attrs['per_page']) : 10;
        return $attributes;
    }
    private function resolveTitle(?string $attrTitle, string $postTitle) : string
    {
        if ($attrTitle === 'false') {
            return 'false';
        }
        if ($attrTitle === 'true' || empty($attrTitle)) {
            return $postTitle;
        }
        return \wp_strip_all_tags($attrTitle);
    }
    private function attributesData(array $attrs) : array
    {
        global $post;
        $type = [];
        // Case 1: If shortcode explicitly provides post_id or product_id
        if (!empty($attrs['post_id']) || !empty($attrs['product_id'])) {
            $id = !empty($attrs['post_id']) ? (int) $attrs['post_id'] : (int) $attrs['product_id'];
            $postObj = \get_post($id);
            $type = ['id' => $id, 'postType' => $postObj && !empty($postObj->post_type) ? \strtolower($postObj->post_type) : 'rvx_no_post_type', 'postTitle' => $postObj ? \wp_strip_all_tags(\get_the_title($postObj)) : ''];
        }
        // Case 2: If no ID provided, use current singular post
        if (\is_singular() && empty($attrs['post_id']) && empty($attrs['product_id'])) {
            $type = ['id' => $post ? (int) $post->ID : 0, 'postType' => $post && !empty($post->post_type) ? \strtolower($post->post_type) : 'rvx_no_post_type', 'postTitle' => $post && $post->post_title ? \wp_strip_all_tags($post->post_title) : ''];
        }
        // Validate if post type is enabled in ReviewX
        $enabledPostTypes = $this->reviewFormHelper->rvxEnabledPostTypes();
        $currentPostType = $type['postType'] ?? null;
        $postTypeEnabled = isset($currentPostType, $enabledPostTypes[$currentPostType]) && \is_string($enabledPostTypes[$currentPostType]) && \strtolower($enabledPostTypes[$currentPostType]) === $currentPostType;
        // User info
        $userId = \get_current_user_id();
        $wpCurrentUser = Helper::getWpCurrentUser();
        $isVerifiedCustomer = 0;
        if (\class_exists('WooCommerce') && $userId > 0 && ($type['postType'] ?? '') === 'product') {
            $isVerifiedCustomer = (new StorefrontSubmissionGuard())->purchaseVerified((int) $type['id'], $userId) ? 1 : 0;
        }
        return ['postTypeEnabled' => $postTypeEnabled, 'product' => $type, 'userInfo' => ['isLoggedIn' => Helper::loggedIn(), 'id' => $wpCurrentUser ? (int) $wpCurrentUser->ID : 0, 'name' => $wpCurrentUser && $wpCurrentUser->display_name ? $wpCurrentUser->display_name : '', 'email' => $wpCurrentUser && $wpCurrentUser->user_email ? $wpCurrentUser->user_email : '', 'isVerified' => $isVerifiedCustomer], 'domain' => ['baseDomain' => Helper::domainSupport(), 'baseRestUrl' => Helper::getRestAPIurl()]];
    }
}
