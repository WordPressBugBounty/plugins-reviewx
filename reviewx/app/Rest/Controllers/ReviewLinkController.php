<?php

namespace ReviewX\Rest\Controllers;

\defined('ABSPATH') || exit;
use ReviewX\Services\ReviewLinkResolver;
use ReviewX\Services\StorefrontSubmissionGuard;
use ReviewX\Utilities\Helper;
use ReviewX\WPDrill\Contracts\InvokableContract;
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
 * The link itself is checked by ReviewLinkResolver (shared with the submission check).
 */
class ReviewLinkController implements InvokableContract
{
    public function __invoke()
    {
    }
    public function show($request)
    {
        $postId = (int) $request->get_param('post_id');
        $link = (new ReviewLinkResolver())->resolve((string) $request->get_param('token'), (string) $request->get_param('item'), $postId);
        if (!$link['valid']) {
            return self::refuse($link['reason']);
        }
        $eligibility = (new StorefrontSubmissionGuard())->eligibilityForEmail($postId, $link['email']);
        return Helper::rest(['valid' => \true, 'can_review' => $eligibility['can_review'], 'reason' => $eligibility['reason'], 'name' => $link['name'], 'email' => $link['email'], 'order_id' => $link['order_id'], 'order_item' => $link['order_item']])->success('Review link');
    }
    private static function refuse(string $reason)
    {
        return Helper::rest(['valid' => \false, 'can_review' => \false, 'reason' => $reason])->success('Review link');
    }
}
