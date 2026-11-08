<?php

namespace ReviewX\Utilities;

\defined("ABSPATH") || exit;
use ReviewX\Sync\Dispatcher;
use Throwable;
class TransactionManager
{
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
        try {
            // Start WP Transaction
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Raw transaction start
            $wpdb->query('START TRANSACTION');
            // 1. Perform WP updates
            $wpResult = $wpCallback();
            if ($wpResult === \false || \is_wp_error($wpResult)) {
                self::rollback($queued);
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
                self::rollback($queued);
                return $saasResponse;
            }
            // Both succeeded
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Raw transaction commit
            $wpdb->query('COMMIT');
            return $saasResponse;
        } catch (Throwable $e) {
            self::rollback($queued);
            throw $e;
        }
    }
    /**
     * Undo the WP side: the database writes, the live-sync events they queued, and cached
     * comment queries that may still list a rolled-back comment.
     */
    private static function rollback(array $queued) : void
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Raw transaction rollback
        $wpdb->query('ROLLBACK');
        Dispatcher::restore($queued);
        if (\function_exists('wp_cache_set_comments_last_changed')) {
            \wp_cache_set_comments_last_changed();
        }
    }
}
