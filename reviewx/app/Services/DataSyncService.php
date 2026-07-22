<?php

namespace ReviewX\Services;

\defined("ABSPATH") || exit;
use Exception;
use ReviewX\Api\DataSyncApi;
use ReviewX\Api\WebhookRequestApi;
use ReviewX\CPT\CptHelper;
use ReviewX\Handlers\DataSyncHandler;
use ReviewX\Services\Service;
use ReviewX\Services\OrderService;
use ReviewX\Services\OrderItemSyncService;
use ReviewX\Services\UserSyncService;
use ReviewX\Services\ProductSyncService;
use ReviewX\Services\ReviewSyncService;
// use ReviewX\Services\CategorySyncService;
use ReviewX\Utilities\Helper;
use ReviewX\Services\DiscountSyncService;
class DataSyncService extends Service
{
    public const SCHEDULED_SYNC_HOOK = 'reviewx_process_scheduled_data_sync';
    public const SCHEDULED_INITIAL_SYNC_HOOK = 'reviewx_process_scheduled_initial_data_sync';
    protected DataSyncHandler $dataSyncHandler;
    protected UserSyncService $userSyncService;
    // protected CategorySyncService $categorySyncService;
    protected ProductSyncService $productSyncService;
    protected ReviewSyncService $reviewSyncService;
    protected OrderService $orderService;
    protected OrderItemSyncService $orderItemSyncService;
    protected DiscountSyncService $discountSyncService;
    public function __construct()
    {
        $this->dataSyncHandler = new DataSyncHandler();
        $this->userSyncService = new UserSyncService();
        // $this->categorySyncService = new CategorySyncService();
        $this->productSyncService = new ProductSyncService();
        $this->reviewSyncService = new ReviewSyncService();
        $this->orderService = new OrderService();
        $this->orderItemSyncService = new OrderItemSyncService();
        $this->discountSyncService = new DiscountSyncService();
    }
    public function dataSync($from, $post_type = 'product') : bool
    {
        $post_type = \sanitize_key($post_type);
        $lock_key = 'rvx_sync_lock_' . $post_type;
        // Prevent concurrent syncs for the same post type
        if (\get_transient($lock_key)) {
            return \true;
        }
        \set_transient($lock_key, \time(), 600);
        // 10 minute lock
        $fh = null;
        $tmp_path = null;
        $buffer = "";
        try {
            // Bulk generation over a large catalogue can exceed the default execution time.
            // This runs in a scheduled (cron) context, so lifting the limit is safe here.
            if (\function_exists('set_time_limit')) {
                @\set_time_limit(0);
            }
            global $wp_filesystem;
            if (empty($wp_filesystem)) {
                require_once \ABSPATH . 'wp-admin/includes/file.php';
                \WP_Filesystem();
            }
            $storage_dir = \WP_CONTENT_DIR . '/uploads/reviewx';
            if (!$wp_filesystem->is_dir($storage_dir)) {
                $wp_filesystem->mkdir($storage_dir, 0777);
            }
            $file_name = $post_type === 'product' ? "shop-bulk-data.jsonl" : "{$post_type}-cpt-bulk-data.jsonl";
            $file_path = $storage_dir . '/' . $file_name;
            // Stream JSONL straight to disk instead of building the whole dataset in one
            // in-memory string — the old approach OOM-ed on large stores and was a major
            // cause of failed syncs. uploads/ is always a local disk, so fopen is safe.
            //
            // Write to a unique temp file and atomically rename into place at the end. With
            // the execution-time limit lifted a long-running sync can outlast the 10-min
            // lock, so a second sync could otherwise truncate (fopen 'w') the very file SaaS
            // is mid-download — the rename makes the published file always complete.
            $tmp_path = $file_path . '.' . \uniqid('tmp', \true) . '.part';
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming write, local path
            $fh = \fopen($tmp_path, 'w');
            if ($fh === \false) {
                throw new \RuntimeException('Unable to open sync file for writing: ' . $tmp_path);
            }
            $total_objects = 0;
            Helper::setJsonlSink($fh);
            try {
                if ($post_type === 'product') {
                    $total_objects += $this->userSyncService->syncUser($buffer);
                    if (\class_exists('WooCommerce') || $this->dataSyncHandler->wc_data_exists_in_db()) {
                        // Guests from wc_customer_lookup — the users table only has
                        // registered accounts, so guest buyers were missing entirely.
                        $total_objects += $this->userSyncService->syncGuestCustomers($buffer);
                        $total_objects += $this->productSyncService->processProductForSync($buffer, $post_type);
                        $total_objects += $this->reviewSyncService->processReviewForSync($buffer, $post_type);
                        $total_objects += $this->orderItemSyncService->syncOrder($buffer);
                        $total_objects += $this->orderItemSyncService->syncOrderItem($buffer);
                        $total_objects += $this->discountSyncService->processDiscountForSync($buffer);
                    }
                } else {
                    $total_objects += $this->productSyncService->processProductForSync($buffer, $post_type);
                    $total_objects += $this->reviewSyncService->processReviewForSync($buffer, $post_type);
                }
            } finally {
                // Always flush the residual buffer and detach the sink, even on partial failure.
                Helper::flushJsonlSink($buffer);
            }
            // A failed write (disk full, short write) means the file is incomplete — abort
            // before publishing so SaaS never ingests a truncated dataset.
            if (Helper::jsonlSinkHadError()) {
                throw new \RuntimeException('Write error while generating sync file (disk full?): ' . $tmp_path);
            }
            // Make sure everything is durably on disk before publishing.
            if (\fflush($fh) === \false) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
                \fclose($fh);
                $fh = null;
                throw new \RuntimeException('Failed to flush sync file: ' . $tmp_path);
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
            \fclose($fh);
            $fh = null;
            // Atomically publish the completed file. On the same filesystem rename() is
            // atomic, so any concurrent reader/writer always sees a whole file.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rename
            if (!@\rename($tmp_path, $file_path)) {
                throw new \RuntimeException('Failed to publish sync file: ' . $tmp_path);
            }
            $tmp_path = null;
            // Guard against a silent failure: never notify SaaS to pull a missing file.
            if (!$wp_filesystem->exists($file_path)) {
                throw new \RuntimeException('Sync file missing after write: ' . $file_path);
            }
            (new WebhookRequestApi())->finishedWebhook(['total_objects' => $total_objects, 'status' => 'finished', 'from' => $from, 'post_type' => $post_type, 'resource_url' => Helper::getRestAPIurl() . '/api/v1/synced/data?post_type=' . $post_type]);
            \delete_transient($lock_key);
            return \true;
        } catch (\Throwable $e) {
            Helper::flushJsonlSink($buffer);
            if (\is_resource($fh)) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
                \fclose($fh);
            }
            // Never leave a half-written temp file behind; the last published file is untouched.
            if ($tmp_path !== null && \file_exists($tmp_path)) {
                @\unlink($tmp_path);
            }
            \delete_transient($lock_key);
            if (\function_exists('error_log')) {
                \error_log('ReviewX data sync failed for post_type ' . $post_type . ': ' . $e->getMessage());
            }
            return \false;
        }
    }
    public function scheduleDataSync($from, $post_type = 'product', int $delay = 0) : bool
    {
        $from = \sanitize_key($from);
        $post_type = \sanitize_key($post_type);
        $args = [$from, $post_type];
        if (\wp_next_scheduled(self::SCHEDULED_SYNC_HOOK, $args)) {
            return \true;
        }
        $scheduled = \wp_schedule_single_event(\time() + \max(0, $delay), self::SCHEDULED_SYNC_HOOK, $args);
        if ($scheduled && \function_exists('ReviewX\\spawn_cron')) {
            spawn_cron(\time() + \max(0, $delay));
        }
        return (bool) $scheduled;
    }
    public function processScheduledDataSync($from, $post_type = 'product') : void
    {
        if ($this->dataSync($from, $post_type)) {
            (new \ReviewX\Services\CacheServices())->refreshPendingReviewNoticeSummary();
        }
    }
    public function scheduleInitialDataSync($from, $cpt_from = 'default', int $delay = 0) : bool
    {
        $from = \sanitize_key($from);
        $cpt_from = \sanitize_key($cpt_from);
        $args = [$from, $cpt_from];
        if (\wp_next_scheduled(self::SCHEDULED_INITIAL_SYNC_HOOK, $args)) {
            return \true;
        }
        $scheduled = \wp_schedule_single_event(\time() + \max(0, $delay), self::SCHEDULED_INITIAL_SYNC_HOOK, $args);
        if ($scheduled && \function_exists('ReviewX\\spawn_cron')) {
            spawn_cron(\time() + \max(0, $delay));
        }
        return (bool) $scheduled;
    }
    public function processScheduledInitialDataSync($from, $cpt_from = 'default') : void
    {
        if (!$this->dataSync($from, 'product')) {
            return;
        }
        \sleep(1);
        $enabled_post_types = (new CptHelper())->usedCPTOnSync('used');
        unset($enabled_post_types['product']);
        foreach ($enabled_post_types as $post_type) {
            $this->dataSync($cpt_from, $post_type);
        }
        (new \ReviewX\Services\CacheServices())->refreshPendingReviewNoticeSummary();
    }
    protected function dataSyncFile($file_path, $from, $total_objects)
    {
        $file_info = $this->prepareFileInfo($file_path);
        $file = $_FILES['file'] = $file_info;
        $fileUpload = (new DataSyncApi())->dataSync($file, $from, $total_objects);
        global $wp_filesystem;
        if (!empty($wp_filesystem) && $wp_filesystem->exists($file_path)) {
            \wp_delete_file($file_path);
        } elseif (\file_exists($file_path)) {
            \wp_delete_file($file_path);
        }
        return $fileUpload;
    }
    private function prepareFileInfo($file_path)
    {
        return ['name' => \basename($file_path), 'full_path' => \realpath($file_path), 'type' => "application/json", 'tmp_name' => $file_path, 'error' => 0, 'size' => \filesize($file_path)];
    }
    public function syncStatus()
    {
        return (new DataSyncApi())->syncStatus();
    }
    public function dataManualSync($data)
    {
        global $wp_filesystem;
        if (empty($wp_filesystem)) {
            require_once \ABSPATH . 'wp-admin/includes/file.php';
            \WP_Filesystem();
        }
        $storage_dir = \WP_CONTENT_DIR . '/uploads/reviewx';
        if (!$wp_filesystem->is_dir($storage_dir)) {
            $wp_filesystem->mkdir($storage_dir, 0777);
        }
        $file_path = $storage_dir . '/manual_sync.jsonl';
        $buffer = "";
        // Append this action's output straight to the manual-sync file, streaming large
        // buffers to disk via the sink. The old code read the ENTIRE existing file into
        // memory and rewrote it (get_contents + concat + put_contents) on every action,
        // which is O(n^2) and OOM-ed large stores.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming append, local path
        $manualFh = \fopen($file_path, 'a');
        if ($manualFh !== \false) {
            Helper::setJsonlSink($manualFh);
        }
        $totalLines = 0;
        if ("users" === $data['action']) {
            $totalLines = \get_option('rvx_sync_number');
            $userSync = new UserSyncService();
            $totalLines += $userSync->syncUser($buffer);
            if (\class_exists('WooCommerce') || $this->dataSyncHandler->wc_data_exists_in_db()) {
                $totalLines += $userSync->syncGuestCustomers($buffer);
            }
            \update_option('rvx_sync_number', $totalLines);
        }
        if ("categories" === $data['action']) {
            if (\class_exists('WooCommerce') || $this->dataSyncHandler->wc_data_exists_in_db()) {
                $processProduct = new ProductSyncService();
                $totalLines += $processProduct->processProductForSync($buffer, 'product');
                \update_option('rvx_sync_number', $totalLines);
            }
        }
        if ("reviews" === $data['action']) {
            if (\class_exists('WooCommerce') || $this->dataSyncHandler->wc_data_exists_in_db()) {
                $totalLines = \get_option('rvx_sync_number');
                $totalLines += (new ReviewSyncService())->processReviewForSync($buffer, 'product');
                \update_option('rvx_sync_number', $totalLines);
            }
        }
        if ("order" === $data['action']) {
            if (\class_exists('WooCommerce') || $this->dataSyncHandler->wc_data_exists_in_db()) {
                $order = new OrderItemSyncService();
                $totalLines = \get_option('rvx_sync_number');
                $totalLines += $order->syncOrder($buffer);
                $totalLines += $order->syncOrderItem($buffer);
                \update_option('rvx_sync_number', $totalLines);
            }
        }
        if ("discount" === $data['action']) {
            if (\class_exists('WooCommerce') || $this->dataSyncHandler->wc_data_exists_in_db()) {
                $totalLines = \get_option('rvx_sync_number');
                $totalLines += $this->discountSyncService->processDiscountForSync($buffer);
                \update_option('rvx_sync_number', $totalLines);
            }
        }
        // Flush the residual buffer and detach the sink (append handle).
        Helper::flushJsonlSink($buffer);
        if (isset($manualFh) && \is_resource($manualFh)) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
            \fclose($manualFh);
        } elseif ($buffer !== '') {
            // fopen failed earlier — fall back to a single append write so no data is lost.
            $current = $wp_filesystem->exists($file_path) ? $wp_filesystem->get_contents($file_path) : '';
            $wp_filesystem->put_contents($file_path, $current . $buffer, \FS_CHMOD_FILE);
        }
        if ("api" === $data['action']) {
            $totalLines = \get_option('rvx_sync_number');
            return $this->dataSyncFile($file_path, 'register', $totalLines);
        }
    }
}
