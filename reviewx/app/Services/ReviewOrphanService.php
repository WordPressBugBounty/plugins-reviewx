<?php

namespace ReviewX\Services;

\defined('ABSPATH') || exit;
use ReviewX\Api\BaseApi;
use ReviewX\Api\ReviewsApi;
use RuntimeException;
/**
 * Orphan reviews: reviews ReviewX Cloud still has whose WordPress comment is gone.
 *
 * They come from failed writes in earlier versions (a rolled-back WordPress insert whose
 * live-sync event still reached the cloud) and skew the product's count and average. The
 * scan pages through the cloud's review index and checks every wp_id against wp_comments;
 * the merchant then removes the ones they choose. A comment in the trash or spam still
 * exists, so it is never reported.
 */
class ReviewOrphanService extends \ReviewX\Services\Service
{
    private const REPORT_OPTION = 'rvx_orphan_review_scan_report';
    private const PAGE_SIZE = 1000;
    private const MAX_PAGES = 500;
    // 500k reviews
    private const REPORT_ROWS = 2000;
    // rows kept for the table; the count covers all
    private const DELETE_CHUNK = 500;
    /** @var ReviewsApi any object with wpIndex() and deleteOrphans() (tests pass a fake) */
    private object $reviewsApi;
    private \ReviewX\Services\CacheServices $cacheServices;
    public function __construct(?object $reviewsApi = null, ?\ReviewX\Services\CacheServices $cacheServices = null)
    {
        $this->reviewsApi = $reviewsApi ?? new ReviewsApi();
        $this->cacheServices = $cacheServices ?? new \ReviewX\Services\CacheServices();
    }
    public function getReport() : array
    {
        $report = \get_option(self::REPORT_OPTION);
        return \is_array($report) ? $report : $this->emptyReport();
    }
    public function scan() : array
    {
        $orphans = [];
        $checked = 0;
        $after = 0;
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $response = $this->reviewsApi->wpIndex($after, self::PAGE_SIZE);
            $this->assertOk($response);
            $data = $response->getApiData();
            $rows = \is_array($data['rows'] ?? null) ? $data['rows'] : [];
            $checked += \count($rows);
            $missing = $this->missingInWordPress(\array_map(static fn($row) => (int) ($row['wp_id'] ?? 0), $rows));
            foreach ($rows as $row) {
                $wpId = (int) ($row['wp_id'] ?? 0);
                if ($wpId > 0 && isset($missing[$wpId])) {
                    $orphans[$wpId] = $this->reportRow($row);
                }
            }
            $after = (int) ($data['next_after'] ?? 0);
            if ($after <= 0) {
                break;
            }
        }
        $report = ['has_scan' => \true, 'scanned_at' => \wp_date(\get_option('date_format') . ' ' . \get_option('time_format')), 'stats' => ['orphans' => \count($orphans), 'posts_affected' => \count(\array_unique(\array_column($orphans, 'wp_post_id'))), 'checked' => $checked], 'orphans' => \array_slice(\array_values($orphans), 0, self::REPORT_ROWS), 'orphan_ids' => \array_keys($orphans)];
        \update_option(self::REPORT_OPTION, $report, \false);
        return $report;
    }
    /**
     * Delete the chosen orphans (all reported ones when $wpIds is empty) from the cloud. Each id
     * is checked against WordPress again first, so a review restored since the scan is kept.
     */
    public function remove(array $wpIds = []) : array
    {
        $report = $this->getReport();
        $reported = \array_map('intval', (array) ($report['orphan_ids'] ?? []));
        $targets = $wpIds ? \array_values(\array_intersect($reported, \array_map('intval', $wpIds))) : $reported;
        $targets = \array_keys($this->missingInWordPress($targets));
        $deleted = 0;
        foreach (\array_chunk($targets, self::DELETE_CHUNK) as $chunk) {
            $response = $this->reviewsApi->deleteOrphans($chunk);
            $this->assertOk($response);
            $deleted += (int) ($response->getApiData()['deleted'] ?? 0);
        }
        if ($targets) {
            $this->cacheServices->removeCache();
            $gone = \array_flip($targets);
            $report['orphans'] = \array_values(\array_filter((array) ($report['orphans'] ?? []), static fn($row) => !isset($gone[(int) $row['wp_id']])));
            $report['orphan_ids'] = \array_values(\array_diff($reported, $targets));
            $report['stats']['orphans'] = \count($report['orphan_ids']);
            $report['stats']['posts_affected'] = \count(\array_unique(\array_column($report['orphans'], 'wp_post_id')));
            \update_option(self::REPORT_OPTION, $report, \false);
        }
        return [
            'deleted' => $deleted,
            'requested' => \count($targets),
            'report' => $report,
            /* translators: %d: number of reviews removed from ReviewX Cloud. */
            'message' => \sprintf(\_n('%d orphan review removed.', '%d orphan reviews removed.', $deleted, 'reviewx'), $deleted),
        ];
    }
    /**
     * The given comment ids that have no row in wp_comments, as [id => true].
     *
     * @param int[] $ids
     */
    public function missingInWordPress(array $ids) : array
    {
        global $wpdb;
        $ids = \array_values(\array_unique(\array_filter(\array_map('intval', $ids), static fn(int $id) => $id > 0)));
        if (!$ids) {
            return [];
        }
        $found = [];
        foreach (\array_chunk($ids, 1000) as $chunk) {
            $placeholders = \implode(',', \array_fill(0, \count($chunk), '%d'));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a scan over ids, placeholders built above
            foreach ((array) $wpdb->get_col($wpdb->prepare("SELECT comment_ID FROM {$wpdb->comments} WHERE comment_ID IN ({$placeholders})", ...$chunk)) as $id) {
                $found[(int) $id] = \true;
            }
        }
        $missing = [];
        foreach ($ids as $id) {
            if (!isset($found[$id])) {
                $missing[$id] = \true;
            }
        }
        return $missing;
    }
    private function reportRow(array $row) : array
    {
        $postId = (int) ($row['wp_post_id'] ?? 0);
        $title = (string) ($row['post_title'] ?? '');
        if ($title === '' && $postId > 0) {
            $title = (string) \get_the_title($postId);
        }
        return ['wp_id' => (int) $row['wp_id'], 'wp_unique_id' => (string) ($row['wp_unique_id'] ?? ''), 'wp_post_id' => $postId, 'post_title' => $title, 'post_type' => (string) ($row['post_type'] ?? ''), 'reviewer_name' => (string) ($row['reviewer_name'] ?? ''), 'reviewer_email' => (string) ($row['reviewer_email'] ?? ''), 'rating' => (float) ($row['rating'] ?? 0), 'feedback' => (string) ($row['feedback'] ?? ''), 'created_at' => (string) ($row['created_at'] ?? '')];
    }
    private function assertOk($response) : void
    {
        if (BaseApi::isV2Missing($response)) {
            throw new RuntimeException(\__('Your ReviewX Cloud does not support the orphan check yet. Try again after it has been updated.', 'reviewx'), 426);
        }
        $code = \is_object($response) && \method_exists($response, 'getStatusCode') ? (int) $response->getStatusCode() : 0;
        if ($code < 200 || $code >= 300) {
            throw new RuntimeException(\__('ReviewX Cloud could not be reached. Try again in a moment.', 'reviewx'), $code ?: 503);
        }
    }
    private function emptyReport() : array
    {
        return ['has_scan' => \false, 'scanned_at' => null, 'stats' => ['orphans' => 0, 'posts_affected' => 0, 'checked' => 0], 'orphans' => [], 'orphan_ids' => []];
    }
}
