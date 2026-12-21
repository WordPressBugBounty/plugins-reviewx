<?php

namespace ReviewX\Services;

\defined('ABSPATH') || exit;
use ReviewX\Api\ReviewsApi;
use ReviewX\Utilities\Auth\Client;
use ReviewX\WPDrill\Response;
/**
 * Resolves a review email link (?rvx_review={token}&rvx_item={order item wp_unique_id}).
 *
 * Shared by the storefront's link lookup (Rest\ReviewLinkController) and the submission
 * check (StorefrontSubmissionGuard::validate()), so a guest who may see the form from a link
 * may also submit it.
 *
 * The token is checked with ReviewX Cloud (the request email's context); the item must be one
 * of that order's unreviewed items, belong to this site and be this product.
 */
class ReviewLinkResolver
{
    private const TOKEN = '/^[A-Za-z0-9_-]{6,64}$/';
    private const CACHE_TTL = 600;
    /**
     * @return array{valid: bool, reason?: string, name?: string, email?: string, order_id?: int, order_item?: string}
     */
    public function resolve(string $token, string $item, int $postId) : array
    {
        $uid = Client::getUid();
        if ($uid === '' || !\preg_match(self::TOKEN, $token) || $postId <= 0 || !\preg_match('/^' . \preg_quote($uid, '/') . '-(\\d+)$/', $item, $m)) {
            return ['valid' => \false, 'reason' => 'invalid'];
        }
        $itemId = (int) $m[1];
        $context = $this->context($token);
        if ($context === null) {
            return ['valid' => \false, 'reason' => 'invalid'];
        }
        // Only the order's unreviewed items are listed: absent means reviewed (or not this order).
        $match = null;
        foreach ((array) ($context['order_items'] ?? []) as $row) {
            if (\is_array($row) && ($row['wp_unique_id'] ?? '') === $item) {
                $match = $row;
                break;
            }
        }
        if ($match === null) {
            return ['valid' => \false, 'reason' => 'reviewed'];
        }
        $orderId = \function_exists('wc_get_order_id_by_order_item_id') ? (int) \wc_get_order_id_by_order_item_id($itemId) : 0;
        $order = $orderId > 0 && \function_exists('wc_get_order') ? \wc_get_order($orderId) : null;
        $orderItem = $order ? $order->get_item($itemId) : null;
        if (!$orderItem || !\method_exists($orderItem, 'get_product_id') || !\in_array($postId, [(int) $orderItem->get_product_id(), (int) $orderItem->get_variation_id()], \true)) {
            return ['valid' => \false, 'reason' => 'other_product'];
        }
        return ['valid' => \true, 'name' => \sanitize_text_field((string) ($context['customer']['name'] ?? '')), 'email' => \sanitize_email((string) ($context['customer']['email'] ?? '')), 'order_id' => $orderId, 'order_item' => $item];
    }
    /** ReviewX Cloud's context for the token, cached briefly so reloads do not call it again. */
    private function context(string $token) : ?array
    {
        $key = 'rvx_review_link_' . \md5($token);
        $cached = \get_transient($key);
        if (\is_array($cached)) {
            return $cached;
        }
        try {
            $response = (new ReviewsApi())->reviewLinkContext($token);
        } catch (\Throwable $e) {
            return null;
        }
        if ((int) $response->getStatusCode() !== Response::HTTP_OK) {
            return null;
        }
        $data = $response->getApiData();
        if (!\is_array($data) || empty($data['customer']['email'])) {
            return null;
        }
        \set_transient($key, $data, self::CACHE_TTL);
        return $data;
    }
}
