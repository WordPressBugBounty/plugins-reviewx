<?php

namespace ReviewX\Services;

\defined("ABSPATH") || exit;
use ReviewX\Api\DataSyncApi;
use ReviewX\CPT\CptHelper;
use ReviewX\Handlers\DataSyncHandler;
use ReviewX\Utilities\Helper;
use ReviewX\Sync\Bulk\JobStore;
use ReviewX\Sync\Bulk\Reporter;
use ReviewX\Sync\Bulk\Runner;
use ReviewX\Sync\Bulk\Sources;
use ReviewX\Sync\Bulk\Ticker;
use ReviewX\Sync\Payload\Line;
class DataSyncService extends \ReviewX\Services\Service
{
    public const SCHEDULED_SYNC_HOOK = 'reviewx_process_scheduled_data_sync';
    public const SCHEDULED_INITIAL_SYNC_HOOK = 'reviewx_process_scheduled_initial_data_sync';
    protected DataSyncHandler $dataSyncHandler;
    public function __construct()
    {
        $this->dataSyncHandler = new DataSyncHandler();
    }
    /**
     * Export one post type and hand the file to ReviewX Cloud.
     *
     * Returns at once: the export runs in the background, a few seconds per request
     * (Sync\Bulk\Runner), and its outcome ends in the run log (Sync\Bulk\Reporter).
     */
    public function dataSync($from, $post_type = 'product') : bool
    {
        return $this->scheduleDataSync((string) $from, (string) $post_type);
    }
    /**
     * Bring open runs in the local log up to date with the cloud (Tools → Data
     * sync). The cloud pushes a report when a run ends, but a report can be
     * missed (site unreachable, plugin updated mid-run); asking for the run's
     * status closes the gap. Local phases nobody works on any more are marked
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
        $current = Runner::current()['run_id'] ?? '';
        foreach ($open as $run) {
            $started = \strtotime((string) ($run['started_at'] ?? '')) ?: 0;
            if (\in_array($run['status'], ['exporting', 'exported'], \true)) {
                if ($run['run_id'] !== $current && $started < \time() - self::EXPORT_STALE) {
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
                    Reporter::retry($run);
                    Reporter::update($run['run_id'], ['status' => 'stale', 'errors' => \array_merge($run['errors'] ?? [], [\__('The cloud has no record of this run.', 'reviewx')]), 'finished_at' => \gmdate('c')]);
                    continue;
                }
                if (!\is_array($data) || ($data['run_id'] ?? '') !== $run['run_id']) {
                    continue;
                }
                if (\in_array($data['status'] ?? '', ['completed', 'partial', 'failed', 'checksum_mismatch'], \true)) {
                    (new \ReviewX\Rest\Controllers\DataSyncController())->storeReport($data);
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
    /** A cloud-side run without a report for this long is treated as lost, not running. */
    public const RUN_STALE = 6 * \HOUR_IN_SECONDS;
    /** An entry still "exporting" that is not the current run: left behind by an older version. */
    private const EXPORT_STALE = 900;
    /** Work is waiting but nobody touched it for this long: neither cron nor loopback gets through. */
    private const STALLED = 600;
    /** True while a product export is waiting or being worked on. */
    public function isProductSyncPending() : bool
    {
        return $this->inFlight('product')['in_flight'];
    }
    /**
     * What is genuinely going on right now, from the job itself, never from the run log: a log
     * row can be stale for many reasons (missed report, plugin updated mid-run) and must not
     * block the "Sync now" button for good.
     *
     * @return array{in_flight:bool, phase:?string, post_type:?string, since:?int, cron_overdue:bool, percentage:int, message:string}
     */
    public function inFlight(?string $onlyType = null) : array
    {
        $current = Runner::current();
        if ($current === null || $onlyType && $current['post_type'] !== $onlyType && !$this->isRequested($onlyType)) {
            return ['in_flight' => \false, 'phase' => null, 'post_type' => null, 'since' => null, 'cron_overdue' => \false, 'percentage' => 0, 'message' => ''];
        }
        return ['in_flight' => \true, 'phase' => $current['phase'], 'post_type' => $current['post_type'], 'since' => $current['since'], 'cron_overdue' => $current['progress_at'] < \time() - self::STALLED && !JobStore::claimed(), 'percentage' => $current['percentage'], 'message' => $current['message']];
    }
    private function isRequested(string $type) : bool
    {
        foreach (JobStore::requests() as $request) {
            if ($request['type'] === $type && ((int) $request['retry'] === 0 || (int) $request['not_before'] <= \time())) {
                return \true;
            }
        }
        return \false;
    }
    /**
     * "Clear history": forget the run log and everything that is waiting or half done. Work a
     * process is on at this moment is left alone.
     */
    public function resetLocalState() : array
    {
        Reporter::clear();
        return ['stopped' => Runner::abandon()];
    }
    /** Export one post type in the background. */
    public function scheduleDataSync($from, $post_type = 'product', int $delay = 0) : bool
    {
        $this->request((string) $post_type, (string) $from, $delay);
        Ticker::start($delay);
        return \true;
    }
    /** Export products with their customers, orders and reviews, then every other used post type. */
    public function scheduleInitialDataSync($from, $cpt_from = 'default', int $delay = 0) : bool
    {
        $this->request('product', (string) $from, $delay);
        foreach ((new CptHelper())->usedCPTOnSync('used') as $post_type) {
            if ($post_type !== 'product') {
                $this->request((string) $post_type, (string) $cpt_from, $delay);
            }
        }
        Ticker::start($delay);
        return \true;
    }
    private function request(string $post_type, string $from, int $delay) : void
    {
        $post_type = \sanitize_key($post_type);
        if ($post_type !== '') {
            JobStore::request($post_type, \sanitize_key($from) ?: 'default', $delay > 0 ? \time() + $delay : 0);
        }
    }
    /** Cron events queued by versions before 3.3.2 still arrive here. */
    public function processScheduledDataSync($from, $post_type = 'product') : void
    {
        $this->scheduleDataSync($from, $post_type);
    }
    public function processScheduledInitialDataSync($from, $cpt_from = 'default') : void
    {
        $this->scheduleInitialDataSync($from, $cpt_from);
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
    /** @param string[] $steps */
    private function drain(array $steps, string &$buffer) : int
    {
        return Sources::drain('product', $steps, $buffer);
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
            $totalLines += $this->drain(['customers', 'guests'], $buffer);
            \update_option('rvx_sync_number', $totalLines);
        }
        if ("categories" === $action) {
            if (\class_exists('WooCommerce') || $this->dataSyncHandler->wc_data_exists_in_db()) {
                $totalLines = (int) \get_option('rvx_sync_number', 0);
                $totalLines += $this->drain(['products'], $buffer);
                \update_option('rvx_sync_number', $totalLines);
            }
        }
        if ("reviews" === $action) {
            if (\class_exists('WooCommerce') || $this->dataSyncHandler->wc_data_exists_in_db()) {
                $totalLines = (int) \get_option('rvx_sync_number', 0);
                $totalLines += $this->drain(['reviews'], $buffer);
                \update_option('rvx_sync_number', $totalLines);
            }
        }
        if ("order" === $action) {
            if (\class_exists('WooCommerce') || $this->dataSyncHandler->wc_data_exists_in_db()) {
                $totalLines = (int) \get_option('rvx_sync_number', 0);
                $totalLines += $this->drain(['orders', 'items'], $buffer);
                \update_option('rvx_sync_number', $totalLines);
            }
        }
        if ("discount" === $action) {
            if (\class_exists('WooCommerce') || $this->dataSyncHandler->wc_data_exists_in_db()) {
                $totalLines = (int) \get_option('rvx_sync_number', 0);
                $totalLines += $this->drain(['coupons'], $buffer);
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
