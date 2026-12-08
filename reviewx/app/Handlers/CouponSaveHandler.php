<?php

namespace ReviewX\Handlers;

use ReviewX\Api\DiscountApi;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Helper;
use WC_Coupon;
class CouponSaveHandler
{
    /**
     * Handle coupon create/update
     * @param int $post_id
     * @param \WP_Post $post
     * @param bool $update
     */
    public function __invoke($post_id, $post = null, $update = \false)
    {
        // Sync\Dispatcher owns this change when the cloud serves the live sync of
        // API v2; this handler keeps its API v1 call for clouds that do not.
        if (\ReviewX\Sync\Dispatcher::handlesLive()) {
            return;
        }
        // Only handle coupons
        if (\get_post_type($post_id) !== 'shop_coupon') {
            return;
        }
        // Skip autosaves and revisions
        if (\function_exists('wp_is_post_autosave') && \wp_is_post_autosave($post_id)) {
            return;
        }
        if (\function_exists('wp_is_post_revision') && \wp_is_post_revision($post_id)) {
            return;
        }
        // Prepare payload from WC_Coupon
        try {
            $coupon = new WC_Coupon($post_id);
        } catch (\Throwable $e) {
            return;
        }
        $discount_type = $coupon->get_discount_type();
        // Normalize to WooCommerce's discount type keys: 'percent', 'fixed_cart', 'fixed_product'
        $type = $discount_type ?: 'fixed_cart';
        // Map WP canonical discount_type to SaaS internal `type` values
        $map = ['percent' => 'percentage', 'fixed_cart' => 'fixed_amount', 'fixed_product' => 'fixed_product'];
        $mappedType = $map[$type] ?? $type;
        $payload = [
            'wp_id' => (int) $post_id,
            'wp_unique_id' => Client::getUid() . '-' . (int) $post_id,
            'code_type' => 2,
            // WC coupons are single fixed codes (SINGLE_CODE)
            'status' => $post && $post->post_status === 'publish' ? 1 : 3,
            'site_id' => Client::getSiteId(),
            'request_type' => (int) $coupon->get_meta(\ReviewX\Services\DiscountService::REWARD_TYPE_META) ?: null,
            'reward_setup' => (bool) $coupon->get_meta(\ReviewX\Services\DiscountService::REWARD_TYPE_META),
            // Send both keys: `discount_type` (original WP value) and `type` (SaaS internal)
            'discount_type' => $type,
            'type' => $mappedType,
            'value' => (int) \round((float) $coupon->get_amount()),
            'usage_limit_per_user' => (int) $coupon->get_usage_limit_per_user(),
            'usage_limit_per_coupon' => (int) $coupon->get_usage_limit(),
            'minimum_amount' => (int) \round((float) $coupon->get_meta('minimum_amount') ?: 0.0),
            'maximum_amount' => (int) \round((float) $coupon->get_meta('maximum_amount') ?: 0.0),
            'exclude_sale_items_from_discount' => \false,
            'free_shipping' => $coupon->get_free_shipping() ? 'yes' : 'no',
            'can_be_used_with_other_coupon' => !$coupon->get_individual_use(),
            'single_code' => $coupon->get_code(),
            'start_date' => null,
            'start_time' => null,
            'expires_in' => null,
            'end_date' => $coupon->get_date_expires() ? $coupon->get_date_expires()->date('Y-m-d') : null,
            'end_time' => $coupon->get_date_expires() ? $coupon->get_date_expires()->date('H:i') : null,
        ];
        $includedProductIds = \array_values(\array_map('intval', $coupon->get_product_ids()));
        if (!empty($includedProductIds)) {
            $payload['included_product_ids'] = $includedProductIds;
        }
        $excludedProductIds = \array_values(\array_map('intval', $coupon->get_excluded_product_ids()));
        if (!empty($excludedProductIds)) {
            $payload['excluded_product_ids'] = $excludedProductIds;
        }
        try {
            $resp = (new DiscountApi())->couponSync($payload);
            (new \ReviewX\Services\DiscountService())->clearCouponCodesCache();
            if ($resp->getStatusCode() !== 200) {
                $body = \method_exists($resp, 'autoParse') ? \json_encode($resp->autoParse()) : \json_encode($resp->getBody());
                \ReviewX\Utilities\Helper::rvxLog(\sprintf('ReviewX: Coupon sync to SaaS failed for wp_id %d, status %s, body: %s, payload: %s', $post_id, $resp->getStatusCode(), $body, \json_encode($payload)));
            }
        } catch (\Throwable $e) {
            \ReviewX\Utilities\Helper::rvxLog('ReviewX: Coupon sync exception: ' . $e->getMessage() . ' payload: ' . \json_encode($payload));
        }
    }
}
