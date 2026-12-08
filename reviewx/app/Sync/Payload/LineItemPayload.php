<?php

namespace ReviewX\Sync\Payload;

\defined('ABSPATH') || exit;
use ReviewX\Sync\Text;
use ReviewX\Utilities\Helper;
use ReviewX\Utilities\OrderStatus;
/**
 * Order line item payload (product line items only — fees, shipping and
 * coupons have no product and can never be reviewed).
 */
final class LineItemPayload
{
    public static function fromItem(\WC_Order_Item_Product $item, \WC_Order $order) : array
    {
        $productId = (int) $item->get_product_id();
        $qty = (int) $item->get_quantity();
        return [
            'rid' => 'rid://LineItem/' . $item->get_id(),
            'wp_id' => (int) $item->get_id(),
            'wp_unique_id' => \ReviewX\Sync\Payload\Line::uniqueId($item->get_id()),
            'order_id' => (int) $order->get_id(),
            'product_wp_unique_id' => \ReviewX\Sync\Payload\Line::uniqueId($productId),
            'variation_wp_id' => (int) $item->get_variation_id() ?: null,
            'name' => Text::plain($item->get_name(), 255),
            'quantity' => $qty,
            'price' => Text::money($qty > 0 ? (float) $item->get_total() / $qty : $item->get_total()),
            'refunded_qty' => \abs((int) $order->get_qty_refunded_for_item($item->get_id())),
            // Review requests are scheduled from this status and fulfilled_at.
            'fulfillment_status' => Helper::orderItemStatus(OrderStatus::normalize($order) ?? $order->get_status()),
            'fulfilled_at' => Text::date($order->get_date_completed() ?: $order->get_date_paid()),
        ];
    }
    public static function toV1(array $v2) : array
    {
        return ['rid' => $v2['rid'], 'wp_id' => $v2['wp_id'], 'wp_unique_id' => $v2['wp_unique_id'], 'order_id' => $v2['order_id'], 'product_wp_unique_id' => $v2['product_wp_unique_id'], 'name' => $v2['name'], 'quantity' => $v2['quantity'], 'price' => \ReviewX\Sync\Payload\Line::v1Money($v2['price']), 'review_id' => null, 'site_id' => \ReviewX\Utilities\Auth\Client::getSiteId(), 'fulfillment_status' => $v2['fulfillment_status'], 'fulfilled_at' => \ReviewX\Sync\Payload\Line::v1Date($v2['fulfilled_at']), 'reviewed_at' => null];
    }
}
