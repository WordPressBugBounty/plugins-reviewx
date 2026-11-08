<?php

namespace ReviewX\Sync\Payload;

\defined('ABSPATH') || exit;
use ReviewX\Sync\Text;
/**
 * Review payload. The review sources already resolve meta (rating, criteria,
 * attachments, order links) and pass the assembled values here; this class
 * owns the field contract and normalisation only.
 */
final class ReviewPayload
{
    public static function build(array $in) : array
    {
        return [
            'rid' => 'rid://Review/' . (int) $in['wp_id'],
            'wp_id' => (int) $in['wp_id'],
            'wp_post_id' => (int) $in['wp_post_id'],
            'rating' => \round((float) ($in['rating'] ?? 0), 2),
            'reviewer_email' => Text::email($in['reviewer_email'] ?? '') ?: null,
            'reviewer_name' => Text::plain($in['reviewer_name'] ?? '', 191) ?: null,
            'title' => Text::plain($in['title'] ?? '', 255) ?: null,
            'feedback' => Text::plain($in['feedback'] ?? '') ?: null,
            'verified' => (bool) ($in['verified'] ?? \false),
            'attachments' => \array_values(\array_filter(\array_map([Text::class, 'url'], (array) ($in['attachments'] ?? [])))),
            'is_recommended' => (bool) ($in['is_recommended'] ?? \false),
            'is_anonymous' => (bool) ($in['is_anonymous'] ?? \false),
            'status' => $in['status'] ?? null,
            'reply' => isset($in['reply']) && $in['reply'] !== '' ? Text::plain($in['reply']) : null,
            'replied_at' => Text::date($in['replied_at'] ?? null),
            'trashed_at' => Text::date($in['trashed_at'] ?? null),
            'created_at' => Text::date($in['created_at'] ?? null),
            'updated_at' => Text::date($in['updated_at'] ?? null),
            'customer_id' => $in['customer_id'] ?? null,
            'order_wp_unique_id' => $in['order_wp_unique_id'] ?? null,
            'order_item_wp_unique_id' => $in['order_item_wp_unique_id'] ?? null,
            'ip' => !empty($in['ip']) ? (string) $in['ip'] : null,
            // Resolved on this server (billing address, CDN header, WooCommerce's local
            // GeoLite2 database) so the cloud never has to look the address up.
            'country_code' => !empty($in['country_code']) ? \strtoupper((string) $in['country_code']) : null,
            'criterias' => $in['criterias'] ?? null,
        ];
    }
    public static function toV1(array $v2) : array
    {
        return [
            'rid' => $v2['rid'],
            'product_id' => $v2['wp_post_id'],
            'wp_id' => $v2['wp_id'],
            'wp_post_id' => $v2['wp_post_id'],
            'rating' => (float) $v2['rating'],
            'reviewer_email' => $v2['reviewer_email'],
            'reviewer_name' => $v2['reviewer_name'],
            'title' => $v2['title'],
            'feedback' => $v2['feedback'],
            'verified' => $v2['verified'],
            'attachments' => $v2['attachments'],
            'is_recommended' => $v2['is_recommended'],
            'is_anonymous' => $v2['is_anonymous'],
            'status' => $v2['status'],
            'reply' => $v2['reply'],
            'replied_at' => \ReviewX\Sync\Payload\Line::v1Date($v2['replied_at']),
            'trashed_at' => \ReviewX\Sync\Payload\Line::v1Date($v2['trashed_at']),
            'created_at' => \ReviewX\Sync\Payload\Line::v1Date($v2['created_at']),
            'customer_id' => $v2['customer_id'],
            'order_wp_unique_id' => $v2['order_wp_unique_id'],
            'order_item_wp_unique_id' => $v2['order_item_wp_unique_id'],
            'ip' => $v2['ip'],
            // Schema 1 clouds geolocate the IP themselves and ignore unknown fields;
            // sending it anyway costs nothing and a newer cloud on the v1 path benefits.
            'country_code' => $v2['country_code'],
            'criterias' => $v2['criterias'],
        ];
    }
}
