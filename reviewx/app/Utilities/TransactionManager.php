<?php

namespace ReviewX\Utilities;

\defined("ABSPATH") || exit;
use ReviewX\Sync\Dispatcher;
use Throwable;
class TransactionManager
{
    /**
     * Files (and their attachment posts) written during the current request. The database
     * rollback removes the attachment rows but not the files on disk, so a failed review
     * would otherwise leave visitor uploads in the public uploads folder.
     *
     * @var array<int, array{file: string, attachment: int}>
     */
    private static array $uploads = [];
    /**
     * Record a file written inside a transaction so a rollback can delete it.
     */
    public static function trackUpload(string $file, int $attachmentId = 0) : void
    {
        if ($file === '') {
            return;
        }
        self::$uploads[] = ['file' => $file, 'attachment' => $attachmentId];
    }
    /**
     * Run a task with potential rollback.
     * 
     * @param callable $wpCallback Should return the data needed for SaaS or true on success.
     * @param callable $saasCallback Receives the result of $wpCallback.
     * @return mixed The SaaS response or false on failure.
     */
    public static function run(callable $wpCallback, callable $saasCallback)
    {
        global $wpdb;
        // Hooks fired by the WP writes queue live-sync events; a rollback must take them back.
        $queued = Dispatcher::checkpoint();
        $uploadMark = \count(self::$uploads);
        try {
            // Start WP Transaction
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Raw transaction start
            $wpdb->query('START TRANSACTION');
            // 1. Perform WP updates
            $wpResult = $wpCallback();
            if ($wpResult === \false || \is_wp_error($wpResult)) {
                self::rollback($queued, $uploadMark);
                return $wpResult;
            }
            // 2. Perform SaaS updates
            $saasResponse = $saasCallback($wpResult);
            // Handle SaaS Response success check
            $isSuccess = \false;
            if (\method_exists($saasResponse, 'getStatusCode')) {
                $status = $saasResponse->getStatusCode();
                $isSuccess = $status >= 200 && $status < 300;
            }
            if (!$isSuccess) {
                // SaaS failed, rollback WP
                self::rollback($queued, $uploadMark);
                return $saasResponse;
            }
            // Both succeeded
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Raw transaction commit
            $wpdb->query('COMMIT');
            return $saasResponse;
        } catch (Throwable $e) {
            self::rollback($queued, $uploadMark);
            throw $e;
        }
    }
    /**
     * Undo the WP side: the database writes, the live-sync events they queued, and cached
     * comment queries that may still list a rolled-back comment.
     */
    private static function rollback(array $queued, int $uploadMark = 0) : void
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Raw transaction rollback
        $wpdb->query('ROLLBACK');
        Dispatcher::restore($queued);
        self::discardUploads($uploadMark);
        if (\function_exists('wp_cache_set_comments_last_changed')) {
            \wp_cache_set_comments_last_changed();
        }
    }
    /**
     * Delete every file (and attachment post, if the table is not transactional) recorded
     * since $mark.
     */
    private static function discardUploads(int $mark) : void
    {
        $discard = \array_slice(self::$uploads, $mark);
        self::$uploads = \array_slice(self::$uploads, 0, $mark);
        foreach ($discard as $upload) {
            if ($upload['attachment'] > 0) {
                // The ROLLBACK removed the row; drop the cached copy too, and delete the
                // post when the table did not roll back (non-transactional engine).
                \clean_post_cache($upload['attachment']);
                if (\get_post($upload['attachment'])) {
                    \wp_delete_attachment($upload['attachment'], \true);
                }
            }
            if ($upload['file'] !== '' && \file_exists($upload['file'])) {
                \wp_delete_file($upload['file']);
            }
        }
    }
}
