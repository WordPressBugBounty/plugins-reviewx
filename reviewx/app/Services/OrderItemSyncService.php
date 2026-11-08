<?php

namespace ReviewX\Services;

\defined("ABSPATH") || exit;
use ReviewX\Sync\Payload\CustomerPayload;
use ReviewX\Sync\Payload\LineItemPayload;
use ReviewX\Sync\Payload\OrderPayload;
use ReviewX\Utilities\Helper;
/**
 * Orders and their product line items for the bulk export.
 *
 * Reads through `wc_get_orders()`, so HPOS, legacy post storage and sync
 * mode all work (the previous direct `wc_orders` query exported nothing on
 * legacy stores). Guest buyers are emitted once as customers so their orders
 * and reviews resolve on the cloud.
 */
class OrderItemSyncService extends \ReviewX\Services\Service
{
    public const WINDOW_DAYS = 60;
    public const PAGE = 100;
    /** @var array<int, \WC_Order> orders exported by syncOrder(), consumed by syncOrderItem() */
    protected array $orders = [];
    protected array $emittedGuestHashes = [];
    /** Initial sync: the last WINDOW_DAYS. Manual "full" syncs pass 0. */
    public int $windowDays = self::WINDOW_DAYS;
    public function syncOrder(&$buffer) : int
    {
        $this->orders = [];
        $this->emittedGuestHashes = [];
        if (!\function_exists('wc_get_orders')) {
            return 0;
        }
        $count = 0;
        $page = 1;
        $args = ['type' => 'shop_order', 'status' => \array_map(static fn($s) => 'wc-' . $s, OrderPayload::STATUSES), 'limit' => self::PAGE, 'orderby' => 'ID', 'order' => 'ASC', 'paginate' => \true];
        if ($this->windowDays > 0) {
            $args['date_created'] = '>=' . (\time() - $this->windowDays * \DAY_IN_SECONDS);
        }
        do {
            $args['page'] = $page;
            $result = \wc_get_orders($args);
            $orders = \is_object($result) && isset($result->orders) ? $result->orders : (array) $result;
            $pages = \is_object($result) && isset($result->max_num_pages) ? (int) $result->max_num_pages : 1;
            foreach ($orders as $order) {
                if (!$order instanceof \WC_Order) {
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
                    $this->orders[$order->get_id()] = $order;
                }
            }
            $page++;
        } while ($page <= $pages && !empty($orders));
        return $count;
    }
    public function syncOrderItem(&$buffer) : int
    {
        $count = 0;
        foreach ($this->orders as $order) {
            foreach ($order->get_items('line_item') as $item) {
                if (!$item instanceof \ReviewX\WC_Order_Item_Product || !$item->get_product_id()) {
                    continue;
                    // fees/shipping/coupons have no product and can never be reviewed
                }
                if (Helper::appendToJsonl($buffer, LineItemPayload::fromItem($item, $order))) {
                    $count++;
                }
            }
        }
        $this->orders = [];
        return $count;
    }
}
