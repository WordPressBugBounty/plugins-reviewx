<?php

namespace ReviewX\Utilities;

\defined('ABSPATH') || exit;
/**
 * Makes storefront markup survive WordPress's text filters.
 *
 * Alpine expressions live in HTML attributes and routinely contain `>`, `<` and
 * `&&`. wptexturize() finds tags with a pattern that ends a tag at the first `>`,
 * so `x-show="count > 0"` is read as a tag ending mid-attribute, and everything
 * after it is "prettified": quotes become &#8221;, `&&` becomes &#038;&#038;.
 * The browser then hands Alpine a broken expression and the widget stops working.
 *
 * On block themes this happens to the whole page, not just post content —
 * get_the_block_template_html() runs wptexturize over the rendered template — so
 * no render path is safe: shortcodes, blocks, the product reviews tab. Found on
 * Twenty Twenty-Five, WordPress's default theme.
 *
 * Escaping those three characters inside attribute values is valid HTML and changes
 * nothing for Alpine, because the browser decodes attribute values before Alpine
 * reads them; wptexturize simply has nothing left to misread.
 */
final class StorefrontMarkup
{
    /** Alpine directives (`x-…`, `@…`, `:…`); all storefront templates double-quote them. */
    private const ATTRIBUTE = '/(\\s(?:x-[\\w:.\\-]+|@[\\w:.\\-]+|:[\\w.\\-]+)=")([^"]*)(")/';
    public static function harden(string $html) : string
    {
        if ($html === '' || \strpbrk($html, '<>&') === \false) {
            return $html;
        }
        return (string) \preg_replace_callback(self::ATTRIBUTE, static function (array $m) : string {
            return $m[1] . self::escapeValue($m[2]) . $m[3];
        }, $html);
    }
    private static function escapeValue(string $value) : string
    {
        if (\strpbrk($value, '<>&') === \false) {
            return $value;
        }
        // A bare `&` becomes &amp;; an existing entity (&amp; &quot; &#39; …) is left alone.
        $value = (string) \preg_replace('/&(?!(?:[a-zA-Z][a-zA-Z0-9]*|#[0-9]+|#x[0-9a-fA-F]+);)/', '&amp;', $value);
        return \str_replace(['<', '>'], ['&lt;', '&gt;'], $value);
    }
}
