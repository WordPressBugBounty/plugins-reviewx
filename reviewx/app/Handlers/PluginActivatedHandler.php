<?php

namespace ReviewX\Handlers;

\defined('ABSPATH') || exit;
use ReviewX\Api\AuthApi;
use ReviewX\Services\Api\LoginService;
use ReviewX\Services\DataSyncService;
use ReviewX\WPDrill\Contracts\InvokableContract;
use ReviewX\WPDrill\DB\Migration\Migrator;
use ReviewX\Services\CacheServices;
use Exception;
class PluginActivatedHandler implements InvokableContract
{
    private Migrator $migrator;
    private DataSyncService $dataSyncService;
    private CacheServices $cacheServices;
    private LoginService $loginService;
    public function __construct(Migrator $migrator)
    {
        $this->migrator = $migrator;
        $this->dataSyncService = new DataSyncService();
        $this->cacheServices = new CacheServices();
        $this->loginService = new LoginService();
    }
    public function __invoke()
    {
        \add_action('activated_plugin', function ($plugin) {
            if (REVIEWX_DIR_NAME . '/reviewx.php' !== $plugin) {
                return;
            }
            global $wpdb;
            // Initialize tables and reset sync flag
            (new \ReviewX\Handlers\ReviewXInit\LoadReviewxCreateSiteTable())->init();
            \set_transient('rvx_reset_sync_flag', \true, 300);
            // 5 mins TTL
            $this->migrator->run();
            $cache_key = 'rvx_site_uid';
            $uid = \wp_cache_get($cache_key, 'reviewx');
            if (\false === $uid) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix, safe
                $uid = $wpdb->get_var("SELECT uid FROM {$wpdb->prefix}rvx_sites ORDER BY id DESC LIMIT 1");
                if ($uid) {
                    \wp_cache_set($cache_key, $uid, 'reviewx', 86400);
                    // 1 day
                }
            }
            if ($uid) {
                // Mark as not synced initially
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Local state modification
                $wpdb->update("{$wpdb->prefix}rvx_sites", ['is_saas_sync' => 0], ['uid' => $uid], ['%d'], ['%s']);
                try {
                    // Attempt SaaS activation
                    (new AuthApi())->changePluginStatus(['site_uid' => $uid, 'status' => 1, 'plugin_version' => \defined('REVIEWX_VERSION') ? REVIEWX_VERSION : 'unknown', 'wp_version' => \get_bloginfo('version')]);
                    // A fresh connection may be to a different cloud than the one probed before.
                    \ReviewX\Sync\Bulk\Transport::forgetProbe();
                    // Start initial sync in the background so activation can redirect quickly.
                    $this->dataSyncService->scheduleInitialDataSync('login', 'login');
                } catch (\Throwable $e) {
                    // A transient failure of the status-update call (SaaS briefly unreachable,
                    // timeout, 5xx) must NOT destroy the site's stored credentials — doing so
                    // (the previous TRUNCATE here) left the plugin with no uid/secret, so every
                    // later request sent an empty JWT and the SaaS answered 426 "update plugin"
                    // permanently, even on the latest plugin. Keep the rvx_sites row intact and
                    // just re-arm the sync flag so activation retries on the next admin load.
                    \set_transient('rvx_reset_sync_flag', \true, 300);
                    if (\function_exists('error_log')) {
                        \ReviewX\Utilities\Helper::rvxLog('ReviewX: plugin-activation status update failed, credentials preserved: ' . $e->getMessage());
                    }
                }
            }
            // Always clean cache and redirect, even if UID or API failed
            $this->cacheServices->removeCache();
            $this->loginService->resetPostMeta();
            \wp_safe_redirect(\admin_url('admin.php?page=reviewx'));
            exit;
        }, 15, 1);
    }
}
