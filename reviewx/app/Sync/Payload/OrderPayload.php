<?php

namespace ReviewX\Sync\Payload;

\defined('ABSPATH') || exit;
use ReviewX\Sync\Text;
use ReviewX\Utilities\Helper;
use ReviewX\Utilities\OrderStatus;
/**
 * Order payload built from a WC_Order (HPOS or legacy storage alike).
 *
 * v2: rid, wp_id, customer_wp_unique_id, customer_email, customer_name,
 * subtotal, tax, total, refunded_total, status, paid_at, completed_at,
 * created_at, updated_at.
 */
final class OrderPayload
{
    /**
     * @deprecated 3.0.3 Custom statuses are synced too (see Utilities\OrderStatus); kept for
     * anything outside the plugin that read it.
     */
    public const STATUSES = ['processing', 'completed', 'on-hold', 'refunded', 'cancelled', 'pending', 'failed'];
    public static function fromOrder(\WC_Order $order) : array
    {
        $email = (string) $order->get_billing_email();
        $userId = (int) $order->get_customer_id();
        $user = $userId ? \get_userdata($userId) : null;
        if ($user && !empty($user->user_email)) {
            $email = (string) $user->user_email;
        }
        $name = \trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
        if ($name === '' && $user) {
            $name = (string) $user->display_name;
        }
        return [
            'rid' => 'rid://Order/' . $order->get_id(),
            'wp_id' => (int) $order->get_id(),
            'customer_wp_unique_id' => $userId ? \ReviewX\Sync\Payload\Line::uniqueId($userId) : ($email !== '' ? \ReviewX\Sync\Payload\Line::guestUniqueId($email) : null),
            'customer_email' => Text::email($email),
            'customer_name' => Text::plain($name, 191) ?: null,
            'subtotal' => Text::money($order->get_subtotal()),
            'tax' => Text::money($order->get_total_tax()),
            'total' => Text::money($order->get_total()),
            'refunded_total' => Text::money($order->get_total_refunded()),
            // Custom statuses (shipped, delivered...) arrive as the core status they mean.
            'status' => Helper::orderStatus(OrderStatus::normalize($order) ?? $order->get_status()),
            'paid_at' => Text::date($order->get_date_paid()),
            'completed_at' => Text::date($order->get_date_completed()),
            'created_at' => Text::date($order->get_date_created()),
            'updated_at' => Text::date($order->get_date_modified()),
        ];
    }
    public static function toV1(array $v2) : array
    {
        return ['rid' => $v2['rid'], 'wp_id' => $v2['wp_id'], 'customer_wp_unique_id' => $v2['customer_wp_unique_id'], 'customer_email' => $v2['customer_email'], 'subtotal' => \ReviewX\Sync\Payload\Line::v1Money($v2['subtotal']), 'tax' => \ReviewX\Sync\Payload\Line::v1Money($v2['tax']), 'total' => \ReviewX\Sync\Payload\Line::v1Money($v2['total']), 'status' => $v2['status'], 'review_request_email_sent_at' => null, 'review_reminder_email_sent_at' => null, 'photo_review_email_sent_at' => null, 'paid_at' => \ReviewX\Sync\Payload\Line::v1Date($v2['paid_at']), 'created_at' => \ReviewX\Sync\Payload\Line::v1Date($v2['created_at']), 'updated_at' => \ReviewX\Sync\Payload\Line::v1Date($v2['updated_at'])];
    }
}
