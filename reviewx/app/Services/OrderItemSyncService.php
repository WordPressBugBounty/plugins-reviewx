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
 * and compatibility mode all work. Guest buyers are emitted as customers too, so their orders
 * and reviews resolve on the cloud.
 */
class OrderItemSyncService extends \ReviewX\Services\Service
{
    public const WINDOW_DAYS = 60;
    /**
     * Full syncs send orders created or changed in the last WINDOW_DAYS; 0 means all (not used by any screen).
     * Changed, not only created: a backorder or pre-order placed months ago and completed this
     * week still needs its review request. (date_modified is never before date_created.)
     */
    public int $windowDays = self::WINDOW_DAYS;
    /** @return int[] ascending */
    public function orderIds() : array
    {
        if (!\function_exists('wc_get_orders')) {
            return [];
        }
        $args = [
            'type' => 'shop_order',
            // Every status an order can be synced in, custom ones included (OrderStatus).
            'status' => OrderStatus::queryStatuses(),
            'limit' => -1,
            'orderby' => 'ID',
            'order' => 'ASC',
            'return' => 'ids',
        ];
        if ($this->windowDays > 0) {
            $args['date_modified'] = '>=' . (\time() - $this->windowDays * \DAY_IN_SECONDS);
        }
        $ids = \array_values(\array_map('intval', (array) \wc_get_orders($args)));
        Helper::failOnDbError();
        return $ids;
    }
    /**
     * Orders, one line each, with the guest buyers' customer lines in front.
     *
     * @param int[] $ids
     */
    public function renderOrders(array $ids, string &$out) : int
    {
        $count = 0;
        $guests = [];
        foreach ($this->load($ids) as $order) {
            $row = OrderPayload::fromOrder($order);
            if (!$order->get_customer_id() && $row['customer_email'] !== '') {
                $hash = \md5($row['customer_email']);
                if (!isset($guests[$hash])) {
                    $guests[$hash] = \true;
                    if (Helper::appendToJsonl($out, CustomerPayload::guest($row['customer_email'], $row['customer_name']))) {
                        $count++;
                    }
                }
            }
            if (Helper::appendToJsonl($out, $row)) {
                $count++;
            }
        }
        return $count;
    }
    /**
     * The product lines of these orders.
     *
     * @param int[] $ids order ids
     */
    public function renderItems(array $ids, string &$out) : int
    {
        $count = 0;
        foreach ($this->load($ids) as $order) {
            foreach ($order->get_items('line_item') as $item) {
                if (!$item instanceof \WC_Order_Item_Product || !$item->get_product_id()) {
                    continue;
                    // fees/shipping/coupons have no product and can never be reviewed
                }
                if (Helper::appendToJsonl($out, LineItemPayload::fromItem($item, $order))) {
                    $count++;
                }
            }
        }
        return $count;
    }
    /**
     * @param int[] $ids
     * @return \WC_Order[] in the order of $ids; an order deleted since it was listed is left out
     */
    private function load(array $ids) : array
    {
        $orders = [];
        _prime_post_caches($ids, \false, \true);
        // orders stored as posts; nothing to find with HPOS
        foreach ($ids as $id) {
            $order = \wc_get_order($id);
            Helper::failOnDbError();
            if ($order instanceof \WC_Order && OrderStatus::syncable($order)) {
                $orders[] = $order;
            }
        }
        return $orders;
    }
}
