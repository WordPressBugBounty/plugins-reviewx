<?php

namespace ReviewX\Shortcodes\Questions;

\defined('ABSPATH') || exit;
use ReviewX\Qa\Demo;
use ReviewX\Qa\Scope;
use ReviewX\Qa\Settings;
use ReviewX\Shortcodes\ShortcodeNotice;
use ReviewX\WPDrill\Contracts\ShortcodeContract;
/** What the question shortcodes share: which post is meant, and whether it takes questions. */
abstract class QuestionShortcode implements ShortcodeContract
{
    use ShortcodeNotice;
    /** The post from post_id (or product_id), else the one this page is about. */
    protected function postId(array $attrs) : int
    {
        $id = \absint($attrs['post_id'] ?? 0) ?: \absint($attrs['product_id'] ?? 0);
        if ($id > 0) {
            return $id;
        }
        // Inside a loop (a product grid) each item is its own post.
        return \in_the_loop() ? (int) \get_the_ID() : (\is_singular() ? (int) \get_queried_object_id() : (int) \get_the_ID());
    }
    /** Why nothing is shown, for editors only; null when the post takes questions. */
    protected function problem(int $postId) : ?string
    {
        if (Demo::active()) {
            return null;
        }
        if (!Settings::active()) {
            return $this->notice(\__('Questions are switched off in ReviewX.', 'reviewx'));
        }
        if ($postId <= 0) {
            return $this->notice(\__('Add post_id="..." to this shortcode, or use it on the post itself.', 'reviewx'));
        }
        if (!Scope::open($postId)) {
            return $this->notice(\__('Questions are switched off for this post or its post type, or the post is not published.', 'reviewx'));
        }
        return null;
    }
    /** Left out = the title from the settings; "false" = none. */
    protected function title(array $attrs) : ?string
    {
        $title = \trim(\wp_strip_all_tags((string) ($attrs['title'] ?? '')));
        if ($title === '' || $title === 'true') {
            return null;
        }
        return $title === 'false' ? '' : $title;
    }
    /** on / true / yes / 1 */
    protected function on($value) : bool
    {
        return \in_array(\strtolower(\trim((string) $value)), ['on', 'true', 'yes', '1'], \true);
    }
}
