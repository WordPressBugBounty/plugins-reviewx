<?php

namespace ReviewX\Sync\Payload;

\defined('ABSPATH') || exit;
use ReviewX\Sync\Text;
/**
 * Product / custom post payload.
 *
 * v2: rid, wp_id, post_type, title, slug, url, image, status, price,
 * discounted_price, avg_rating, total_reviews, stars{one..five}, modified_at.
 * Description is not synced (decision (d)); categories are not ingested.
 */
final class ProductPayload
{
    public const STATUS_PUBLISH = 1;
    public const STATUS_PRIVATE = 2;
    public const STATUS_OTHER = 3;
    /**
     * @param array{
     *   wp_id:int, post_type:string, title:string, slug:string, url:string, image:?string,
     *   post_status:string, price:mixed, discounted_price:mixed, avg_rating:mixed,
     *   total_reviews:int, stars:array, modified_at:mixed
     * } $in
     */
    public static function build(array $in) : array
    {
        $stars = $in['stars'] ?? [];
        return ['rid' => 'rid://Product/' . (int) $in['wp_id'], 'wp_id' => (int) $in['wp_id'], 'post_type' => (string) ($in['post_type'] ?: 'product'), 'title' => Text::plain($in['title'] ?? '', 255), 'slug' => (string) ($in['slug'] ?? ''), 'url' => Text::url($in['url'] ?? ''), 'image' => !empty($in['image']) ? Text::url($in['image']) : null, 'status' => self::status((string) ($in['post_status'] ?? '')), 'price' => Text::money($in['price'] ?? 0), 'discounted_price' => Text::money($in['discounted_price'] ?? 0), 'avg_rating' => \round((float) ($in['avg_rating'] ?? 0), 2), 'total_reviews' => (int) ($in['total_reviews'] ?? 0), 'stars' => ['one' => (int) ($stars['one'] ?? 0), 'two' => (int) ($stars['two'] ?? 0), 'three' => (int) ($stars['three'] ?? 0), 'four' => (int) ($stars['four'] ?? 0), 'five' => (int) ($stars['five'] ?? 0)], 'modified_at' => Text::date($in['modified_at'] ?? null)];
    }
    public static function status(string $postStatus) : int
    {
        return match ($postStatus) {
            'publish' => self::STATUS_PUBLISH,
            'private' => self::STATUS_PRIVATE,
            default => self::STATUS_OTHER,
        };
    }
    /** The shape the cloud's API v1 ingest expects. */
    public static function toV1(array $v2) : array
    {
        $s = $v2['stars'];
        return ['rid' => $v2['rid'], 'post_type' => $v2['post_type'], 'wp_id' => $v2['wp_id'], 'title' => $v2['title'], 'url' => $v2['url'], 'description' => null, 'price' => \ReviewX\Sync\Payload\Line::v1Money($v2['price']), 'discounted_price' => \ReviewX\Sync\Payload\Line::v1Money($v2['discounted_price']), 'slug' => $v2['slug'], 'status' => $v2['status'], 'total_reviews' => $v2['total_reviews'], 'avg_rating' => \ReviewX\Sync\Payload\Line::v1Money($v2['avg_rating']), 'stars' => $s, 'one_stars' => $s['one'], 'two_stars' => $s['two'], 'three_stars' => $s['three'], 'four_stars' => $s['four'], 'five_stars' => $s['five'], 'modified_date' => \ReviewX\Sync\Payload\Line::v1Date($v2['modified_at']), 'image' => $v2['image'], 'category_ids' => []];
    }
}
