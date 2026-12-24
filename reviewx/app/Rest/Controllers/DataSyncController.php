<?php

namespace ReviewX\Rest\Controllers;

\defined("ABSPATH") || exit;
use WP_REST_Request;
use ReviewX\Models\Site;
use ReviewX\Services\CacheServices;
use ReviewX\Services\CptService;
use ReviewX\Services\DataSyncService;
use ReviewX\Sync\Bulk\ExportFile;
use ReviewX\Sync\Bulk\Reporter;
use ReviewX\Sync\Bulk\Ticker;
use ReviewX\Sync\Bulk\Transport;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Services\SettingService;
use ReviewX\Utilities\Helper;
use Throwable;
class DataSyncController
{
    /** Percent of the progress bar for the work on this site; the rest is the cloud's import. */
    private const LOCAL_SHARE = 60;
    protected SettingService $settingService;
    protected DataSyncService $dataSyncService;
    protected CptService $cptService;
    protected CacheServices $cacheServices;
    public function __construct()
    {
        $this->dataSyncService = new DataSyncService();
        $this->settingService = new SettingService();
        $this->cptService = new CptService();
        $this->cacheServices = new CacheServices();
    }
    public function dataSync()
    {
        $resp = $this->dataSyncService->dataSync('default');
        if ($resp) {
            return Helper::rvxApi()->success('Data Sync Success');
        } else {
            return Helper::rvxApi()->fails('Data Sync Failed');
        }
    }
    public function dataSynComplete()
    {
        // Update all DB settings from API to WP DB
        $this->updateSettingsOnSync();
        (new \ReviewX\Services\DiscountService())->clearCouponCodesCache();
        $this->cacheServices->refreshPendingReviewNoticeSummary();
        return Site::where("is_saas_sync", 0)->update(['is_saas_sync' => 1]);
    }
    /**
     * Completion report pushed by ReviewX Cloud (v2): totals, per-line reasons
     * and a sample. Stored in the run log; the settings refresh that the v1
     * completion webhook performs happens here too.
     */
    public function dataSyncReport(WP_REST_Request $request)
    {
        $report = $request->get_json_params();
        if (!\is_array($report) || empty($report['run_id'])) {
            return Helper::rvxApi()->fails('run_id missing', 422);
        }
        $this->storeReport($report);
        return Helper::rvxApi(['run_id' => $report['run_id']])->success('Report stored');
    }
    /** What a finished run changes on this site, whether the cloud told us or we asked. */
    public function storeReport(array $report) : void
    {
        Reporter::applyReport($report);
        // The cloud has the data now; do not keep the export (customer and order data) on disk.
        if (\in_array($report['status'] ?? '', ['completed', 'partial'], \true)) {
            ExportFile::forget((string) ($report['post_type'] ?? 'product'));
        }
        if (($report['post_type'] ?? 'product') === 'product' && \in_array($report['status'] ?? '', ['completed', 'partial'], \true)) {
            $this->updateSettingsOnSync();
            (new \ReviewX\Services\DiscountService())->clearCouponCodesCache();
            $this->cacheServices->refreshPendingReviewNoticeSummary();
            Site::where("is_saas_sync", 0)->update(['is_saas_sync' => 1]);
        }
    }
    /**
     * ReviewX Cloud asks a connected store that has not finished a sync to go on with it.
     * Continues what is waiting; starts a sync only when none ever got through.
     */
    public function syncNudge()
    {
        $started = \false;
        if (Client::has() && !Client::getSyncFlag() && !$this->dataSyncService->isProductSyncPending() && !Reporter::hasOpen()) {
            Transport::forgetProbe();
            $started = $this->dataSyncService->scheduleInitialDataSync('nudge', 'nudge');
        } else {
            Ticker::start();
        }
        return Helper::rvxApi(['started' => $started, 'in_flight' => $this->dataSyncService->inFlight()])->success('Sync checked');
    }
    /** Tools → Data sync: recent runs, the current notice, and what is in flight. */
    public function syncLog()
    {
        \header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
        Ticker::assist();
        $this->dataSyncService->reconcileLog();
        $flight = $this->dataSyncService->inFlight();
        return Helper::rest(['runs' => Reporter::all(), 'notice' => Reporter::currentNotice(), 'in_flight' => $flight, 'pending' => $flight['in_flight'], 'post_types' => \array_values((new \ReviewX\CPT\CptHelper())->usedCPTOnSync('used'))])->success('Sync log');
    }
    /** Tools → Data sync → "Sync now": schedule an export (all used types, or one). */
    public function syncRun(WP_REST_Request $request)
    {
        $postType = \sanitize_key((string) $request->get_param('post_type'));
        $flight = $this->dataSyncService->inFlight($postType === '' || $postType === 'all' ? null : $postType);
        if ($flight['in_flight']) {
            return Helper::rvxApi(['in_flight' => $flight])->fails(\__('A sync is already running. It will finish on its own; try again in a few minutes.', 'reviewx'), 409);
        }
        Transport::forgetProbe();
        if ($postType === '' || $postType === 'all') {
            $scheduled = $this->dataSyncService->scheduleInitialDataSync('manual', 'manual');
        } else {
            $scheduled = $this->dataSyncService->scheduleDataSync('manual', $postType);
        }
        return $scheduled ? Helper::rest(['scheduled' => \true])->success('Sync scheduled') : Helper::rvxApi()->fails('Could not schedule the sync', 500);
    }
    /** Tools → Data sync → "Clear history": wipe the run log and unblock local state. */
    public function clearSyncLog()
    {
        $result = $this->dataSyncService->resetLocalState();
        return Helper::rest($result + ['in_flight' => $this->dataSyncService->inFlight()])->success('History cleared');
    }
    public function dismissSyncNotice()
    {
        Reporter::clearNotice();
        return Helper::rest([])->success('Dismissed');
    }
    public function syncStatus()
    {
        \header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
        \header("Pragma: no-cache");
        // Somebody is watching the progress: move the sync along if nothing else does.
        Ticker::assist();
        // A product export waiting or running on this site has not reached the cloud
        // yet, so the cloud would still report the previous run as complete and the
        // progress overlay would close before it started. Report "in progress" locally.
        $local = $this->dataSyncService->inFlight('product');
        if ($local['in_flight']) {
            return $this->syncProgress((int) \floor($local['percentage'] * self::LOCAL_SHARE / 100), $local['message']);
        }
        $run = Reporter::latest('product');
        if (($run['status'] ?? '') === 'processing' && ($run['transport'] ?? '') !== 'v1') {
            $this->dataSyncService->reconcileLog();
            // asks the cloud about this run and stores the answer
            $run = Reporter::latest('product') ?? $run;
            if (($run['status'] ?? '') === 'processing') {
                $done = (int) ($run['success'] ?? 0) + (int) ($run['failed'] ?? 0);
                $total = (int) ($run['total'] ?? 0);
                $share = $total > 0 ? \min(1, $done / $total) : 0;
                return $this->syncProgress(\min(99, self::LOCAL_SHARE + (int) \floor((100 - self::LOCAL_SHARE) * $share)));
            }
        }
        if (\in_array($run['status'] ?? '', ['failed', 'checksum_mismatch', 'stale'], \true)) {
            $errors = (array) ($run['errors'] ?? []);
            return Helper::rest(['progress_status_percentage' => 0, 'sync_stats' => 0, 'state' => 'failed', 'message' => $errors ? (string) \end($errors) : \__('ReviewX Cloud could not import the data.', 'reviewx')])->success('DB Sync status loaded');
        }
        $response = $this->dataSyncService->syncStatus();
        if (!empty($response->getApiData()['sync_stats']) && $response->getApiData()['sync_stats'] === 1) {
            // Update all DB settings from API to WP DB
            $this->updateSettingsOnSync();
            (new \ReviewX\Services\DiscountService())->clearCouponCodesCache();
            $this->cacheServices->refreshPendingReviewNoticeSummary();
            Site::where("is_saas_sync", 0)->update(['is_saas_sync' => 1]);
        }
        return Helper::saasResponse($response);
    }
    private function syncProgress(int $percentage, string $message = '')
    {
        return Helper::rest(['progress_status_percentage' => $percentage, 'sync_stats' => 0, 'pending' => 'local', 'state' => 'running', 'message' => $message])->success('DB Sync status loaded');
    }
    public function updateSettingsOnSync()
    {
        $local_cpt_settings = $this->getStoredCptSettings();
        $local_widget_settings = $this->settingService->getWidgetSettings();
        $local_review_settings = $this->getStoredReviewSettingsByPostType($local_cpt_settings);
        $remote_cpt_settings = $this->refreshCptSettingsFromSaas();
        $this->syncLocalCptSettingsToSaas($local_cpt_settings, $remote_cpt_settings);
        $remote_cpt_settings = $this->refreshCptSettingsFromSaas();
        $this->syncLocalCptStatusesToSaas($local_cpt_settings, $remote_cpt_settings);
        $remote_cpt_settings = $this->refreshCptSettingsFromSaas();
        $post_types = $this->resolveReviewSettingsPostTypes($local_review_settings, $remote_cpt_settings);
        foreach ($post_types as $post_type) {
            $this->restoreReviewSettingsAfterSync($post_type, $local_review_settings[$post_type] ?? []);
        }
        $this->restoreWidgetSettingsAfterSync($local_widget_settings);
        $this->pullPerPostTypeWidgetSettings($post_types);
    }
    /**
     * Per-post-type widget overrides (plugin 3.0 / API v2). The SaaS is the source
     * of truth; the local mirror is what the storefront reads. A 404 means an
     * older SaaS — nothing to pull, the default stays global.
     */
    private function pullPerPostTypeWidgetSettings(array $post_types) : void
    {
        foreach ($post_types as $post_type) {
            $post_type = \strtolower((string) $post_type);
            if ($post_type === '' || $post_type === 'product') {
                continue;
            }
            try {
                $response = (new \ReviewX\Api\SettingApi())->getWidgetSettingsForPostType($post_type);
                if (\ReviewX\Api\BaseApi::isV2Missing($response)) {
                    return;
                }
                if ($this->isSuccessfulApiResponse($response)) {
                    $data = $response->getApiData();
                    $this->settingService->updateWidgetSettingsForPostType($post_type, $data['widget_settings'] ?? [], !empty($data['inherit']));
                }
            } catch (Throwable $e) {
                // Sync must not fail because one override could not be fetched.
            }
        }
    }
    public function dataManualSync($request)
    {
        try {
            $response = $this->dataSyncService->dataManualSync($request->get_params());
            if (!\is_object($response) || !\method_exists($response, 'autoParse')) {
                // Every step but the last (`action=api`) only writes the export file and
                // has no cloud answer to pass on.
                return Helper::rvxApi(['done' => \false])->success(\__('Sync data prepared', 'reviewx'));
            }
            if ($this->isSuccessfulApiResponse($response)) {
                (new \ReviewX\Services\DiscountService())->clearCouponCodesCache();
                $this->cacheServices->refreshPendingReviewNoticeSummary();
            }
            return Helper::saasResponse($response);
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails(\__('Manual sync failed', 'reviewx'), $e->getCode() ?: 500);
        }
    }
    public function syncedData(WP_REST_Request $request)
    {
        // Prevent PHP timeouts or premature disconnection during bulk JSONL streaming
        // A full export can outlast the default limit; the guard keeps it safe on hosts
        // where the function is disabled.
        // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
        if (\function_exists('set_time_limit')) {
            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
            @\set_time_limit(0);
        }
        if (\function_exists('ignore_user_abort')) {
            @\ignore_user_abort(\true);
        }
        $post_type = $request->get_param('post_type') ?? 'product';
        // Sanitize just in case:
        $post_type = \sanitize_key($post_type);
        $file_path = ExportFile::path($post_type);
        global $wp_filesystem;
        if (empty($wp_filesystem)) {
            require_once \ABSPATH . 'wp-admin/includes/file.php';
            \WP_Filesystem();
        }
        if (!$wp_filesystem->exists($file_path)) {
            return Helper::rvxApi()->fails('File not found for post_type: ' . $post_type, 404);
        }
        $file_size = (int) $wp_filesystem->size($file_path);
        // Flush and close all output buffers before setting headers to prevent PHP notices or whitespace
        // from corrupting headers or prefixing the JSONL stream
        while (\ob_get_level() > 0) {
            \ob_end_clean();
        }
        \header('Content-Description: File Transfer');
        \header('Content-Type: application/jsonl; charset=utf-8');
        \header('Content-Disposition: attachment; filename="' . \basename($file_path) . '"');
        \header('Expires: 0');
        \header('Cache-Control: no-cache, no-store, must-revalidate');
        \header('Pragma: no-cache');
        \header('Content-Length: ' . $file_size);
        // Stream the file in constant memory
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming a local export file to the client
        \readfile($file_path);
        exit;
    }
    private function getStoredCptSettings() : array
    {
        $cpt_settings = \get_option('_rvx_cpt_settings', []);
        return \is_array($cpt_settings) ? $cpt_settings : [];
    }
    private function getStoredReviewSettingsByPostType(array $local_cpt_settings) : array
    {
        $review_settings = ['product' => $this->settingService->getReviewSettings('product')];
        foreach ($this->mapCptEntriesByPostType($local_cpt_settings) as $post_type => $cpt_setting) {
            $review_settings[$post_type] = $this->settingService->getReviewSettings($post_type);
        }
        return $review_settings;
    }
    private function refreshCptSettingsFromSaas() : array
    {
        $response = (new \ReviewX\Rest\Controllers\CptController())->cptGetOnSync();
        $data = $response[1]['data'] ?? [];
        if (\is_array($data)) {
            return $data;
        }
        return $this->getStoredCptSettings();
    }
    private function syncLocalCptSettingsToSaas(array $local_cpt_settings, array $remote_cpt_settings) : void
    {
        $remote_cpt_map = $this->mapCptEntriesByPostType($remote_cpt_settings);
        foreach ($this->mapCptEntriesByPostType($local_cpt_settings) as $post_type => $local_cpt) {
            $configuration = $this->normalizeCptConfiguration($local_cpt['configuration'] ?? [], $post_type);
            if (!$this->hasMeaningfulCptConfiguration($configuration)) {
                continue;
            }
            try {
                if (isset($remote_cpt_map[$post_type]['uid'])) {
                    $this->cptService->cptUpdate(['uid' => $remote_cpt_map[$post_type]['uid'], 'post_type' => $post_type, 'configuration' => $configuration]);
                    continue;
                }
                $this->cptService->cptStore(['post_type' => $post_type, 'configuration' => $configuration]);
            } catch (Throwable $e) {
                continue;
            }
        }
    }
    private function syncLocalCptStatusesToSaas(array $local_cpt_settings, array $remote_cpt_settings) : void
    {
        $remote_cpt_map = $this->mapCptEntriesByPostType($remote_cpt_settings);
        foreach ($this->mapCptEntriesByPostType($local_cpt_settings) as $post_type => $local_cpt) {
            if (!isset($remote_cpt_map[$post_type]['uid'])) {
                continue;
            }
            $desired_status = $this->normalizeCptStatusValue($local_cpt['status'] ?? null);
            $current_status = $this->normalizeCptStatusValue($remote_cpt_map[$post_type]['status'] ?? null);
            if ($desired_status === null || $desired_status === $current_status) {
                continue;
            }
            try {
                $this->cptService->cptStatusChange(['uid' => $remote_cpt_map[$post_type]['uid'], 'status' => $desired_status]);
            } catch (Throwable $e) {
                continue;
            }
        }
    }
    private function resolveReviewSettingsPostTypes(array $local_review_settings, array $remote_cpt_settings) : array
    {
        $post_types = ['product' => 'product'];
        foreach (\array_keys($local_review_settings) as $post_type) {
            $post_types[$post_type] = $post_type;
        }
        foreach (\array_keys($this->mapCptEntriesByPostType($remote_cpt_settings)) as $post_type) {
            $post_types[$post_type] = $post_type;
        }
        return \array_values($post_types);
    }
    private function restoreReviewSettingsAfterSync(string $post_type, array $local_review_settings) : void
    {
        $review_response = (new \ReviewX\Rest\Controllers\SettingController())->getApiReviewSettingsOnSync($post_type);
        $remote_review_settings = $review_response['data']['review_settings'] ?? [];
        if ($this->settingService->hasMeaningfulReviewSettings($local_review_settings)) {
            $merged_review_settings = $this->settingService->mergeReviewSettingsForSync(\is_array($remote_review_settings) ? $remote_review_settings : [], $local_review_settings);
            $payload = $merged_review_settings['reviews'] ?? $merged_review_settings;
            $payload['post_type'] = $post_type;
            try {
                $response = $this->settingService->saveApiReviewSettings($payload);
                if ($this->isSuccessfulApiResponse($response)) {
                    $saved_review_settings = $response->getApiData()['review_settings'] ?? [];
                    $this->settingService->syncWooCommerceOptionsFromReviewSettings($saved_review_settings, $post_type);
                    $this->settingService->updateReviewSettingsOnSync($saved_review_settings, $post_type);
                    return;
                }
            } catch (Throwable $e) {
                return;
            }
            return;
        }
        if ($this->settingService->hasMeaningfulReviewSettings($remote_review_settings)) {
            $this->settingService->syncWooCommerceOptionsFromReviewSettings($remote_review_settings, $post_type);
            $this->settingService->updateReviewSettingsOnSync($remote_review_settings, $post_type);
        }
    }
    private function restoreWidgetSettingsAfterSync(array $local_widget_settings) : void
    {
        $widget_response = (new \ReviewX\Rest\Controllers\SettingController())->getApiWidgetSettingsOnSync();
        $remote_widget_settings = $widget_response['data']['widget_settings'] ?? [];
        if ($this->settingService->hasMeaningfulWidgetSettings($local_widget_settings)) {
            $merged_widget_settings = $this->settingService->mergeSettingsWithLocalPreference(\is_array($remote_widget_settings) ? $remote_widget_settings : [], $local_widget_settings);
            try {
                $response = $this->settingService->saveWidgetSettings($merged_widget_settings);
                if ($this->isSuccessfulApiResponse($response)) {
                    $saved_widget_settings = $response->getApiData()['widget_settings'] ?? [];
                    $this->settingService->updateWidgetSettings($saved_widget_settings);
                    return;
                }
            } catch (Throwable $e) {
                return;
            }
            return;
        }
        if ($this->settingService->hasMeaningfulWidgetSettings($remote_widget_settings)) {
            $this->settingService->updateWidgetSettings($remote_widget_settings);
        }
    }
    private function mapCptEntriesByPostType(array $cpt_settings) : array
    {
        $mapped_cpts = [];
        $cpt_reviews = $cpt_settings['reviews'] ?? [];
        if (!\is_array($cpt_reviews)) {
            return $mapped_cpts;
        }
        foreach ($cpt_reviews as $cpt_setting) {
            $post_type = \strtolower((string) ($cpt_setting['post_type'] ?? ''));
            if ($post_type === '' || $post_type === 'product') {
                continue;
            }
            $mapped_cpts[$post_type] = $cpt_setting;
        }
        return $mapped_cpts;
    }
    private function hasMeaningfulCptConfiguration(array $configuration) : bool
    {
        return !empty($configuration['post_type']) && !empty($configuration['layout_type']);
    }
    private function normalizeCptConfiguration($configuration, string $post_type) : array
    {
        $configuration = \is_array($configuration) ? $configuration : [];
        $configuration = $this->normalizeLegacyCptMulticriteria($configuration);
        if (empty($configuration['post_type'])) {
            $configuration['post_type'] = $post_type;
        }
        if (empty($configuration['post_type_name'])) {
            $configuration['post_type_name'] = \ucwords(\str_replace(['-', '_'], ' ', $post_type));
        }
        if (empty($configuration['layout_type'])) {
            $configuration['layout_type'] = 'grid';
        }
        return $configuration;
    }
    private function normalizeLegacyCptMulticriteria(array $configuration) : array
    {
        if (isset($configuration['multicriteria']) || !isset($configuration['multi_criteria_reviews']) || !\is_array($configuration['multi_criteria_reviews'])) {
            return $configuration;
        }
        $legacy_multicriteria = $configuration['multi_criteria_reviews'];
        $criteria_items = $legacy_multicriteria['criteria'] ?? $legacy_multicriteria['criterias'] ?? [];
        $criteria_keys = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j'];
        $criterias = [];
        foreach ($criteria_items as $index => $criteria_item) {
            if (\is_array($criteria_item)) {
                $key = \sanitize_key($criteria_item['key'] ?? $criteria_keys[$index] ?? '');
                $name = \sanitize_text_field((string) ($criteria_item['name'] ?? ''));
            } else {
                $key = \sanitize_key($criteria_keys[$index] ?? '');
                $name = \sanitize_text_field((string) $criteria_item);
            }
            if ($key === '' || $name === '') {
                continue;
            }
            $criterias[] = ['key' => $key, 'name' => $name];
        }
        $configuration['multicriteria'] = ['enable' => !empty($legacy_multicriteria['enabled']) || !empty($legacy_multicriteria['enable']), 'criterias' => $criterias];
        return $configuration;
    }
    private function normalizeCptStatusValue($status) : ?int
    {
        if ($status === 1 || $status === '1' || $status === 'Enabled') {
            return 1;
        }
        if ($status === 0 || $status === '0' || $status === 'Disabled') {
            return 0;
        }
        return null;
    }
    private function isSuccessfulApiResponse($response) : bool
    {
        return \is_object($response) && \method_exists($response, 'getStatusCode') && $response->getStatusCode() >= 200 && $response->getStatusCode() < 300;
    }
}
