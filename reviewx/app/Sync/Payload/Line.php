<?php

namespace ReviewX\Sync\Payload;

\defined('ABSPATH') || exit;
use ReviewX\Utilities\Auth\Client;
/**
 * Sync payload contract.
 *
 * Every entity the plugin sends to ReviewX Cloud — in a bulk file or from a
 * live hook — is built once as schema 2 (plain UTF-8 text, UTC dates, real
 * numbers/booleans, only the fields the cloud reads) and, while the cloud
 * serves API v1 only, rendered down to the schema 1 shape that API expects
 * (site-local dates, string money, the extra null fields it reads).
 *
 * Schema numbers describe the payload, not the plugin: they follow the API
 * version the cloud offers and have nothing to do with the plugin's own
 * release number.
 */
final class Line
{
    public const SCHEMA_V1 = 1;
    public const SCHEMA_V2 = 2;
    /** Render a v2 row for the given schema. */
    public static function shape(array $row, int $schema) : array
    {
        if ($schema >= self::SCHEMA_V2) {
            $row['schema'] = self::SCHEMA_V2;
            return $row;
        }
        $type = self::type($row);
        unset($row['schema']);
        // switch, not match: the plugin supports PHP 7.4.
        switch ($type) {
            case 'Product':
                return \ReviewX\Sync\Payload\ProductPayload::toV1($row);
            case 'Review':
                return \ReviewX\Sync\Payload\ReviewPayload::toV1($row);
            case 'Customer':
                return \ReviewX\Sync\Payload\CustomerPayload::toV1($row);
            case 'Order':
                return \ReviewX\Sync\Payload\OrderPayload::toV1($row);
            case 'LineItem':
                return \ReviewX\Sync\Payload\LineItemPayload::toV1($row);
            case 'Discount':
                return \ReviewX\Sync\Payload\DiscountPayload::toV1($row);
            default:
                return $row;
        }
    }
    /** `rid://Product/12` → `Product`. */
    public static function type(array $row) : ?string
    {
        $rid = $row['rid'] ?? '';
        return \is_string($rid) && \preg_match('#^rid://([A-Za-z]+)/#', $rid, $m) ? $m[1] : null;
    }
    public static function uid() : string
    {
        return (string) Client::getUid();
    }
    /** `{site uid}-{wp id}` — the cross-site identity of a WordPress object. */
    public static function uniqueId($wpId) : string
    {
        return self::uid() . '-' . $wpId;
    }
    /**
     * A stored "{site uid}-{wp id}" value re-issued for this site's current uid. A site moved to
     * another domain starts over with a new uid, while comment meta keeps the old prefix.
     */
    public static function rebaseUniqueId($stored) : ?string
    {
        $stored = \is_scalar($stored) ? \trim((string) $stored) : '';
        if ($stored === '') {
            return null;
        }
        if (\preg_match('/-(\\d+)$/', $stored, $m)) {
            return self::uniqueId((int) $m[1]);
        }
        return $stored;
    }
    /** Guest identity: deterministic per e-mail, shared by customers, orders and reviews. */
    public static function guestUniqueId(string $email) : string
    {
        return self::uid() . '-' . \md5(\strtolower(\trim($email)));
    }
    /** UTC MySQL datetime → the site-local string v1 sent (Helper::validateReturnDate). */
    public static function v1Date(?string $utc) : ?string
    {
        if ($utc === null || $utc === '') {
            return null;
        }
        $ts = \strtotime($utc . ' UTC');
        return $ts ? \wp_date('Y-m-d H:i:s', $ts) : null;
    }
    /** v1 sent money as "1,234.50" strings (Helper::formatToTwoDecimalPlaces). */
    public static function v1Money($value) : string
    {
        return \number_format((float) $value, 2);
    }
}
