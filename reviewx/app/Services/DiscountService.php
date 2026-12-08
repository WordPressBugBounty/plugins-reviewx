<?php

namespace ReviewX\Services;

\defined("ABSPATH") || exit;
use WC_Coupon;
use Exception;
use ReviewX\Handlers\CouponDeleteHandler;
use ReviewX\Api\DiscountApi;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\TransactionManager;
class DiscountService extends \ReviewX\Services\Service
{
    private const COUPON_CODES_CACHE_PREFIX = 'rvx_discount_coupon_codes_';
    /** Coupon meta marking the coupon a review-reward setup (DiscountSyncService sends it). */
    public const REWARD_TYPE_META = '_rvx_reward_type';
    public const REWARD_CODE_TYPE_META = '_rvx_reward_code_type';
    public function wpDiscountCreate($data)
    {
        $reward = self::rewardFrom($data);
        // Idempotent create: if coupon with same code exists, return it
        $code = isset($data['code']) ? \sanitize_text_field($data['code']) : '';
        if (!empty($code)) {
            $existing_id = \wc_get_coupon_id_by_code($code);
            if ($existing_id) {
                try {
                    $existing = new WC_Coupon($existing_id);
                    if ($reward) {
                        self::markReward($existing, $reward);
                        $existing->save();
                        // synced with its reward type
                    }
                    return $existing;
                } catch (Exception $e) {
                    // Fall through to create a new coupon if loading existing fails
                }
            }
        }
        $coupon = $this->setBasicCouponData($data);
        $this->setAdditionalCouponData($coupon, $data);
        if ($reward) {
            self::markReward($coupon, $reward);
        }
        $coupon->save();
        return $coupon;
    }
    /**
     * The Discount for Review screen creates the coupon of a reward (first review, follow-up,
     * photo, on-store) with its request_type. ReviewX Cloud's own per-customer codes are created
     * through the same endpoint without one, so they stay plain coupons. Only an administrator
     * can make a reward.
     *
     * @return array{type: int, code_type: int}|null
     */
    private static function rewardFrom($data) : ?array
    {
        $type = isset($data['request_type']) ? (int) $data['request_type'] : 0;
        if ($type < 1 || $type > 4 || !\current_user_can('manage_options')) {
            return null;
        }
        $codeType = (int) ($data['code_type'] ?? 2);
        return ['type' => $type, 'code_type' => \in_array($codeType, [1, 2], \true) ? $codeType : 2];
    }
    private static function markReward(WC_Coupon $coupon, array $reward) : void
    {
        $coupon->update_meta_data(self::REWARD_TYPE_META, $reward['type']);
        $coupon->update_meta_data(self::REWARD_CODE_TYPE_META, $reward['code_type']);
    }
    private function setBasicCouponData($data)
    {
        $coupon_data = ['code' => \sanitize_text_field($data['code'] ?? ''), 'discount_type' => \sanitize_text_field($data['discount_type'] ?? ''), 'amount' => \sanitize_text_field($data['amount'] ?? '')];
        $coupon = new WC_Coupon();
        $coupon->set_props($coupon_data);
        return $coupon;
    }
    private function setAdditionalCouponData($coupon, $data)
    {
        if (isset($data['expiry_date'])) {
            $coupon->set_date_expires(\sanitize_text_field($data['expiry_date']));
        }
        if (isset($data['individual_use'])) {
            $coupon->set_individual_use($data['individual_use'] === 'yes');
        }
        if (isset($data['usage_limit'])) {
            $coupon->set_usage_limit(\sanitize_text_field($data['usage_limit']));
        }
        if (isset($data['free_shipping'])) {
            $coupon->set_free_shipping($data['free_shipping'] === 'yes');
        }
        if (isset($data['usage_limit_per_user'])) {
            $coupon->set_usage_limit_per_user((int) $data['usage_limit_per_user']);
        }
        if (isset($data['minimum_amount'])) {
            $coupon->add_meta_data('minimum_amount', \sanitize_text_field($data['minimum_amount']), \true);
        }
        if (isset($data['maximum_amount'])) {
            $coupon->add_meta_data('maximum_amount', \sanitize_text_field($data['maximum_amount']), \true);
        }
        $includedProductIds = $this->normalizeProductIds($data['product_ids'] ?? $data['included_product_ids'] ?? null);
        $excludedProductIds = $this->normalizeProductIds($data['excluded_product_ids'] ?? null);
        $includedProductIds = \array_values(\array_diff($includedProductIds, $excludedProductIds));
        $coupon->delete_meta_data('applies_to_products');
        if (!empty($includedProductIds)) {
            $coupon->set_product_ids($includedProductIds);
        }
        if (!empty($excludedProductIds)) {
            $coupon->set_excluded_product_ids($excludedProductIds);
        }
    }
    public function deleteDiscount($couponId)
    {
        try {
            $coupon = new WC_Coupon($couponId);
            $coupon->delete(\true);
            // true for force delete
            return \true;
        } catch (Exception $e) {
            return \false;
        }
    }
    public function getDiscount()
    {
        return (new DiscountApi())->getDiscount();
    }
    public function getCouponCodes(bool $forceRefresh = \false) : array
    {
        $cacheKey = $this->couponCodesCacheKey();
        if (!$forceRefresh) {
            $cached = \get_transient($cacheKey);
            if (\is_array($cached)) {
                return $cached;
            }
        }
        $response = (new DiscountApi())->couponCodes();
        if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
            $content = $response->autoParse();
            $data = \is_array($content['data'] ?? null) ? $content['data'] : ['coupon_codes' => []];
            // Not while a coupon change is still reaching the cloud (Cache\Freshness): the list
            // would be the old one for the next hour.
            if (\ReviewX\Cache\Freshness::mayStore(\ReviewX\Cache\Freshness::COUPONS)) {
                \set_transient($cacheKey, $data, \HOUR_IN_SECONDS);
            }
            return $data;
        }
        return ['coupon_codes' => []];
    }
    public function clearCouponCodesCache() : void
    {
        \delete_transient($this->couponCodesCacheKey());
    }
    public function deleteCouponCode(array $data)
    {
        $payload = ['uid' => !empty($data['uid']) ? \sanitize_text_field((string) $data['uid']) : null, 'wp_unique_id' => !empty($data['wp_unique_id']) ? \sanitize_text_field((string) $data['wp_unique_id']) : null, 'resource_type' => !empty($data['resource_type']) ? \sanitize_text_field((string) $data['resource_type']) : 'discount', 'wp_id' => !empty($data['wp_id']) ? (int) $data['wp_id'] : null];
        $response = TransactionManager::run(function () use($payload) {
            $wpId = (int) ($payload['wp_id'] ?? 0);
            if ($wpId <= 0) {
                return $payload;
            }
            try {
                $coupon = new WC_Coupon($wpId);
            } catch (Exception $e) {
                return $payload;
            }
            if (!$coupon->get_id()) {
                return $payload;
            }
            $deleted = CouponDeleteHandler::withSyncSuspended(function () use($coupon) {
                $result = $coupon->delete(\true);
                return $result !== \false;
            });
            if (!$deleted) {
                return \false;
            }
            return $payload;
        }, function (array $payload) {
            return $this->deleteCouponCodeFromSaas($payload);
        });
        if (\is_object($response) && \method_exists($response, 'getStatusCode')) {
            $statusCode = (int) $response->getStatusCode();
            if ($statusCode >= 200 && $statusCode < 300) {
                $this->clearCouponCodesCache();
            }
        }
        return $response;
    }
    public function deleteCouponCodeFromSaas(array $data)
    {
        return (new DiscountApi())->deleteCouponCode($data);
    }
    public function discountSetting()
    {
        return (new DiscountApi())->discountSetting();
    }
    public function discountSettingsSave($data)
    {
        return (new DiscountApi())->discountSettingsSave($data);
    }
    public function saveDiscount($data)
    {
        return (new DiscountApi())->saveDiscount($data);
    }
    public function discountTemplateGet()
    {
        return (new DiscountApi())->discountTemplateGet();
    }
    public function discountTemplatePost($data)
    {
        return (new DiscountApi())->discountTemplatePost($data);
    }
    public function discountMessage($data)
    {
        return (new DiscountApi())->discountMessage($data);
    }
    public function discountEmails(array $params = [])
    {
        return (new DiscountApi())->discountEmails($params);
    }
    public function manualSendDiscountEmail(array $data)
    {
        return (new DiscountApi())->manualSendDiscountEmail($data);
    }
    private function couponCodesCacheKey() : string
    {
        $siteIdentifier = Client::has() ? (string) Client::getSiteId() : \md5(\home_url('/'));
        return self::COUPON_CODES_CACHE_PREFIX . $siteIdentifier;
    }
    private function normalizeProductIds($value) : array
    {
        if (empty($value)) {
            return [];
        }
        if (\is_string($value)) {
            $decoded = \json_decode($value, \true);
            if (\is_array($decoded)) {
                $value = $decoded;
            } else {
                $value = \array_filter(\array_map('trim', \explode(',', $value)));
            }
        }
        if (!\is_array($value)) {
            return [];
        }
        return \array_values(\array_map('intval', $value));
    }
}
