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
use ReviewX\Sync\Bulk\Exporter;
use ReviewX\Sync\Bulk\Lock;
use ReviewX\Sync\Bulk\Manifest;
use ReviewX\Sync\Bulk\Reporter;
use ReviewX\Sync\Bulk\Transport;
use ReviewX\Sync\Payload\Line;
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
    /**
     * Export one post type and hand the file to ReviewX Cloud.
     *
     * Orchestration only: lock → export (Sync\Bulk\Exporter) → transport
     * (push, then pull) → log (Sync\Bulk\Reporter). Nothing is swallowed: a
     * failure ends in the run log, an admin notice and `false`.
     */
    public function dataSync($from, $post_type = 'product') : bool
    {
        $post_type = \sanitize_key($post_type);
        $from = \sanitize_key((string) $from) ?: 'default';
        $lock = new Lock($post_type);
        if (!$lock->acquire()) {
            return \true;
            // another export of this type is alive; it will report
        }
        $runId = Manifest::newRunId($post_type);
        Reporter::start($runId, $post_type, $from);
        try {
            $schema = Transport::schema();
            $exporter = new Exporter($lock);
            $manifest = $exporter->run($post_type, $from, $schema, $runId);
            $this->logExport($runId, $manifest, $exporter->errors());
            $transport = new Transport();
            $result = $transport->send($manifest, $manifest->lines);
            // The cloud received bytes that do not match the manifest (truncated in
            // transit, or the file changed under us): export once more and resend.
            if ($result['status'] === 422) {
                $manifest = $exporter->run($post_type, $from, $schema, $runId);
                $this->logExport($runId, $manifest, $exporter->errors());
                $result = $transport->send($manifest, $manifest->lines);
                if ($result['status'] === 422) {
                    throw new \RuntimeException('The cloud rejected the export twice (checksum mismatch).');
                }
            }
            if ($result['status'] === 409) {
                Reporter::update($runId, ['status' => 'skipped', 'transport' => $result['transport'], 'errors' => [\__('The cloud is still processing the previous sync.', 'reviewx')], 'finished_at' => \gmdate('c')]);
                return \true;
            }
            Reporter::update($runId, ['status' => $exporter->errors() ? 'partial' : 'processing', 'transport' => $result['transport'], 'errors' => \array_merge($exporter->errors(), $transport->notes())]);
            if (!$exporter->errors()) {
                Reporter::clearNotice();
            }
            return \true;
        } catch (\Throwable $e) {
            Reporter::fail($runId, $e->getMessage());
            if (\function_exists('error_log')) {
                \ReviewX\Utilities\Helper::rvxLog('ReviewX data sync failed for post_type ' . $post_type . ': ' . $e->getMessage());
            }
            return \false;
        } finally {
            $lock->release();
        }
    }
    /**
     * Bring open runs in the local log up to date with the cloud (Tools → Data
     * sync). The cloud pushes a report when a run ends, but a report can be
     * missed (site unreachable, plugin updated mid-run); asking for the run's
     * status closes the gap. Local phases that outlived their lock are marked
     * interrupted.
     */
    public function reconcileLog() : void
    {
        $open = \array_filter(Reporter::all(), static fn($r) => \in_array($r['status'] ?? '', ['exporting', 'exported', 'processing'], \true));
        if (!$open) {
            return;
        }
        $api = new \ReviewX\Api\SyncApi();
        $asked = 0;
        $legacyStatus = null;
        // one v1 status call answers for the whole site
        foreach ($open as $run) {
            $started = \strtotime((string) ($run['started_at'] ?? '')) ?: 0;
            if (\in_array($run['status'], ['exporting', 'exported'], \true)) {
                if (!(new Lock((string) $run['post_type']))->held() && $started < \time() - Lock::STALE) {
                    Reporter::update($run['run_id'], ['status' => 'failed', 'errors' => \array_merge($run['errors'] ?? [], [\__('The export was interrupted before it reached the cloud.', 'reviewx')]), 'finished_at' => \gmdate('c')]);
                }
                continue;
            }
            // Handed to the cloud but no report for hours: lost.
            if ($started < \time() - self::RUN_STALE) {
                Reporter::update($run['run_id'], ['status' => 'stale', 'errors' => \array_merge($run['errors'] ?? [], [\__('No completion report arrived from the cloud.', 'reviewx')]), 'finished_at' => \gmdate('c')]);
                continue;
            }
            // A cloud without sync API v2 has no run ids and never sends a report, so
            // asking v2/sync/status is a guaranteed 404 on every Tools poll, and the run
            // sat in "processing" until it went stale — even though the cloud had
            // ingested it. Its v1 status endpoint (the one the onboarding overlay polls)
            // does say when the site's latest sync finished.
            if (($run['transport'] ?? '') === 'v1') {
                $legacyStatus ??= $this->legacySyncStatus();
                $this->reconcileLegacyRun($run, $legacyStatus);
                continue;
            }
            if ($asked >= 5) {
                continue;
            }
            $asked++;
            try {
                $response = $api->status((string) $run['post_type'], (string) $run['run_id']);
                $data = $response->getApiData();
                if ((int) $response->getStatusCode() === 200 && (!\is_array($data) || ($data['run_id'] ?? '') !== $run['run_id'])) {
                    // The cloud has no such run (rolled back, pruned): nothing will ever report it.
                    Reporter::update($run['run_id'], ['status' => 'stale', 'errors' => \array_merge($run['errors'] ?? [], [\__('The cloud has no record of this run.', 'reviewx')]), 'finished_at' => \gmdate('c')]);
                    continue;
                }
                if (!\is_array($data) || ($data['run_id'] ?? '') !== $run['run_id']) {
                    continue;
                }
                if (\in_array($data['status'] ?? '', ['completed', 'partial', 'failed', 'checksum_mismatch'], \true)) {
                    Reporter::applyReport($data);
                } elseif (isset($data['progress']) && \is_array($data['progress'])) {
                    Reporter::update($run['run_id'], ['total' => (int) ($data['progress']['total'] ?? 0), 'success' => (int) ($data['progress']['success'] ?? 0), 'failed' => (int) ($data['progress']['failed'] ?? 0)]);
                }
            } catch (\Throwable $e) {
                // best effort; the next poll tries again
            }
        }
    }
    /** @return array{sync_stats?: int, details?: array}|false false when the cloud did not answer */
    private function legacySyncStatus()
    {
        try {
            $response = (new \ReviewX\Api\DataSyncApi())->syncStatus();
            return (int) $response->getStatusCode() === 200 ? $response->getApiData() : \false;
        } catch (\Throwable $e) {
            return \false;
        }
    }
    /**
     * Close a run sent over the API v1 transport once the cloud's own status says the
     * site's sync finished. That status is per site, not per run, so it is only taken
     * as this run's result when the post type matches and the cloud counted the same
     * number of records the export wrote — otherwise it describes an earlier sync.
     *
     * @param array $run
     * @param array|false $status
     */
    private function reconcileLegacyRun(array $run, $status) : void
    {
        if (!\is_array($status)) {
            return;
        }
        $details = \is_array($status['details'] ?? null) ? $status['details'] : [];
        $total = (int) ($details['total'] ?? -1);
        $lines = (int) ($run['lines'] ?? 0);
        if (($details['post_type'] ?? $run['post_type']) !== $run['post_type'] || $lines > 0 && $total !== $lines) {
            return;
        }
        $success = (int) ($details['success'] ?? 0);
        $failed = (int) ($details['failed'] ?? 0);
        if ((int) ($status['sync_stats'] ?? 0) === 1) {
            Reporter::update($run['run_id'], ['status' => $failed > 0 ? 'partial' : 'completed', 'total' => $total, 'success' => $success, 'failed' => $failed, 'finished_at' => \gmdate('c')]);
            return;
        }
        Reporter::update($run['run_id'], ['total' => $total, 'success' => $success, 'failed' => $failed]);
    }
    private function logExport(string $runId, Manifest $manifest, array $errors) : void
    {
        Reporter::update($runId, ['status' => 'exported', 'schema' => $manifest->schema, 'lines' => $manifest->lines, 'bytes' => $manifest->bytes, 'sha256' => $manifest->sha256, 'errors' => $errors, 'exported_at' => \gmdate('c')]);
    }
    /** Cron events older than this that still have not fired mean WP-Cron is not running. */
    public const CRON_OVERDUE = 300;
    /** A cloud-side run without a report for this long is treated as lost, not running. */
    public const RUN_STALE = 6 * \HOUR_IN_SECONDS;
    /** True while a product export is scheduled (cron) or currently writing (lock). */
    public function isProductSyncPending() : bool
    {
        return $this->inFlight('product')['in_flight'];
    }
    /**
     * What is genuinely running right now — from live signals only (a lock with
     * a fresh heartbeat, a cron event that is due or barely overdue), never from
     * the run log. A log row can be stale for many reasons (missed report, cron
     * that never fired, plugin updated mid-run); none of them may block the
     * "Sync now" button for good.
     *
     * @return array{in_flight:bool, phase:?string, post_type:?string, since:?int, cron_overdue:bool}
     */
    public function inFlight(?string $onlyType = null) : array
    {
        $types = $onlyType ? [$onlyType] : \array_values((new CptHelper())->usedCPTOnSync('used'));
        if (!\in_array('product', $types, \true) && !$onlyType) {
            $types[] = 'product';
        }
        foreach ($types as $type) {
            $lock = new Lock((string) $type);
            if ($lock->held()) {
                return ['in_flight' => \true, 'phase' => 'exporting', 'post_type' => (string) $type, 'since' => $lock->since(), 'cron_overdue' => \false];
            }
        }
        $now = \time();
        $overdue = \false;
        foreach (self::scheduledEvents() as $event) {
            $type = $event['post_type'];
            if ($onlyType && $type !== $onlyType && $type !== '*') {
                continue;
            }
            if ($event['timestamp'] >= $now - self::CRON_OVERDUE) {
                // Due now or within the last few minutes: cron is about to pick it up.
                return ['in_flight' => \true, 'phase' => 'scheduled', 'post_type' => $type, 'since' => $event['timestamp'], 'cron_overdue' => \false];
            }
            $overdue = \true;
            // still in the queue long after its time: WP-Cron is not firing
        }
        return ['in_flight' => \false, 'phase' => null, 'post_type' => null, 'since' => null, 'cron_overdue' => $overdue];
    }
    /**
     * "Clear history": forget the run log and every local state that could hold
     * the "Sync now" button — overdue cron events and locks whose holder stopped
     * heart-beating. A lock refreshed in the last two minutes belongs to an
     * export that is really writing and is left alone.
     */
    public function resetLocalState() : array
    {
        Reporter::clear();
        $cleared = self::clearOverdueEvents();
        $released = [];
        $types = \array_values((new CptHelper())->usedCPTOnSync('used'));
        $types[] = 'product';
        foreach (\array_unique($types) as $type) {
            $lock = new Lock((string) $type);
            $since = $lock->since();
            if ($since !== null && $since < \time() - 120) {
                $lock->release();
                $released[] = (string) $type;
            }
        }
        return ['cron_events_cleared' => $cleared, 'locks_released' => $released];
    }
    /** @return array<int, array{hook:string, timestamp:int, args:array, post_type:string}> our pending cron events */
    public static function scheduledEvents() : array
    {
        $crons = \_get_cron_array();
        $out = [];
        if (!\is_array($crons)) {
            return $out;
        }
        foreach ($crons as $timestamp => $hooks) {
            foreach ([self::SCHEDULED_SYNC_HOOK, self::SCHEDULED_INITIAL_SYNC_HOOK] as $hook) {
                foreach ($hooks[$hook] ?? [] as $event) {
                    $args = $event['args'] ?? [];
                    $out[] = ['hook' => $hook, 'timestamp' => (int) $timestamp, 'args' => $args, 'post_type' => $hook === self::SCHEDULED_INITIAL_SYNC_HOOK ? '*' : (string) ($args[1] ?? 'product')];
                }
            }
        }
        return $out;
    }
    /**
     * Drop our cron events that WP-Cron never fired, so a new request can be
     * scheduled instead of "already scheduled" silently doing nothing.
     */
    public static function clearOverdueEvents() : int
    {
        $n = 0;
        foreach (self::scheduledEvents() as $event) {
            if ($event['timestamp'] < \time() - self::CRON_OVERDUE) {
                \wp_unschedule_event($event['timestamp'], $event['hook'], $event['args']);
                $n++;
            }
        }
        return $n;
    }
    public function scheduleDataSync($from, $post_type = 'product', int $delay = 0) : bool
    {
        $from = \sanitize_key($from);
        $post_type = \sanitize_key($post_type);
        $args = [$from, $post_type];
        $next = \wp_next_scheduled(self::SCHEDULED_SYNC_HOOK, $args);
        if ($next && $next >= \time() - self::CRON_OVERDUE) {
            return \true;
        }
        if ($next) {
            // Sat in the queue past its time: WP-Cron is not firing. Re-arm and spawn.
            \wp_unschedule_event($next, self::SCHEDULED_SYNC_HOOK, $args);
        }
        $scheduled = \wp_schedule_single_event(\time() + \max(0, $delay), self::SCHEDULED_SYNC_HOOK, $args);
        if ($scheduled && \function_exists('spawn_cron')) {
            \spawn_cron(\time() + \max(0, $delay));
        }
        return (bool) $scheduled;
    }
    public function processScheduledDataSync($from, $post_type = 'product') : void
    {
        if (\ReviewX\Utilities\SiteMove::isMoved()) {
            return;
            // paused until the admin resyncs on the new domain
        }
        if ($this->dataSync($from, $post_type)) {
            (new \ReviewX\Services\CacheServices())->refreshPendingReviewNoticeSummary();
        }
    }
    public function scheduleInitialDataSync($from, $cpt_from = 'default', int $delay = 0) : bool
    {
        $from = \sanitize_key($from);
        $cpt_from = \sanitize_key($cpt_from);
        $args = [$from, $cpt_from];
        $next = \wp_next_scheduled(self::SCHEDULED_INITIAL_SYNC_HOOK, $args);
        if ($next && $next >= \time() - self::CRON_OVERDUE) {
            return \true;
        }
        if ($next) {
            // Sat in the queue past its time: WP-Cron is not firing. Re-arm and spawn.
            \wp_unschedule_event($next, self::SCHEDULED_INITIAL_SYNC_HOOK, $args);
        }
        $scheduled = \wp_schedule_single_event(\time() + \max(0, $delay), self::SCHEDULED_INITIAL_SYNC_HOOK, $args);
        if ($scheduled && \function_exists('spawn_cron')) {
            \spawn_cron(\time() + \max(0, $delay));
        }
        return (bool) $scheduled;
    }
    public function processScheduledInitialDataSync($from, $cpt_from = 'default') : void
    {
        if (\ReviewX\Utilities\SiteMove::isMoved()) {
            return;
            // paused until the admin resyncs on the new domain
        }
        // A full export can outlast the default limit; the guard keeps it safe on hosts
        // where the function is disabled.
        // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
        if (\function_exists('set_time_limit')) {
            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
            @\set_time_limit(0);
        }
        if (!$this->dataSync($from, 'product')) {
            return;
        }
        \sleep(1);
        $enabled_post_types = (new CptHelper())->usedCPTOnSync('used');
        unset($enabled_post_types['product']);
        foreach ($enabled_post_types as $post_type) {
            $this->dataSync($cpt_from, $post_type);
            \sleep(1);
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
        // Private, unguessable directory: the file holds customer and order data.
        $storage_dir = \ReviewX\Utilities\PrivateStorage::dir();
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
        // The manual file goes to the v1 upload endpoint: render rows in the v1 shape.
        Helper::setJsonlLineShaper(static fn(array $row): array => Line::shape($row, Line::SCHEMA_V1));
        $action = $data['action'] ?? '';
        $totalLines = 0;
        if ("users" === $action) {
            $totalLines = (int) \get_option('rvx_sync_number', 0);
            $userSync = new UserSyncService();
            $totalLines += $userSync->syncUser($buffer);
            if (\class_exists('WooCommerce') || $this->dataSyncHandler->wc_data_exists_in_db()) {
                $totalLines += $userSync->syncGuestCustomers($buffer);
            }
            \update_option('rvx_sync_number', $totalLines);
        }
        if ("categories" === $action) {
            if (\class_exists('WooCommerce') || $this->dataSyncHandler->wc_data_exists_in_db()) {
                $processProduct = new ProductSyncService();
                $totalLines = (int) \get_option('rvx_sync_number', 0);
                $totalLines += $processProduct->processProductForSync($buffer, 'product');
                \update_option('rvx_sync_number', $totalLines);
            }
        }
        if ("reviews" === $action) {
            if (\class_exists('WooCommerce') || $this->dataSyncHandler->wc_data_exists_in_db()) {
                $totalLines = (int) \get_option('rvx_sync_number', 0);
                $totalLines += (new ReviewSyncService())->processReviewForSync($buffer, 'product');
                \update_option('rvx_sync_number', $totalLines);
            }
        }
        if ("order" === $action) {
            if (\class_exists('WooCommerce') || $this->dataSyncHandler->wc_data_exists_in_db()) {
                $order = new OrderItemSyncService();
                $totalLines = (int) \get_option('rvx_sync_number', 0);
                $totalLines += $order->syncOrder($buffer);
                $totalLines += $order->syncOrderItem($buffer);
                \update_option('rvx_sync_number', $totalLines);
            }
        }
        if ("discount" === $action) {
            if (\class_exists('WooCommerce') || $this->dataSyncHandler->wc_data_exists_in_db()) {
                $totalLines = (int) \get_option('rvx_sync_number', 0);
                $totalLines += $this->discountSyncService->processDiscountForSync($buffer);
                \update_option('rvx_sync_number', $totalLines);
            }
        }
        // Flush the residual buffer and detach the sink (append handle).
        Helper::flushJsonlSink($buffer);
        Helper::setJsonlLineShaper(null);
        if (isset($manualFh) && \is_resource($manualFh)) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
            \fclose($manualFh);
        } elseif ($buffer !== '') {
            // fopen failed earlier — fall back to a single append write so no data is lost.
            $current = $wp_filesystem->exists($file_path) ? $wp_filesystem->get_contents($file_path) : '';
            $wp_filesystem->put_contents($file_path, $current . $buffer, \FS_CHMOD_FILE);
        }
        if ("api" === $action) {
            $totalLines = (int) \get_option('rvx_sync_number', 0);
            return $this->dataSyncFile($file_path, 'register', $totalLines);
        }
    }
}
