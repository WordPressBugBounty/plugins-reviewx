<?php

namespace ReviewX\Qa;

\defined('ABSPATH') || exit;
/** Prints the plain text of a question or reply: everything escaped, web links clickable, line breaks kept. */
final class Text
{
    private const URL = '~\\bhttps?://[^\\s<>"\']+~iu';
    /** @param bool $shopper links from shoppers tell search engines not to follow them */
    public static function html(string $text, bool $shopper = \true) : string
    {
        $html = '';
        $offset = 0;
        \preg_match_all(self::URL, $text, $found, \PREG_OFFSET_CAPTURE);
        foreach ($found[0] ?? [] as [$url, $at]) {
            // Punctuation after a link belongs to the sentence; a closing bracket too, unless the link opened it.
            $url = \rtrim($url, '.,;:!?*');
            if (\substr($url, -1) === ')' && \strpos($url, '(') === \false) {
                $url = \rtrim($url, ').,;:!?');
            }
            $href = \esc_url($url, ['http', 'https']);
            $html .= \esc_html(\substr($text, $offset, $at - $offset));
            $html .= $href === '' ? \esc_html($url) : \sprintf('<a class="rvx-link" href="%s" target="_blank" rel="%s">%s</a>', $href, $shopper ? 'nofollow ugc noopener' : 'noopener', \esc_html($url));
            $offset = $at + \strlen($url);
        }
        return \nl2br($html . \esc_html(\substr($text, $offset)));
    }
    /** First letter for the avatar. */
    public static function initial(string $name) : string
    {
        $letter = \mb_substr(\trim($name), 0, 1);
        // WordPress brings its own mb_substr, but no mb_strtoupper
        return \function_exists('mb_strtoupper') ? \mb_strtoupper($letter) : \strtoupper($letter);
    }
}
