<?php

namespace ReviewX\Rest\Controllers;

\defined("ABSPATH") || exit;
use ReviewX\Cache\Freshness;
use ReviewX\Cache\Store;
use Exception;
use ReviewX\Services\Api\LoginService;
use ReviewX\Services\ReviewService;
use ReviewX\Services\CacheServices;
use ReviewX\Services\SettingService;
use ReviewX\Services\StorefrontSubmissionGuard;
use ReviewX\Services\GoogleReviewService;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Helper;
use Throwable;
use ReviewX\WPDrill\Contracts\InvokableContract;
use ReviewX\WPDrill\Response;
class StoreFrontReviewController implements InvokableContract
{
    protected ReviewService $reviewService;
    protected SettingService $settingService;
    protected LoginService $loginService;
    protected CacheServices $cacheService;
    public function __construct()
    {
        $this->reviewService = new ReviewService();
        $this->settingService = new SettingService();
        $this->loginService = new LoginService();
        $this->cacheService = new CacheServices();
    }
    /**
     * @return void
     */
    public function __invoke()
    {
    }
    public function settingMeta($request) : Response
    {
        try {
            $this->reviewService->settingMeta($request);
            return Helper::rest()->success("Success");
        } catch (Exception $e) {
            return Helper::rest()->fails("Fails");
        }
    }
    public function dataGetFromSaas($request)
    {
        $response = $this->reviewService->getWidgetReviewsForProduct($request);
        if ($response->getStatusCode() !== Response::HTTP_OK) {
            return \false;
        }
        return $response->getApiData();
    }
    public function getWidgetReviewsForProduct($request)
    {
        $diffReviewCount = $this->reviewCountDifferent($request["product_id"]);
        if ($diffReviewCount === \true) {
            Store::forget("{$request["product_id"]}_latest_reviews");
            return $this->dataGetFormSaas($request);
        }
        $productId = $request["product_id"];
        $postMata = Store::get("{$productId}_latest_reviews");
        if (\is_array($postMata) && isset($postMata["reviews"]) && \is_array($postMata["reviews"])) {
            if (!$this->cachedPageMatches($postMata, $request)) {
                Store::forget("{$request["product_id"]}_latest_reviews");
                return $this->dataGetFormSaas($request);
            }
            if ($request->get_param("cursor") || $request->get_param("rating") || $request->get_param("sortBy") || $request->get_param("sort_by") || $request->get_param("attachment")) {
                $response = $this->reviewService->getWidgetReviewsForProduct($request);
                return Helper::saasResponse($response);
            } else {
                if ($this->is_valid_data($postMata)) {
                    //valid
                    $response = ["reviews" => $postMata["reviews"], "meta" => $postMata["meta"]];
                    if ($response) {
                        return Helper::rest($response)->success("Success");
                    } else {
                        return Helper::rest()->fails("Fails");
                    }
                } else {
                    //invalid
                    $this->loginService->resetProductWisePostMeta($request["product_id"]);
                    return $this->dataGetFormSaas($request);
                }
            }
        } else {
            return $this->dataGetFormSaas($request);
        }
    }
    public function getAllReviewsDataFromSaas($request, $site_id)
    {
        $response = $this->reviewService->getWidgetAllReviewsForSite($request, $site_id);
        if ($response->getStatusCode() !== Response::HTTP_OK) {
            return \false;
        }
        return $response->getApiData();
    }
    public function getWidgetAllReviewsListForSite($request)
    {
        $site_id = Client::getUid();
        $post_type = $request['post_type'] ?? 'all';
        $postMata = Store::get("{$site_id}_{$post_type}_reviews", Store::SITEWIDE);
        if ($post_type === 'all') {
            $post_type = null;
        }
        if (!$postMata) {
            return $this->getAllReviewsFromSaas($request, $site_id, $post_type);
        }
        if (!$this->cachedPageSizeMatches($postMata, $request)) {
            $this->resetSiteWiseTransientMeta($site_id, $post_type);
            return $this->getAllReviewsFromSaas($request, $site_id, $post_type);
        }
        if ($request->get_param("cursor") || $request->get_param("rating") || $request->get_param("sort_by") || $request->get_param("sortBy") || $request->get_param("attachment")) {
            $response = $this->reviewService->getWidgetAllReviewsForSite($request, $site_id);
            return $this->decoratedSaasResponse($response);
        }
        if ($this->is_valid_data($postMata)) {
            $response = $this->decorateReviewProducts(["reviews" => $postMata["reviews"], "meta" => $postMata["meta"]]);
            if ($response) {
                return Helper::rest($response)->success("Success");
            }
            return Helper::rest()->fails("Fails");
        }
        // invalid cached data → reset and fetch fresh
        $this->resetSiteWiseTransientMeta($site_id, $post_type);
        return $this->getAllReviewsFromSaas($request, $site_id, $post_type);
    }
    /**
     * Site-wide rating summary for [rvx-review-list graph="on"]. Cached for an hour
     * under rvx_{site}_{post_type}_insight_reviews (cleared with the other review caches).
     */
    public function getWidgetAllInsightForSite($request)
    {
        $site_id = Client::getUid();
        $post_type = $request->get_param('post_type');
        $post_type = \is_string($post_type) && $post_type !== '' && $post_type !== 'all' ? \sanitize_key($post_type) : null;
        $cache_key = "{$site_id}_" . ($post_type ?: 'all') . "_insight_reviews";
        $cached = Store::get($cache_key, Store::SITEWIDE);
        if (\is_array($cached) && isset($cached['aggregation'])) {
            return Helper::rest($cached)->success('Success');
        }
        try {
            $response = $this->reviewService->getWidgetAllInsightForSite($site_id, $post_type);
            if ($response->getStatusCode() !== Response::HTTP_OK) {
                return Helper::rvxApi(['error' => 'Fails'])->fails('failed');
            }
            $data = $response->getApiData();
            if (\is_array($data) && isset($data['aggregation'])) {
                Store::set($cache_key, $data, Freshness::ttl(\HOUR_IN_SECONDS, Freshness::STOREFRONT), Store::SITEWIDE);
            }
            return ['data' => $data];
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('failed', $e->getCode());
        }
    }
    /**
     * Add the local product/post link + thumbnail to each review so site-wide lists
     * ([rvx-review-list], [rvx-reviews]) can show which item was reviewed. Resolved
     * here rather than on the SaaS so the URL always matches this site's permalinks.
     */
    private function decorateReviewProducts($data)
    {
        if (!\is_array($data) || empty($data['reviews']) || !\is_array($data['reviews'])) {
            return $data;
        }
        $cache = [];
        foreach ($data['reviews'] as &$review) {
            $postId = (int) ($review['product_wp_id'] ?? 0);
            if ($postId <= 0) {
                continue;
            }
            if (!isset($cache[$postId])) {
                $post = \get_post($postId);
                $cache[$postId] = $post && $post->post_status === 'publish' ? ['product_url' => \get_permalink($post), 'product_title' => \ReviewX\Sync\Text::plain(\get_the_title($post)), 'product_image' => \get_the_post_thumbnail_url($post, 'thumbnail') ?: ''] : ['product_url' => '', 'product_title' => \ReviewX\Sync\Text::plain($review['product_title'] ?? ''), 'product_image' => ''];
            }
            $review = \array_merge($review, $cache[$postId]);
        }
        unset($review);
        return $data;
    }
    /** Wrap a SaaS list response with product decoration (success) or pass the error through. */
    private function decoratedSaasResponse($response)
    {
        if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
            return Helper::rest($this->decorateReviewProducts($response->getApiData()))->success('Success');
        }
        return Helper::saasResponse($response);
    }
    public function resetSiteWiseTransientMeta($site_id, $post_type)
    {
        $post_type = $post_type != null ? $post_type : 'all';
        Store::forget("{$site_id}_{$post_type}_reviews", Store::SITEWIDE);
    }
    public function getWidgetReviewsListShortcode($request)
    {
        $productId = $request['product_id'];
        // mismatch in review count → reset + fetch
        if ($this->reviewCountDifferent($productId)) {
            Store::forget("{$productId}_latest_reviews");
            return $this->dataGetFormSaas($request);
        }
        $postMeta = Store::get("{$productId}_latest_reviews");
        // no cache → fetch
        if (!$postMeta) {
            return $this->dataGetFormSaas($request);
        }
        // cache count / page size mismatch → reset + fetch
        if (!\is_array($postMeta) || !isset($postMeta['reviews']) || !\is_array($postMeta['reviews']) || !$this->cachedPageMatches($postMeta, $request)) {
            Store::forget("{$productId}_latest_reviews");
            return $this->dataGetFormSaas($request);
        }
        // request has filters → always fetch fresh
        if ($request->get_param('cursor') || $request->get_param('rating') || $request->get_param('sortBy') || $request->get_param('sort_by') || $request->get_param('attachment')) {
            $response = $this->reviewService->getWidgetReviewsListShortcode($request);
            return Helper::saasResponse($response);
        }
        // cached data valid → return
        if ($this->is_valid_data($postMeta)) {
            return Helper::rest(['reviews' => $postMeta['reviews'], 'meta' => $postMeta['meta']])->success('Success');
        }
        // invalid cached data → reset + fetch
        $this->loginService->resetProductWisePostMeta($productId);
        return $this->dataGetFormSaas($request);
    }
    public function getAllReviewsFromSaas($request, $site_id, $post_type)
    {
        $latestReviews = $this->getAllReviewsDataFromSaas($request, $site_id);
        if (!$latestReviews) {
            return Helper::rvxApi(["error" => "Fails"])->fails("failed");
        }
        $reviews = Helper::arrayGet($latestReviews, "reviews");
        if (\is_array($reviews) && \count($reviews) > 0) {
            $this->reviewService->setAllReviewsMetaTransient($site_id, $post_type, $latestReviews);
        }
        return ["data" => $this->decorateReviewProducts($latestReviews)];
    }
    public function dataGetFormSaas($request)
    {
        $latestReview = $this->dataGetFromSaas($request);
        if (!$latestReview) {
            return Helper::rvxApi(["error" => "Fails"])->fails("failed");
        }
        $reviews = Helper::arrayGet($latestReview, "reviews");
        if (\is_array($reviews) && \count($reviews) > 0) {
            $this->reviewService->postMetaReviewInsert($request->get_param("product_id"), $latestReview);
        }
        return ["data" => $latestReview];
    }
    /**
     * The cached first page is reusable only when it was built with the page
     * size the storefront is asking for now and it holds as many reviews as a
     * first page of that size should (all of them when the product has fewer).
     */
    private function cachedPageMatches($cached, $request) : bool
    {
        if (!\is_array($cached) || !isset($cached['reviews']) || !\is_array($cached['reviews'])) {
            return \false;
        }
        if (!$this->cachedPageSizeMatches($cached, $request)) {
            return \false;
        }
        $perPage = (int) ($request->get_param('per_page') ?: Helper::arrayGet($cached, 'meta.per_page', 10));
        $total = $this->insightReviewCount($request['product_id']);
        $expected = $perPage > 0 ? \min($total, $perPage) : $total;
        return \count($cached['reviews']) === $expected;
    }
    private function cachedPageSizeMatches($cached, $request) : bool
    {
        $requested = (int) $request->get_param('per_page');
        if ($requested <= 0) {
            return \true;
        }
        $cachedPerPage = (int) Helper::arrayGet($cached, 'meta.per_page', 0);
        return $cachedPerPage === 0 || $cachedPerPage === $requested;
    }
    public function is_valid_data($postMata)
    {
        if (\is_array($postMata)) {
            return \true;
        }
        return \false;
    }
    public function insightDataGetInSaas($request)
    {
        $response = $this->reviewService->getWidgetInsight($request);
        if ($response->getStatusCode() !== Response::HTTP_OK) {
            // The cloud does not know this product (it never reached it): send it once,
            // so the next page view finds it instead of failing on every visit.
            if (\in_array($response->getStatusCode(), [Response::HTTP_NOT_FOUND, Response::HTTP_BAD_REQUEST], \true)) {
                self::requestProductResync((int) $request['product_id']);
            }
            return \false;
        }
        return $response->getApiData();
    }
    /**
     * Queue a live-sync upsert for one product the cloud is missing. At most once per
     * product every 6 hours, so a broken product cannot turn into a request storm.
     */
    public static function requestProductResync(int $productId) : void
    {
        if ($productId <= 0 || !Client::getSync()) {
            return;
        }
        $post = \get_post($productId);
        if (!$post || $post->post_status !== 'publish') {
            return;
        }
        $key = 'rvx_resync_product_' . $productId;
        if (\get_transient($key)) {
            return;
        }
        \set_transient($key, 1, 6 * \HOUR_IN_SECONDS);
        \ReviewX\Sync\Dispatcher::enqueue('Product', $productId, 'upsert', ['post_type' => $post->post_type]);
    }
    public function getWidgetInsight($request)
    {
        // `/storefront/all/insight` is also matched by this route's (?P<product_id>) pattern.
        if ($request['product_id'] === 'all') {
            return $this->getWidgetAllInsightForSite($request);
        }
        try {
            $diffReviewCount = $this->reviewCountDifferent($request["product_id"]);
            if ($diffReviewCount === \true) {
                return ["data" => $this->insightDataelsePart($request)];
            }
            $data = Store::get("{$request["product_id"]}_latest_reviews_insight");
            if ($data) {
                $aggregation = \json_decode($data, \true);
                if (\is_array($aggregation) && isset($aggregation['product']['title']) && \is_string($aggregation['product']['title'])) {
                    $aggregation['product']['title'] = \htmlspecialchars_decode($aggregation['product']['title'], \ENT_QUOTES);
                }
                if (!\is_array($aggregation)) {
                    $modData = $this->productTitleAndDescriptionBackSlashRemove($data);
                    $aggregation = \is_string($modData) ? \json_decode($modData, \true) : null;
                }
                if ($aggregation) {
                    return Helper::rest($aggregation)->success("Success");
                } else {
                    return Helper::rest()->fails("Fails");
                }
            } else {
                // Fetch the latest aggregation data
                return ["data" => $this->insightDataelsePart($request)];
            }
        } catch (Throwable $e) {
            return Helper::rvxApi(["error" => $e->getMessage()])->fails("failed", $e->getCode());
        }
    }
    public function insightDataelsePart($request)
    {
        $latestAggregation = $this->insightDataGetInSaas($request);
        // Check if the data retrieval fails
        if (!$latestAggregation) {
            return Helper::rvxApi(["error" => "Fails"])->fails("failed");
        }
        // Extract 'criteria_stats' from the latest aggregation data (always an array)
        $criteriaStat = Helper::arrayGet($latestAggregation, "criteria_stats");
        // No need to decode since it's always an array, just assign back
        $latestAggregation["criteria_stats"] = $criteriaStat;
        Store::forget("{$request->get_param("product_id")}_latest_reviews_insight");
        // Store the data in post meta as a JSON string
        $latestAggregationJson = \json_encode($latestAggregation, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
        // 7 days, but only seconds while a change is still reaching the cloud (it may not have applied
        // it yet): the cloud pushes the settled figures itself (reviews/product/aggregation/meta) after
        // its own jobs, and a copy of the old ones must not outlive the change by a week.
        Store::set("{$request->get_param("product_id")}_latest_reviews_insight", $latestAggregationJson, Freshness::ttl(604800, Freshness::STOREFRONT));
        return $latestAggregation;
    }
    public function productTitleAndDescriptionBackSlashRemove($data)
    {
        return \is_string($data) ? \preg_replace('/("title":")([^"\\\\]+)\\\\\'/', '$1$2\'', $data) : $data;
    }
    public function reviewCountDifferent($id) : bool
    {
        $wpReview = $this->getOnlyApproveReviewCount($id);
        $saasReview = $this->insightReviewCount($id);
        if ($wpReview > $saasReview) {
            return \true;
        }
        if ($wpReview < $saasReview) {
            return \true;
        }
        return \false;
    }
    public function getOnlyApproveReviewCount($id) : int
    {
        $count = \get_comments(['post_id' => (int) $id, 'status' => 'approve', 'parent' => 0, 'type__in' => ['comment', 'review'], 'count' => \true, 'no_found_rows' => \true, 'update_comment_meta_cache' => \false, 'update_comment_post_cache' => \false]);
        return (int) $count;
    }
    public function insightReviewCount($id) : int
    {
        $data = Store::get("{$id}_latest_reviews_insight");
        if ($data) {
            $reviewAggregation = \is_string($data) ? \json_decode($data, \true) : null;
            return \is_array($reviewAggregation) && isset($reviewAggregation['aggregation']['total_reviews']) ? (int) $reviewAggregation['aggregation']['total_reviews'] : 0;
        }
        return 0;
    }
    /**
     * @param $request
     * @return Response
     */
    public function saveWidgetReviewsForProduct($request)
    {
        try {
            if (!$this->passesRecaptcha($request)) {
                return Helper::rvxApi(['error' => 'recaptcha_failed', 'recaptcha' => \false])->fails(\__('Failed reCAPTCHA validation.', 'reviewx'), 422);
            }
            // Same rules the template used to decide whether to show the form —
            // re-checked here because anyone can POST to this route directly.
            $guard = new StorefrontSubmissionGuard($this->settingService);
            if ($rejected = $guard->validate($request)) {
                return Helper::rvxApi(['error' => $rejected['code']])->fails($rejected['message'], $rejected['status']);
            }
            $guard->normalize($request);
            $response = $this->reviewService->saveWidgetReviewsForProduct($request);
            $this->cacheService->removeCache();
            $this->cacheService->refreshPendingReviewNoticeSummary();
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(["error" => $e->getMessage()])->fails("failed", $e->getCode());
        }
    }
    /**
     * Server-side reCAPTCHA gate for public review submissions. The browser
     * check alone is bypassable — anyone can POST to this route directly.
     */
    private function passesRecaptcha($request) : bool
    {
        $post_type = $request->get_param('post_type') ? \strtolower((string) $request->get_param('post_type')) : 'product';
        $settings = (new SettingService())->getSettingsData($post_type);
        $recaptcha = $settings['setting']['review_settings']['reviews']['recaptcha'] ?? [];
        $type = $recaptcha['type'] ?? 'math';
        if (empty($recaptcha['enabled']) || $type !== 'google') {
            return \true;
        }
        $result = (new GoogleReviewService())->googleRecaptchaVerify(['token' => (string) $request->get_param('recaptcha_token')]);
        return !empty($result['result']);
    }
    /**
     * @param $request
     * @return Response
     */
    public function requestReviewEmailAttachment($request) : Response
    {
        try {
            $data = $this->reviewService->requestReviewEmailAttachment($request);
            return Helper::rvxApi(["reviews" => $data])->success("Review Successfully sent", 200);
        } catch (Throwable $e) {
            return Helper::rvxApi(["error" => $e->getMessage()])->fails("failed", $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function likeDislikePreference($request)
    {
        try {
            $response = $this->reviewService->likeDIslikePreference($request->get_params());
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(["error" => $e->getMessage()])->fails("failed", $e->getCode());
        }
    }
    public function singleActionProductMata($request)
    {
        $reviewData = Helper::arrayGet($request->get_params(), "review");
        $aggregationData = Helper::arrayGet($request->get_params(), "aggregation");
        $productId = Helper::arrayGet($aggregationData, "product_wp_id");
        if (!$productId) {
            return Helper::rest()->fails("Missing product_wp_id", 422);
        }
        $this->storeReviewMeta($productId, $reviewData);
        $this->storeAggregationMeta($productId, $aggregationData);
        return Helper::rest()->success("Success");
    }
    public function storeReviewMeta($productId, $payload)
    {
        $reviewAndMeta = ["reviews" => Helper::arrayGet($payload, "reviews"), "meta" => Helper::arrayGet($payload, "meta")];
        // Sent by the cloud after its jobs have run: settled, so kept for the full hour
        $this->reviewService->postMetaReviewInsert($productId, $reviewAndMeta, \true);
    }
    public function storeAggregationMeta($productId, $payload)
    {
        // Transients are stored as-is by WordPress (no unslash on read), so slashing here
        // put literal backslashes into the cached product title/criteria labels.
        $aggregation_data = \json_encode(Helper::arrayGet($payload, "meta"), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
        Store::set("{$productId}_latest_reviews_insight", $aggregation_data, 604800);
        // Expires in 7 days
    }
    public function reviewRequestStoreItem($request)
    {
        try {
            $review = $this->reviewService->reviewRequestStoreItem($request->get_params());
            return $review;
            //            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(["error" => $e->getMessage()])->fails("failed", $e->getCode());
        }
    }
    public function thanksMessage($request)
    {
        try {
            $response = $this->reviewService->thanksMessage($request);
            return $response;
        } catch (Throwable $e) {
            return Helper::rvxApi(["error" => $e->getMessage()])->fails("failed", $e->getCode());
        }
    }
    public function getSpecificReviewItem($request)
    {
        try {
            $defferentIds = $this->cacheService->clearShortcodesCache(\get_option('_rvx_reviews_ids'), $request->get_params());
            if ($defferentIds == \false) {
                Store::forget('shortcode_transient', Store::SITEWIDE);
            }
            $transient_key = 'shortcode_transient';
            $resp = Store::get($transient_key, Store::SITEWIDE);
            if ($resp !== \false) {
                $data = $this->decorateReviewProducts(['reviews' => $resp['reviews'], 'meta' => $resp['meta']]);
                return Helper::rest($data)->success("Success (from transient)");
            } else {
                $response = $this->reviewService->getSpecificReviewItem($request);
                $api_data = $response->getApiData();
                Store::set($transient_key, $api_data, 12 * \HOUR_IN_SECONDS, Store::SITEWIDE);
                \update_option('_rvx_reviews_ids', $request->get_params());
                return $this->decoratedSaasResponse($response);
            }
        } catch (Throwable $e) {
            return Helper::rvxApi(["error" => $e->getMessage()])->fails("Specific Review Item Fails", $e->getCode());
        }
    }
    /**
     * Who is the caller (cookie + nonce) and may they review the given product?
     *
     * Storefront markup carries no user-specific state that could go stale in a
     * page cache; members ask here at runtime instead. Guests get isLoggedIn=false.
     */
    public function session($request)
    {
        $user = Helper::getWpCurrentUser();
        $loggedIn = \is_user_logged_in() && $user;
        $data = ['isLoggedIn' => (bool) $loggedIn, 'id' => $loggedIn ? (int) $user->ID : 0, 'name' => $loggedIn && $user->display_name ? $user->display_name : '', 'email' => $loggedIn && $user->user_email ? $user->user_email : ''];
        $productId = \absint($request->get_param('product_id'));
        if ($productId > 0) {
            $eligibility = (new StorefrontSubmissionGuard())->eligibility($productId);
            $data['canReview'] = (bool) ($eligibility['can_review'] ?? \false);
            $data['reason'] = $eligibility['reason'] ?? null;
        }
        return Helper::rest($data)->success('Success');
    }
    public function getLocalSettings($request)
    {
        // Get API param
        $post_type = $request->get_param('cpt_type') ? \strtolower($request->get_param('cpt_type')) : 'product';
        $settings_data = (new SettingService())->getSettingsData($post_type);
        $data = \is_array($settings_data) ? $settings_data : [];
        if ($data) {
            // Public endpoint: the browser only needs the site key + version.
            // The secret must never leave the server.
            unset($data['setting']['security_settings']['google_recaptcha']['secret_key']);
            return Helper::rest($data)->success("Success");
        } else {
            // Public route: refetch from the cloud at most every 10 minutes, not on every
            // visitor request while the local copy is missing.
            $waitKey = 'rvx_local_settings_wait_' . \sanitize_key($post_type);
            if (\get_transient($waitKey)) {
                return Helper::rest([])->success("Success");
            }
            \set_transient($waitKey, 1, 10 * \MINUTE_IN_SECONDS);
            $response = $this->settingService->getLocalSettings($post_type);
            $apiResponse = Helper::getApiResponse($response);
            $review_setting = $apiResponse->data['data']['setting']['review_settings'] ?? [];
            $this->settingService->updateReviewSettings($review_setting, $post_type);
            return $apiResponse;
        }
    }
}
