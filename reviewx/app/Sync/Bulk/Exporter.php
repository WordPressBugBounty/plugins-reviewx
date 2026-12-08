<?php

namespace ReviewX\Sync\Bulk;

\defined('ABSPATH') || exit;
// This file streams NDJSON to disk and cleans up its own temp parts: WP_Filesystem
// has no streaming API, so the native calls are deliberate. A trailing ignore does
// not survive php-scoper's reformatting, hence the file-level disable.
// phpcs:disable WordPress.WP.AlternativeFunctions
use ReviewX\Handlers\DataSyncHandler;
use ReviewX\Services\DiscountSyncService;
use ReviewX\Services\OrderItemSyncService;
use ReviewX\Services\ProductSyncService;
use ReviewX\Services\ReviewSyncService;
use ReviewX\Services\UserSyncService;
use ReviewX\Sync\Payload\Line;
use ReviewX\Utilities\Helper;
/**
 * Writes one post type's bulk export (JSONL) to the private sync directory (see PrivateStorage).
 *
 * Streams through a `.part` file and renames it into place, so the published
 * file is always whole. Each source runs in its own try/catch: one broken
 * source (a missing WooCommerce table, a fatal in a meta decoder) no longer
 * aborts the whole export silently — the rest is exported and the error is
 * carried in `errors()` so the run is reported as partial.
 */
final class Exporter
{
    public const DIR = 'reviewx';
    /** @var string[] */
    private array $errors = [];
    private ?\ReviewX\Sync\Bulk\Lock $lock;
    private ?UserSyncService $users;
    private ?ProductSyncService $products;
    private ?ReviewSyncService $reviews;
    private ?OrderItemSyncService $orders;
    private ?DiscountSyncService $discounts;
    private ?DataSyncHandler $wc;
    // Assigned by hand, not promoted: the plugin supports PHP 7.4.
    public function __construct(?\ReviewX\Sync\Bulk\Lock $lock = null, ?UserSyncService $users = null, ?ProductSyncService $products = null, ?ReviewSyncService $reviews = null, ?OrderItemSyncService $orders = null, ?DiscountSyncService $discounts = null, ?DataSyncHandler $wc = null)
    {
        $this->lock = $lock;
        $this->users = $users;
        $this->products = $products;
        $this->reviews = $reviews;
        $this->orders = $orders;
        $this->discounts = $discounts;
        $this->wc = $wc;
        $this->users ??= new UserSyncService();
        $this->products ??= new ProductSyncService();
        $this->reviews ??= new ReviewSyncService();
        $this->orders ??= new OrderItemSyncService();
        $this->discounts ??= new DiscountSyncService();
        $this->wc ??= new DataSyncHandler();
    }
    /** @return string[] per-source failures from the last run */
    public function errors() : array
    {
        return $this->errors;
    }
    public static function directory() : string
    {
        // Private, unguessable directory: the export holds customer and order data.
        return \ReviewX\Utilities\PrivateStorage::dir();
    }
    /** Fixed per-type file name — the pull endpoint (`synced/data`) serves it. */
    public static function fileName(string $postType) : string
    {
        return $postType === 'product' ? 'shop-bulk-data.jsonl' : $postType . '-cpt-bulk-data.jsonl';
    }
    public function run(string $postType, string $from, int $schema, ?string $runId = null) : \ReviewX\Sync\Bulk\Manifest
    {
        $postType = \sanitize_key($postType);
        $runId ??= \ReviewX\Sync\Bulk\Manifest::newRunId($postType);
        $this->errors = [];
        // A full export can outlast the default limit; the guard keeps it safe on hosts
        // where the function is disabled.
        // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
        if (\function_exists('set_time_limit')) {
            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
            @\set_time_limit(0);
        }
        // Shortest round-trip float repr (4.34, not 4.3399999999999999) regardless of php.ini.
        // Full float precision in the exported JSON; without it ratings round badly.
        // phpcs:ignore WordPress.PHP.IniSet.Risky, Squiz.PHP.DiscouragedFunctions.Discouraged
        @\ini_set('serialize_precision', '-1');
        $dir = self::directory();
        if (!\is_dir($dir)) {
            \wp_mkdir_p($dir);
        }
        $final = $dir . '/' . self::fileName($postType);
        $part = $final . '.' . \uniqid('tmp', \true) . '.part';
        $fh = \fopen($part, 'w');
        if ($fh === \false) {
            throw new \RuntimeException('Unable to open sync file for writing: ' . \esc_html($part));
        }
        $buffer = '';
        Helper::setJsonlSink($fh);
        Helper::setJsonlLineShaper(static fn(array $row): array => Line::shape($row, $schema));
        try {
            $hasWc = \class_exists('WooCommerce') || $this->wc->wc_data_exists_in_db();
            if ($postType === 'product') {
                $this->source('customers', function () use(&$buffer, $postType) {
                    $this->users->syncUser($buffer);
                });
                if ($hasWc) {
                    $this->source('guest customers', function () use(&$buffer, $postType) {
                        $this->users->syncGuestCustomers($buffer);
                    });
                    $this->source('products', function () use(&$buffer, $postType) {
                        $this->products->processProductForSync($buffer, $postType);
                    });
                    $this->source('orders', function () use(&$buffer, $postType) {
                        $this->orders->syncOrder($buffer);
                    });
                    $this->source('order items', function () use(&$buffer, $postType) {
                        $this->orders->syncOrderItem($buffer);
                    });
                    $this->source('coupons', function () use(&$buffer, $postType) {
                        $this->discounts->processDiscountForSync($buffer);
                    });
                    $this->source('reviews', function () use(&$buffer, $postType) {
                        $this->reviews->processReviewForSync($buffer, $postType);
                    });
                }
            } else {
                $this->source('posts', function () use(&$buffer, $postType) {
                    $this->products->processProductForSync($buffer, $postType);
                });
                $this->source('reviews', function () use(&$buffer, $postType) {
                    $this->reviews->processReviewForSync($buffer, $postType);
                });
            }
        } finally {
            Helper::flushJsonlSink($buffer);
            Helper::setJsonlLineShaper(null);
        }
        if (Helper::jsonlSinkHadError()) {
            \fclose($fh);
            @\unlink($part);
            throw new \RuntimeException('Write error while generating sync file (disk full?)');
        }
        if (\fflush($fh) === \false) {
            \fclose($fh);
            @\unlink($part);
            throw new \RuntimeException('Failed to flush sync file');
        }
        \fclose($fh);
        if (!@\rename($part, $final)) {
            @\unlink($part);
            throw new \RuntimeException('Failed to publish sync file: ' . \esc_html($final));
        }
        return \ReviewX\Sync\Bulk\Manifest::fromFile($final, $runId, $postType, $from, $schema);
    }
    private function source(string $label, callable $fn) : void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            $this->errors[] = $label . ': ' . $e->getMessage();
            if (\function_exists('error_log')) {
                \ReviewX\Utilities\Helper::rvxLog('ReviewX sync source "' . $label . '" failed: ' . $e->getMessage());
            }
        }
        if ($this->lock) {
            $this->lock->heartbeat();
        }
    }
}
// phpcs:enable WordPress.WP.AlternativeFunctions
