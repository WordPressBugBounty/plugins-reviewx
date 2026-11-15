<?php

namespace ReviewX\Rest\Controllers;

\defined("ABSPATH") || exit;
use ReviewX\Cache\Freshness;
use ReviewX\Cache\Store;
use Exception;
use Throwable;
use ReviewX\Services\ReviewDuplicateService;
use ReviewX\Services\ReviewOrphanService;
use ReviewX\Services\ReviewService;
use ReviewX\Services\SaasReviewApplyService;
use ReviewX\Utilities\Helper;
use ReviewX\Services\CacheServices;
use ReviewX\WPDrill\Contracts\InvokableContract;
use ReviewX\WPDrill\Response;
class ReviewController implements InvokableContract
{
    /**
     * How long a copy of the cloud's review lists is served. Changes the plugin knows about clear
     * it at once (Cache\Freshness); this is the net for the ones it can not see.
     */
    private const LIST_TTL = 900;
    protected ReviewService $reviewService;
    protected CacheServices $cacheServices;
    protected ReviewDuplicateService $reviewDuplicateService;
    public function __construct()
    {
        $this->reviewService = new ReviewService();
        $this->cacheServices = new CacheServices();
        $this->reviewDuplicateService = new ReviewDuplicateService();
    }
    /**
     * @return void
     */
    public function __invoke()
    {
    }
    private function refreshPendingReviewSummary() : void
    {
        $this->cacheServices->refreshPendingReviewNoticeSummary();
    }
    /**
     * Apply a review mutation that originated in the SaaS dashboard (SaaS -> WP direction).
     *
     * WordPress is what the bulk data sync reads from, so a change made only in SaaS used to
     * be reverted by the next sync. SaaS now pushes each mutation here. Authenticated by
     * AuthSaasMiddleware; deliberately never calls back to SaaS.
     *
     * @param $request
     * @return Response
     */
    public function applyFromSaas($request)
    {
        try {
            $result = (new SaasReviewApplyService())->apply($request->get_params());
            $this->cacheServices->removeCache();
            $this->refreshPendingReviewSummary();
            return Helper::rest($result)->success('Review changes applied');
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review apply failed', $e->getCode());
        }
    }
    /**
     * @return Response
     */
    public function index($request)
    {
        $aggregation = \get_transient('rvx_admin_aggregation');
        if (empty($request->get_params()) && $aggregation && !$this->cacheServices->cloudChangedRecently()) {
            $response = ['aggregations' => $aggregation['aggregations'], 'count' => $aggregation['count'], 'reviews' => $aggregation['reviews'], 'meta' => $aggregation['meta'], 'post_types' => $aggregation['post_types'] ?? []];
            return Helper::rest($this->labelPostTypes($response))->success("Success");
        } else {
            $resp = $this->reviewService->getReviews($request->get_params());
            if ($resp->getStatusCode() === Response::HTTP_OK) {
                // The list response already carries `aggregations`, computed by the cloud
                // with the same self-healing query as the dashboard. A second request to
                // reviews/get/aggregation used to follow here: it always failed with a
                // TypeError on the cloud, and even a success would have been written to
                // `data.data.aggregations`, a key the admin app never reads. One round trip
                // per Reviews page load, for nothing.
                $data = $resp->getApiData();
                $this->aggregationDataStore($data);
                return Helper::rest($this->labelPostTypes($data))->success("Success");
            }
            return Helper::getApiResponse($resp);
        }
    }
    public function aggregationDataStore($data)
    {
        // While a change is settling the cloud may not have applied it yet: serve it, do not keep it.
        if (!Freshness::mayStore(Freshness::REVIEWS)) {
            return;
        }
        \delete_transient('rvx_admin_aggregation');
        \set_transient('rvx_admin_aggregation', $data, self::LIST_TTL);
    }
    public function adminAllReviewSaasCall($data)
    {
        $resp = $this->reviewService->reviewList($data);
        $isVisible = $data['isVisible'] ?? '';
        if ($resp->getStatusCode() === Response::HTTP_OK) {
            $this->storeVisibilityReview($resp->getApiData(), $isVisible);
        }
        return $this->enrichReviewList($resp);
    }
    /**
     * The post type filter's options come from the cloud; WordPress has the proper names
     * ("Posts", "Courses") for the ones registered here.
     */
    private function labelPostTypes(array $data) : array
    {
        if (empty($data['post_types']) || !\is_array($data['post_types'])) {
            return $data;
        }
        foreach ($data['post_types'] as &$type) {
            $object = isset($type['value']) ? \get_post_type_object((string) $type['value']) : null;
            if ($object && !empty($object->labels->name)) {
                $type['label'] = $object->labels->name;
            }
        }
        unset($type);
        return $data;
    }
    private function enrichReviewList($resp)
    {
        if ($resp->getStatusCode() === Response::HTTP_OK) {
            $data = $this->labelPostTypes($resp->getApiData());
            if (isset($data['reviews']) && \is_array($data['reviews'])) {
                foreach ($data['reviews'] as &$review) {
                    if (isset($review['wp_post_id'])) {
                        $review['post_type'] = \get_post_type($review['wp_post_id']);
                    }
                }
                return Helper::rest($data)->success($resp->autoParse()['message'] ?? '', $resp->getStatusCode());
            }
        }
        return Helper::getApiResponse($resp);
    }
    public function reviewList($request)
    {
        try {
            // A change is still reaching the cloud: show what it says now and keep nothing, so the
            // first copy made afterwards is made from settled data (see Cache\Freshness). This is
            // also what every branch below ends in when it has no copy, minus the three extra
            // cloud calls and the count queries it makes first.
            if ($this->cacheServices->cloudChangedRecently()) {
                return $this->enrichReviewList($this->reviewService->reviewList($request->get_params()));
            }
            $differentReview = $this->cacheServices->makeSaaSCallDecision();
            $this->visibilityPaginationSaasCall($request, $differentReview);
            $isVisible = $request->get_params()['isVisible'] ?? '';
            $transientKeys = ['published' => 'rvx_review_approve_data', 'pending' => 'rvx_review_pending_data', 'spam' => 'rvx_review_spam_data', 'trash' => 'rvx_review_trash_data'];
            if (\array_key_exists($isVisible, $transientKeys)) {
                $approve = \get_transient($transientKeys[$isVisible]);
                $params = $request->get_params();
                // Any filter (the post type too) skips the cached unfiltered tab.
                $filterParams = ['page', 'rating', 'date', 'reviewer', 'search', 'product', 'category', 'post_type', 'oldest_first', 'newest_first'];
                if (\array_intersect_key(\array_flip($filterParams), $params)) {
                    $resp = $this->reviewService->reviewList($params);
                    return $this->enrichReviewList($resp);
                } elseif ($approve && !$this->cacheServices->cloudChangedRecently()) {
                    $response = ['count' => $approve['count'], 'reviews' => $approve['reviews'], 'meta' => $approve['meta'], 'post_types' => $approve['post_types'] ?? []];
                    return Helper::rest($this->labelPostTypes($response))->success("Success");
                } else {
                    $this->adminAllReviewSaasCall($params);
                }
            }
            if (empty($request->get_params())) {
                $data = \get_transient('rvx_reviews_data_list');
                if ($data && !$this->cacheServices->cloudChangedRecently()) {
                    $response = ['count' => $data['count'], 'reviews' => $data['reviews'], 'meta' => $data['meta'], 'post_types' => $data['post_types'] ?? []];
                    return Helper::rest($this->labelPostTypes($response))->success("Success");
                } else {
                    $resp = $this->reviewService->reviewList($request->get_params());
                    if ($resp->getStatusCode() === Response::HTTP_OK && empty($request->get_params())) {
                        $this->reviewListStoreInDB($resp->getApiData());
                    }
                    return $this->enrichReviewList($resp);
                }
            } else {
                $resp = $this->reviewService->reviewList($request->get_params());
                return $this->enrichReviewList($resp);
            }
        } catch (Exception $e) {
            // Silently handle exception for production
        }
    }
    public function visibilityPaginationSaasCall($request, $differentReview)
    {
        if ($differentReview === \true) {
            $this->adminAllReviewSaasCall($request->get_params());
        }
    }
    public function reviewListStoreInDB($reviewData)
    {
        if (!Freshness::mayStore(Freshness::REVIEWS)) {
            return;
        }
        \delete_transient('rvx_reviews_data_list');
        \set_transient('rvx_reviews_data_list', $reviewData, self::LIST_TTL);
    }
    public function storeVisibilityReview($data, $visibility)
    {
        if (!Freshness::mayStore(Freshness::REVIEWS)) {
            return;
        }
        if ($visibility === 'published') {
            \delete_transient('rvx_review_approve_data');
            \set_transient('rvx_review_approve_data', $data, self::LIST_TTL);
        }
        if ($visibility === 'pending') {
            \delete_transient('rvx_review_pending_data');
            \set_transient('rvx_review_pending_data', $data, self::LIST_TTL);
        }
        if ($visibility === 'spam') {
            \delete_transient('rvx_review_spam_data');
            \set_transient('rvx_review_spam_data', $data, self::LIST_TTL);
        }
        if ($visibility === 'trash') {
            \delete_transient('rvx_review_trash_data');
            \set_transient('rvx_review_trash_data', $data, self::LIST_TTL);
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function show($request)
    {
        $resp = $this->reviewService->getReview($request);
        return Helper::getApiResponse($resp);
    }
    /**
     * @param $request
     * @return Response
     */
    public function store($request)
    {
        try {
            // Temporarily disable comment notification emails
            \remove_action('comment_post', 'wp_notify_postauthor');
            \add_filter('comments_notify', '__return_false');
            $resp = $this->reviewService->createReview($request);
            // Re-enable the comment notification emails
            \add_action('comment_post', 'wp_notify_postauthor');
            \remove_filter('comments_notify', '__return_false');
            // Clear caches
            $this->cacheServices->removeCache();
            $postId = $request->get_param('wp_post_id');
            if ($postId) {
                $this->cacheServices->removeProductCache($postId);
            }
            $this->refreshPendingReviewSummary();
            return Helper::getApiResponse($resp);
        } catch (Exception $e) {
            // Re-enable the comment notification emails in case of error
            \add_action('comment_post', 'wp_notify_postauthor');
            \remove_filter('comments_notify', '__return_false');
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Not Create', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function update($request)
    {
        try {
            $resp = $this->reviewService->updateReview($request);
            if ($resp === \true) {
                // 1. Clear site-wide generic caches
                $this->cacheServices->removeCache();
                // 2. Clear product-specific caches (Insight & Latest Reviews)
                $postId = $request->get_param('wp_post_id');
                if ($postId) {
                    Store::forget("{$postId}_latest_reviews_insight");
                    Store::forget("{$postId}_latest_reviews");
                }
                $this->refreshPendingReviewSummary();
                return Helper::rest([])->success('Review updated successfully');
            }
            if ($resp === \false) {
                return Helper::rest([])->fails('Review Update Failed');
            }
            if (\is_object($resp) && \method_exists($resp, 'getStatusCode') && $resp->getStatusCode() >= 200 && $resp->getStatusCode() < 300) {
                // 1. Clear site-wide generic caches
                $this->cacheServices->removeCache();
                // 2. Clear product-specific caches (Insight & Latest Reviews)
                $postId = $request->get_param('wp_post_id');
                if ($postId) {
                    Store::forget("{$postId}_latest_reviews_insight");
                    Store::forget("{$postId}_latest_reviews");
                }
                $this->refreshPendingReviewSummary();
            }
            return Helper::getApiResponse($resp);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Update Failed', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function delete($request)
    {
        try {
            $resp = $this->reviewService->deleteReview($request);
            $this->cacheServices->removeCache();
            $this->refreshPendingReviewSummary();
            return $resp;
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Visibility Change', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function restoreReview($request)
    {
        try {
            $response = $this->reviewService->restoreReview($request);
            $this->cacheServices->removeCache();
            $this->refreshPendingReviewSummary();
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Visibility Change', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function verify($request)
    {
        try {
            $resp = $this->reviewService->isVerify($request);
            $this->cacheServices->removeCache();
            // isVerify() hands back the Cloud's response object (or false when the review is
            // not here). Returned as is, WordPress serialised it to an empty {}, so a caller
            // could not tell success from failure.
            if ($resp === \false) {
                return Helper::rest([])->fails('Review not found');
            }
            return Helper::saasResponse($resp);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Visibility Not Change', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function visibility($request)
    {
        try {
            $response = $this->reviewService->isvisibility($request);
            $this->cacheServices->removeCache();
            $this->refreshPendingReviewSummary();
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Visibility Not Change', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function updateReqEmail($request)
    {
        try {
            $resp = $this->reviewService->updateReqEmail($request);
            $this->cacheServices->removeCache();
            return $resp;
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Bulk Fails', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function replies($request)
    {
        try {
            $resp = $this->reviewService->reviewReplies($request);
            $this->cacheServices->removeCache();
            return $resp;
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Reply Fails', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function repliesUpdate($request)
    {
        try {
            $resp = $this->reviewService->reviewRepliesUpdate($request);
            $this->cacheServices->removeCache();
            return Helper::rvxApi($resp)->success('Review Reply Updated');
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Reply Updated Fails', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function replyDelete($request)
    {
        try {
            // reviewRepliesDelete() already returns a finished REST response; passing it
            // through getApiResponse() (meant for raw cloud responses) called autoParse()
            // on it, so every deletion reported an error although it had succeeded.
            $resp = $this->reviewService->reviewRepliesDelete($request);
            $this->cacheServices->removeCache();
            return $resp;
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Bulk Fails', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function aiReview($request)
    {
        try {
            // Temporarily disable comment notification emails
            \remove_action('comment_post', 'wp_notify_postauthor');
            \add_filter('comments_notify', '__return_false');
            $resp = $this->reviewService->aiReview($request);
            // Re-enable the comment notification emails
            \add_action('comment_post', 'wp_notify_postauthor');
            \remove_filter('comments_notify', '__return_false');
            $this->refreshPendingReviewSummary();
            return Helper::getApiResponse($resp);
        } catch (Throwable $e) {
            // Re-enable the comment notification emails in case of error
            \add_action('comment_post', 'wp_notify_postauthor');
            \remove_filter('comments_notify', '__return_false');
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Bulk Fails', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function aiReviewCount()
    {
        try {
            $resp = $this->reviewService->aiReviewCount();
            return Helper::getApiResponse($resp);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Ai Review Count', $e->getCode());
        }
    }
    public function aggregationMeta($request)
    {
        try {
            // aggregationMeta() already answers with a local REST response; saasResponse()
            // expects a cloud API response and threw on it, so every push reported a failure.
            return $this->reviewService->aggregationMeta($request);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Bulk Fails', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function reviewBulkUpdate($request)
    {
        try {
            $response = $this->reviewService->reviewBulkUpdate($request->get_params());
            $this->cacheServices->removeCache();
            $this->refreshPendingReviewSummary();
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Bulk Fails', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function reviewBulkTrash($request)
    {
        try {
            $response = $this->reviewService->reviewBulkTrash($request->get_params());
            $this->cacheServices->removeCache();
            $this->refreshPendingReviewSummary();
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Bulk Fails', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function reviewBulkSoftDelete($request)
    {
        try {
            $response = $this->reviewService->reviewBulkSoftDelete($request->get_params());
            $this->cacheServices->removeCache();
            $this->refreshPendingReviewSummary();
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Bulk Delete Fails', $e->getCode());
        }
    }
    public function reviewEmptyTrash($request)
    {
        try {
            $response = $this->reviewService->reviewEmptyTrash($request->get_params());
            $this->cacheServices->removeCache();
            $this->refreshPendingReviewSummary();
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Empty Fails', $e->getCode());
        }
    }
    /**
     * Approve every pending review of the store in one go (the "Approve all" button on the
     * Pending tab).
     */
    public function reviewApproveAll($request)
    {
        try {
            $result = $this->reviewService->reviewApproveAll();
            $this->cacheServices->removeCache();
            $this->refreshPendingReviewSummary();
            if ($result['response'] !== null) {
                $status = $result['response']->getStatusCode();
                if ($status < 200 || $status >= 300) {
                    return Helper::saasResponse($result['response']);
                }
            }
            return Helper::rest(['approved_count' => $result['approved']])->success($result['approved'] > 0 ? 'All pending reviews approved successfully.' : 'There are no pending reviews to approve.');
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Approve All Fails', $e->getCode());
        }
    }
    public function reviewEmptySpam($request)
    {
        try {
            $response = $this->reviewService->reviewEmptySpam($request->get_params());
            $this->cacheServices->removeCache();
            $this->refreshPendingReviewSummary();
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Spam Empty Fails', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function restoreTrashItem($request)
    {
        //Bulk trash
        try {
            $response = $this->reviewService->restoreTrashItem($request->get_params());
            $this->cacheServices->removeCache();
            $this->refreshPendingReviewSummary();
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Bulk Fails', $e->getCode());
        }
    }
    /**
     *
     * @return Response
     */
    public function reviewAggregation($request)
    {
        try {
            $resp = $this->reviewService->reviewAggregation($request->get_params());
            // dd($resp->getApiData());
            return Helper::getApiResponse($resp);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Aggregation Fails', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function reviewMoveToTrash($request)
    {
        try {
            $response = $this->reviewService->reviewMoveToTrash($request->get_params());
            $this->cacheServices->removeCache();
            $this->refreshPendingReviewSummary();
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Review Move to trash Fails', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function highlight($request)
    {
        try {
            $response = $this->reviewService->highlight($request->get_params());
            $this->cacheServices->removeCache();
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails(\__('Review Highlight', 'reviewx'), $e->getCode());
        }
    }
    public function bulkTenReviews($request)
    {
        try {
            $response = $this->reviewService->bulkTenReviews($request->get_params());
            $this->cacheServices->removeCache();
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails(\__('Latest ten reviews fails', 'reviewx'), $e->getCode());
        }
    }
    public function bulkActionProductMeta($request)
    {
        try {
            // The cloud sends one entry per product it touched. Only the first one used to be read
            // (the return sat inside the loop), so every other product of a bulk action kept its old
            // reviews on the storefront; and the copy that was written was a JSON string, which the
            // storefront treats as no copy at all. Same shape as singleActionProductMata stores.
            foreach ($request->get_params() as $item) {
                $productId = Helper::arrayGet($item, 'product_wp_id');
                if (!$productId) {
                    continue;
                }
                $this->reviewService->postMetaReviewInsert($productId, ['reviews' => Helper::arrayGet($item, 'reviews'), 'meta' => Helper::arrayGet($item, 'meta')], \true);
            }
            return Helper::rest()->success("Success");
        } catch (Exception $e) {
            return Helper::rest($e->getMessage())->fails("Fail");
        }
    }
    /**
     *
     * @return Response
     */
    public function reviewListMultiCriteria()
    {
        $resp = $this->reviewService->reviewListMultiCriteria();
        return Helper::getApiResponse($resp);
    }
    public function duplicateReviewList()
    {
        $response = $this->reviewDuplicateService->getDuplicateReviewGroups();
        return Helper::rest($response)->success(\__('Duplicate review report loaded successfully.', 'reviewx'));
    }
    public function scanDuplicateReviews()
    {
        try {
            $response = $this->reviewDuplicateService->scanDuplicateReviewGroups();
            return Helper::rest($response)->success(\__('Duplicate review scan completed successfully.', 'reviewx'));
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Duplicate Review Scan Failed', $e->getCode());
        }
    }
    public function removeDuplicateReviews($request)
    {
        try {
            $groupKeys = $request->get_param('group_keys');
            $response = $this->reviewDuplicateService->removeDuplicateReviews(\is_array($groupKeys) ? $groupKeys : []);
            return Helper::rest($response)->success($response['message'] ?? \__('Duplicate reviews removed successfully.', 'reviewx'));
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Duplicate Review Removal Failed', $e->getCode());
        }
    }
    public function orphanReviewList()
    {
        return Helper::rest((new ReviewOrphanService())->getReport())->success(\__('Orphan review report loaded successfully.', 'reviewx'));
    }
    public function scanOrphanReviews()
    {
        try {
            $response = (new ReviewOrphanService())->scan();
            return Helper::rest($response)->success(\__('Orphan review scan completed successfully.', 'reviewx'));
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails($e->getMessage(), $e->getCode() ?: 500);
        }
    }
    public function removeOrphanReviews($request)
    {
        try {
            $wpIds = $request->get_param('wp_ids');
            $response = (new ReviewOrphanService())->remove(\is_array($wpIds) ? $wpIds : []);
            return Helper::rest($response)->success($response['message']);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails($e->getMessage(), $e->getCode() ?: 500);
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function getSingleProductAllReviews($request)
    {
        try {
            $resp = $this->reviewService->getSingleProductAllReviews($request);
            return Helper::getApiResponse($resp);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('failed', $e->getCode());
        }
    }
}
