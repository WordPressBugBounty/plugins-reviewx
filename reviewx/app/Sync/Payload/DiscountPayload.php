<?php

namespace ReviewX\Sync\Payload;

\defined('ABSPATH') || exit;
/**
 * Coupon payload. The cloud's discount contract is its own (request_type,
 * code_type, expires_in…); v2 adds usage_count and drops site_id.
 */
final class DiscountPayload
{
    public static function build(array $v1Like, int $usageCount = 0) : array
    {
        unset($v1Like['site_id']);
        $v1Like['usage_count'] = $usageCount;
        return $v1Like;
    }
    public static function toV1(array $v2) : array
    {
        unset($v2['usage_count']);
        $out = ['rid' => $v2['rid'], 'request_type' => $v2['request_type'] ?? 2, 'wp_id' => $v2['wp_id'], 'wp_unique_id' => $v2['wp_unique_id'], 'site_id' => \ReviewX\Utilities\Auth\Client::getSiteId()];
        return $out + $v2;
    }
}
