<?php

namespace ReviewX\Sync;

\defined('ABSPATH') || exit;
/**
 * Every WordPress/WooCommerce event that changes data ReviewX Cloud keeps.
 *
 * Handlers only record what changed (`Dispatcher::enqueue`); the payload is
 * built once per request at shutdown. Gating uses the data tier
 * (`usedCPTOnSync`), not the UI toggle: a post type whose reviews are hidden
 * on the storefront still has rows in the cloud that must stay correct.
 */
final class Hooks
{
    public static function boot() : void
    {
        \ReviewX\Sync\Dispatcher::boot();
        /* ---- products and custom post types ---- */
        \add_action('save_post', [self::class, 'savePost'], 20, 3);
        \add_action('woocommerce_new_product', [self::class, 'product'], 20);
        \add_action('woocommerce_update_product', [self::class, 'product'], 20);
        // Prop-level writes (price, stock, image, name, terms…) never reach save_post.
        \add_action('woocommerce_product_object_updated_props', [self::class, 'productProps'], 20, 2);
        \add_action('woocommerce_new_product_variation', [self::class, 'variation'], 20);
        \add_action('woocommerce_update_product_variation', [self::class, 'variation'], 20);
        \add_action('set_object_terms', [self::class, 'terms'], 20, 6);
        \add_action('wp_trash_post', [self::class, 'trashPost'], 20);
        \add_action('untrash_post', [self::class, 'untrashPost'], 20);
        \add_action('before_delete_post', [self::class, 'deletePost'], 20, 2);
        \add_action('transition_post_status', [self::class, 'postStatus'], 20, 3);
        /* ---- reviews (any source: REST, CLI, other plugins, our own form) ---- */
        \add_action('wp_insert_comment', [self::class, 'comment'], 20, 2);
        \add_action('edit_comment', [self::class, 'commentEdited'], 20, 2);
        \add_action('transition_comment_status', [self::class, 'commentStatus'], 20, 3);
        \add_action('deleted_comment', [self::class, 'commentDeleted'], 20, 2);
        \add_action('added_comment_meta', [self::class, 'commentMeta'], 20, 3);
        \add_action('updated_comment_meta', [self::class, 'commentMeta'], 20, 3);
        // WooCommerce hooks are registered unconditionally: ReviewX can load before
        // WooCommerce, and a hook nobody fires costs nothing.
        /* ---- orders ---- */
        \add_action('woocommerce_checkout_order_created', [self::class, 'orderObject'], 20);
        \add_action('woocommerce_new_order', [self::class, 'order'], 20);
        \add_action('woocommerce_update_order', [self::class, 'order'], 20);
        \add_action('woocommerce_order_status_changed', [self::class, 'orderStatus'], 20, 4);
        \add_action('woocommerce_trash_order', [self::class, 'orderTrashed'], 20);
        \add_action('woocommerce_untrash_order', [self::class, 'orderUntrashed'], 20);
        \add_action('woocommerce_delete_order', [self::class, 'orderDeleted'], 20);
        \add_action('woocommerce_order_refunded', [self::class, 'orderRefunded'], 20, 2);
        \add_action('woocommerce_order_partially_refunded', [self::class, 'orderRefunded'], 20, 2);
        \add_action('woocommerce_new_order_item', [self::class, 'orderItem'], 20, 3);
        \add_action('woocommerce_update_order_item', [self::class, 'orderItem'], 20, 3);
        \add_action('woocommerce_before_delete_order_item', [self::class, 'orderItemDeleted'], 20);
        /* ---- coupons ---- */
        \add_action('woocommerce_new_coupon', [self::class, 'coupon'], 20);
        \add_action('woocommerce_update_coupon', [self::class, 'coupon'], 20);
        \add_action('woocommerce_increase_coupon_usage_count', [self::class, 'couponUsage'], 20);
        \add_action('woocommerce_decrease_coupon_usage_count', [self::class, 'couponUsage'], 20);
        /* ---- customers ---- */
        \add_action('user_register', [self::class, 'user'], 20);
        \add_action('profile_update', [self::class, 'user'], 20);
        \add_action('woocommerce_update_customer', [self::class, 'user'], 20);
        \add_action('woocommerce_customer_save_address', [self::class, 'user'], 20);
        \add_action('woocommerce_created_customer', [self::class, 'customerCreated'], 20, 3);
        \add_action('delete_user', [self::class, 'userDeleted'], 20);
    }
    /** Autosaves, revisions and never-saved drafts are not content. */
    private static function realPost($post) : bool
    {
        return $post instanceof \WP_Post && !\wp_is_post_revision($post->ID) && !\wp_is_post_autosave($post->ID) && !\in_array($post->post_status, ['auto-draft', 'inherit'], \true);
    }
    /* ---- products / CPTs ---- */
    public static function savePost($postId, $post = null, $update = null) : void
    {
        $post = $post ?: \get_post($postId);
        if (!self::realPost($post)) {
            return;
        }
        if ($post->post_type === 'shop_coupon') {
            \ReviewX\Sync\Dispatcher::enqueue('Discount', (int) $postId);
            return;
        }
        if (\ReviewX\Sync\Dispatcher::isSyncedPostType($post->post_type)) {
            \ReviewX\Sync\Dispatcher::enqueue('Product', (int) $postId, 'upsert', ['post_type' => $post->post_type]);
        }
    }
    public static function product($productId) : void
    {
        \ReviewX\Sync\Dispatcher::enqueue('Product', (int) $productId, 'upsert', ['post_type' => 'product']);
    }
    public static function productProps($product, $updated = []) : void
    {
        if (!$product || !\method_exists($product, 'get_id')) {
            return;
        }
        $watched = ['price', 'sale_price', 'regular_price', 'stock_status', 'status', 'name', 'slug', 'image_id', 'category_ids', 'catalog_visibility', 'average_rating', 'review_count', 'rating_counts'];
        if (!\array_intersect((array) $updated, $watched)) {
            return;
        }
        $id = (int) ($product->get_parent_id() ?: $product->get_id());
        \ReviewX\Sync\Dispatcher::enqueue('Product', $id, 'upsert', ['post_type' => 'product']);
    }
    /** A variation's price is the parent product's price on the storefront. */
    public static function variation($variationId) : void
    {
        $parent = (int) \wp_get_post_parent_id((int) $variationId);
        if ($parent) {
            \ReviewX\Sync\Dispatcher::enqueue('Product', $parent, 'upsert', ['post_type' => 'product']);
        }
    }
    public static function terms($objectId, $terms, $ttIds, $taxonomy, $append, $oldTtIds) : void
    {
        $post = \get_post((int) $objectId);
        if (!$post || !\ReviewX\Sync\Dispatcher::isSyncedPostType($post->post_type)) {
            return;
        }
        if ($ttIds == $oldTtIds) {
            return;
            // no actual change
        }
        \ReviewX\Sync\Dispatcher::enqueue('Product', (int) $objectId, 'upsert', ['post_type' => $post->post_type]);
    }
    public static function trashPost($postId) : void
    {
        self::postState((int) $postId, 'trash');
    }
    public static function untrashPost($postId) : void
    {
        self::postState((int) $postId, 'restore');
    }
    public static function deletePost($postId, $post = null) : void
    {
        self::postState((int) $postId, 'delete', $post);
    }
    private static function postState(int $postId, string $op, $post = null) : void
    {
        $post = $post ?: \get_post($postId);
        if (!$post instanceof \WP_Post) {
            return;
        }
        if ($post->post_type === 'shop_coupon') {
            \ReviewX\Sync\Dispatcher::enqueue('Discount', $postId, $op === 'restore' ? 'upsert' : 'delete');
            return;
        }
        if ($post->post_type === 'shop_order') {
            \ReviewX\Sync\Dispatcher::enqueue('Order', $postId, $op === 'delete' ? 'delete' : $op);
            return;
        }
        if (\ReviewX\Sync\Dispatcher::isSyncedPostType($post->post_type)) {
            \ReviewX\Sync\Dispatcher::enqueue('Product', $postId, $op, ['post_type' => $post->post_type, 'status' => \ReviewX\Sync\Payload\ProductPayload::status((string) ($post->post_status ?? ''))]);
        }
    }
    public static function postStatus($new, $old, $post) : void
    {
        if ($new === $old || !self::realPost($post) || !\ReviewX\Sync\Dispatcher::isSyncedPostType($post->post_type)) {
            return;
        }
        if (\in_array('trash', [$new, $old], \true)) {
            return;
            // covered by the trash/untrash hooks, with the right op
        }
        \ReviewX\Sync\Dispatcher::enqueue('Product', (int) $post->ID, 'upsert', ['post_type' => $post->post_type]);
    }
    /* ---- reviews ---- */
    private static function reviewable($comment) : bool
    {
        if (!$comment instanceof \WP_Comment || (int) $comment->comment_parent !== 0) {
            return \false;
        }
        $post = \get_post((int) $comment->comment_post_ID);
        return $post && \ReviewX\Sync\Dispatcher::isSyncedPostType($post->post_type);
    }
    public static function comment($commentId, $comment = null) : void
    {
        $comment = $comment ?: \get_comment($commentId);
        if ($comment instanceof \WP_Comment && (int) $comment->comment_parent !== 0) {
            // A reply belongs to its parent review.
            \ReviewX\Sync\Dispatcher::enqueue('Review', (int) $comment->comment_parent);
            return;
        }
        if (self::reviewable($comment)) {
            \ReviewX\Sync\Dispatcher::enqueue('Review', (int) $commentId);
        }
    }
    public static function commentEdited($commentId, $data = null) : void
    {
        self::comment($commentId);
    }
    public static function commentStatus($new, $old, $comment) : void
    {
        if (!self::reviewable($comment)) {
            return;
        }
        $id = (int) $comment->comment_ID;
        if ($new === 'delete') {
            \ReviewX\Sync\Dispatcher::enqueue('Review', $id, 'delete');
            return;
        }
        $map = ['approved' => 'published', 'unapproved' => 'pending', 'spam' => 'spam', 'trash' => 'trash'];
        \ReviewX\Sync\Dispatcher::enqueue('Review', $id, $new === 'trash' ? 'trash' : 'status', ['status' => $map[$new] ?? 'pending']);
    }
    public static function commentDeleted($commentId, $comment = null) : void
    {
        if ($comment instanceof \WP_Comment && (int) $comment->comment_parent !== 0) {
            \ReviewX\Sync\Dispatcher::enqueue('Review', (int) $comment->comment_parent);
            return;
        }
        \ReviewX\Sync\Dispatcher::enqueue('Review', (int) $commentId, 'delete');
    }
    public static function commentMeta($metaId, $commentId, $metaKey = '') : void
    {
        if (!\is_string($metaKey) || $metaKey !== 'rating' && \strpos($metaKey, 'rvx') !== 0) {
            return;
        }
        self::comment((int) $commentId);
    }
    /* ---- orders ---- */
    public static function orderObject($order) : void
    {
        if ($order && \method_exists($order, 'get_id')) {
            \ReviewX\Sync\Dispatcher::enqueue('Order', (int) $order->get_id());
        }
    }
    public static function order($orderId) : void
    {
        \ReviewX\Sync\Dispatcher::enqueue('Order', (int) $orderId);
    }
    public static function orderStatus($orderId, $old, $new, $order = null) : void
    {
        \ReviewX\Sync\Dispatcher::enqueue('Order', (int) $orderId);
    }
    public static function orderTrashed($orderId) : void
    {
        \ReviewX\Sync\Dispatcher::enqueue('Order', (int) $orderId, 'trash');
    }
    public static function orderUntrashed($orderId) : void
    {
        \ReviewX\Sync\Dispatcher::enqueue('Order', (int) $orderId, 'restore');
    }
    public static function orderDeleted($orderId) : void
    {
        \ReviewX\Sync\Dispatcher::enqueue('Order', (int) $orderId, 'delete');
    }
    public static function orderRefunded($orderId, $refundId = 0) : void
    {
        $order = \function_exists('wc_get_order') ? \wc_get_order((int) $orderId) : null;
        \ReviewX\Sync\Dispatcher::enqueue('Order', (int) $orderId, 'refund', ['refunded_total' => $order ? (float) $order->get_total_refunded() : 0, 'status' => $order ? \ReviewX\Utilities\Helper::orderStatus($order->get_status()) : null]);
    }
    public static function orderItem($itemId, $item = null, $orderId = 0) : void
    {
        if (!$item instanceof \ReviewX\WC_Order_Item_Product) {
            return;
        }
        \ReviewX\Sync\Dispatcher::enqueue('LineItem', (int) $itemId, 'upsert', ['order_id' => (int) ($orderId ?: $item->get_order_id())]);
    }
    public static function orderItemDeleted($itemId) : void
    {
        \ReviewX\Sync\Dispatcher::enqueue('LineItem', (int) $itemId, 'delete');
    }
    /* ---- coupons ---- */
    public static function coupon($couponId) : void
    {
        \ReviewX\Sync\Dispatcher::enqueue('Discount', (int) $couponId);
    }
    public static function couponUsage($coupon) : void
    {
        if ($coupon && \method_exists($coupon, 'get_id')) {
            \ReviewX\Sync\Dispatcher::enqueue('Discount', (int) $coupon->get_id());
        }
    }
    /* ---- customers ---- */
    public static function user($userId) : void
    {
        $id = \is_object($userId) && \method_exists($userId, 'get_id') ? (int) $userId->get_id() : (int) $userId;
        if ($id) {
            \ReviewX\Sync\Dispatcher::enqueue('Customer', $id);
        }
    }
    /**
     * A shopper who ordered as a guest and later registers: the cloud must move
     * their reviews and orders onto the account instead of keeping two customers.
     */
    public static function customerCreated($userId, $newCustomerData = [], $passwordGenerated = \false) : void
    {
        $user = \get_userdata((int) $userId);
        \ReviewX\Sync\Dispatcher::enqueue('Customer', (int) $userId);
        if ($user && $user->user_email) {
            \ReviewX\Sync\Dispatcher::enqueue('Customer', 'merge-' . (int) $userId, 'merge', ['from_wp_unique_id' => \ReviewX\Sync\Payload\Line::guestUniqueId($user->user_email), 'to_wp_unique_id' => \ReviewX\Sync\Payload\Line::uniqueId((int) $userId)]);
        }
    }
    public static function userDeleted($userId) : void
    {
        \ReviewX\Sync\Dispatcher::enqueue('Customer', (int) $userId, 'delete');
    }
}
