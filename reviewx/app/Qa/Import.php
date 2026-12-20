<?php

namespace ReviewX\Qa;

\defined('ABSPATH') || exit;
use ReviewX\Sync\Text;
/**
 * Finds the post of this site for every imported question. Post ids are only right on the site the
 * file comes from, so on another site the address of the post (its slug) decides.
 */
final class Import
{
    public const MAX_ROWS = 200;
    /**
     * @param array<int, mixed> $rows
     * @return array{rows: array<int, array>, failed: array<int, array{row: int, reason: string}>} rows keep their index in the batch
     */
    public static function prepare(array $rows) : array
    {
        $ready = [];
        $failed = [];
        foreach (\array_slice(\array_values($rows), 0, self::MAX_ROWS) as $i => $row) {
            $row = \is_array($row) ? $row : [];
            if (($row['type'] ?? '') === 'reply') {
                $ready[$i] = $row;
                continue;
            }
            $post = self::post($row);
            if ($post === null) {
                $failed[] = ['row' => $i, 'reason' => 'post'];
                continue;
            }
            $ready[$i] = \array_merge($row, ['post_id' => $post->ID, 'post_type' => $post->post_type, 'post_title' => Text::plain(\get_the_title($post->ID)), 'post_url' => (string) \get_permalink($post->ID)]);
        }
        return ['rows' => $ready, 'failed' => $failed];
    }
    /** What failed here and in the cloud, with the row numbers of the batch the browser sent. */
    public static function failures(array $prepared, array $cloud) : array
    {
        $sent = \array_keys($prepared['rows']);
        $failed = $prepared['failed'];
        foreach ($cloud as $failure) {
            $failed[] = ['row' => (int) ($sent[(int) $failure['row']] ?? 0), 'reason' => (string) $failure['reason']];
        }
        \usort($failed, static function (array $a, array $b) : int {
            return $a['row'] <=> $b['row'];
        });
        return $failed;
    }
    private static function post(array $row) : ?\WP_Post
    {
        $type = \sanitize_key((string) ($row['post_type'] ?? ''));
        $url = (string) ($row['post_url'] ?? '');
        $post = \get_post(\absint($row['post_id'] ?? 0));
        $post = $post && ($type === '' || $post->post_type === $type) && \in_array($post->post_type, \ReviewX\Qa\Scope::types(), \true) ? $post : null;
        if ($post && (self::host($url) === '' || self::host($url) === self::host(\home_url()) || Text::plain(\get_the_title($post->ID)) === \trim((string) ($row['post_title'] ?? '')))) {
            return $post;
        }
        if ($type === '' || !\in_array($type, \ReviewX\Qa\Scope::types(), \true)) {
            return null;
        }
        // A page below another page is only found by its full path, a product only by its last part.
        $path = \trim((string) \wp_parse_url($url, \PHP_URL_PATH), '/');
        $found = $path === '' ? null : (\get_page_by_path($path, \OBJECT, $type) ?: \get_page_by_path(\basename($path), \OBJECT, $type));
        return $found instanceof \WP_Post ? $found : null;
    }
    private static function host(string $url) : string
    {
        return \strtolower((string) \preg_replace('/^www\\./i', '', (string) \wp_parse_url($url, \PHP_URL_HOST)));
    }
}
