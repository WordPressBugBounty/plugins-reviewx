<?php

namespace ReviewX\Sync;

\defined('ABSPATH') || exit;
use ReviewX\Sync\Payload\CustomerPayload;
use ReviewX\Sync\Payload\DiscountPayload;
use ReviewX\Sync\Payload\LineItemPayload;
use ReviewX\Sync\Payload\OrderPayload;
use ReviewX\Sync\Payload\ProductPayload;
use ReviewX\Sync\Payload\ReviewPayload;
/**
 * Turns a queued change into the event the cloud receives.
 *
 * Payloads are read here, at shutdown, not when the hook fired: by then
 * WooCommerce has written its props, meta and terms are saved, and the row
 * reflects what the merchant actually sees.
 */
final class Events
{
    /** @return array{id:string,entity:string,op:string,at:string,payload:array}|null */
    public static function build(string $entity, $id, string $op, array $ctx = []) : ?array
    {
        $payload = $op === 'upsert' ? self::payload($entity, $id, $ctx) : self::statePayload($entity, $id, $op, $ctx);
        if ($payload === null) {
            return null;
        }
        return ['id' => \strtolower($entity) . '-' . $id . '-' . $op . '-' . \substr(\md5((string) \wp_json_encode($payload)), 0, 8), 'entity' => $entity, 'op' => $op, 'at' => \gmdate('c'), 'payload' => \ReviewX\Sync\Dispatcher::shape($payload)];
    }
    /** Full row for an upsert. Null when the object is gone or not ours to sync. */
    private static function payload(string $entity, $id, array $ctx) : ?array
    {
        switch ($entity) {
            case 'Product':
                return self::product((int) $id);
            case 'Review':
                return self::review((int) $id);
            case 'Customer':
                return self::customer((int) $id, $ctx);
            case 'Order':
                return self::order((int) $id);
            case 'LineItem':
                return self::lineItem((int) $id, $ctx);
            case 'Discount':
                return self::discount((int) $id);
            default:
                return null;
        }
    }
    /** Minimal row for delete/trash/status/refund/merge: identity plus what changed. */
    private static function statePayload(string $entity, $id, string $op, array $ctx) : ?array
    {
        if ($entity === 'Customer' && $op === 'merge') {
            return isset($ctx['from_wp_unique_id'], $ctx['to_wp_unique_id']) ? $ctx : null;
        }
        $payload = ['wp_id' => (int) $id, 'wp_unique_id' => \ReviewX\Sync\Payload\Line::uniqueId((int) $id)];
        if ($entity === 'Review') {
            unset($payload['wp_unique_id']);
        }
        if ($entity === 'Order' && $op === 'refund') {
            // Read now, not when the hook fired: WooCommerce marks a full refund `refunded` later
            // in the same request. Without the order there is nothing true to send.
            $order = \function_exists('wc_get_order') ? \wc_get_order((int) $id) : null;
            if (!$order instanceof \WC_Order) {
                return null;
            }
            $ctx['refunded_total'] = (float) $order->get_total_refunded();
            $status = \ReviewX\Utilities\OrderStatus::normalize($order);
            if ($status !== null) {
                $ctx['status'] = \ReviewX\Utilities\Helper::orderStatus($status);
            }
        }
        foreach (['status', 'refunded_total', 'post_type'] as $key) {
            if (\array_key_exists($key, $ctx)) {
                $payload[$key] = $ctx[$key];
            }
        }
        return $payload;
    }
    /* ---- per entity ------------------------------------------------------ */
    private static function product(int $id) : ?array
    {
        $post = \get_post($id);
        if (!$post || !\ReviewX\Sync\Dispatcher::isSyncedPostType($post->post_type)) {
            return null;
        }
        $isProduct = $post->post_type === 'product';
        $counts = $isProduct ? self::wcStars($id) : self::cptStars($id);
        return ProductPayload::build(['wp_id' => $id, 'post_type' => $post->post_type, 'title' => $post->post_title, 'slug' => $post->post_name, 'url' => (string) \get_permalink($id), 'image' => \get_the_post_thumbnail_url($id, 'full') ?: null, 'post_status' => $post->post_status, 'price' => $isProduct ? \get_post_meta($id, '_price', \true) : 0, 'discounted_price' => $isProduct ? \get_post_meta($id, '_sale_price', \true) : 0, 'avg_rating' => $counts['avg'], 'total_reviews' => $counts['total'], 'stars' => $counts['stars'], 'modified_at' => $post->post_modified_gmt]);
    }
    /** @return array{avg:float,total:int,stars:array} */
    private static function wcStars(int $id) : array
    {
        $raw = \get_post_meta($id, '_wc_rating_count', \true);
        $raw = \is_array($raw) ? $raw : (\is_string($raw) ? (array) \maybe_unserialize($raw) : []);
        $names = [1 => 'one', 2 => 'two', 3 => 'three', 4 => 'four', 5 => 'five'];
        $stars = \array_fill_keys(\array_values($names), 0);
        foreach ($raw as $rating => $count) {
            $bucket = (int) \floor((float) $rating);
            if (isset($names[$bucket])) {
                $stars[$names[$bucket]] += (int) $count;
            }
        }
        return ['avg' => (float) \get_post_meta($id, '_wc_average_rating', \true), 'total' => (int) \get_post_meta($id, '_wc_review_count', \true), 'stars' => $stars];
    }
    /** @return array{avg:float,total:int,stars:array} */
    private static function cptStars(int $id) : array
    {
        $names = [1 => 'one', 2 => 'two', 3 => 'three', 4 => 'four', 5 => 'five'];
        $stars = [];
        foreach ($names as $n => $name) {
            $stars[$name] = (int) \get_post_meta($id, 'rvx_star_count_' . $n, \true);
        }
        return ['avg' => (float) \get_post_meta($id, 'rvx_avg_rating', \true), 'total' => (int) \get_post_meta($id, 'rvx_total_reviews', \true), 'stars' => $stars];
    }
    /**
     * Reviews go through the bulk sync's mapper: it already understands every
     * meta layout ReviewX has written (1.x `reviewx_*` and the current
     * `rvx_*`), so a live update of an old review carries the same criteria,
     * attachments and reply as a full sync would.
     */
    private static function review(int $id) : ?array
    {
        $comment = \get_comment($id);
        if (!$comment || (int) $comment->comment_parent !== 0) {
            return null;
        }
        $post = \get_post((int) $comment->comment_post_ID);
        if (!$post || !\ReviewX\Sync\Dispatcher::isSyncedPostType($post->post_type)) {
            return null;
        }
        $row = (new \ReviewX\Services\ReviewSyncService())->singleReview($id);
        return $row ? ReviewPayload::build($row + ['wp_id' => $id, 'wp_post_id' => (int) $comment->comment_post_ID]) : null;
    }
    private static function reviewStatus(\WP_Comment $comment) : ?string
    {
        switch ($comment->comment_approved) {
            case '1':
                return 'published';
            case '0':
                return 'pending';
            case 'spam':
                return 'spam';
            case 'trash':
                return 'trash';
            default:
                return null;
        }
    }
    private static function customer(int $id, array $ctx) : ?array
    {
        if (!empty($ctx['guest_email'])) {
            return CustomerPayload::guest((string) $ctx['guest_email'], $ctx['name'] ?? null);
        }
        $user = \get_userdata($id);
        if (!$user) {
            return null;
        }
        return CustomerPayload::registered($id, $user->display_name, $user->user_email, (int) $user->user_status);
    }
    private static function order(int $id) : ?array
    {
        if (!\function_exists('wc_get_order')) {
            return null;
        }
        $order = \wc_get_order($id);
        if (!$order instanceof \WC_Order || !\ReviewX\Utilities\OrderStatus::syncable($order)) {
            return null;
        }
        return OrderPayload::fromOrder($order);
    }
    private static function lineItem(int $id, array $ctx) : ?array
    {
        if (!\function_exists('wc_get_order')) {
            return null;
        }
        $orderId = (int) ($ctx['order_id'] ?? 0);
        $order = $orderId ? \wc_get_order($orderId) : null;
        // Items of a checkout draft are sent with the order once it is placed (WooCommerce saves
        // every item again then); sent now, the cloud would only retry them without an order.
        if (!$order instanceof \WC_Order || !\ReviewX\Utilities\OrderStatus::syncable($order)) {
            return null;
        }
        $item = $order->get_item($id);
        return $item instanceof \WC_Order_Item_Product ? LineItemPayload::fromItem($item, $order) : null;
    }
    private static function discount(int $id) : ?array
    {
        $post = \get_post($id);
        if (!$post || $post->post_type !== 'shop_coupon' || !\class_exists('WC_Coupon')) {
            return null;
        }
        $rows = (new \ReviewX\Services\DiscountSyncService())->singleDiscount($id);
        return $rows ?: null;
    }
}
