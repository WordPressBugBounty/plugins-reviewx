<?php

namespace ReviewX\Handlers;

use ReviewX\Api\DiscountApi;
use ReviewX\Utilities\Auth\Client;
class CouponDeleteHandler
{
    protected static int $skipSync = 0;
    public static function withSyncSuspended(callable $callback)
    {
        self::$skipSync++;
        try {
            return $callback();
        } finally {
            self::$skipSync = \max(0, self::$skipSync - 1);
        }
    }
    public static function shouldSkipSync() : bool
    {
        return self::$skipSync > 0;
    }
    public function __invoke($post_id)
    {
        // Sync\Dispatcher owns this change when the cloud serves the live sync of
        // API v2; this handler keeps its API v1 call for clouds that do not.
        if (\ReviewX\Sync\Dispatcher::handlesLive()) {
            return;
        }
        // Only handle coupons
        if (\get_post_type($post_id) !== 'shop_coupon') {
            return;
        }
        if (self::shouldSkipSync()) {
            return;
        }
        $wpUniqueId = Client::getUid() . '-' . (int) $post_id;
        try {
            $api = new DiscountApi();
            $resp = $api->deleteCouponCode(['wp_id' => (int) $post_id, 'wp_unique_id' => $wpUniqueId]);
            (new \ReviewX\Services\DiscountService())->clearCouponCodesCache();
            if ($resp->getStatusCode() !== 200) {
                $body = \method_exists($resp, 'autoParse') ? \json_encode($resp->autoParse()) : \json_encode($resp->getBody());
                \ReviewX\Utilities\Helper::rvxLog(\sprintf('ReviewX: Coupon delete notify failed for wp_id %d, status %s, body: %s', $post_id, $resp->getStatusCode(), $body));
            }
        } catch (\Throwable $e) {
            \ReviewX\Utilities\Helper::rvxLog('ReviewX: Coupon delete notify exception: ' . $e->getMessage() . ' wp_unique_id: ' . $wpUniqueId);
        }
    }
}
