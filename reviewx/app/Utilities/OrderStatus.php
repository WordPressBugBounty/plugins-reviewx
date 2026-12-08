<?php

namespace ReviewX\Utilities;

\defined('ABSPATH') || exit;
/**
 * One place that decides what a WooCommerce order status means to ReviewX.
 *
 * ReviewX Cloud knows the core statuses only. Stores often add their own (shipping and
 * pickup plugins register `shipped`, `delivered`, `ready-pickup`...). Those used to be
 * dropped: the order never synced, the cloud kept an old status, review requests never
 * went out and the buyer could not leave a verified review.
 *
 * A custom status is mapped onto a core one:
 *  - `reviewx_order_status_map` filter first (['delivered' => 'completed']),
 *  - else a status WooCommerce counts as paid is `completed` when the order has a
 *    completed date (it went through completed) and `processing` otherwise,
 *  - else (not paid) `on-hold`.
 * Drafts, auto-drafts and trash are never synced.
 */
final class OrderStatus
{
    /** Core statuses ReviewX Cloud understands (slugs without `wc-`). */
    public const CORE = ['pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed'];
    /** Never an order a customer placed (or no longer one). */
    public const NEVER = ['checkout-draft', 'auto-draft', 'draft', 'trash'];
    public static function slug(string $status) : string
    {
        $status = \strtolower(\trim($status));
        return \strpos($status, 'wc-') === 0 ? \substr($status, 3) : $status;
    }
    /**
     * The core status this order (or bare status) counts as, or null when it is never synced.
     *
     * @param \WC_Order|string $orderOrStatus
     */
    public static function normalize($orderOrStatus) : ?string
    {
        $order = $orderOrStatus instanceof \WC_Order ? $orderOrStatus : null;
        $status = self::slug($order ? (string) $order->get_status() : (string) $orderOrStatus);
        if ($status === '' || \in_array($status, self::NEVER, \true)) {
            return null;
        }
        if (\in_array($status, self::CORE, \true)) {
            return $status;
        }
        /**
         * Filter: map custom order statuses onto the core statuses ReviewX understands.
         *
         * @param array<string, string> $map    custom slug => core slug, both without `wc-`
         * @param string                $status the custom status being mapped
         * @param \WC_Order|null        $order
         */
        $map = \apply_filters('reviewx_order_status_map', [], $status, $order);
        if (\is_array($map) && isset($map[$status])) {
            $mapped = self::slug((string) $map[$status]);
            if (\in_array($mapped, self::CORE, \true)) {
                return $mapped;
            }
            if (\in_array($mapped, self::NEVER, \true)) {
                return null;
            }
        }
        $paid = \function_exists('wc_get_is_paid_statuses') ? (array) \wc_get_is_paid_statuses() : ['processing', 'completed'];
        if (\in_array($status, $paid, \true)) {
            return $order && $order->get_date_completed() ? 'completed' : 'processing';
        }
        return 'on-hold';
    }
    public static function syncable($orderOrStatus) : bool
    {
        return self::normalize($orderOrStatus) !== null;
    }
    /**
     * Every registered status an order can be synced in, `wc-` prefixed for wc_get_orders().
     *
     * @return string[]
     */
    public static function queryStatuses() : array
    {
        $registered = \function_exists('wc_get_order_statuses') ? \array_keys((array) \wc_get_order_statuses()) : [];
        $statuses = \array_map(static fn($s) => 'wc-' . $s, self::CORE);
        foreach ($registered as $key) {
            if (!\in_array(self::slug((string) $key), self::NEVER, \true)) {
                $statuses[] = 'wc-' . self::slug((string) $key);
            }
        }
        return \array_values(\array_unique($statuses));
    }
}
