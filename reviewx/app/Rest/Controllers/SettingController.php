<?php

namespace ReviewX\Rest\Controllers;

\defined("ABSPATH") || exit;
use ReviewX\Services\CacheServices;
use ReviewX\Services\SettingService;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Helper;
use Throwable;
use ReviewX\WPDrill\Response;
class SettingController
{
    protected SettingService $settingService;
    public function __construct()
    {
        $this->settingService = new SettingService();
    }
    public function getApiReviewSettingsOnSync($cpt_type = 'product') : array
    {
        $data = ["cpt_type" => $cpt_type];
        $response = $this->settingService->getApiReviewSettings($data);
        // The API returns a response object, not a string. An is_string() guard added for
        // PHP 8 compatibility therefore made this always return [], which broke creating a
        // custom post type (TypeError on the missing review settings) and made the
        // post-sync settings restore merge against nothing. The response renders its raw
        // JSON body when cast to string.
        $body = \is_string($response) ? $response : (\is_object($response) && \method_exists($response, '__toString') ? (string) $response : '');
        $decoded = \json_decode($body, \true);
        return \is_array($decoded) ? $decoded : [];
    }
    public function getApiReviewSettings($request) : Response
    {
        $cpt_param = \is_object($request) && \method_exists($request, 'get_param') ? $request->get_param('cpt_type') : null;
        $cpt_type = !empty($cpt_param) && \is_string($cpt_param) ? \strtolower($cpt_param) : \false;
        $data = ["cpt_type" => $cpt_type];
        $response = $this->settingService->getApiReviewSettings($data);
        return Helper::getApiResponse($response);
    }
    public function wooCommerceVerificationRating()
    {
        $response = $this->settingService->wooCommerceVerificationRating();
        return $response;
    }
    public function wooVerificationRatingRequired()
    {
        $response = $this->settingService->wooVerificationRatingRequired();
        return $response;
    }
    public function userSettingsAccess($request)
    {
        $data = $request->get_param('user_access');
        if (\is_array($data)) {
            \update_option('__user_setting_access', \json_encode($data));
        }
    }
    public function saveApiReviewSettings($request)
    {
        try {
            $request_params = $request->get_params();
            $response = $this->settingService->saveApiReviewSettings($request_params);
            if ($response->getStatusCode() === Response::HTTP_OK) {
                // Update Review Settings
                $review_settings = $response->getApiData()['review_settings'];
                $post_type = $request['post_type'] ?? 'product';
                if (!isset($request_params['multicriteria']) || !\is_array($request_params['multicriteria']) || $request_params['multicriteria'] === []) {
                    $review_settings = $this->settingService->preserveStoredMulticriteria($review_settings, $post_type, \true);
                }
                $this->settingService->syncWooCommerceOptionsFromReviewSettings($review_settings, $post_type);
                $this->settingService->updateReviewSettings($review_settings, $post_type);
                // Cached storefront pages were built with the previous page size / display rules.
                (new CacheServices())->removeAllStorefrontReviewCache();
            }
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review settings saved failed', $e->getCode());
        }
    }
    public function wooCommerceVerificationRatingUpdate($request)
    {
        try {
            $response = $this->settingService->wooCommerceVerificationRatingUpdate($request->get_params());
            return $response;
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review settings saved failed', $e->getCode());
        }
    }
    public function wooVerificationRating($request)
    {
        try {
            $response = $this->settingService->wooVerificationRating($request->get_params());
            return $response;
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review settings saved failed', $e->getCode());
        }
    }
    /** WooCommerce / product-reviews availability for the admin apps (reminder + discount gating). */
    public function capabilities()
    {
        return Helper::rest((new \ReviewX\Utilities\SiteCapabilities())->toArray())->success('Success');
    }
    public function getApiWidgetSettingsOnSync() : array
    {
        $response = $this->settingService->getApiWidgetSettings();
        $decoded = \is_string($response) ? \json_decode($response, \true) : [];
        return \is_array($decoded) ? $decoded : [];
    }
    public function getApiWidgetSettings($request = null) : Response
    {
        $postType = \is_object($request) && \method_exists($request, 'get_param') ? (string) $request->get_param('post_type') : '';
        $postType = \strtolower(\trim($postType)) ?: 'product';
        if ($postType !== 'product') {
            $response = (new \ReviewX\Api\SettingApi())->getWidgetSettingsForPostType($postType);
            if (\ReviewX\Api\BaseApi::isV2Missing($response)) {
                // Old SaaS: no per-type settings; the UI hides the selector.
                return Helper::rest(['post_type' => $postType, 'widget_settings' => $this->settingService->getDefaultWidgetSettings(), 'default_widget_settings' => $this->settingService->getDefaultWidgetSettings(), 'inherit' => \true, 'has_override' => \false, 'supports_per_post_type' => \false])->success('Success');
            }
            if ($response->getStatusCode() === Response::HTTP_OK) {
                $data = $response->getApiData();
                // Keep the local mirror (what the storefront reads) in step with the SaaS.
                $this->settingService->updateWidgetSettingsForPostType($postType, $data['widget_settings'] ?? [], !empty($data['inherit']));
                $data['supports_per_post_type'] = \true;
                return Helper::rest($data)->success('Success');
            }
            return Helper::getApiResponse($response);
        }
        $response = $this->settingService->getApiWidgetSettings();
        return Helper::getApiResponse($response);
    }
    public function userCurrentPlan()
    {
        $response = $this->settingService->userCurrentPlan();
        // Keep the local plan cache warm so screens outside the ReviewX admin apps
        // (the WordPress dashboard widget) can tell free from paid without a request.
        if (\is_object($response) && $response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
            $data = $response->getApiData();
            \ReviewX\Utilities\Plan::rememberResponse($data);
        }
        return Helper::getApiResponse($response);
    }
    public function saveApiWidgetSettings($request)
    {
        try {
            $params = $request->get_params();
            $postType = \strtolower(\trim((string) ($params['post_type'] ?? ''))) ?: 'product';
            if ($postType !== 'product') {
                $inherit = \filter_var($params['inherit'] ?? \false, \FILTER_VALIDATE_BOOLEAN) || ($params['is_default'] ?? '') === 'true';
                $response = (new \ReviewX\Api\SettingApi())->saveWidgetSettingsForPostType($params + ['post_type' => $postType, 'inherit' => $inherit]);
                if (\ReviewX\Api\BaseApi::isV2Missing($response)) {
                    return Helper::rvxApi(['error' => 'unsupported'])->fails('Per post type widget settings need a newer ReviewX Cloud.', 409);
                }
                if ($response->getStatusCode() === Response::HTTP_OK) {
                    $data = $response->getApiData();
                    $this->settingService->updateWidgetSettingsForPostType($postType, $data['widget_settings'] ?? [], !empty($data['inherit']));
                }
                return Helper::saasResponse($response);
            }
            unset($params['post_type'], $params['inherit']);
            $response = $this->settingService->saveWidgetSettings($params);
            if ($response->getStatusCode() === Response::HTTP_OK) {
                // Update Widget Settings
                $widget_settings = $response->getApiData()['widget_settings'];
                $this->settingService->updateWidgetSettings($widget_settings);
            }
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Widget settings saved failed', $e->getCode());
        }
    }
    public function getApiGeneralSettings()
    {
        $response = $this->settingService->getApiGeneralSettings();
        return Helper::getApiResponse($response);
    }
    public function saveApiGeneralSettings($request)
    {
        try {
            $response = $this->settingService->saveApiGeneralSettings($request->get_params());
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('General settings saved failed', $e->getCode());
        }
    }
    public function getApiSecuritySettings()
    {
        $response = $this->settingService->getApiSecuritySettings();
        return Helper::getApiResponse($response);
    }
    public function saveApiSecuritySettings($request)
    {
        try {
            $response = $this->settingService->saveApiSecuritySettings($request->get_params());
            if ($response->getStatusCode() === Response::HTTP_OK) {
                // Update local security settings cache
                $security_settings = $response->getApiData()['security_settings'] ?? [];
                if (!empty($security_settings)) {
                    $all_settings_json = \get_option('rvx_all_setting_data', '{}');
                    $all_settings = \json_decode($all_settings_json, \true) ?: [];
                    $all_settings['security'] = $security_settings;
                    \update_option('rvx_all_setting_data', \json_encode($all_settings));
                }
            }
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Security settings saved failed', $e->getCode());
        }
    }
    public function getSmtpSettings()
    {
        $response = $this->settingService->getSmtpSettings();
        return Helper::getApiResponse($response);
    }
    public function saveSmtpSettings($request)
    {
        try {
            $response = $this->settingService->saveSmtpSettings($request->get_params());
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('SMTP settings saved failed', $e->getCode());
        }
    }
    public function testSmtpSettings($request)
    {
        try {
            $response = $this->settingService->testSmtpSettings($request->get_params());
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('SMTP connection test failed', $e->getCode());
        }
    }
    public function getSettingsData()
    {
        $data = ["review_settings" => ["reviews" => ["review_submission_policy" => ["options" => ["anyone" => \true, "verified_customer" => \false]], "show_verified_badge" => \false, "review_eligibility" => ["pending_payment" => \false, "processing" => \false, "on_hold" => \false, "completed_payment" => \true, "cancelled" => \false, "refunded" => \false, "failed" => \false, "draft" => \false], "auto_approve_reviews" => \true, "show_reviewer_name" => \true, "show_reviewer_country" => \true, "enable_likes_dislikes" => ["enabled" => \true, "options" => ["allow_likes" => \true, "allow_dislikes" => \false]], "allow_review_sharing" => \true, "allow_review_titles" => \true, "photo_reviews_allowed" => \true, "video_reviews_allowed" => \true, "allow_recommendations" => \true, "anonymous_reviews_allowed" => \true, "show_consent_checkbox" => \true, "allow_multiple_reviews" => \true, "multi_criteria_reviews" => ["enabled" => \true, "criteria" => ["Quality", "Price", "Size"]], "recaptcha" => ["enabled" => \true, "type" => "math"], "per_page_reviews" => 10]]];
        $json_data = \json_encode($data);
        \update_option('your_option_name', $json_data);
    }
    public function dataSyncStatus()
    {
        return ['sync' => Client::getSync() ? \true : \false];
    }
    public function allSettingsSave($request)
    {
        try {
            $response = $this->settingService->allSettingsSave($request->get_params());
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('General settings saved failed', $e->getCode());
        }
    }
    public function removeCredentials($request)
    {
        try {
            $response = $this->settingService->removeCredentials($request->get_headers());
            return $response;
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Sites Table Data deletion failed', $e->getCode());
        }
    }
    public function updateSiteData($request)
    {
        try {
            $response = $this->settingService->updateSiteData($request->get_headers());
            return $response;
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Sites Table Data update failed', $e->getCode());
        }
    }
}
