<?php

namespace ReviewX\Sync;

\defined('ABSPATH') || exit;
/**
 * Normalisers for everything the plugin sends to the SaaS.
 *
 * One encoding contract in both directions: plain UTF-8 text — no HTML tags,
 * no HTML entities, no backslash escaping. WordPress stores comment/post text
 * kses-escaped ("&amp;", "&#039;") and the old sync forwarded that verbatim
 * (or htmlspecialchars()'d it again for products), so the SaaS ended up
 * storing and displaying entities. Everything here is idempotent: running it
 * over already-plain text is a no-op.
 */
final class Text
{
    /** Plain single/multi-line text: strip tags, decode entities, trim, valid UTF-8. */
    public static function plain($value, int $maxLength = 0) : string
    {
        if ($value === null || $value === \false) {
            return '';
        }
        $text = (string) $value;
        if ($text === '') {
            return '';
        }
        $text = \wp_strip_all_tags($text, \false);
        // wp_specialchars_decode covers what kses produces; html_entity_decode the rest
        // (&#8211;, &hellip;, &eacute;…). Order matters: decode &amp; last so "&amp;#039;"
        // (double-encoded by older versions) collapses to "'" in one pass.
        $text = \html_entity_decode($text, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $text = \html_entity_decode($text, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $text = self::utf8($text);
        $text = \trim($text);
        if ($maxLength > 0 && \mb_strlen($text) > $maxLength) {
            $text = \rtrim(\mb_substr($text, 0, $maxLength));
        }
        return $text;
    }
    /** Lower-cased, validated email or '' . */
    public static function email($value) : string
    {
        $email = \sanitize_email((string) $value);
        return \is_email($email) ? \strtolower($email) : '';
    }
    /** Absolute http(s) URL or '' . */
    public static function url($value) : string
    {
        $url = \esc_url_raw(\trim((string) $value), ['http', 'https']);
        return $url === '' ? '' : $url;
    }
    /** Money as a float rounded to 2 places; garbage → 0.0. */
    public static function money($value) : float
    {
        if (\is_string($value)) {
            $value = \str_replace(',', '.', \preg_replace('/[^0-9.,\\-]/', '', $value) ?? '');
        }
        return \is_numeric($value) ? \round((float) $value, 2) : 0.0;
    }
    /** MySQL datetime (UTC) or null. Accepts timestamps, DateTimeInterface, or date strings. */
    public static function date($value) : ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return (clone $value)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }
        if (\is_numeric($value) && (int) $value > 0) {
            return \gmdate('Y-m-d H:i:s', (int) $value);
        }
        $value = \trim((string) $value);
        if ($value === '' || $value === '0000-00-00 00:00:00') {
            return null;
        }
        $ts = \strtotime($value);
        return $ts ? \gmdate('Y-m-d H:i:s', $ts) : null;
    }
    public static function bool($value) : bool
    {
        return \filter_var($value, \FILTER_VALIDATE_BOOLEAN, \FILTER_NULL_ON_FAILURE) ?? \false;
    }
    /** Replace invalid UTF-8 sequences instead of letting json_encode fail the whole line. */
    public static function utf8(string $text) : string
    {
        if (\function_exists('mb_check_encoding') && \mb_check_encoding($text, 'UTF-8')) {
            return $text;
        }
        if (\function_exists('mb_convert_encoding')) {
            return \mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }
        return \iconv('UTF-8', 'UTF-8//IGNORE', $text) ?: '';
    }
}
