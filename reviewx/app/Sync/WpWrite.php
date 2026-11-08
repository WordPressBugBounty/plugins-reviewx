<?php

namespace ReviewX\Sync;

\defined('ABSPATH') || exit;
/**
 * Core comment/post write functions expect *slashed* input (they call
 * wp_unslash() internally, a leftover from magic quotes). Data that reaches
 * the plugin from the SaaS (JSON) or from WP_REST_Request is unslashed, so
 * passing it straight through silently ate backslashes ("C:\dir" → "C:dir",
 * "\o/" → "o/"). Every write goes through here so the slashing happens in
 * exactly one place, immediately before the core call.
 */
final class WpWrite
{
    /** @param array|string $data */
    public static function slash($data)
    {
        return \wp_slash($data);
    }
    /** @return int|false */
    public static function insertComment(array $data)
    {
        return \wp_insert_comment(self::slash($data));
    }
    /** @return int|false|\WP_Error */
    public static function updateComment(array $data, bool $wpError = \false)
    {
        return \wp_update_comment(self::slash($data), $wpError);
    }
    /** @return int|bool */
    public static function updateCommentMeta($commentId, string $key, $value, $prev = '')
    {
        return \update_comment_meta($commentId, $key, self::slash($value), $prev);
    }
    /** @return int|false */
    public static function addCommentMeta($commentId, string $key, $value, bool $unique = \false)
    {
        return \add_comment_meta($commentId, $key, self::slash($value), $unique);
    }
    /** @return int|bool */
    public static function updatePostMeta($postId, string $key, $value, $prev = '')
    {
        return \update_post_meta($postId, $key, self::slash($value), $prev);
    }
    /** @return int|\WP_Error */
    public static function insertPost(array $data, bool $wpError = \false)
    {
        return \wp_insert_post(self::slash($data), $wpError);
    }
    /** @return int|\WP_Error */
    public static function updatePost(array $data, bool $wpError = \false)
    {
        return \wp_update_post(self::slash($data), $wpError);
    }
}
