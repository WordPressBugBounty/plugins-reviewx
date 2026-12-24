<?php

namespace ReviewX\Sync\Bulk;

\defined('ABSPATH') || exit;
use ReviewX\Handlers\DataSyncHandler;
use ReviewX\Services\DiscountSyncService;
use ReviewX\Services\OrderItemSyncService;
use ReviewX\Services\ProductSyncService;
use ReviewX\Services\ReviewSyncService;
use ReviewX\Services\UserSyncService;
use ReviewX\Utilities\Helper;
/**
 * What a full export of one post type consists of, in the order the cloud needs it.
 *
 * Each step first lists the ids of its records, then renders them a few at a time. Listing is
 * by "the next ids after this one", never LIMIT/OFFSET: MySQL sorts the whole table again for
 * every OFFSET page, which took 17 minutes on a store with 29,000 reviews.
 *
 * A step is an array:
 *  - key, label
 *  - ids:    fn (int $after): int[]          the next ids, ascending; empty when there are no more
 *  - whole:  bool                            ids() returns everything at once
 *  - reuse:  bool                            render the ids the previous step listed
 *  - render: fn (int[] $ids, string &$out)   append one JSON line per record, return how many
 */
final class Sources
{
    /** Ids read per query. */
    public const PAGE = 5000;
    /** @return array<int, array> */
    public static function steps(string $postType) : array
    {
        $products = new ProductSyncService();
        $reviews = new ReviewSyncService();
        $posts = ['key' => 'products', 'label' => $postType === 'product' ? \__('products', 'reviewx') : \__('posts', 'reviewx'), 'ids' => static function (int $after) use($postType) : array {
            return ProductSyncService::idsAfter($postType, $after, self::PAGE);
        }, 'render' => static function (array $ids, string &$out) use($products, $postType) : int {
            return $products->renderProducts($ids, $out, $postType);
        }];
        $comments = ['key' => 'reviews', 'label' => \__('reviews', 'reviewx'), 'ids' => static function (int $after) use($postType) : array {
            return ReviewSyncService::idsAfter($postType, $after, self::PAGE);
        }, 'render' => static function (array $ids, string &$out) use($reviews) : int {
            return $reviews->syncReviewsByIds($out, $ids);
        }];
        if ($postType !== 'product') {
            return [$posts, $comments];
        }
        $users = new UserSyncService();
        $steps = [['key' => 'customers', 'label' => \__('customers', 'reviewx'), 'ids' => static function (int $after) use($users) : array {
            // Every page reads whole tables without a fitting index, so take larger ones.
            return $users->customerIdsAfter($after, 4 * self::PAGE);
        }, 'render' => static function (array $ids, string &$out) use($users) : int {
            return $users->renderUsers($ids, $out);
        }]];
        // Without WooCommerce there are no products, orders or product reviews to send.
        if (!\class_exists('WooCommerce') && !(new DataSyncHandler())->wc_data_exists_in_db()) {
            return $steps;
        }
        $orders = new OrderItemSyncService();
        $coupons = new DiscountSyncService();
        $steps[] = ['key' => 'guests', 'label' => \__('guest customers', 'reviewx'), 'ids' => static function (int $after) use($users) : array {
            return $users->guestIdsAfter($after, self::PAGE);
        }, 'render' => static function (array $ids, string &$out) use($users) : int {
            return $users->renderGuests($ids, $out);
        }];
        $steps[] = $posts;
        $steps[] = ['key' => 'orders', 'label' => \__('orders', 'reviewx'), 'whole' => \true, 'ids' => static function () use($orders) : array {
            return $orders->orderIds();
        }, 'render' => static function (array $ids, string &$out) use($orders) : int {
            return $orders->renderOrders($ids, $out);
        }];
        $steps[] = ['key' => 'items', 'label' => \__('order items', 'reviewx'), 'reuse' => \true, 'render' => static function (array $ids, string &$out) use($orders) : int {
            return $orders->renderItems($ids, $out);
        }];
        $steps[] = ['key' => 'coupons', 'label' => \__('coupons', 'reviewx'), 'ids' => static function (int $after) : array {
            return DiscountSyncService::idsAfter($after, self::PAGE);
        }, 'render' => static function (array $ids, string &$out) use($coupons) : int {
            return $coupons->renderDiscounts($ids, $out);
        }];
        $steps[] = $comments;
        return $steps;
    }
    /**
     * Run whole steps in this request, in small batches (manual sync, debug export). The bulk
     * sync itself never does this: see Runner.
     *
     * @param string[] $keys
     * @return int lines written
     */
    public static function drain(string $postType, array $keys, string &$out) : int
    {
        $lines = 0;
        $ids = [];
        foreach (self::steps($postType) as $step) {
            if (!\in_array($step['key'], $keys, \true)) {
                continue;
            }
            if (empty($step['reuse'])) {
                $ids = [];
                $after = 0;
                do {
                    $page = $step['ids']($after);
                    Helper::failOnDbError();
                    $ids = \array_merge($ids, $page);
                    $after = $page ? (int) \end($page) : 0;
                } while ($page && empty($step['whole']));
            }
            foreach (\array_chunk($ids, 100) as $chunk) {
                $lines += $step['render']($chunk, $out);
                self::freeMemory();
            }
        }
        return $lines;
    }
    /**
     * WordPress keeps every post, user and order it reads in memory for the whole request; on a
     * large store that alone filled the memory limit. A persistent object cache keeps its data.
     */
    public static function freeMemory() : void
    {
        global $wpdb;
        if (\function_exists('wp_cache_supports') ? \wp_cache_supports('flush_runtime') : \function_exists('wp_cache_flush_runtime')) {
            \wp_cache_flush_runtime();
        } elseif (!\wp_using_ext_object_cache()) {
            \wp_cache_flush();
        }
        $wpdb->flush();
        if (!empty($wpdb->queries)) {
            $wpdb->queries = [];
            // SAVEQUERIES keeps every query of the request
        }
    }
}
