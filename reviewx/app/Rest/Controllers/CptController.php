<?php

namespace ReviewX\Rest\Controllers;

\defined("ABSPATH") || exit;
use ReviewX\CPT\CptHelper;
use ReviewX\Services\CptService;
use ReviewX\Services\DataSyncService;
use ReviewX\Services\SettingService;
use ReviewX\Utilities\Helper;
use ReviewX\Services\CacheServices;
use Throwable;
use ReviewX\WPDrill\Response;
class CptController
{
    protected CptService $cptService;
    protected DataSyncService $dataSyncService;
    protected CacheServices $cacheServices;
    protected CptHelper $cptHelper;
    public function __construct()
    {
        $this->cptService = new CptService();
        $this->dataSyncService = new DataSyncService();
        $this->cacheServices = new CacheServices();
        $this->cptHelper = new CptHelper();
    }
    /**
     * @return array
     */
    public function cptGetOnSync()
    {
        $response = $this->cptService->cptGet();
        $status = $this->cptSettings($response);
        $raw = \is_string($response) ? $response : (\is_object($response) && \method_exists($response, '__toString') ? (string) $response : '');
        $decoded = $raw !== '' ? \json_decode($raw, \true) : [];
        return [$status, \is_array($decoded) ? $decoded : []];
    }
    /**
     * @return Response
     */
    public function cptGet()
    {
        $response = $this->cptService->cptGet();
        $this->cptSettings($response);
        return Helper::getApiResponse($response);
    }
    /**
     * Enable/disable product reviews (the built-in WooCommerce type). Product is
     * never a custom_post_types row on the SaaS; v2 keeps the flag on the site.
     * Falls back to a local-only flag when the SaaS does not serve v2 yet.
     */
    public function productStatusChange($request)
    {
        try {
            if (!CptHelper::woocommerceActive()) {
                return Helper::rvxApi(['error' => 'woocommerce_inactive'])->fails('WooCommerce is not active', 409);
            }
            $enabled = \filter_var($request->get_param('status'), \FILTER_VALIDATE_BOOLEAN);
            $response = $this->cptService->productStatusChange(['status' => $enabled ? 1 : 0]);
            if (\ReviewX\Api\BaseApi::isV2Missing($response)) {
                // Old SaaS: keep the toggle local so the storefront behaves; the SaaS learns
                // about it once it is upgraded (capabilities push on next request).
                $this->applyProductFlag($enabled);
                return Helper::rvxApi(['status' => $enabled ? 'Enabled' : 'Disabled', 'synced' => \false])->success('Status Change Success', 200);
            }
            if ($response->getStatusCode() !== 200) {
                return Helper::rvxApi(['error' => 'saas'])->fails('Status Change Fails', $response->getStatusCode());
            }
            $this->applyProductFlag($enabled);
            $list = $this->cptService->cptGet();
            $this->cptSettings($list);
            return Helper::rvxApi(Helper::saasResponse($response))->success('Status Change Success', 200);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Status Change Fails', $e->getCode());
        }
    }
    private function applyProductFlag(bool $enabled) : void
    {
        CptHelper::setProductReviewsEnabled($enabled);
        if ($enabled) {
            // Re-apply the WooCommerce review options ReviewX manages while it owns product reviews.
            $settingService = new SettingService();
            $settingService->syncWooCommerceOptionsFromReviewSettings($settingService->getReviewSettings('product'), 'product');
            // While product reviews were off the live hooks were gated (same contract as a
            // disabled CPT), so products/reviews changed in that window never reached the
            // cloud. Re-sync the product data set exactly like enabling a CPT does — in the
            // background, a full catalogue export is too slow for the request.
            $this->dataSyncService->scheduleDataSync('product_reenabled', 'product');
        }
        \ReviewX\Cache\Store::flushAll();
        \ReviewX\Cache\Purger::all();
        $this->cacheServices->removeCache();
        (new \ReviewX\Utilities\SiteCapabilities())->push();
        \do_action('reviewx_product_reviews_toggled', $enabled);
    }
    /**
     * @return Response
     */
    public function cptStore($request)
    {
        try {
            $response = $this->cptService->cptStore($request->get_params());
            $resData = Helper::saasResponse($response);
            // A refusal from the cloud (e.g. "Custom post type already exists", 400) used to be
            // wrapped in "Create Success" below; pass the cloud's answer through instead.
            if ($response->getStatusCode() !== 200) {
                return $resData;
            }
            if ($response->getStatusCode() === 200) {
                // Update (_rvx_cpt_settings) CPT Settings
                $response = $this->cptService->cptGet();
                $this->cptSettings($response);
                // Update (_rvx_ettings_{post_type}) CPT Settings
                $post_type = $resData->data['data']['post_type'] ? \strtolower($resData->data['data']['post_type']) : '';
                if (!empty($post_type)) {
                    $review_response = (new \ReviewX\Rest\Controllers\SettingController())->getApiReviewSettingsOnSync($post_type);
                    // Update Review settings
                    $review_settings = $review_response['data']['review_settings'];
                    (new SettingService())->updateReviewSettingsOnSync($review_settings, \strtolower($post_type));
                }
                // Upload CPT data to Saas
                $this->dataSyncService->dataSync('default', $post_type);
                $this->cacheServices->removeCache();
            }
            return Helper::rvxApi($resData)->success('Create Success', 200);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Create Fails', $e->getCode());
        }
    }
    /**
     * @return Response
     */
    public function cptUpdate($request)
    {
        try {
            if (\strtolower((string) $request->get_param('uid')) === 'product') {
                return Helper::rvxApi(['error' => 'product_reserved'])->fails('The Product post type cannot be changed or removed.', 403);
            }
            $response = $this->cptService->cptUpdate($request->get_params());
            $resData = Helper::saasResponse($response);
            if ($response->getStatusCode() === 200) {
                // Update (_rvx_cpt_settings) CPT Settings
                $response = $this->cptService->cptGet();
                $this->cptSettings($response);
            }
            return Helper::rvxApi($resData)->success('Update Success', 200);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Update Fails', $e->getCode());
        }
    }
    /**
     * @return Response
     */
    public function cptDelete($request)
    {
        try {
            if (\strtolower((string) $request->get_param('uid')) === 'product') {
                return Helper::rvxApi(['error' => 'product_reserved'])->fails('The Product post type cannot be changed or removed.', 403);
            }
            $response = $this->cptService->cptDelete($request->get_params());
            $resData = Helper::saasResponse($response);
            if ($response->getStatusCode() === 200) {
                // Update (_rvx_cpt_settings) CPT Settings
                $response = $this->cptService->cptGet();
                $this->cptSettings($response);
            }
            return Helper::rvxApi($resData)->success('Delete Success', 200);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Delete Fails', $e->getCode());
        }
    }
    public function customPostTypes($request)
    {
        try {
            // Available post types
            $cptList = \array_map(function ($cpt) {
                return ['name' => \strtolower((string) ($cpt['name'] ?? '')), 'slug' => \strtolower((string) ($cpt['slug'] ?? ''))];
            }, $this->cptHelper->getPublicCptList());
            // Post type settings from WPDB
            $cptSettings = $this->cptHelper->cptSettings();
            $enabled = [];
            $disabled = [];
            $used = [];
            $unused = [];
            // Extract post types from settings
            $reviewPostTypes = [];
            if (!empty($cptSettings['reviews'])) {
                foreach ($cptSettings['reviews'] as $review) {
                    $postType = \strtolower((string) ($review['post_type'] ?? ''));
                    $reviewPostTypes[$postType] = ['name' => !empty($review['post_type']) ? \strtolower((string) $review['post_type']) : $postType, 'slug' => $postType, 'status' => $review['status'] ?? ''];
                }
            }
            // Categorize post types
            foreach ($cptList as $cpt) {
                $slug = \strtolower((string) ($cpt['slug'] ?? ''));
                $name = \strtolower((string) ($cpt['name'] ?? ''));
                if (isset($reviewPostTypes[$slug])) {
                    $used[] = ['name' => $reviewPostTypes[$slug]['name'], 'slug' => $slug];
                    if ($reviewPostTypes[$slug]['status'] === 'Enabled') {
                        $enabled[] = ['name' => $reviewPostTypes[$slug]['name'], 'slug' => $slug];
                    } else {
                        $disabled[] = ['name' => $reviewPostTypes[$slug]['name'], 'slug' => $slug];
                    }
                } else {
                    $unused[] = ['name' => $name, 'slug' => $slug];
                }
            }
            // Product is the built-in type: always "used" (data tier), and enabled or
            // disabled according to the merchant's product-reviews toggle. Never "unused".
            $productPostType = ['name' => 'product', 'slug' => 'product'];
            $productOn = CptHelper::productReviewsEnabled();
            $without = static fn(array $list) => \array_values(\array_filter($list, static fn($i) => ($i['slug'] ?? '') !== 'product'));
            $enabled = $without($enabled);
            $disabled = $without($disabled);
            $unused = $without($unused);
            if ($productOn) {
                $enabled[] = $productPostType;
            } elseif (CptHelper::woocommerceActive()) {
                $disabled[] = $productPostType;
            }
            if (CptHelper::woocommerceActive()) {
                if (!\in_array('product', \array_column($cptList, 'slug'), \true)) {
                    $cptList[] = $productPostType;
                }
                if (!\in_array('product', \array_column($used, 'slug'), \true)) {
                    $used[] = $productPostType;
                }
            }
            // Get API param
            $apiParam = 'all';
            if (\is_string($request)) {
                // $apiParam is a string
                $apiParam = $request;
            } elseif (\is_object($request)) {
                // $apiParam is an array
                $apiParam = \strtolower($request->get_param('cpt'));
            }
            $responseData = [];
            switch ($apiParam) {
                case 'enabled':
                    $responseData = $enabled;
                    break;
                case 'disabled':
                    $responseData = $disabled;
                    break;
                case 'used':
                    $responseData = $used;
                    break;
                case 'unused':
                    $responseData = $unused;
                    break;
                case 'all':
                    $responseData = $cptList;
                    break;
                default:
                    $responseData = $cptList;
            }
            if (\is_string($request)) {
                return $responseData;
            } elseif (\is_object($request)) {
                return Helper::rvxApi($responseData)->success();
            }
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Custom Post Types List Fails', $e->getCode());
        }
    }
    public function customPostTypesOnSync($param)
    {
        try {
            // Available post types
            $cptList = \array_map(function ($cpt) {
                return ['name' => \strtolower((string) ($cpt['name'] ?? '')), 'slug' => \strtolower((string) ($cpt['slug'] ?? ''))];
            }, $this->cptHelper->getPublicCptList());
            // Post type settings from WPDB
            $cptSettings = $this->cptHelper->cptSettingsOnSync();
            $enabled = [];
            $disabled = [];
            $used = [];
            $unused = [];
            // Extract post types from settings
            $reviewPostTypes = [];
            if (!empty($cptSettings['reviews'])) {
                foreach ($cptSettings['reviews'] as $review) {
                    $postType = \strtolower((string) ($review['post_type'] ?? ''));
                    $reviewPostTypes[$postType] = ['name' => !empty($review['post_type']) ? \strtolower((string) $review['post_type']) : $postType, 'slug' => $postType, 'status' => $review['status'] ?? ''];
                }
            }
            // Categorize post types
            foreach ($cptList as $cpt) {
                $slug = \strtolower((string) ($cpt['slug'] ?? ''));
                $name = \strtolower((string) ($cpt['name'] ?? ''));
                if (isset($reviewPostTypes[$slug])) {
                    $used[] = ['name' => $reviewPostTypes[$slug]['name'], 'slug' => $slug];
                    if ($reviewPostTypes[$slug]['status'] === 'Enabled') {
                        $enabled[] = ['name' => $reviewPostTypes[$slug]['name'], 'slug' => $slug];
                    } else {
                        $disabled[] = ['name' => $reviewPostTypes[$slug]['name'], 'slug' => $slug];
                    }
                } else {
                    $unused[] = ['name' => $name, 'slug' => $slug];
                }
            }
            // Ensure 'product' post type is included in all except 'unused'
            $productPostType = ['name' => 'product', 'slug' => 'product'];
            if (!\in_array('product', \array_column($enabled, 'slug'), \true)) {
                $enabled[] = $productPostType;
            }
            if (!\in_array('product', \array_column($cptList, 'slug'), \true)) {
                $cptList[] = $productPostType;
            }
            if (!\in_array('product', \array_column($used, 'slug'), \true)) {
                $used[] = $productPostType;
            }
            // Get param
            $apiParam = 'all';
            if (!empty($param) && \is_string($param)) {
                $apiParam = \strtolower($param);
            }
            $responseData = [];
            switch ($apiParam) {
                case 'enabled':
                    $responseData = $enabled;
                    break;
                case 'disabled':
                    $responseData = $disabled;
                    break;
                case 'used':
                    $responseData = $used;
                    break;
                case 'unused':
                    $responseData = $unused;
                    break;
                case 'all':
                    $responseData = $cptList;
                    break;
                default:
                    $responseData = $cptList;
            }
            return $responseData;
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Custom Post Types List Fails', $e->getCode());
        }
    }
    /**
     * @return Response
     */
    public function cptStatusChange($request)
    {
        try {
            $response = $this->cptService->cptStatusChange($request->get_params());
            $resData = Helper::saasResponse($response);
            if ($response->getStatusCode() === 200) {
                // Update (_rvx_cpt_settings) CPT Settings
                $response = $this->cptService->cptGet();
                $this->cptSettings($response);
                // Update (_rvx_ettings_{post_type}) CPT Settings
                $post_type = !empty($resData->data['data']['post_type']) ? \strtolower((string) $resData->data['data']['post_type']) : '';
                // Upload CPT data to Saas
                if ($resData->data['data']['status'] === 'Enabled') {
                    $this->dataSyncService->dataSync('default', $post_type);
                    $this->cacheServices->removeCache();
                }
            }
            return Helper::rvxApi($resData)->success('Status Change Success', 200);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Status Change Fails', $e->getCode());
        }
    }
    public function cptSettings($response)
    {
        $status = \false;
        // Callers pass the API response object, not a string. The old string-only check
        // threw every response away, so CPT settings were never stored and the upgrade
        // routine kept refetching them on every admin request.
        if (\is_object($response) && \method_exists($response, 'getStatusCode')) {
            $code = (int) $response->getStatusCode();
            if ($code < 200 || $code >= 300) {
                return \false;
            }
        }
        $raw = \is_string($response) ? $response : (\is_object($response) && \method_exists($response, '__toString') ? (string) $response : '');
        $dataArray = $raw !== '' ? \json_decode($raw, \true) : null;
        if (\is_array($dataArray) && isset($dataArray['data'])) {
            $data = $dataArray['data'];
            $rows = \is_array($data['reviews'] ?? null) ? $data['reviews'] : [];
            $hasProductRow = \false;
            foreach ($rows as $row) {
                if (($row['post_type'] ?? '') === 'product') {
                    $hasProductRow = \true;
                    // v2 index: the row carries the merchant's toggle — mirror it locally.
                    CptHelper::setProductReviewsEnabled(($row['status'] ?? 'Enabled') === 'Enabled');
                    break;
                }
            }
            if (!$hasProductRow && CptHelper::woocommerceActive()) {
                // v1 SaaS (no toggle support): show the row read-only with the local flag.
                \array_unshift($rows, ['uid' => 'product', 'post_type' => 'product', 'configuration' => ['post_type_name' => 'Product'], 'status' => CptHelper::productReviewsEnabled() ? 'Enabled' : 'Disabled', 'built_in' => \true, 'deletable' => \false, 'editable' => \false, 'supports_toggle' => \false]);
            }
            $data['reviews'] = $rows;
            $status = \update_option('_rvx_cpt_settings', $data);
        }
        return $status;
    }
}
