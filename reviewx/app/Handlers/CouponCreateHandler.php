<?php

namespace ReviewX\Handlers;

use ReviewX\Api\DiscountApi;
use ReviewX\Utilities\Auth\Client;
use WC_Coupon;
use ReviewX\WPDrill\Contracts\InvokableContract;
/**
 * Fires on woocommerce_new_coupon — catches coupons created via the WC block editor
 * or REST API that may bypass save_post_shop_coupon.
 * CouponSaveHandler handles save_post_shop_coupon (create + update via classic editor).
 */
class CouponCreateHandler implements InvokableContract
{
    public function __invoke($coupon_id = null)
    {
        if (empty($coupon_id) || !\is_numeric($coupon_id)) {
            return;
        }
        if (!Client::has()) {
            return;
        }
        try {
            $coupon = new WC_Coupon((int) $coupon_id);
        } catch (\Throwable $e) {
            return;
        }
        if (!$coupon->get_id()) {
            return;
        }
        $type = $coupon->get_discount_type() ?: 'fixed_cart';
        $map = ['percent' => 'percentage', 'fixed_cart' => 'fixed_amount', 'fixed_product' => 'fixed_product'];
        $payload = [
            'wp_id' => (int) $coupon_id,
            'wp_unique_id' => Client::getUid() . '-' . (int) $coupon_id,
            'code_type' => 2,
            // WC coupons are single fixed codes (SINGLE_CODE)
            'status' => 1,
            'site_id' => Client::getSiteId(),
            'request_type' => (int) $coupon->get_meta(\ReviewX\Services\DiscountService::REWARD_TYPE_META) ?: null,
            'reward_setup' => (bool) $coupon->get_meta(\ReviewX\Services\DiscountService::REWARD_TYPE_META),
            'discount_type' => $type,
            'type' => $map[$type] ?? $type,
            'value' => (int) \round((float) $coupon->get_amount()),
            'usage_limit_per_user' => (int) $coupon->get_usage_limit_per_user(),
            'usage_limit_per_coupon' => (int) $coupon->get_usage_limit(),
            'minimum_amount' => (int) \round((float) ($coupon->get_meta('minimum_amount') ?: 0.0)),
            'maximum_amount' => (int) \round((float) ($coupon->get_meta('maximum_amount') ?: 0.0)),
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
                \ReviewX\Utilities\Helper::rvxLog(\sprintf('ReviewX: CouponCreateHandler sync failed for wp_id %d, status %s', $coupon_id, $resp->getStatusCode()));
            }
        } catch (\Throwable $e) {
            \ReviewX\Utilities\Helper::rvxLog('ReviewX: CouponCreateHandler sync exception: ' . $e->getMessage());
        }
    }
}
