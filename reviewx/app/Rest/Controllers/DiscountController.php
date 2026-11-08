<?php

namespace ReviewX\Rest\Controllers;

\defined("ABSPATH") || exit;
use ReviewX\Services\DiscountService;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Helper;
use WP_REST_Request;
use Throwable;
use ReviewX\WPDrill\Response;
class DiscountController
{
    private const DISCOUNT_SETTINGS_CACHE_KEY = 'rvx_discount_settings';
    private const DISCOUNT_TEMPLATE_CACHE_KEY = 'rvx_discount_email_content';
    protected $couponService;
    /**
     * @param DiscountService $couponService
     */
    public function __construct(DiscountService $couponService)
    {
        $this->couponService = $couponService;
    }
    /**
     * @param $request
     * @return Response
     */
    public function wpDiscountCreate($request) : Response
    {
        try {
            $coupon = $this->couponService->wpDiscountCreate($request->get_params());
            if (!$coupon) {
                return Helper::rvxApi()->fails('Failed to create discount');
            }
            $couponData = $coupon->get_data();
            $couponId = Helper::arrayGet($couponData, 'id');
            // Return coupon data directly to the SaaS caller.
            // CouponSaveHandler fires automatically on $coupon->save() and syncs
            // the new WC coupon to SaaS via coupon-sync, so we don't need to call
            // back here — doing so would create a duplicate record.
            return Helper::rvxApi(['code' => Helper::arrayGet($couponData, 'code'), 'amount' => Helper::arrayGet($couponData, 'amount'), 'wp_id' => $couponId, 'wp_unique_id' => Client::getUid() . '-' . $couponId])->success('Coupon created successfully');
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Coupon Create Fails', $e->getCode());
        }
    }
    /**
     * @return Response
     */
    public function getDiscount()
    {
        $resp = $this->couponService->getDiscount();
        return Helper::getApiResponse($resp);
    }
    public function couponCodes()
    {
        try {
            $data = $this->couponService->getCouponCodes();
            return Helper::rvxApi($data)->success('Coupon codes retrieved');
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Coupon codes retrieval failed', $e->getCode());
        }
    }
    /**
     * @return Response
     */
    public function discountSetting()
    {
        $cached = \get_transient(self::DISCOUNT_SETTINGS_CACHE_KEY);
        if (\is_array($cached)) {
            return Helper::rest($cached)->success();
        }
        $resp = $this->couponService->discountSetting();
        if ($resp->getStatusCode() >= 200 && $resp->getStatusCode() < 300) {
            \set_transient(self::DISCOUNT_SETTINGS_CACHE_KEY, $resp->getApiData(), \HOUR_IN_SECONDS);
        }
        return Helper::getApiResponse($resp);
    }
    public function discountSettingsSave($request)
    {
        try {
            $response = $this->couponService->discountSettingsSave($request->get_params());
            if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
                \delete_transient(self::DISCOUNT_SETTINGS_CACHE_KEY);
            }
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Coupon Create Fails', $e->getCode());
        }
    }
    public function saveDiscount($request)
    {
        try {
            $response = $this->couponService->saveDiscount($request->get_params());
            $this->couponService->clearCouponCodesCache();
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Coupon Create Fails', $e->getCode());
        }
    }
    public function couponCodesDelete(WP_REST_Request $request)
    {
        try {
            $response = $this->couponService->deleteCouponCode(['wp_id' => (int) $request->get_param('wp_id'), 'uid' => (string) $request->get_param('uid'), 'wp_unique_id' => (string) $request->get_param('wp_unique_id'), 'resource_type' => (string) $request->get_param('resource_type')]);
            if (!\is_object($response) || !\method_exists($response, 'getStatusCode')) {
                return Helper::rvxApi()->fails('Coupon code delete failed');
            }
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Coupon delete failed', $e->getCode());
        }
    }
    public function discountTemplateGet()
    {
        try {
            $cached = \get_transient(self::DISCOUNT_TEMPLATE_CACHE_KEY);
            if (\is_array($cached)) {
                return Helper::rest($cached)->success();
            }
            $response = $this->couponService->discountTemplateGet();
            if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
                \set_transient(self::DISCOUNT_TEMPLATE_CACHE_KEY, $response->getApiData(), \HOUR_IN_SECONDS);
            }
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Coupon Template Get Fails', $e->getCode());
        }
    }
    public function discountTemplatePost($request)
    {
        try {
            $response = $this->couponService->discountTemplatePost($request->get_params());
            if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
                \delete_transient(self::DISCOUNT_TEMPLATE_CACHE_KEY);
            }
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Coupon Template Fails', $e->getCode());
        }
    }
    public function discountMessage($request)
    {
        try {
            $response = $this->couponService->discountMessage($request->get_params());
            if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
                // discount/message mutates the same discount_contents blob that discountTemplateGet reads.
                \delete_transient(self::DISCOUNT_TEMPLATE_CACHE_KEY);
            }
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Discount Message', $e->getCode());
        }
    }
    public function discountEmails($request)
    {
        try {
            $params = \array_filter($request->get_params(), fn($v) => $v !== null && $v !== '');
            $response = $this->couponService->discountEmails($params);
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Discount Emails Failed', $e->getCode());
        }
    }
    public function wpApplyCoupon($request)
    {
        try {
            $code = \sanitize_text_field($request->get_param('code') ?? '');
            if (empty($code)) {
                return Helper::rvxApi()->fails('Coupon code is required');
            }
            if (!\function_exists('ReviewX\\WC') || !WC()->cart) {
                return Helper::rvxApi()->fails('WooCommerce cart not available');
            }
            $applied = WC()->cart->apply_coupon($code);
            if ($applied) {
                return Helper::rvxApi(['code' => $code])->success('Coupon applied successfully');
            }
            return Helper::rvxApi()->fails('Failed to apply coupon');
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Coupon Apply Failed', $e->getCode());
        }
    }
    public function manualSendDiscountEmail($request)
    {
        try {
            $response = $this->couponService->manualSendDiscountEmail($request->get_params());
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Manual Discount Email Failed', $e->getCode());
        }
    }
}
