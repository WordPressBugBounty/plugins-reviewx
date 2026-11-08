<?php

namespace ReviewX\Handlers;

use Exception;
use ReviewX\Api\ReviewsApi;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\SaasApplyContext;
use ReviewX\Services\CacheServices;
use WP_Screen;
class WooReviewTableHandler
{
    protected $cacheServices;
    public function __construct()
    {
        $this->cacheServices = new CacheServices();
    }
    public function __invoke($new_status, $old_status, $comment)
    {
        $this->handleAction($new_status, $old_status, $comment);
    }
    public function handleAction($new_status, $old_status, $comment)
    {
        // WordPress passes null when the comment has already gone (a status transition that
        // races a delete). Reading it here used to raise notices and hand the null on to
        // WooCommerce, which raised more.
        if (!$comment instanceof \WP_Comment) {
            return;
        }
        $comment_id = $comment->comment_ID;
        $is_reply = $comment->comment_parent > 0;
        $sync_comment_id = $is_reply ? $comment->comment_parent : $comment_id;
        $wpUniqueId = $this->getWpUniqueId($sync_comment_id);
        // Skip the SaaS push when SaaS is what triggered this change — it already holds the
        // new value, and echoing it back is a wasted round trip that can also overwrite a
        // newer concurrent edit. Local rating/cache refresh below still runs.
        if (!$this->isPermanentDelete($new_status) && !SaasApplyContext::isApplying()) {
            if ($is_reply) {
                $this->handleReplyAction($new_status, $old_status, $wpUniqueId, $comment);
            } else {
                $this->handleReviewAction($new_status, $old_status, $wpUniqueId);
            }
        }
        if ($comment && $comment->comment_post_ID) {
            \ReviewX\CPT\CptAverageRating::update_average_rating($comment->comment_post_ID);
        }
        $this->cacheServices->removeCache();
    }
    private function handleReplyAction($new_status, $old_status, $wpUniqueId, $comment)
    {
        // v2 clouds get replies through the parent review's live event.
        if (\ReviewX\Sync\Dispatcher::handlesLive()) {
            return;
        }
        try {
            $reviewsApi = new ReviewsApi();
            if ($new_status === 'trash' || $new_status === 'spam') {
                $reviewsApi->deleteCommentReply($wpUniqueId);
            } else {
                $replies = ['reply' => $comment->comment_content, 'wp_id' => $comment->comment_parent, 'replied_at' => !empty($comment->comment_date_gmt) ? $comment->comment_date_gmt : $comment->comment_date ?? null];
                $reviewsApi->commentReply($replies, $wpUniqueId);
            }
        } catch (Exception $e) {
            // Reply status sync failed
        }
    }
    private function handleReviewAction($new_status, $old_status, $wpUniqueId)
    {
        // v2 clouds get status changes through the review's live event.
        if (\ReviewX\Sync\Dispatcher::handlesLive()) {
            return;
        }
        switch (\true) {
            case $this->isMoveToTrash($new_status, $old_status):
                $this->moveToTrash($wpUniqueId);
                break;
            case $this->isRestoreFromTrash($new_status, $old_status):
                $this->restoreFromTrash($wpUniqueId, $new_status);
                break;
            default:
                $this->changeVisibility($new_status, $old_status, $wpUniqueId);
                break;
        }
    }
    /**
     * Generate the unique ID for a WordPress comment.
     */
    private function getWpUniqueId($comment_id)
    {
        return Client::getUid() . "-" . $comment_id;
    }
    /**
     * Check if the transition is moving to Trash from approved, unapproved, or spam.
     */
    private function isMoveToTrash($new_status, $old_status)
    {
        return $new_status === "trash";
    }
    /**
     * Check if the transition is restoring from Trash to approved or unapproved.
     */
    private function isRestoreFromTrash($new_status, $old_status)
    {
        return $old_status === "trash";
    }
    /**
     * WordPress emits a "delete" transition for permanent removals.
     * Those deletions are synced through deleted_comment or explicit bulk delete calls,
     * so translating them into a status change would incorrectly move reviews to trash.
     */
    private function isPermanentDelete($new_status) : bool
    {
        return $new_status === 'delete';
    }
    /**
     * Move a review to Trash.
     */
    private function moveToTrash($wpUniqueId) : void
    {
        try {
            $data = ["WpUniqueId" => $wpUniqueId];
            if (!\ReviewX\Sync\Dispatcher::handlesLive()) {
                (new ReviewsApi())->reviewMoveToTrash($data);
            }
        } catch (Exception $e) {
            // Move to trash failed
        }
    }
    /**
     * Restore a review from Trash to a given status.
     */
    private function restoreFromTrash($wpUniqueId, $new_status)
    {
        try {
            $status = $this->resolveReviewStatus($new_status) ?? 1;
            if (!\ReviewX\Sync\Dispatcher::handlesLive()) {
                (new ReviewsApi())->restoreReview($wpUniqueId, $status);
            }
        } catch (Exception $e) {
            // Restored Form trash failed
        }
    }
    /**
     * Mark a review as spam.
     */
    private function changeVisibility($new_status, $old_status, $wpUniqueId)
    {
        try {
            $status = $this->resolveReviewStatus($new_status);
            if ($status === null) {
                return;
            }
            (new ReviewsApi())->visibilityReviewData(["status" => $status], $wpUniqueId);
        } catch (Exception $e) {
            // Change Visibility failed
        }
    }
    private function resolveReviewStatus($status) : ?int
    {
        if ($status === 1 || $status === '1') {
            return 1;
        }
        if ($status === 0 || $status === '0') {
            return 4;
        }
        $normalized_status = \is_string($status) ? \strtolower(\trim($status)) : $status;
        switch ($normalized_status) {
            case 'approved':
            case 'approve':
            case 'publish':
            case 'published':
                return 1;
            case 'unapproved':
            case 'unapprove':
            case 'hold':
            case 'pending':
            case 'unpublished':
                return 4;
            case 'spam':
                return 5;
            case 'trash':
                return 3;
            default:
                return null;
        }
    }
}
