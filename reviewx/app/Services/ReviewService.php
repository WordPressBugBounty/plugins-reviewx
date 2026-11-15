<?php

namespace ReviewX\Services;

\defined('ABSPATH') || exit;
use ReviewX\Cache\Store;
use ReviewX\Sync\WpWrite;
use Exception;
use ReviewX\Api\ReviewsApi;
use ReviewX\Enum\ReviewStatusEnum;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Helper;
use ReviewX\Utilities\TransactionManager;
use ReviewX\Utilities\UploadMimeSupport;
use ReviewX\Utilities\SvgSanitizer;
use ReviewX\WPDrill\Response;
class ReviewService extends \ReviewX\Services\Service
{
    protected static int $skipDeletedCommentSync = 0;
    protected ReviewsApi $reviewApi;
    public function __construct()
    {
        $this->reviewApi = new ReviewsApi();
    }
    public static function withDeletedCommentSyncSuspended(callable $callback)
    {
        self::$skipDeletedCommentSync++;
        try {
            return $callback();
        } finally {
            self::$skipDeletedCommentSync = \max(0, self::$skipDeletedCommentSync - 1);
        }
    }
    public static function shouldSkipDeletedCommentSync() : bool
    {
        return self::$skipDeletedCommentSync > 0;
    }
    public function getReviews($data)
    {
        $query = \http_build_query($data);
        return (new ReviewsApi())->getReviews($query);
    }
    public function reviewList($data)
    {
        $query = \http_build_query($data);
        return (new ReviewsApi())->reviewList($query);
    }
    public function createReview($request)
    {
        $createdId = 0;
        try {
            $response = TransactionManager::run(function () use($request, &$createdId) {
                $wpCommentData = $this->prepareWpCommentData($request);
                $commentId = $this->storeReviewMeta($request, $wpCommentData);
                $createdId = (int) $commentId;
                return $commentId;
            }, function ($commentId) use($request) {
                $appReviewData = $this->prepareAppReviewData($request->get_params(), $commentId);
                // Ensure SaaS payload rating equals the exact value stored in WP DB
                $storedRating = \get_comment_meta($commentId, 'rating', \true);
                $appReviewData['rating'] = \is_numeric($storedRating) ? (float) \round($storedRating, 2) : (float) 0.0;
                return $this->reviewApi->create($appReviewData);
            });
        } catch (\Throwable $e) {
            $this->forgetRolledBackReview($createdId, $request->get_param('wp_post_id'));
            throw $e;
        }
        $status = \is_object($response) && \method_exists($response, 'getStatusCode') ? (int) $response->getStatusCode() : 0;
        if ($status < 200 || $status >= 300) {
            $this->forgetRolledBackReview($createdId, $request->get_param('wp_post_id'));
        }
        return $response;
    }
    /**
     * After a rolled-back create: the comment is gone from the database but still in the object
     * cache, and the post's count and rating were refreshed with it. Drop both.
     */
    private function forgetRolledBackReview(int $commentId, $postId) : void
    {
        if ($commentId > 0) {
            \clean_comment_cache($commentId);
        }
        $postId = (int) $postId;
        if ($postId > 0) {
            \clean_post_cache($postId);
            $this->refreshPostReviewState($postId);
        }
    }
    /**
     * Store review metadata.
     *
     * @param array $request The request data.
     * @param array $wpCommentData The prepared WordPress comment data.
     * @return int The inserted comment ID.
     */
    public function storeReviewMeta($data, array $wpCommentData) : int
    {
        try {
            $files = $data->get_file_params();
            $max_file_size = 100 * 1024 * 1024;
            $attachments = [];
            $uploaded_images = isset($files['attachments']) ? $files['attachments'] : [];
            if ($uploaded_images) {
                foreach ($uploaded_images['size'] as $size) {
                    if ($size > $max_file_size) {
                        throw new Exception(\esc_html__('File size exceeds 100MB limit', 'reviewx'));
                    }
                }
                // SVG only for a live administrator; it is still sanitised below.
                $attachments = $this->fileUpload($uploaded_images, \current_user_can('manage_options'));
            } else {
                $attachments = $data->get_params()['attachments'] ? $data->get_params()['attachments'] : [];
            }
            $criterias = isset($data->get_params()['criterias']) ? $data->get_params()['criterias'] : null;
            $isAllowedMultiCriteria = (new \ReviewX\Services\SettingService())->getReviewSettings(\get_post_type($data->get_params()['wp_post_id']))['reviews']['multicriteria']['enable'] ?? \false;
            // Calculate the average rating
            if ($criterias !== null && $isAllowedMultiCriteria === \true) {
                $wcAverageRating = $this->calculateAverageRating($criterias);
            } else {
                $wcAverageRating = (float) \round($data->get_params()['rating'], 2);
            }
            $product_id = \absint($data->get_params()['wp_post_id'] ?? 0);
            $reviewer_email = \sanitize_text_field($data->get_params()['reviewer_email'] ?? '');
            if (empty($reviewer_email) && \is_user_logged_in()) {
                $reviewer_email = \wp_get_current_user()->user_email;
            }
            // A review added from the admin is verified when the shop owner ticked "Mark as
            // verified", or when the reviewer did buy the product (same rule as the storefront:
            // this product, in an order status enabled under review_eligibility). The tick used
            // to be ignored, so a review added for a non-buyer could never start out verified.
            $is_verified = self::flag($data->get_params()['verified'] ?? \false) || (new \ReviewX\Services\StorefrontSubmissionGuard())->purchaseVerified($product_id, \is_user_logged_in() ? \get_current_user_id() : 0, $reviewer_email) ? 1 : 0;
            $wpCommentData['comment_meta'] = [
                'rvx_title' => \wp_strip_all_tags(\array_key_exists('title', $data->get_params()) ? $data->get_params()['title'] : null),
                // The admin form sends JSON booleans, the storefront sends "true"/"false"
                // strings; a strict === "true" dropped every admin-added review's choice.
                'is_recommended' => self::flag($data->get_params()['is_recommended'] ?? \false) ? 1 : 0,
                'verified' => $is_verified,
                'is_anonymous' => self::flag($data->get_params()['is_anonymous'] ?? \false) ? 1 : 0,
                'rvx_criterias' => $criterias,
                'rating' => $wcAverageRating,
                'rvx_attachments' => $attachments,
                'rvx_review_version' => 'v2',
            ];
            $commentId = WpWrite::insertComment($wpCommentData);
            if (!\is_wp_error($commentId) && $commentId > 0) {
                $this->refreshPostReviewState($wpCommentData['comment_post_ID']);
                return $commentId;
            }
            return 0;
        } catch (Exception $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is not direct output
            throw new Exception(\esc_html__("Review Save field", 'reviewx') . \esc_html($e->getMessage()));
        }
    }
    public function storeReviewMetaFormWidget($data, array $wpCommentData, $file = [])
    {
        try {
            $attachments = !empty($file) ? $file : [];
            $criterias = isset($data->get_params()['criterias']) ? $data->get_params()['criterias'] : null;
            // Calculate the average rating
            $isAllowedMultiCriteria = (new \ReviewX\Services\SettingService())->getReviewSettings(\get_post_type($data->get_params()['wp_post_id']))['reviews']['multicriteria']['enable'] ?? \false;
            if ($criterias !== null && $isAllowedMultiCriteria === \true) {
                $wcAverageRating = $this->calculateAverageRating($criterias);
            } else {
                $wcAverageRating = \round($data->get_params()['rating'], 2);
            }
            $product_id = \absint($data->get_params()['wp_post_id'] ?? 0);
            $reviewer_email = \sanitize_text_field($data->get_params()['reviewer_email'] ?? '');
            if (empty($reviewer_email) && \is_user_logged_in()) {
                $reviewer_email = \wp_get_current_user()->user_email;
            }
            // One definition of "verified" for the badge, the verified-only gate and
            // My Account: bought THIS product in an order status enabled under
            // review_eligibility (StorefrontSubmissionGuard).
            $is_verified = (new \ReviewX\Services\StorefrontSubmissionGuard())->purchaseVerified($product_id, \is_user_logged_in() ? \get_current_user_id() : 0, $reviewer_email) ? 1 : 0;
            $wpCommentData['comment_meta'] = [
                'rvx_title' => \wp_strip_all_tags(\array_key_exists('title', $data->get_params()) ? $data->get_params()['title'] : null),
                // The admin form sends JSON booleans, the storefront sends "true"/"false"
                // strings; a strict === "true" dropped every admin-added review's choice.
                'is_recommended' => self::flag($data->get_params()['is_recommended'] ?? \false) ? 1 : 0,
                'verified' => $is_verified,
                'is_anonymous' => self::flag($data->get_params()['is_anonymous'] ?? \false) ? 1 : 0,
                'rvx_criterias' => $criterias,
                'rating' => $wcAverageRating,
                'rvx_attachments' => $attachments,
                'rvx_review_version' => 'v2',
            ];
            // My Account submissions carry the order they came from so the Orders table
            // can mark the item "Reviewed" (Helper::retrieveReviewId reads rvx_order) and
            // the SaaS side can link the review to the order item.
            $order_id = \absint($data->get_param('order_id') ?? 0);
            $order_item_uid = \sanitize_text_field((string) ($data->get_param('order_item_wp_unique_id') ?? ''));
            if ($order_id > 0) {
                $wpCommentData['comment_meta']['rvx_order'] = $order_id;
            }
            if ($order_item_uid !== '') {
                $wpCommentData['comment_meta']['rvx_comment_order_item'] = $order_item_uid;
            }
            $commentId = WpWrite::insertComment($wpCommentData);
            if (!\is_wp_error($commentId) && $commentId > 0) {
                $this->refreshPostReviewState($wpCommentData['comment_post_ID']);
                return (int) $commentId;
            }
            return 0;
        } catch (Exception $e) {
            // Silence exception log for production
        }
    }
    public function prepareWpCommentData($request) : array
    {
        $data = (array) (new \ReviewX\Services\SettingService())->getReviewSettings(\get_post_type($request['wp_post_id']));
        $review_type = 'review';
        if (\get_post_type($request['wp_post_id']) !== 'product') {
            $review_type = 'comment';
        }
        $default_status = !empty($data['reviews']['auto_approve_reviews']) ? 'approve' : 'hold';
        $status = $this->mapSubmittedStatusToWpCommentStatus(Helper::arrayGet($request->get_params(), 'status'), $default_status);
        // Security: Determine user_id safely.
        // Only allow user_id if the current WP user is logged in; otherwise default to 0.
        $user_id = \is_user_logged_in() ? \get_current_user_id() : 0;
        return [
            'comment_post_ID' => \absint($request['wp_post_id']),
            'comment_content' => \wp_strip_all_tags($request->get_param('feedback')),
            'comment_author' => \sanitize_text_field($request['reviewer_name']),
            'comment_author_email' => \sanitize_text_field($request['reviewer_email']),
            'comment_type' => $review_type,
            // Stored form, NOT the 'approve'/'hold' verbs: wp_update_comment() translates
            // those, but wp_insert_comment() writes the value verbatim and only bumps the
            // post's comment_count when it is exactly 1. Inserting 'approve' therefore left
            // comment_approved = 'approve' in the database, so the review was invisible to
            // every `comment_approved = '1'` query — post comment_count, the rating/count
            // meta, and WordPress's own comment queries all skipped it.
            'comment_approved' => $this->commentApprovedForInsert($status),
            'comment_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '',
            'comment_author_IP' => isset($_SERVER['REMOTE_ADDR']) ? \sanitize_text_field(\wp_unslash($_SERVER['REMOTE_ADDR'])) : '',
            'comment_date_gmt' => \current_time('mysql', 1),
            'user_id' => $user_id,
            'comment_date' => \current_time('mysql', \true),
        ];
    }
    /**
     * Prepare application review data.
     *
     * @param array $request The request data.
     * @param int $commentId The comment ID.
     * @return array The prepared application review data.
     */
    public function prepareAppReviewData(array $payloadData, int $commentId) : array
    {
        $data = [
            'wp_id' => $commentId,
            'product_wp_unique_id' => Client::getUid() . '-' . ($payloadData['wp_post_id'] ?? ''),
            'wp_post_id' => $payloadData['wp_post_id'] ?? null,
            'reviewer_email' => \sanitize_text_field($payloadData['reviewer_email'] ?? ''),
            'reviewer_name' => \sanitize_text_field($payloadData['reviewer_name'] ?? ''),
            'rating' => isset($payloadData['rating']) && \is_numeric($payloadData['rating']) ? (float) \round($payloadData['rating'], 2) : (float) 0.0,
            // Decode entities before handing to SaaS — SaaS escapes on display, so passing
            // encoded text through double-escapes special characters (&amp;#039; etc.).
            'feedback' => \wp_specialchars_decode(\wp_strip_all_tags($payloadData['feedback'] ?? ''), \ENT_QUOTES) ?: null,
            'is_verified' => Helper::arrayGet($payloadData, 'verified'),
            'auto_publish' => Helper::arrayGet($payloadData, 'status'),
            'created_at' => \current_time('mysql', \true),
            'title' => \wp_specialchars_decode(\wp_strip_all_tags($payloadData['title'] ?? ''), \ENT_QUOTES) ?: null,
            'attachments' => isset($payloadData['attachments']) ? $payloadData['attachments'] : [],
        ];
        $data = \array_merge($data, $payloadData);
        // Override verified status from stored comment meta — authoritative over request payload.
        $stored_verified = (int) \get_comment_meta($commentId, 'verified', \true);
        $is_verified = $stored_verified === 1;
        $data['is_verified'] = $is_verified;
        $data['verified'] = $is_verified;
        $criterias = Helper::arrayGet($data, 'criterias');
        if ($criterias) {
            $data['criterias'] = \array_map('intval', $criterias);
        }
        return $data;
    }
    public function aiReviewCount()
    {
        return $this->reviewApi->aiReviewCount();
    }
    /**
     * @param array $uploaded_images $_FILES-style array.
     * @param bool  $allowSvg        True only for trusted admin uploads. Storefront visitors never get SVG.
     */
    public function fileUpload($uploaded_images, bool $allowSvg = \false)
    {
        if (!isset($uploaded_images['name']) || !\is_array($uploaded_images['name'])) {
            return [];
        }
        $uploaded_urls = [];
        foreach ($uploaded_images['name'] as $key => $image_name) {
            $file = ['name' => $uploaded_images['name'][$key], 'type' => $uploaded_images['type'][$key], 'tmp_name' => $uploaded_images['tmp_name'][$key], 'error' => $uploaded_images['error'][$key], 'size' => $uploaded_images['size'][$key]];
            if (!UploadMimeSupport::isAllowedAttachmentFile((string) $file['name'], (string) $file['type'], $allowSvg)) {
                continue;
            }
            $upload = UploadMimeSupport::withAllowedUploads(function () use($file, $allowSvg) {
                return \wp_handle_upload($file, UploadMimeSupport::getWpHandleUploadOverrides([], $allowSvg));
            }, $allowSvg);
            if (!isset($upload['error']) && isset($upload['url'])) {
                // A rolled-back review must not leave this file behind.
                TransactionManager::trackUpload((string) $upload['file']);
                // Sanitize SVG files to prevent Stored XSS.
                $uploadedType = $upload['type'] ?? '';
                if (\strtolower($uploadedType) === 'image/svg+xml' || \preg_match('/\\.svgz?$/i', $upload['file'] ?? '')) {
                    if (!SvgSanitizer::sanitizeFile($upload['file'])) {
                        // SVG could not be sanitized — skip it.
                        // Removes the temp file this request just created; WP_Filesystem is not loaded here.
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
                        @\unlink($upload['file']);
                        continue;
                    }
                }
                $attachment_id = \wp_insert_attachment(['guid' => $upload['url'], 'post_mime_type' => $upload['type'], 'post_title' => \sanitize_file_name($file['name']), 'post_content' => '', 'post_status' => 'publish'], $upload['file']);
                if ($attachment_id && !\is_wp_error($attachment_id)) {
                    TransactionManager::trackUpload((string) $upload['file'], (int) $attachment_id);
                }
                $attachment_data = UploadMimeSupport::generateAttachmentMetadata($attachment_id, $upload['file'], $upload['type'] ?? null);
                if (!empty($attachment_data)) {
                    \wp_update_attachment_metadata($attachment_id, $attachment_data);
                }
                $uploaded_urls[] = \wp_get_attachment_url($attachment_id);
            }
        }
        return $uploaded_urls;
    }
    public function deleteReview($request)
    {
        $wpUniqueId = \sanitize_text_field($request->get_param('wpUniqueId'));
        $review_id = $this->getLastSegment($wpUniqueId);
        // Wrapped so a SaaS failure rolls the WP deletion back. Previously the comment was
        // destroyed in WordPress first and kept deleted even when SaaS refused, leaving the
        // review live on the storefront (which renders from SaaS) with no way to remove it.
        $response = TransactionManager::run(function () use($request, $review_id) {
            if (!\get_comment($review_id)) {
                return \true;
                // already gone in WP; still remove it from SaaS
            }
            return self::withDeletedCommentSyncSuspended(function () use($request) {
                return $this->reviewDelete($request->get_params());
            });
        }, function () use($wpUniqueId, $review_id) {
            $delete_rev = (new ReviewsApi())->deleteReviewData($wpUniqueId);
            if ($this->isSuccessfulResponse($delete_rev)) {
                $this->reviewCacheDelete($review_id);
            }
            return $delete_rev;
        });
        if ($response === \false) {
            return Helper::rest(null)->fails(\esc_html__("Review Delete Fails", "reviewx"));
        }
        return Helper::saasResponse($response);
    }
    public function reviewDelete($data) : bool
    {
        $parts = \explode('-', $data['wpUniqueId']);
        $last_part = \end($parts);
        $comment = \get_comment((int) $last_part);
        if (!$comment) {
            return \false;
        }
        return $this->deleteCommentTreeInWp((int) $last_part);
    }
    public function restoreReview($request)
    {
        $wpUniqueId = \sanitize_text_field($request->get_param('wpUniqueId'));
        $status = $request->get_param('status');
        return TransactionManager::run(function () use($wpUniqueId, $status) {
            if (!$this->restoreTrashToStatus($wpUniqueId, $status)) {
                throw new Exception(\esc_html__('Review restore failed in WordPress', 'reviewx'));
            }
            return $this->resolveReviewStatusCode($status);
        }, function ($resolvedStatus) use($wpUniqueId) {
            $resp = $this->reviewApi->restoreReview($wpUniqueId, $resolvedStatus);
            if ($resp->getStatusCode() === 200) {
                $this->reviewCacheDelete($this->getLastSegment($wpUniqueId));
            }
            return $resp;
        });
    }
    public function restoreTrashToPublish($review_unique_id) : bool
    {
        return $this->restoreTrashToStatus($review_unique_id, null);
    }
    public function restoreTrashToStatus($review_unique_id, $status = null) : bool
    {
        $id = $this->getLastSegment($review_unique_id);
        return $this->restoreCommentFromTrash((int) $id, $status);
    }
    public function getReview($request)
    {
        $wpUniqueId = \sanitize_text_field($request->get_param('wpUniqueId'));
        return (new ReviewsApi())->getReview($wpUniqueId);
    }
    public function restoreTrashItem($data)
    {
        return TransactionManager::run(function () use($data) {
            if (!$this->bulkRestoreTrashItem($data)) {
                throw new Exception(\esc_html__('Bulk review restore failed in WordPress', 'reviewx'));
            }
            return $data;
        }, function ($payload) {
            $response = (new ReviewsApi())->restoreTrashItem($payload);
            if ((int) $response->getStatusCode() === 200) {
                $this->bulkReviewCacheDelete($this->resolveRestoreWpIds($payload));
            }
            return $response;
        });
    }
    public function bulkRestoreTrashItem($data) : bool
    {
        foreach ($this->resolveRestoreWpIds($data) as $id) {
            if (!$this->restoreCommentFromTrash((int) $id, $data['status'] ?? null)) {
                return \false;
            }
        }
        return \true;
    }
    public function isVerify($request)
    {
        $wpUniqueId = $request['wpUniqueId'];
        $status = $request->get_param('status');
        $reviewId = (int) $this->getLastSegment($wpUniqueId);
        // The `verified` flag lives in WP comment meta and the data sync pushes WP's value
        // to SaaS. Updating SaaS alone (the old behaviour) meant the next sync overwrote the
        // change with WP's stale meta, so the badge silently reverted. Write both sides, and
        // roll WP back if SaaS rejects the change.
        return TransactionManager::run(function () use($reviewId, $status) {
            if (!\get_comment($reviewId)) {
                return \false;
            }
            WpWrite::updateCommentMeta($reviewId, 'verified', \filter_var($status, \FILTER_VALIDATE_BOOLEAN) ? 1 : 0);
            return \true;
        }, function () use($status, $wpUniqueId, $reviewId) {
            $response = (new ReviewsApi())->verifyReview($status, $wpUniqueId);
            if ($this->isSuccessfulResponse($response)) {
                $this->reviewCacheDelete($reviewId);
            }
            return $response;
        });
    }
    public function isvisibility($request)
    {
        return TransactionManager::run(function () use($request) {
            return $this->visibilitySpam($request->get_params());
        }, function () use($request) {
            $wpUniqueId = $request['wpUniqueId'];
            $statusData = ['status' => $request->get_param('status')];
            $resp = $this->reviewApi->visibilityReviewData($statusData, $wpUniqueId);
            if ($resp->getStatusCode() === 200) {
                $this->reviewCacheDelete($this->getLastSegment($wpUniqueId));
            }
            return $resp;
        });
    }
    public function visibilitySpam($data)
    {
        if (ReviewStatusEnum::SPAM === $data['status']) {
            \wp_spam_comment($data['wp_id']);
        }
        if (ReviewStatusEnum::APPROVED === $data['status']) {
            \wp_set_comment_status($data['wp_id'], 'approve');
        }
        if (ReviewStatusEnum::PENDING === $data['status']) {
            \wp_set_comment_status($data['wp_id'], 'hold');
        }
        if (ReviewStatusEnum::TRASH === $data['status']) {
            \wp_trash_comment($data['wp_id']);
        }
        return \true;
    }
    public function updateReqEmail($request)
    {
        $data = [];
        $wpUniqueId = $request['wpUniqueId'];
        $verifyData = (new ReviewsApi())->sendUpdateReviewRequestEmail($data, $wpUniqueId);
        if ($verifyData) {
            return Helper::rest($verifyData()->from('data')->toArray())->success(\esc_html__("Verify", "reviewx"));
        }
        return Helper::rest(null)->fails(\esc_html__('Fail', 'reviewx'));
    }
    public function reviewReplies($request)
    {
        $wpUniqueId = $request['wpUniqueId'];
        $replies = ['reply' => $request['reply'], 'wp_id' => $this->getLastSegment($wpUniqueId)];
        $commentReply = (new ReviewsApi())->commentReply($replies, $wpUniqueId);
        // A Response object is ALWAYS truthy, so the old `if ($commentReply)` reported
        // success for 4xx/5xx too — the owner saw "Reply submitted" while SaaS stored nothing.
        if (!$this->isSuccessfulResponse($commentReply)) {
            return Helper::rest(null)->fails(\esc_html__('Replies Fail', 'reviewx'));
        }
        $this->reviewRepliesForWp($replies);
        $this->reviewCacheDelete($this->getLastSegment($wpUniqueId));
        return Helper::rvxApi(['success' => null])->success(\esc_html__('Reply submitted sucesfully.', 'reviewx'), 200);
    }
    /**
     * True only for a real 2xx SaaS response. Guards against the `if ($response)` pattern,
     * which is always true for a Response object regardless of the status code.
     *
     * @param mixed $response
     * @return bool
     */
    private function isSuccessfulResponse($response) : bool
    {
        if (!\is_object($response) || !\method_exists($response, 'getStatusCode')) {
            return \false;
        }
        $status = (int) $response->getStatusCode();
        return $status >= 200 && $status < 300;
    }
    /**
     * The shop owner's reply lives as a CHILD comment of the review. SaaS keeps only one
     * reply per review, so WP mirrors that: at most one child comment, reused on update.
     *
     * @param int $parentReviewId
     * @return int|null child comment id
     */
    private function findReplyCommentId(int $parentReviewId) : ?int
    {
        $children = \get_comments(['parent' => $parentReviewId, 'status' => 'any', 'number' => 1, 'orderby' => 'comment_ID', 'order' => 'ASC', 'fields' => 'ids']);
        return !empty($children) ? (int) $children[0] : null;
    }
    public function reviewCacheDelete($review_id)
    {
        $comment = \get_comment($review_id);
        $post_id = $comment->comment_post_ID ?? null;
        Store::forget("{$post_id}_latest_reviews");
        Store::forget("{$post_id}_latest_reviews_insight");
    }
    public function bulkReviewCacheDelete($review_ids)
    {
        if (empty($review_ids)) {
            return;
        }
        $post_ids = [];
        foreach ($review_ids as $id) {
            $comment = \get_comment($id);
            if ($comment && $comment->comment_post_ID) {
                $post_ids[] = $comment->comment_post_ID;
            }
        }
        $post_ids = \array_unique($post_ids);
        foreach ($post_ids as $post_id) {
            Store::forget("{$post_id}_latest_reviews");
            Store::forget("{$post_id}_latest_reviews_insight");
        }
    }
    public function reviewRepliesForWp($replies)
    {
        $parentReviewId = $replies['wp_id'];
        $parent_comment = \get_comment($parentReviewId);
        if (!$parent_comment) {
            return \false;
        }
        if ($parent_comment->comment_parent != 0) {
            return \false;
        }
        $replyData = $this->prepareDataForReply($parent_comment, $replies, $parentReviewId);
        // Reuse the existing reply comment when there is one. SaaS stores a single reply per
        // review, so blindly inserting again stacked duplicate replies under the review in
        // WordPress every time the owner edited/re-sent it.
        $existingReplyId = $this->findReplyCommentId((int) $parentReviewId);
        if ($existingReplyId) {
            WpWrite::updateComment(['comment_ID' => $existingReplyId, 'comment_content' => $replyData['comment_content'], 'comment_date' => $replyData['comment_date'], 'comment_date_gmt' => $replyData['comment_date_gmt']]);
            return \true;
        }
        WpWrite::insertComment($replyData);
        return \true;
    }
    public function prepareDataForReply($parent_comment, $replies, $parentReviewId)
    {
        return ['comment_post_ID' => $parent_comment->comment_post_ID, 'comment_author' => $parent_comment->comment_author, 'comment_author_email' => $parent_comment->comment_author_email, 'comment_author_url' => '', 'comment_content' => $replies['reply'], 'comment_type' => $parent_comment->comment_type, 'comment_parent' => $parentReviewId, 'user_id' => \get_current_user_id(), 'comment_approved' => 1, 'comment_date' => \current_time('mysql'), 'comment_date_gmt' => \current_time('mysql', 1)];
    }
    private function getLastSegment($string)
    {
        if (!\is_string($string) && !\is_numeric($string)) {
            return '';
        }
        $string = (string) $string;
        $lastHyphenPos = \strrpos($string, '-');
        if ($lastHyphenPos === \false) {
            return $string;
        }
        return \substr($string, $lastHyphenPos + 1);
    }
    private function resolveRestoreCommentStatus($status) : string
    {
        if ($status === 1 || $status === '1' || $status == 'approve' || $status == ReviewStatusEnum::APPROVED) {
            return 'approve';
        }
        if ($status === 0 || $status === '0' || $status == 'hold' || $status == 'unapproved' || $status == 'pending' || $status == ReviewStatusEnum::PENDING || $status == ReviewStatusEnum::UNPUBLISHED) {
            return 'hold';
        }
        if ($status == 'spam' || $status == ReviewStatusEnum::SPAM) {
            return 'spam';
        }
        return 'approve';
    }
    private function restoreCommentFromTrash(int $comment_id, $requested_status = null) : bool
    {
        $comment = \get_comment($comment_id);
        if (!$comment) {
            return \false;
        }
        $status = $requested_status;
        if ($status === null || $status === '') {
            $status = \get_comment_meta($comment_id, '_wp_trash_meta_status', \true);
        }
        $target_status = $this->resolveRestoreCommentStatus($status);
        $current_status = $this->normalizeCommentApprovedStatus($comment->comment_approved ?? '');
        if ($current_status === 'trash') {
            $untrashed = \wp_untrash_comment($comment_id);
            if ($untrashed === \false) {
                $this->clearTrashCommentMeta($comment_id);
            }
        }
        $comment = \get_comment($comment_id);
        if (!$comment) {
            return \false;
        }
        if ($this->normalizeCommentApprovedStatus($comment->comment_approved ?? '') === 'trash') {
            $this->clearTrashCommentMeta($comment_id);
        }
        // wp_untrash_comment() usually puts the comment back in its previous status, so the
        // row already matches the target. wp_set_comment_status() updates no rows then and
        // returns false, which used to be reported as a failed restore even though the
        // review was back. Only ask for the change when it is actually needed.
        $restored_status = $this->normalizeCommentApprovedStatus($comment->comment_approved ?? '');
        if ($restored_status !== $target_status && \wp_set_comment_status($comment_id, $target_status) === \false) {
            return \false;
        }
        \clean_comment_cache($comment_id);
        $updated_comment = \get_comment($comment_id);
        return $updated_comment instanceof \WP_Comment && $this->normalizeCommentApprovedStatus($updated_comment->comment_approved ?? '') === $target_status;
    }
    private function resolveReviewStatusCode($status) : ?int
    {
        if ($status === null || $status === '') {
            return null;
        }
        if ($status === ReviewStatusEnum::APPROVED || $status === 'approve' || $status === 'approved' || $status === 'publish' || $status === 'published' || $status === 1 || $status === '1') {
            return ReviewStatusEnum::APPROVED;
        }
        if ($status === ReviewStatusEnum::PENDING || $status === ReviewStatusEnum::UNPUBLISHED || $status === 'hold' || $status === 'pending' || $status === 'unapproved' || $status === 0 || $status === '0') {
            return ReviewStatusEnum::PENDING;
        }
        if ($status === ReviewStatusEnum::SPAM || $status === 'spam') {
            return ReviewStatusEnum::SPAM;
        }
        return null;
    }
    private function clearTrashCommentMeta(int $comment_id) : void
    {
        \delete_comment_meta($comment_id, '_wp_trash_meta_status');
        \delete_comment_meta($comment_id, '_wp_trash_meta_time');
    }
    private function normalizeCommentApprovedStatus($status) : string
    {
        if ($status === 1 || $status === '1' || $status === 'approve' || $status === 'approved') {
            return 'approve';
        }
        if ($status === 0 || $status === '0' || $status === 'hold' || $status === 'unapproved') {
            return 'hold';
        }
        if ($status === 'spam') {
            return 'spam';
        }
        if ($status === 'trash') {
            return 'trash';
        }
        return (string) $status;
    }
    /**
     * Bring every cached/derived value for a post back in line after its reviews change.
     *
     * Called after each review insert. wp_update_comment_count() is explicit here because
     * WordPress only refreshes the count itself when a comment is inserted already approved,
     * so anything held for moderation and approved later, or inserted through a path that
     * bypassed that branch, left the product/post showing a stale review count. The per-post
     * transients are what the storefront reads, and CacheServices::removeCache() only clears
     * the global ones — so a newly submitted review stayed invisible until they expired.
     *
     * @param int|string $post_id
     * @return void
     */
    public function refreshPostReviewState($post_id) : void
    {
        $post_id = (int) $post_id;
        if (!$post_id) {
            return;
        }
        \wp_update_comment_count($post_id);
        \ReviewX\CPT\CptAverageRating::update_average_rating($post_id);
        Store::forget("{$post_id}_latest_reviews");
        Store::forget("{$post_id}_latest_reviews_insight");
        // Site-wide lists/insight (shortcodes, blocks) include this post's reviews too.
        Store::flush(Store::SITEWIDE);
        // Page caches: the product page carries the theme's star rating and the
        // widget config; shortcode pages and My Account carry the review itself.
        \ReviewX\Cache\Purger::post($post_id);
        \ReviewX\Cache\ShortcodePages::purge();
    }
    /**
     * Translate the 'approve'/'hold' verbs into the value WordPress actually STORES in
     * comment_approved.
     *
     * wp_update_comment() does this translation internally; wp_insert_comment() does not —
     * it writes whatever it is given and only calls wp_update_comment_count() when the value
     * is exactly 1. Everything that reads reviews (post comment_count, the rating/count meta,
     * WP_Comment_Query, the sync's status mapping) matches on '1', so an unnormalised
     * 'approve' silently produced a review that existed but counted nowhere.
     *
     * @param string $status 'approve' | 'hold' | 'spam' | 'trash'
     * @return int|string
     */
    private function commentApprovedForInsert(string $status)
    {
        switch ($status) {
            case 'approve':
            case 'approved':
            case '1':
                return 1;
            case 'spam':
                return 'spam';
            case 'trash':
                return 'trash';
            default:
                return 0;
        }
    }
    private function mapSubmittedStatusToWpCommentStatus($status, string $fallbackStatus = 'approve') : string
    {
        if ($status === null || $status === '') {
            return $fallbackStatus;
        }
        if (\is_bool($status)) {
            return $status ? 'approve' : 'hold';
        }
        if (\is_numeric($status)) {
            $numeric_status = (int) $status;
            switch ($numeric_status) {
                case ReviewStatusEnum::APPROVED:
                    return 'approve';
                case ReviewStatusEnum::UNPUBLISHED:
                case ReviewStatusEnum::PENDING:
                case 0:
                    return 'hold';
                case ReviewStatusEnum::SPAM:
                    return 'spam';
                case ReviewStatusEnum::TRASH:
                    return 'trash';
                default:
                    return $fallbackStatus;
            }
        }
        if (\is_string($status)) {
            $normalized_status = \strtolower(\trim($status));
            switch ($normalized_status) {
                case 'approve':
                case 'approved':
                case 'publish':
                case 'published':
                case '1':
                case 'true':
                    return 'approve';
                case 'hold':
                case 'pending':
                case 'unapproved':
                case 'unpublished':
                case 'draft':
                case '0':
                case 'false':
                    return 'hold';
                case 'spam':
                    return 'spam';
                case 'trash':
                    return 'trash';
                default:
                    return $fallbackStatus;
            }
        }
        return $fallbackStatus;
    }
    private function resolveRestoreWpIds(array $data) : array
    {
        $wp_ids = $data['wp_id'] ?? [];
        if (!empty($wp_ids) && \is_array($wp_ids)) {
            return \array_map('intval', $wp_ids);
        }
        $review_unique_ids = $data['review_wp_unique_ids'] ?? [];
        $resolved_ids = [];
        foreach ((array) $review_unique_ids as $review_unique_id) {
            $resolved_ids[] = (int) $this->getLastSegment((string) $review_unique_id);
        }
        return \array_filter($resolved_ids);
    }
    public function reviewRepliesUpdate($request)
    {
        $wpUniqueId = $request['wpUniqueId'];
        $repliesUpdate = ['reply' => $request['reply']];
        $commentReply = (new ReviewsApi())->updateCommentReply($repliesUpdate, $wpUniqueId);
        if (!$this->isSuccessfulResponse($commentReply)) {
            return Helper::rest(null)->fails(\esc_html__('Update Fail', 'reviewx'));
        }
        $this->reviewRepliesUpdateForWp($wpUniqueId, $repliesUpdate);
        $this->reviewCacheDelete($this->getLastSegment($wpUniqueId));
        return Helper::rest($commentReply()->from('data')->toArray())->success();
    }
    private function reviewRepliesUpdateForWp($wpUniqueId, $repliesUpdate)
    {
        $parentReviewId = (int) $this->getLastSegment($wpUniqueId);
        // The reply is the CHILD comment. This previously wrote to $parentReviewId — the
        // review comment itself — so editing a reply REPLACED the customer's review text
        // with the owner's reply, and the next data sync pushed that corruption to SaaS.
        $replyCommentId = $this->findReplyCommentId($parentReviewId);
        if (!$replyCommentId) {
            // Nothing to edit yet (e.g. reply created before this mirroring existed):
            // create it so WP matches what SaaS now stores.
            return $this->reviewRepliesForWp(['reply' => $repliesUpdate['reply'], 'wp_id' => $parentReviewId]);
        }
        WpWrite::updateComment(['comment_ID' => $replyCommentId, 'comment_content' => $repliesUpdate['reply'], 'comment_date' => \current_time('mysql'), 'comment_date_gmt' => \current_time('mysql', 1)]);
        return \true;
    }
    public function reviewRepliesDelete($request)
    {
        $wpUniqueId = $request['wpUniqueId'];
        $commentReply = (new ReviewsApi())->deleteCommentReply($wpUniqueId);
        if (!$this->isSuccessfulResponse($commentReply)) {
            return Helper::rest(null)->fails(\esc_html__('Delete Fail', 'reviewx'));
        }
        // Remove the reply in WordPress too. Deleting only in SaaS left the reply visible
        // under the review on the storefront forever.
        $parentReviewId = (int) $this->getLastSegment($wpUniqueId);
        $replyCommentId = $this->findReplyCommentId($parentReviewId);
        if ($replyCommentId) {
            self::withDeletedCommentSyncSuspended(function () use($replyCommentId) {
                return \wp_delete_comment($replyCommentId, \true);
            });
        }
        $this->reviewCacheDelete($parentReviewId);
        return Helper::rest($commentReply()->from('data')->toArray())->success();
    }
    public function aiReview($request)
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Raw transaction control
        $wpdb->query('START TRANSACTION');
        try {
            $comment_id = WpWrite::insertComment($this->aiReviewWp($request));
            $reviApp = $this->aiReviewApp($request, $comment_id);
            $reviewApi = new ReviewsApi();
            $res = $reviewApi->aiReview($reviApp);
            $resReviewData = $res->getApiData();
            \wp_update_comment($comment_id, $resReviewData);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Raw transaction control
            $wpdb->query('COMMIT');
            return $res;
        } catch (Exception $e) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Raw transaction control
            $wpdb->query('ROLLBACK');
        }
    }
    public function aggregationMeta($request)
    {
        try {
            foreach ($request->get_params() as $data) {
                $productId = Helper::arrayGet($data, 'product_wp_id');
                if (!$productId) {
                    continue;
                }
                $aggregation_data = \json_encode(Helper::arrayGet($data, "meta"), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
                Store::set("{$productId}_latest_reviews_insight", $aggregation_data, 604800);
                // Expires in 7 days
            }
            return Helper::rest()->success("Success");
        } catch (Exception $e) {
            return Helper::rest(\esc_html($e->getMessage()))->fails(\esc_html__("Fails", "reviewx"));
        }
    }
    public function aiReviewApp($request, $comment_id)
    {
        return ["wp_id" => $comment_id, "product_wp_unique_id" => $request['product_wp_unique_id'], "wp_post_id" => $request['wp_post_id'], "max_reviews" => $request['max_reviews'], "status" => $request['status'], "verified" => $request['verified'], "region" => $request['region'], "religious" => $request['religious'], "gender" => $request['gender']];
    }
    public function aiReviewWp($request)
    {
        $review_type = 'review';
        if (\get_post_type($request['wp_post_id']) !== 'product') {
            $review_type = 'comment';
        }
        return ['comment_post_ID' => \absint($request['product_id']), 'comment_content' => \sanitize_text_field($request['feedback'] ?? ''), 'comment_author' => \sanitize_text_field(\get_userdata(\get_current_user_id())->display_name), 'comment_author_email' => \sanitize_text_field(\get_userdata(\get_current_user_id())->user_email), 'comment_type' => $review_type, 'comment_approved' => \sanitize_text_field($request['status'] ?? ''), 'comment_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '', 'comment_author_IP' => isset($_SERVER['REMOTE_ADDR']) ? \sanitize_text_field(\wp_unslash($_SERVER['REMOTE_ADDR'])) : '', 'comment_date_gmt' => \current_time('mysql', 1), 'comment_date' => \current_time('mysql', \true)];
    }
    public function updateWooReview($updatedData, $wpUpdatedData)
    {
        $wpUniqueId = $updatedData['wp_unique_id'];
        try {
            $reviewApi = new ReviewsApi();
            $res = $reviewApi->updateWooReviewData($updatedData, $wpUniqueId);
            if ($res->getStatusCode() !== Response::HTTP_OK) {
                return ['error' => $res->getStatusCode()];
            }
            return $res;
        } catch (Exception $e) {
            return ["error" => "Review Not updated"];
        }
    }
    /**
     * Read a checkbox-style value from a request: true, 1, "1", "true", "on", "yes" are true;
     * false, 0, "0", "false", "", null are false.
     */
    private static function flag($value) : bool
    {
        return \filter_var($value, \FILTER_VALIDATE_BOOLEAN);
    }
    public function updateReview($request)
    {
        $reviewId = $request->get_param('wp_id');
        $wpUniqueId = $request->get_param('wpUniqueId');
        $feedback = \wp_strip_all_tags($request->get_param('feedback'));
        return TransactionManager::run(function () use($request, $reviewId) {
            $existingReview = \get_comment($reviewId);
            if (!$existingReview) {
                return \false;
            }
            $wpCommentData = $this->prepareUpdateWpComment($request, $existingReview);
            WpWrite::updateComment(['comment_ID' => $reviewId, 'comment_content' => \wp_strip_all_tags($wpCommentData['comment_content']), 'comment_approved' => \sanitize_text_field($wpCommentData['comment_approved']), 'comment_author_email' => \sanitize_text_field($wpCommentData['comment_author_email']), 'comment_author' => \sanitize_text_field($wpCommentData['comment_author'])]);
            $this->reviewCacheDelete($reviewId);
            $this->updateReviewMeta($reviewId, $request);
            // Count as well as rating: an edit can approve/unapprove the review.
            $this->refreshPostReviewState($existingReview->comment_post_ID);
            return \true;
        }, function () use($request, $wpUniqueId) {
            $appReviewData = $this->prepareUpdateAppReview($request->get_params(), $request->get_file_params());
            $response = $this->reviewApi->updateReviewData($appReviewData, $wpUniqueId);
            if (!\is_object($response)) {
                return \false;
            }
            return $response;
        });
    }
    public function updateReviewMeta($reviewId, $data)
    {
        $params = $data->get_params();
        // 1. Title
        if (isset($params['title'])) {
            WpWrite::updateCommentMeta($reviewId, 'rvx_title', \sanitize_text_field($params['title']));
        }
        // 2. Rating & Criterias
        $criterias = $params['criterias'] ?? null;
        if ($criterias !== null) {
            WpWrite::updateCommentMeta($reviewId, 'rvx_criterias', $criterias);
            $wp_post_id = $params['wp_post_id'] ?? \get_comment($reviewId)->comment_post_ID;
            $isAllowedMultiCriteria = (new \ReviewX\Services\SettingService())->getReviewSettings(\get_post_type($wp_post_id))['reviews']['multicriteria']['enable'] ?? \false;
            if ($isAllowedMultiCriteria) {
                $wcAverageRating = $this->calculateAverageRating($criterias);
                WpWrite::updateCommentMeta($reviewId, 'rating', $wcAverageRating);
                WpWrite::updateCommentMeta($reviewId, 'rvx_rating', $wcAverageRating);
            }
        } elseif (isset($params['rating'])) {
            $rating = (float) \round($params['rating'], 2);
            WpWrite::updateCommentMeta($reviewId, 'rating', $rating);
            WpWrite::updateCommentMeta($reviewId, 'rvx_rating', $rating);
        }
        // 3. Flags (Safe updates using filter_var for string booleans)
        // `verified` is the shop owner's decision here, whether or not the reviewer bought the
        // product. This used to be recomputed from the purchase history, so ticking "Mark as
        // verified" for a non-buyer (an admin, a phone order) saved 0 while the admin was told
        // the review was updated, and unticking a buyer's review had no effect either. Only
        // storefront submissions derive the flag from purchases.
        if (\array_key_exists('verified', $params)) {
            WpWrite::updateCommentMeta($reviewId, 'verified', self::flag($params['verified']) ? 1 : 0);
        }
        if (isset($params['is_recommended'])) {
            WpWrite::updateCommentMeta($reviewId, 'is_recommended', \filter_var($params['is_recommended'], \FILTER_VALIDATE_BOOLEAN) ? 1 : 0);
        }
        if (isset($params['is_anonymous'])) {
            WpWrite::updateCommentMeta($reviewId, 'is_anonymous', \filter_var($params['is_anonymous'], \FILTER_VALIDATE_BOOLEAN) ? 1 : 0);
        }
        // 4. Attachments
        if (isset($params['attachments'])) {
            WpWrite::updateCommentMeta($reviewId, 'rvx_attachments', $params['attachments'] ?? []);
        }
    }
    /**
     * Prepare WordPress comment data for updating.
     *
     * @param array $request The request data.
     * @param WP_Comment $existingReview The existing review data.
     * @return array The prepared WordPress comment data.
     */
    public function prepareUpdateWpComment($request, $existingReview)
    {
        return ['comment_content' => \wp_strip_all_tags($request->get_param('feedback') ?? $existingReview->comment_content), 'comment_approved' => $this->mapSubmittedStatusToWpCommentStatus($request->get_param('status'), $this->normalizeCommentApprovedStatus($existingReview->comment_approved ?? '')), 'comment_author_email' => \sanitize_text_field($request['reviewer_email'] ?? $existingReview->comment_author_email), 'comment_author' => \sanitize_text_field($request['reviewer_name'] ?? $existingReview->comment_author)];
    }
    public function prepareUpdateAppReview(array $payloadData, array $files)
    {
        // isset() was true whenever the key was sent, which the edit form always does, so
        // "recommended" could never be turned off from the admin.
        $isRecommended = self::flag($payloadData['is_recommended'] ?? \false);
        // $uploaded_images = $files['attachments'];
        // $uploaded_images = isset($files['attachments']) ? $files['attachments'] : [];
        // $attachments = $this->fileUpload($uploaded_images);
        $criterias = Helper::arrayGet($payloadData, 'criterias');
        $rating = Helper::arrayGet($payloadData, 'rating', null);
        if ($criterias) {
            $wp_post_id = $payloadData['wp_post_id'] ?? null;
            $isAllowedMultiCriteria = $wp_post_id ? (new \ReviewX\Services\SettingService())->getReviewSettings(\get_post_type($wp_post_id))['reviews']['multicriteria']['enable'] ?? \false : \true;
            if ($isAllowedMultiCriteria) {
                $rating = $this->calculateAverageRating($criterias);
            }
        }
        $payloadData['rating'] = $rating ? (float) \round($rating, 2) : (float) 0.0;
        $data = [
            // 'rating' => (int)$payloadData['rating'],
            'feedback' => \wp_strip_all_tags($payloadData['feedback'] ?? ''),
            'title' => \wp_strip_all_tags($payloadData['title'] ?? ''),
            'reviewer_name' => \sanitize_text_field($payloadData['reviewer_name'] ?? ''),
            'reviewer_email' => \sanitize_text_field($payloadData['reviewer_email'] ?? ''),
            'date' => \current_time('mysql', \true),
            'anonymous' => self::flag($payloadData['is_anonymous'] ?? $payloadData['anonymous'] ?? \false),
            'is_anonymous' => self::flag($payloadData['is_anonymous'] ?? $payloadData['anonymous'] ?? \false),
            'is_recommended' => $isRecommended,
            'attachment_access' => isset($payloadData['attachment_access']),
        ];
        // The owner's verified choice, as a real boolean under both names the Cloud reads.
        if (\array_key_exists('verified', $payloadData) || \array_key_exists('is_verified', $payloadData)) {
            $verified = self::flag($payloadData['is_verified'] ?? $payloadData['verified']);
            $data['verified'] = $verified;
            $data['is_verified'] = $verified;
        }
        $data = \array_merge($payloadData, $data);
        $criterias = Helper::arrayGet($payloadData, 'criterias');
        if ($criterias) {
            $payloadData['criterias'] = \array_map('intval', $criterias);
        }
        return $data;
    }
    public function getWidgetReviewsForProduct($request)
    {
        return (new ReviewsApi())->getWidgetReviewsForProductApi($request);
    }
    public function getWidgetAllInsightForSite(string $site_id, ?string $post_type)
    {
        return (new ReviewsApi())->getWidgetAllInsightForSiteApi($site_id, $post_type);
    }
    public function getWidgetAllReviewsForSite($request, $site_id)
    {
        return (new ReviewsApi())->getWidgetAllReviewsForSiteApi($request, $site_id);
    }
    public function getWidgetReviewsListShortcode($request)
    {
        return (new ReviewsApi())->getWidgetReviewsListShortcodeApi($request);
    }
    public function settingMeta($request)
    {
        try {
            $settings = $request->get_param('meta');
            if (\is_array($settings)) {
                (new \ReviewX\Services\SettingService())->updateSettingsData($settings);
            }
            return Helper::rest()->success("Success");
        } catch (Exception $th) {
            return Helper::rest()->fails("Fails");
        }
    }
    public static function getSpecificReviewItem($data)
    {
        $review_ids = $data['review_ids'];
        $uid = Client::getUid();
        $review_wp_unique_ids = \array_map(function ($id) use($uid) {
            return $uid . '-' . $id;
        }, $review_ids);
        $data = [];
        $data['review_wp_unique_ids'] = $review_wp_unique_ids;
        return (new ReviewsApi())->getSpecificReviewItem($uid, $data);
    }
    public function getSingleProductAllReviews($data)
    {
        return (new ReviewsApi())->getSingleProductAllReviews($data);
    }
    public function getWidgetInsight($request)
    {
        return (new ReviewsApi())->getWidgetInsight($request);
    }
    public function reviewBulkUpdate($data)
    {
        return TransactionManager::run(function () use($data) {
            $this->reviewBulkStatusUpdateForWp($data);
            return \true;
        }, function () use($data) {
            $resp = $this->reviewApi->reviewBulkUpdate($data);
            if ($resp->getStatusCode() === 200) {
                $this->bulkReviewCacheDelete($data['wp_id'] ?? []);
            }
            return $resp;
        });
    }
    /**
     * Approve every pending review (WordPress "hold" status), on both ends.
     *
     * @return array{approved:int, response:mixed} `response` is the Cloud answer, null when
     *                                             there was nothing to approve.
     */
    public function reviewApproveAll() : array
    {
        $pending_ids = $this->getManagedReviewCommentIdsByStatus('hold');
        if (empty($pending_ids)) {
            return ['approved' => 0, 'response' => null];
        }
        $response = $this->reviewBulkUpdate(['status' => ReviewStatusEnum::APPROVED, 'wp_id' => $pending_ids]);
        return ['approved' => \count($pending_ids), 'response' => $response];
    }
    public function reviewBulkStatusUpdateForWp($data)
    {
        if (empty($data['wp_id']) || !\is_array($data['wp_id'])) {
            return \false;
        }
        if (ReviewStatusEnum::SPAM === $data['status']) {
            foreach ($data['wp_id'] as $id) {
                \wp_spam_comment($id);
                // Also mark replies as spam
                $replies = \get_comments(['parent' => $id]);
                if (!empty($replies)) {
                    foreach ($replies as $reply) {
                        \wp_spam_comment($reply->comment_ID);
                    }
                }
            }
        }
        if (ReviewStatusEnum::APPROVED === $data['status']) {
            foreach ($data['wp_id'] as $id) {
                \wp_set_comment_status($id, 'approve');
                // Also approve replies
                $replies = \get_comments(['parent' => $id]);
                if (!empty($replies)) {
                    foreach ($replies as $reply) {
                        \wp_set_comment_status($reply->comment_ID, 'approve');
                    }
                }
            }
        }
        if (ReviewStatusEnum::PENDING === $data['status']) {
            foreach ($data['wp_id'] as $id) {
                \wp_set_comment_status($id, 'hold');
                // Also hold replies
                $replies = \get_comments(['parent' => $id]);
                if (!empty($replies)) {
                    foreach ($replies as $reply) {
                        \wp_set_comment_status($reply->comment_ID, 'hold');
                    }
                }
            }
        }
        if (ReviewStatusEnum::TRASH === $data['status']) {
            foreach ($data['wp_id'] as $id) {
                \wp_trash_comment($id);
                // Also trash replies
                $replies = \get_comments(['parent' => $id]);
                if (!empty($replies)) {
                    foreach ($replies as $reply) {
                        \wp_trash_comment($reply->comment_ID);
                    }
                }
            }
        }
    }
    public function reviewBulkTrash($data)
    {
        return TransactionManager::run(function () use($data) {
            $this->bulkTrashInWp($data);
            return \true;
        }, function () use($data) {
            $resp = $this->reviewApi->reviewBulkTrash($data);
            if ($resp->getStatusCode() === 200) {
                $this->bulkReviewCacheDelete($data['wp_id'] ?? []);
            }
            return $resp;
        });
    }
    public function bulkTrashInWp($data)
    {
        if (!\is_array($data) || empty($data['wp_id']) || !\is_array($data['wp_id'])) {
            return \false;
        }
        foreach ($data['wp_id'] as $review_id) {
            \wp_trash_comment($review_id, \true);
            // Also trash replies
            $replies = \get_comments(['parent' => $review_id, 'status' => 'all']);
            if (!empty($replies)) {
                foreach ($replies as $reply) {
                    \wp_trash_comment($reply->comment_ID, \true);
                }
            }
        }
    }
    // The three purge flows below are wrapped so a SaaS failure rolls the WordPress purge
    // back. Purging WP first and ignoring the SaaS result left reviews deleted locally but
    // alive in SaaS — and the storefront renders from SaaS, so they stayed visible with no
    // remaining way to remove them.
    public function reviewBulkSoftDelete($data)
    {
        return TransactionManager::run(function () use($data) {
            return self::withDeletedCommentSyncSuspended(function () use($data) {
                return $this->emptyTrashInWp($data);
            });
        }, function ($cleared_ids) {
            return $this->reviewApi->reviewBulkSoftDelete(['wp_id' => $cleared_ids]);
        });
    }
    public function reviewEmptyTrash($data)
    {
        // Check if this is a targeted bulk delete from the trash tab or a global empty
        $is_targeted = !empty($data['wp_ids']) || !empty($data['wp_id']) || !empty($data['review_ids']);
        return TransactionManager::run(function () use($data) {
            return self::withDeletedCommentSyncSuspended(function () use($data) {
                return $this->emptyTrashInWp($data);
            });
        }, function ($cleared_ids) use($is_targeted) {
            if ($is_targeted) {
                return $this->reviewApi->reviewBulkSoftDelete(['wp_id' => $cleared_ids]);
            }
            return $this->reviewApi->reviewEmptyTrash();
        });
    }
    public function reviewEmptySpam($data)
    {
        return TransactionManager::run(function () use($data) {
            return self::withDeletedCommentSyncSuspended(function () use($data) {
                return $this->emptySpamInWp($data);
            });
        }, function ($cleared_ids) {
            return $this->reviewApi->reviewEmptySpam(['wp_id' => $cleared_ids]);
        });
    }
    public function emptyTrashInWp($data)
    {
        return $this->emptyCommentsInWpByStatus($data, 'trash');
    }
    public function emptySpamInWp($data)
    {
        return $this->emptyCommentsInWpByStatus($data, 'spam');
    }
    private function emptyCommentsInWpByStatus($data, string $status) : array
    {
        $review_ids = $this->extractReviewIdsFromPayload($data);
        if (empty($review_ids)) {
            $review_ids = $this->getManagedReviewCommentIdsByStatus($status);
        }
        if (empty($review_ids)) {
            return [];
        }
        $cleared_ids = [];
        foreach ($review_ids as $review_id) {
            $review_id = (int) $review_id;
            if ($review_id <= 0) {
                continue;
            }
            if ($this->deleteCommentTreeInWp($review_id)) {
                $cleared_ids[] = $review_id;
            }
        }
        return \array_values(\array_unique(\array_map('intval', $cleared_ids)));
    }
    public function deleteCommentTreeInWp(int $comment_id) : bool
    {
        $comment = \get_comment($comment_id);
        if (!$comment) {
            return \false;
        }
        $deletion_order = $this->getCommentDescendantIdsForDeletion($comment_id);
        $deletion_order[] = $comment_id;
        foreach ($deletion_order as $delete_id) {
            if (!\get_comment($delete_id)) {
                continue;
            }
            if (!\wp_delete_comment($delete_id, \true)) {
                return \false;
            }
        }
        return \true;
    }
    private function getCommentDescendantIdsForDeletion(int $comment_id) : array
    {
        global $wpdb;
        $descendant_ids = [];
        $parent_ids = [$comment_id];
        while (!empty($parent_ids)) {
            $placeholders = \implode(', ', \array_fill(0, \count($parent_ids), '%d'));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholder list is generated from integer IDs and then safely bound through prepare().
            $child_ids = $wpdb->get_col($wpdb->prepare("SELECT comment_ID FROM {$wpdb->comments} WHERE comment_parent IN ({$placeholders}) ORDER BY comment_ID ASC", $parent_ids));
            $child_ids = \array_values(\array_unique(\array_map('intval', (array) $child_ids)));
            if (empty($child_ids)) {
                break;
            }
            $descendant_ids = \array_merge($descendant_ids, $child_ids);
            $parent_ids = $child_ids;
        }
        return \array_reverse($descendant_ids);
    }
    private function extractReviewIdsFromPayload($data) : array
    {
        $review_ids = [];
        if (isset($data['wp_ids']) && \is_array($data['wp_ids'])) {
            $review_ids = $data['wp_ids'];
        } elseif (isset($data['wp_id']) && \is_array($data['wp_id'])) {
            $review_ids = $data['wp_id'];
        } elseif (isset($data['review_ids']) && \is_array($data['review_ids'])) {
            $review_ids = $data['review_ids'];
        }
        return \array_values(\array_unique(\array_filter(\array_map('intval', (array) $review_ids))));
    }
    private function getManagedReviewCommentIdsByStatus(string $status) : array
    {
        $postTypes = (new \ReviewX\CPT\CptHelper())->usedCPTOnSync('used');
        if (!\is_array($postTypes)) {
            $postTypes = [];
        }
        $postTypes = \array_values(\array_unique(\array_filter(\array_map('sanitize_key', $postTypes))));
        if (empty($postTypes)) {
            $postTypes = ['product'];
        } elseif (!\in_array('product', $postTypes, \true)) {
            $postTypes[] = 'product';
        }
        $args = ['status' => $status, 'fields' => 'ids', 'number' => 0, 'orderby' => 'comment_ID', 'order' => 'ASC', 'parent' => 0, 'post_type' => $postTypes, 'type__in' => ['review', 'comment', ''], 'update_comment_meta_cache' => \false, 'update_comment_post_cache' => \false];
        return \array_values(\array_unique(\array_map('intval', (array) \get_comments($args))));
    }
    public function reviewAggregation($data)
    {
        return (new ReviewsApi())->reviewAggregation($data);
    }
    public function saveWidgetReviewsForProduct($request)
    {
        return TransactionManager::run(function () use($request) {
            return $this->dataMerge($request);
        }, function ($data) {
            return $this->reviewApi->saveWidgetReviewsForProductApi($data);
        });
    }
    public function dataMerge($request)
    {
        $files = $request->get_file_params();
        $max_file_size = 100 * 1024 * 1024;
        // 100MB in bytes
        $attachments = [];
        if (!empty($files['attachments']['name']) && \is_array($files['attachments']['size'])) {
            foreach ($files['attachments']['size'] as $size) {
                if ($size > $max_file_size) {
                    return ['error' => 'File size exceeds 100MB limit'];
                }
            }
            $attachments = $this->fileUpload($files['attachments']);
        }
        $wpCommentData = $this->prepareWpCommentData($request);
        $commentId = $this->storeReviewMetaFormWidget($request, $wpCommentData, $attachments);
        $productId = $request->get_param('wp_post_id');
        $siteUid = Client::getUid();
        $productWpUniqueId = $siteUid . '-' . $productId;
        // Read verified from stored comment meta — authoritative over request payload.
        $storedVerified = $commentId ? (int) \get_comment_meta($commentId, 'verified', \true) === 1 : \false;
        $data = \array_merge($request->get_params(), [
            "wp_id" => $commentId,
            "site_uid" => $siteUid,
            "product_wp_unique_id" => $productWpUniqueId,
            "is_anonymous" => $request['is_anonymous'] == "true" ? \true : \false,
            "is_verified" => $storedVerified,
            "verified" => $storedVerified,
            "is_customer_verified" => $request['is_customer_verified'] == "true" ? \true : \false,
            "attachments" => $attachments,
            'created_at' => \current_time('mysql', \true),
            'is_recommended' => $request['is_recommended'] == "true" ? \true : \false,
            // Reviewer IP for the country flag: taken from the request the visitor made
            // to this site, never from a client-supplied value or a third-party lookup.
            'ip' => Helper::getIpAddress() ?: '0.0.0.0',
            // Best moment to resolve the country: this runs inside the visitor's own
            // request, so a CDN country header is present and no lookup is needed.
            'country_code' => \ReviewX\Utilities\Geo::countryCode(Helper::getIpAddress(), [
                'order_id' => (int) ($request->get_param('order_id') ?: 0),
                'user_id' => \get_current_user_id(),
                'email' => (string) ($request->get_param('reviewer_email') ?: ''),
                // The one place the current request IS the reviewer's, so the CDN's
                // country header describes them.
                'reviewer_request' => \true,
            ]),
        ]);
        unset($data['honeypot'], $data['consent'], $data['recaptcha_token']);
        $data['feedback'] = \wp_strip_all_tags($request['feedback'] ?? '');
        $data['title'] = \wp_strip_all_tags($request['title'] ?? '');
        $criterias = Helper::arrayGet($data, 'criterias');
        $post_type = \get_post_type($productId);
        $review_setting = (new \ReviewX\Services\SettingService())->getReviewSettings($post_type);
        $criteria_enabled = $review_setting['reviews']['multicriteria']['enable'] ?? \false;
        if ($criterias && $criteria_enabled === \true) {
            $data['criterias'] = \array_map('intval', $criterias);
            // Same zero/unset-filtering average as calculateAverageRating() so this rating
            // can't drift from the one stored via the other widget/email submission paths.
            $data['rating'] = $this->calculateAverageRating($data['criterias']);
        } else {
            $data['rating'] = !empty($request['rating']) && \is_numeric($request['rating']) ? (float) \round($request['rating'], 2) : (float) 0.0;
        }
        return $data;
    }
    public function requestReviewEmailAttachment($request)
    {
        // Get parameters and file payload
        $wpUniqueId = $request->get_params();
        $payload = $request->get_file_params();
        // Initialize the response array
        $response = [];
        // Maximum file size in bytes (e.g., 5MB)
        $maxFileSize = 5 * 1024 * 1024;
        // 5 MB
        // Site UID for ownership validation
        $siteUid = Client::getUid();
        // Allowed mime types for images
        // Loop through the reviews array
        foreach ($wpUniqueId['reviews'] as $index => $reviewData) {
            if (isset($reviewData['wp_unique_id'])) {
                $wp_unique_id = $this->getLastSegment($reviewData['wp_unique_id']);
                // Security: IDOR Protection — Validate that the comment exists
                // and belongs to a post managed by this site.
                $comment = \get_comment((int) $wp_unique_id);
                if (!$comment) {
                    continue;
                    // Comment doesn't exist, skip.
                }
                // Verify that the comment was recently created (within the last 24 hours)
                // to limit the IDOR window.
                $commentDate = \strtotime($comment->comment_date_gmt);
                $oneDayAgo = \time() - 24 * 60 * 60;
                if ($commentDate < $oneDayAgo) {
                    continue;
                    // Comment is too old for attachment upload.
                }
                // Prepare the files array for this review
                $files = [];
                if (isset($payload['reviews']['tmp_name'][$index]['files'])) {
                    foreach ($payload['reviews']['tmp_name'][$index]['files'] as $fileIndex => $tmpFile) {
                        // Get the corresponding file details
                        $file_info = ['name' => $payload['reviews']['name'][$index]['files'][$fileIndex]['file'], 'tmp_name' => $tmpFile['file'], 'type' => $payload['reviews']['type'][$index]['files'][$fileIndex]['file'], 'error' => $payload['reviews']['error'][$index]['files'][$fileIndex]['file'], 'size' => $payload['reviews']['size'][$index]['files'][$fileIndex]['file']];
                        // Validate file size
                        if ($file_info['size'] > $maxFileSize) {
                            continue;
                        }
                        // Validate file type from mime and filename so webp/svg can still pass
                        // even when the browser leaves the mime blank or generic.
                        if (!UploadMimeSupport::isAllowedAttachmentFile($file_info['name'] ?? '', $file_info['type'] ?? '')) {
                            continue;
                        }
                        if ($file_info['error'] === \UPLOAD_ERR_OK) {
                            // Upload the file to WordPress
                            $upload = UploadMimeSupport::withAllowedUploads(function () use($file_info) {
                                return \wp_handle_upload($file_info, UploadMimeSupport::getWpHandleUploadOverrides());
                            });
                            if (!isset($upload['error']) && isset($upload['url'])) {
                                TransactionManager::trackUpload((string) $upload['file']);
                                // Sanitize SVG files to prevent Stored XSS.
                                $uploadedType = $upload['type'] ?? '';
                                if (\strtolower($uploadedType) === 'image/svg+xml' || \preg_match('/\\.svgz?$/i', $upload['file'] ?? '')) {
                                    if (!SvgSanitizer::sanitizeFile($upload['file'])) {
                                        // Removes the temp file this request just created; WP_Filesystem is not loaded here.
                                        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
                                        @\unlink($upload['file']);
                                        continue;
                                    }
                                }
                                // Add the file URL to the files array
                                $files[] = ['file' => $upload['url']];
                            }
                        }
                    }
                }
                $image_urls = \array_map(function ($file) {
                    return $file['file'];
                }, $files);
                WpWrite::updateCommentMeta($wp_unique_id, 'rvx_attachments', $image_urls);
                // Add the data for this review
                $response[] = ['wp_unique_id' => Client::getUid() . '-' . $wp_unique_id, 'files' => $files];
            }
        }
        return $response;
    }
    public function reviewMoveToTrash($data)
    {
        return TransactionManager::run(function () use($data) {
            $this->trashInWp($data);
            return \true;
        }, function () use($data) {
            $resp = $this->reviewApi->reviewMoveToTrash($data);
            if ($resp->getStatusCode() === 200) {
                $this->reviewCacheDelete($this->getLastSegment($data['WpUniqueId']));
            }
            return $resp;
        });
    }
    public function trashInWp($data)
    {
        $wpUniqueId = $data['WpUniqueId'] ?? $data['wpUniqueId'] ?? '';
        $parts = \explode('-', (string) $wpUniqueId);
        $last_part = \end($parts);
        if ($last_part) {
            \wp_trash_comment((int) $last_part);
        }
    }
    public function likeDIslikePreference($data)
    {
        return (new ReviewsApi())->likeDIslikePreference($data);
    }
    public function reviewListMultiCriteria()
    {
        return (new ReviewsApi())->reviewListMultiCriteria();
    }
    public function highlight($data)
    {
        $resp = (new ReviewsApi())->highlight($data);
        if ($resp->getStatusCode() === 200) {
            $this->reviewCacheDelete($this->getLastSegment($data['wpUniqueId']));
        }
        return $resp;
    }
    public function bulkTenReviews($data)
    {
        return $data;
    }
    public function reviewRequestStoreItem($data)
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Raw transaction control
        $wpdb->query('START TRANSACTION');
        try {
            $comment_ids = $this->commentInsertableFormEmail($data);
            $saasData = $this->prepareAppReviewDataFormEmail($comment_ids);
            //  return $this->reviewApi->reviewRequestStoreItem($saasData, $uid);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Raw transaction control
            $wpdb->query('COMMIT');
            return $saasData;
        } catch (Exception $e) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Raw transaction control
            $wpdb->query('ROLLBACK');
            // Rethrow so the REST controller returns an explicit failure. Swallowing the
            // exception here made the endpoint return null/200, and the SaaS side then
            // treated the (never inserted) review as stored in WP.
            throw $e;
        }
    }
    public function commentInsertableFormEmail($data)
    {
        $wpCommentData = $this->prepareWpCommentDataForEmail($data);
        return $this->storeReviewMetaForEmail($data, $wpCommentData);
    }
    public function prepareAppReviewDataFormEmail(array $commentIds) : array
    {
        $reviewData = ['reviews' => []];
        foreach ($commentIds as $commentId) {
            $comment = \get_comment($commentId);
            if (!$comment) {
                continue;
            }
            $data = [
                'wp_id' => (int) $comment->comment_ID,
                'product_wp_unique_id' => Client::getUid() . '-' . $comment->comment_post_ID,
                'wp_post_id' => (int) $comment->comment_post_ID,
                'reviewer_email' => $comment->comment_author_email,
                'reviewer_name' => $comment->comment_author,
                'rating' => (float) \round(\get_comment_meta($comment->comment_ID, 'rating', \true), 2),
                // Decode entities — SaaS escapes on display; encoded text double-escapes.
                'feedback' => \wp_specialchars_decode($comment->comment_content ?? '', \ENT_QUOTES),
                'created_at' => $comment->comment_date,
                'title' => \wp_specialchars_decode(\get_comment_meta($comment->comment_ID, 'rvx_comment_title', \true) ?: '', \ENT_QUOTES),
                'order_item_wp_unique_id' => \get_comment_meta($comment->comment_ID, 'rvx_comment_order_item', \true),
                'criterias' => \get_comment_meta($comment->comment_ID, 'rvx_criterias', \true),
                'status' => (int) $comment->comment_approved === 1 ? 'published' : 'pending',
                'verified' => (int) \get_comment_meta($comment->comment_ID, 'verified', \true) === 1,
            ];
            $reviewData['reviews'][] = $data;
        }
        return $reviewData;
    }
    public function prepareWpCommentDataForEmail($data) : array
    {
        //Send email review only product
        $settingsData = (new \ReviewX\Services\SettingService())->getReviewSettings('product');
        $auto_approve_reviews = $settingsData['reviews']['auto_approve_reviews'];
        $review_type = 'review';
        // For email reviews, we'll check the first review to determine the post type, defaulting to 'product'
        // Accept both payload spellings: the email form posts `product_wp_id`, the portal posts `wp_post_id`.
        $first_post_id = !empty($data['reviews']) ? \absint($data['reviews'][0]['product_wp_id'] ?? $data['reviews'][0]['wp_post_id'] ?? 0) : 0;
        if ($first_post_id && \get_post_type($first_post_id) !== 'product') {
            $review_type = 'comment';
        }
        $dataStore = [];
        foreach ($data['reviews'] as $review) {
            // Security: Resolve user_id safely — match by reviewer_email
            // instead of trusting the request payload value.
            $resolved_user_id = 0;
            $reviewer_email = \sanitize_text_field($review['reviewer_email'] ?? '');
            if (!empty($reviewer_email)) {
                $user = \get_user_by('email', $reviewer_email);
                if ($user instanceof \WP_User) {
                    $resolved_user_id = (int) $user->ID;
                }
            }
            // Accept both spellings and refuse to insert an orphan comment: a missing/invalid
            // post id previously produced comment_post_ID = 0 — the comment existed but was
            // attached to nothing, so the review never appeared anywhere in the shop.
            $post_id = \absint($review['product_wp_id'] ?? $review['wp_post_id'] ?? 0);
            if (!$post_id || !\get_post($post_id)) {
                throw new Exception(\esc_html__('Invalid product/post id for review.', 'reviewx'));
            }
            $dataWp = [
                'comment_post_ID' => $post_id,
                'comment_content' => \sanitize_text_field($review['feedback'] ?? ''),
                'comment_author' => \sanitize_text_field($review['reviewer_name']),
                'comment_author_email' => $reviewer_email,
                'comment_type' => $review_type,
                // Loose truthiness on purpose: the setting arrives from SaaS as JSON and can
                // be true, 1 or "1". The old strict `=== true` silently held every review for
                // moderation whenever it was not an actual boolean.
                'comment_approved' => \filter_var($auto_approve_reviews, \FILTER_VALIDATE_BOOLEAN) ? 1 : 0,
                'comment_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '',
                'comment_author_IP' => isset($_SERVER['REMOTE_ADDR']) ? \sanitize_text_field(\wp_unslash($_SERVER['REMOTE_ADDR'])) : '',
                'comment_date_gmt' => \current_time('mysql', 1),
                'user_id' => $resolved_user_id,
                'comment_date' => \current_time('mysql', \true),
            ];
            $dataStore[] = $dataWp;
        }
        return $dataStore;
    }
    public function storeReviewMetaForEmail($data, array $wpCommentData) : array
    {
        try {
            $id = [];
            $isAllowedMultiCriteria = (new \ReviewX\Services\SettingService())->getReviewSettings('product')['reviews']['multicriteria']['enable'] ?? \false;
            foreach ($wpCommentData as $index => $comment) {
                $criterias = $data['reviews'][$index]['criterias'] ?? null;
                if (!empty($criterias) && $criterias !== null && $isAllowedMultiCriteria === \true) {
                    // Calculate the average rating
                    $wcAverageRating = $this->calculateAverageRating($criterias);
                    $modified_criteria = \json_encode($criterias);
                } else {
                    $wcAverageRating = (float) \sanitize_text_field(\round($data['reviews'][$index]['rating'], 2)) ?? 0.0;
                    $modified_criteria = null;
                }
                $commentId = WpWrite::insertComment($comment);
                WpWrite::addCommentMeta($commentId, 'rvx_comment_title', \sanitize_text_field($data['reviews'][$index]['title'] ?? null));
                WpWrite::updateCommentMeta($commentId, 'rvx_criterias', $modified_criteria);
                WpWrite::addCommentMeta($commentId, 'rating', $wcAverageRating);
                WpWrite::addCommentMeta($commentId, 'rvx_comment_order_item', \sanitize_text_field($data['reviews'][$index]['order_item_wp_unique_id']));
                // Email-form reviews come from a request_email row the SaaS side already tied
                // to a real order/order_item/customer before calling this endpoint, so the
                // purchase is already proven. Trust the upstream link instead of re-deriving it here.
                WpWrite::addCommentMeta($commentId, 'verified', 1);
                // Security: Use the submitted value or default to 0 instead of hard-coding 1.
                $is_recommended = isset($data['reviews'][$index]['is_recommended']) ? \filter_var($data['reviews'][$index]['is_recommended'], \FILTER_VALIDATE_BOOLEAN) ? 1 : 0 : 0;
                WpWrite::addCommentMeta($commentId, 'is_recommended', $is_recommended);
                WpWrite::addCommentMeta($commentId, 'rvx_attachments', []);
                WpWrite::addCommentMeta($commentId, 'rvx_review_version', 'v2');
                $id[] = $commentId;
                // The rating meta is attached AFTER the insert, so the average/count has to be
                // recomputed here rather than relying on the insert hook alone.
                $this->refreshPostReviewState($comment['comment_post_ID'] ?? 0);
            }
            return $id;
        } catch (Exception $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is not direct output
            throw new Exception(\esc_html__('Something went wrong!', 'reviewx') . \esc_html($e->getMessage()));
        }
    }
    /**
     * Calculate the average rating from criteria values.
     *
     * @param array|null $criterias An array containing numeric values or key-value pairs with numeric values.
     * @return int The ceiling value of the average, or 1 if no valid data exists.
     */
    public function calculateAverageRating($criterias)
    {
        // Ensure $criterias is an array; default to an empty array if it's null or not an array
        if (!\is_array($criterias)) {
            return (float) 0.0;
            // Fallback value
        }
        // Normalize all values to float
        $values = \array_map(function ($value) {
            return \is_numeric($value) ? (int) $value : 0;
            // Convert numeric values to float, default to 0.00
        }, \array_values($criterias));
        // Filter out any invalid (zero or negative) values
        $values = \array_filter($values, function ($value) {
            return $value > 0;
            // Keep only positive integers
        });
        $total = \array_sum($values);
        // Sum of all valid values
        $count = \count($values);
        // Count of valid values
        return $count > 0 ? (float) \round($total / $count, 2) : (float) 0.0;
        // Calculate the average and round up
    }
    public function thanksMessage($request)
    {
        return ['message' => "Thank you for sharing your review"];
    }
    /**
     * Storefront review caches. Never wp_slash() what goes into a transient:
     * set_transient()/get_transient() round-trip the value untouched, so the
     * cached branch of the storefront endpoints served "it\'s" on the second
     * page load while the first (SaaS) load was clean.
     */
    public function setAllReviewsMetaTransient($site_id, $post_type, $latest_reviews)
    {
        $post_type = $post_type != null ? $post_type : 'all';
        // 1 hour, or seconds while a change is still reaching the cloud (Cache\Freshness)
        Store::set("{$site_id}_{$post_type}_reviews", $latest_reviews, \ReviewX\Cache\Freshness::ttl(3600, \ReviewX\Cache\Freshness::STOREFRONT), Store::SITEWIDE);
    }
    /**
     * @param bool $fromCloud true for what the cloud itself sends after its jobs have run (settled,
     *                        so kept for the full hour); false for what was just read from it
     */
    public function postMetaReviewInsert($id, $latest_reviews, bool $fromCloud = \false)
    {
        $ttl = $fromCloud ? 3600 : \ReviewX\Cache\Freshness::ttl(3600, \ReviewX\Cache\Freshness::STOREFRONT);
        Store::set("{$id}_latest_reviews", $latest_reviews, $ttl);
        // Expires in 1 hour
    }
    public function allReviewApproveCount() : int
    {
        return (new \ReviewX\Services\CacheServices())->allReviewApproveCount();
    }
    public function allReviewPendingCount() : int
    {
        return (new \ReviewX\Services\CacheServices())->allReviewPendingCount();
    }
    public function saasStatusReviewCount()
    {
        return (new \ReviewX\Services\CacheServices())->saasStatusReviewCount();
    }
    public function makeSaaSCallDecision()
    {
        $approveReviewCount = $this->allReviewApproveCount();
        $pendingReviewCount = $this->allReviewPendingCount();
        $saasReviewCount = $this->saasStatusReviewCount();
        $saasApproveReviewCount = \is_array($saasReviewCount) && \array_key_exists('published', $saasReviewCount) ? $saasReviewCount['published'] : 0;
        $saasPendingReviewCount = \is_array($saasReviewCount) && \array_key_exists('pending', $saasReviewCount) ? $saasReviewCount['pending'] : 0;
        if ($approveReviewCount != $saasApproveReviewCount) {
            return \true;
        }
        if ($saasPendingReviewCount != $pendingReviewCount) {
            return \true;
        }
        return \false;
    }
}
