<?php

namespace ReviewX\Qa;

\defined('ABSPATH') || exit;
/**
 * Finds this store's post for a post of the owner's earlier store (questions moving here). A copied
 * database keeps the ids; a fresh install has other ids but usually the same links and slugs.
 */
final class PostMap
{
    /** @return int this store's post id, 0 when there is none of that type */
    public static function find(int $id, string $type, string $url, string $title) : int
    {
        if ($type === '' || !\post_type_exists($type)) {
            return 0;
        }
        $path = (string) \wp_parse_url($url, \PHP_URL_PATH);
        $slug = \sanitize_title(\basename(untrailingslashit($path)));
        // Same id, same kind of post, same slug (or no slug to compare): a copied database.
        $same = $id > 0 ? \get_post($id) : null;
        if ($same && $same->post_type === $type && self::live($same) && ($slug === '' || $same->post_name === $slug)) {
            return (int) $same->ID;
        }
        // Same link under this store's address.
        if ($path !== '' && $path !== '/') {
            $query = (string) \wp_parse_url($url, \PHP_URL_QUERY);
            $found = url_to_postid(\home_url($path . ($query !== '' ? '?' . $query : '')));
            if ($found && \get_post_type($found) === $type && self::live(\get_post($found))) {
                return (int) $found;
            }
        }
        // Same slug.
        if ($slug !== '') {
            $found = \get_page_by_path($slug, \OBJECT, $type);
            if ($found && self::live($found)) {
                return (int) $found->ID;
            }
        }
        // One post with exactly this title (two or more: not guessed).
        if ($title !== '') {
            $ids = \get_posts(['post_type' => $type, 'title' => $title, 'post_status' => 'publish', 'numberposts' => 2, 'fields' => 'ids', 'no_found_rows' => \true, 'suppress_filters' => \false]);
            if (\count($ids) === 1) {
                return (int) $ids[0];
            }
        }
        return 0;
    }
    private static function live($post) : bool
    {
        return $post instanceof \WP_Post && $post->post_status === 'publish';
    }
}
