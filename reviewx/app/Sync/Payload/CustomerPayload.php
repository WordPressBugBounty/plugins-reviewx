<?php

namespace ReviewX\Sync\Payload;

\defined('ABSPATH') || exit;
use ReviewX\Sync\Text;
use ReviewX\Utilities\Geo;
/** Customer payload: registered users (wp_id) and guests (wp_id 0 + e-mail identity). */
final class CustomerPayload
{
    public static function registered(int $wpId, ?string $name, ?string $email, int $status = 0, ?string $country = null) : array
    {
        return [
            'rid' => 'rid://Customer/' . $wpId,
            'wp_id' => $wpId,
            'wp_unique_id' => \ReviewX\Sync\Payload\Line::uniqueId($wpId),
            'name' => Text::plain($name ?? '', 191) ?: null,
            'email' => Text::email($email),
            // Billing country, used for the reviewer's flag. Null when the shop keeps
            // no address for this customer; the cloud leaves the column alone then.
            'country' => $country ?: Geo::countryCode(null, ['user_id' => $wpId, 'email' => (string) $email]),
            'status' => $status,
        ];
    }
    public static function guest(string $email, ?string $name, ?string $country = null) : array
    {
        $hash = \md5(\strtolower(\trim($email)));
        return ['rid' => 'rid://Customer/guest_' . $hash, 'wp_id' => 0, 'wp_unique_id' => \ReviewX\Sync\Payload\Line::guestUniqueId($email), 'name' => Text::plain($name ?? '', 191) ?: null, 'email' => Text::email($email), 'country' => $country ?: Geo::guestCountry($email), 'status' => 1];
    }
    public static function toV1(array $v2) : array
    {
        $out = ['rid' => $v2['rid'], 'wp_id' => $v2['wp_id']];
        if ($v2['wp_id'] === 0) {
            $out['wp_unique_id'] = $v2['wp_unique_id'];
        }
        return $out + ['name' => $v2['name'], 'email' => $v2['email'], 'avatar' => null, 'city' => null, 'phone' => null, 'address' => null, 'country' => $v2['country'] ?? null, 'status' => $v2['status']];
    }
}
