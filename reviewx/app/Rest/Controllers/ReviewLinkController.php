<?php

namespace ReviewX\Rest\Controllers;

\defined('ABSPATH') || exit;
use ReviewX\Api\ReviewsApi;
use ReviewX\Services\StorefrontSubmissionGuard;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Helper;
use ReviewX\WPDrill\Contracts\InvokableContract;
use ReviewX\WPDrill\Response;
/**
 * GET /api/v1/storefront/review-link?token=&item=&post_id=
 *
 * A review email can send the customer to the product page (or the shop's own page) with
 * ?rvx_review={request email uid}&rvx_item={order item wp_unique_id}. The storefront asks here
 * whether that link is good for the product on screen; the answer pre-fills the review form
 * and ties the review to the order item.
 *
 * Asked from the browser, not rendered into the page: product pages are often cached, and the
 * customer's name and email must never end up in a cached copy.
 *
 * The token is checked with ReviewX Cloud (the request email's context); the item must be one
 * of that order's unreviewed items, belong to this site and be this product.
 */
class ReviewLinkController implements InvokableContract
{
    private const TOKEN = '/^[A-Za-z0-9_-]{6,64}$/';
    private const CACHE_TTL = 600;
    public function __invoke()
    {
    }
    public function show($request)
    {
        $token = (string) $request->get_param('token');
        $item = (string) $request->get_param('item');
        $postId = (int) $request->get_param('post_id');
        $uid = Client::getUid();
        if ($uid === '' || !\preg_match(self::TOKEN, $token) || $postId <= 0 || !\preg_match('/^' . \preg_quote($uid, '/') . '-(\\d+)$/', $item, $m)) {
            return self::refuse('invalid');
        }
        $itemId = (int) $m[1];
        $context = $this->context($token);
        if ($context === null) {
            return self::refuse('invalid');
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
            return self::refuse('reviewed');
        }
        $orderId = \function_exists('wc_get_order_id_by_order_item_id') ? (int) \wc_get_order_id_by_order_item_id($itemId) : 0;
        $order = $orderId > 0 && \function_exists('wc_get_order') ? \wc_get_order($orderId) : null;
        $orderItem = $order ? $order->get_item($itemId) : null;
        if (!$orderItem || !\method_exists($orderItem, 'get_product_id') || !\in_array($postId, [(int) $orderItem->get_product_id(), (int) $orderItem->get_variation_id()], \true)) {
            return self::refuse('other_product');
        }
        $email = \sanitize_email((string) ($context['customer']['email'] ?? ''));
        $eligibility = (new StorefrontSubmissionGuard())->eligibilityForEmail($postId, $email);
        return Helper::rest(['valid' => \true, 'can_review' => $eligibility['can_review'], 'reason' => $eligibility['reason'], 'name' => \sanitize_text_field((string) ($context['customer']['name'] ?? '')), 'email' => $email, 'order_id' => $orderId, 'order_item' => $item])->success('Review link');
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
    private static function refuse(string $reason)
    {
        return Helper::rest(['valid' => \false, 'can_review' => \false, 'reason' => $reason])->success('Review link');
    }
}
