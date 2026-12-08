<?php

namespace ReviewX\Services;

\defined("ABSPATH") || exit;
use ReviewX\Sync\Payload\CustomerPayload;
use ReviewX\Sync\Payload\LineItemPayload;
use ReviewX\Sync\Payload\OrderPayload;
use ReviewX\Utilities\Helper;
use ReviewX\Utilities\OrderStatus;
/**
 * Orders and their product line items for the bulk export.
 *
 * Reads through `wc_get_orders()`/`wc_get_order()`, so HPOS, legacy post storage
 * and compatibility mode all work. Guest buyers are emitted once as customers so their orders
 * and reviews resolve on the cloud.
 */
class OrderItemSyncService extends \ReviewX\Services\Service
{
    public const WINDOW_DAYS = 60;
    public const PAGE = 100;
    /** @var int[] ids of the orders syncOrder() exported, for syncOrderItem() (ids only: whole orders ran out of memory) */
    protected array $orderIds = [];
    protected array $emittedGuestHashes = [];
    /**
     * Initial sync: orders created or changed in the last WINDOW_DAYS. Manual "full" syncs pass 0.
     * Changed, not only created: a backorder or pre-order placed months ago and completed this
     * week still needs its review request. (date_modified is never before date_created.)
     */
    public int $windowDays = self::WINDOW_DAYS;
    public function syncOrder(&$buffer) : int
    {
        $this->orderIds = [];
        $this->emittedGuestHashes = [];
        if (!\function_exists('wc_get_orders')) {
            return 0;
        }
        $count = 0;
        $page = 1;
        $args = [
            'type' => 'shop_order',
            // Every status an order can be synced in, custom ones included (OrderStatus).
            'status' => OrderStatus::queryStatuses(),
            'limit' => self::PAGE,
            'orderby' => 'ID',
            'order' => 'ASC',
            'paginate' => \true,
        ];
        if ($this->windowDays > 0) {
            $args['date_modified'] = '>=' . (\time() - $this->windowDays * \DAY_IN_SECONDS);
        }
        do {
            $args['page'] = $page;
            $result = \wc_get_orders($args);
            $orders = \is_object($result) && isset($result->orders) ? $result->orders : (array) $result;
            $pages = \is_object($result) && isset($result->max_num_pages) ? (int) $result->max_num_pages : 1;
            foreach ($orders as $order) {
                if (!$order instanceof \WC_Order || !OrderStatus::syncable($order)) {
                    continue;
                }
                $row = OrderPayload::fromOrder($order);
                if (!$order->get_customer_id() && $row['customer_email'] !== '') {
                    $hash = \md5($row['customer_email']);
                    if (!isset($this->emittedGuestHashes[$hash])) {
                        $this->emittedGuestHashes[$hash] = \true;
                        if (Helper::appendToJsonl($buffer, CustomerPayload::guest($row['customer_email'], $row['customer_name']))) {
                            $count++;
                        }
                    }
                }
                if (Helper::appendToJsonl($buffer, $row)) {
                    $count++;
                    $this->orderIds[] = (int) $order->get_id();
                }
            }
            unset($orders, $result);
            self::releaseMemory();
            $page++;
        } while ($page <= $pages);
        return $count;
    }
    public function syncOrderItem(&$buffer) : int
    {
        $count = 0;
        foreach (\array_chunk($this->orderIds, self::PAGE) as $chunk) {
            foreach ($chunk as $orderId) {
                $order = \wc_get_order($orderId);
                if (!$order instanceof \WC_Order) {
                    continue;
                    // deleted between the two passes
                }
                foreach ($order->get_items('line_item') as $item) {
                    if (!$item instanceof \WC_Order_Item_Product || !$item->get_product_id()) {
                        continue;
                        // fees/shipping/coupons have no product and can never be reviewed
                    }
                    if (Helper::appendToJsonl($buffer, LineItemPayload::fromItem($item, $order))) {
                        $count++;
                    }
                }
            }
            self::releaseMemory();
        }
        $this->orderIds = [];
        return $count;
    }
    /**
     * Orders and their items stay in WordPress's object cache for the whole request; on a large
     * store a full export filled the memory limit. Only the in-memory runtime cache is dropped
     * (a persistent cache keeps its data).
     */
    private static function releaseMemory() : void
    {
        if (\function_exists('wp_cache_flush_runtime')) {
            \wp_cache_flush_runtime();
        }
    }
}
