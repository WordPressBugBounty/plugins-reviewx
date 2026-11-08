<?php

namespace ReviewX\Services;

\defined("ABSPATH") || exit;
use ReviewX\Sync\WpWrite;
use ReviewX\Enum\ReviewStatusEnum;
use ReviewX\Utilities\Helper;
use ReviewX\Utilities\SaasApplyContext;
/**
 * Applies review mutations that ORIGINATED in the SaaS dashboard to this WordPress site.
 *
 * Without this, SaaS was a dead end for review edits: WordPress is the source of truth that
 * the bulk data sync reads from, so anything changed only in SaaS was silently overwritten
 * by WP's older values on the next sync. This closes the loop in the SaaS -> WP direction.
 *
 * Everything runs inside SaasApplyContext so the WP -> SaaS hooks do not immediately echo
 * the change back to where it came from. Nothing here calls the SaaS API.
 */
class SaasReviewApplyService extends \ReviewX\Services\Service
{
    protected \ReviewX\Services\ReviewService $reviewService;
    public function __construct()
    {
        $this->reviewService = new \ReviewX\Services\ReviewService();
    }
    /**
     * @param array $payload {action: string, reviews: array<int, array>}
     * @return array{applied: int, skipped: int, action: string}
     */
    public function apply(array $payload) : array
    {
        // These writes come FROM the cloud; sending them straight back would be
        // a loop (and would overwrite the cloud with a half-applied state).
        \ReviewX\Sync\Dispatcher::suspend();
        try {
            return $this->applyPayload($payload);
        } finally {
            \ReviewX\Sync\Dispatcher::resume();
        }
    }
    private function applyPayload(array $payload) : array
    {
        $action = \sanitize_key(Helper::arrayGet($payload, 'action', ''));
        $reviews = Helper::arrayGet($payload, 'reviews', []);
        if (!\is_array($reviews) || empty($reviews) || $action === '') {
            return ['applied' => 0, 'skipped' => 0, 'action' => $action];
        }
        $applied = 0;
        $skipped = 0;
        $touchedPostIds = [];
        SaasApplyContext::run(function () use($action, $reviews, &$applied, &$skipped, &$touchedPostIds) {
            foreach ($reviews as $review) {
                if (!\is_array($review)) {
                    $skipped++;
                    continue;
                }
                $commentId = (int) Helper::arrayGet($review, 'wp_id', 0);
                $comment = $commentId ? \get_comment($commentId) : null;
                if (!$comment) {
                    // The review does not exist here (never synced down, or already removed).
                    $skipped++;
                    continue;
                }
                $postId = (int) $comment->comment_post_ID;
                if ($this->applyOne($action, $commentId, $review)) {
                    $applied++;
                    $touchedPostIds[$postId] = $postId;
                } else {
                    $skipped++;
                }
            }
        });
        // Local recalculation/cache busting stays OUTSIDE the guard's concern: WordPress data
        // really did change, so ratings and caches must reflect it.
        foreach ($touchedPostIds as $postId) {
            // Shared helper: also refreshes the post's comment_count, which changes whenever
            // a SaaS-side action approves, unapproves, trashes or deletes a review.
            $this->reviewService->refreshPostReviewState($postId);
        }
        return ['applied' => $applied, 'skipped' => $skipped, 'action' => $action];
    }
    /**
     * @param string $action
     * @param int $commentId
     * @param array $review
     * @return bool
     */
    private function applyOne(string $action, int $commentId, array $review) : bool
    {
        switch ($action) {
            case 'update':
                return $this->applyUpdate($commentId, $review);
            case 'status':
                return $this->applyStatus($commentId, Helper::arrayGet($review, 'status'));
            case 'verify':
                return $this->applyMetaFlag($commentId, 'verified', Helper::arrayGet($review, 'verified'));
            case 'highlight':
                // WordPress has no native concept of a highlighted review; storing it as meta
                // keeps the two systems describing the same review identically.
                return $this->applyMetaFlag($commentId, 'rvx_is_highlighted', Helper::arrayGet($review, 'is_highlighted'));
            case 'trash':
                return $this->applyStatus($commentId, ReviewStatusEnum::TRASH);
            case 'restore':
                return $this->reviewService->restoreTrashToStatus(Helper::arrayGet($review, 'wp_unique_id', (string) $commentId), Helper::arrayGet($review, 'status'));
            case 'delete':
                return \ReviewX\Services\ReviewService::withDeletedCommentSyncSuspended(function () use($commentId) {
                    return $this->reviewService->deleteCommentTreeInWp($commentId);
                });
            case 'reply_upsert':
                return (bool) $this->reviewService->reviewRepliesForWp(['reply' => (string) Helper::arrayGet($review, 'reply', ''), 'wp_id' => $commentId]);
            case 'reply_delete':
                return $this->applyReplyDelete($commentId);
            default:
                return \false;
        }
    }
    /**
     * Review body/author plus the ReviewX meta the storefront renders.
     *
     * @param int $commentId
     * @param array $review
     * @return bool
     */
    private function applyUpdate(int $commentId, array $review) : bool
    {
        $commentData = ['comment_ID' => $commentId];
        if (\array_key_exists('feedback', $review)) {
            $commentData['comment_content'] = \wp_strip_all_tags((string) $review['feedback']);
        }
        if (\array_key_exists('reviewer_name', $review)) {
            $commentData['comment_author'] = \sanitize_text_field((string) $review['reviewer_name']);
        }
        if (\array_key_exists('reviewer_email', $review)) {
            $commentData['comment_author_email'] = \sanitize_text_field((string) $review['reviewer_email']);
        }
        if (\count($commentData) > 1) {
            WpWrite::updateComment($commentData);
        }
        if (\array_key_exists('title', $review)) {
            $title = \wp_strip_all_tags((string) $review['title']);
            WpWrite::updateCommentMeta($commentId, 'rvx_comment_title', $title);
            WpWrite::updateCommentMeta($commentId, 'rvx_title', $title);
        }
        if (\array_key_exists('rating', $review) && \is_numeric($review['rating'])) {
            WpWrite::updateCommentMeta($commentId, 'rating', (float) \round((float) $review['rating'], 2));
        }
        if (\array_key_exists('criterias', $review)) {
            $criterias = $review['criterias'];
            WpWrite::updateCommentMeta($commentId, 'rvx_criterias', \is_array($criterias) ? \wp_json_encode($criterias) : $criterias);
        }
        // `verified` is included so an edit made in ReviewX Cloud keeps the shop owner's
        // verified choice: the sync reads it back from this meta, and without it the next sync
        // reverted the Cloud's value.
        foreach (['is_recommended' => 'is_recommended', 'is_anonymous' => 'is_anonymous', 'verified' => 'verified', 'is_verified' => 'verified'] as $key => $metaKey) {
            if (\array_key_exists($key, $review)) {
                WpWrite::updateCommentMeta($commentId, $metaKey, \filter_var($review[$key], \FILTER_VALIDATE_BOOLEAN) ? 1 : 0);
            }
        }
        if (\array_key_exists('status', $review) && $review['status'] !== null && $review['status'] !== '') {
            $this->applyStatus($commentId, $review['status']);
        }
        return \true;
    }
    /**
     * Map a SaaS review status onto the matching WordPress comment state.
     *
     * @param int $commentId
     * @param mixed $status
     * @return bool
     */
    private function applyStatus(int $commentId, $status) : bool
    {
        if ($status === null || $status === '') {
            return \false;
        }
        switch ((int) $status) {
            case ReviewStatusEnum::APPROVED:
                \wp_set_comment_status($commentId, 'approve');
                return \true;
            case ReviewStatusEnum::PENDING:
            case ReviewStatusEnum::UNPUBLISHED:
                \wp_set_comment_status($commentId, 'hold');
                return \true;
            case ReviewStatusEnum::SPAM:
                \wp_spam_comment($commentId);
                return \true;
            case ReviewStatusEnum::TRASH:
                \wp_trash_comment($commentId);
                return \true;
            default:
                // ANY/ARCHIVE have no WordPress equivalent — leave the comment untouched
                // rather than guessing a state the shop owner did not ask for.
                return \false;
        }
    }
    /**
     * @param int $commentId
     * @param string $metaKey
     * @param mixed $value
     * @return bool
     */
    private function applyMetaFlag(int $commentId, string $metaKey, $value) : bool
    {
        WpWrite::updateCommentMeta($commentId, $metaKey, \filter_var($value, \FILTER_VALIDATE_BOOLEAN) ? 1 : 0);
        return \true;
    }
    /**
     * @param int $parentReviewId
     * @return bool
     */
    private function applyReplyDelete(int $parentReviewId) : bool
    {
        $children = \get_comments(['parent' => $parentReviewId, 'status' => 'any', 'fields' => 'ids']);
        if (empty($children)) {
            return \true;
            // nothing to remove: WP already matches SaaS
        }
        return \ReviewX\Services\ReviewService::withDeletedCommentSyncSuspended(function () use($children) {
            foreach ($children as $childId) {
                \wp_delete_comment((int) $childId, \true);
            }
            return \true;
        });
    }
}
