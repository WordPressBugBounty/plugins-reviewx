<?php

namespace ReviewX\Handlers\ReviewXInit;

\defined("ABSPATH") || exit;
use ReviewX\Services\ReviewService;
/**
 * One-time repair for reviews stored with a non-numeric comment_approved value.
 *
 * Storefront review submissions used to be inserted with comment_approved = 'approve' (the
 * verb wp_update_comment() understands) instead of 1 (what wp_insert_comment() stores
 * verbatim). Everything that reads reviews matches on '1', so those rows existed but were
 * counted nowhere: the product/post comment_count never grew, the rating and count meta
 * skipped them, WordPress's own comment queries ignored them, and the data sync reported
 * them to SaaS as pending.
 *
 * The insert path is fixed, but rows already written that way stay broken until corrected,
 * so this normalises them once and recounts every affected post.
 */
class RepairCommentApprovedHandler
{
    private const DONE_OPTION = '_rvx_repaired_comment_approved_v1';
    public function __invoke() : void
    {
        $this->run();
    }
    public function run() : void
    {
        if (\get_option(self::DONE_OPTION, \false)) {
            return;
        }
        global $wpdb;
        // Affected posts first — after the UPDATE these rows are indistinguishable from
        // correctly stored ones.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time repair
        $post_ids = $wpdb->get_col("SELECT DISTINCT comment_post_ID FROM {$wpdb->comments}\n             WHERE comment_approved IN ('approve', 'approved', 'hold', 'unapprove')");
        if (!empty($post_ids)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time repair
            $wpdb->query("UPDATE {$wpdb->comments}\n                 SET comment_approved = '1'\n                 WHERE comment_approved IN ('approve', 'approved')");
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time repair
            $wpdb->query("UPDATE {$wpdb->comments}\n                 SET comment_approved = '0'\n                 WHERE comment_approved IN ('hold', 'unapprove')");
            $reviewService = new ReviewService();
            foreach ($post_ids as $post_id) {
                \clean_comment_cache(
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time repair
                    $wpdb->get_col($wpdb->prepare("SELECT comment_ID FROM {$wpdb->comments} WHERE comment_post_ID = %d", (int) $post_id))
                );
                $reviewService->refreshPostReviewState((int) $post_id);
            }
        }
        \update_option(self::DONE_OPTION, \true, \false);
    }
}
