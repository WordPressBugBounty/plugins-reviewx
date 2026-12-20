<?php

namespace ReviewX\Shortcodes\Questions;

\defined('ABSPATH') || exit;
use ReviewX\Qa\Assets;
use ReviewX\Qa\Demo;
use ReviewX\Qa\Snapshots;
use ReviewX\Qa\View;
/** [rvx-question-count] for example "12 questions", in the style of the text around it. */
class QuestionCountShortcode extends \ReviewX\Shortcodes\Questions\QuestionShortcode
{
    public function render(array $attrs, ?string $content = null) : string
    {
        $attrs = \shortcode_atts(['post_id' => null, 'product_id' => null], $attrs);
        $postId = $this->postId($attrs);
        if (($problem = $this->problem($postId)) !== null) {
            return $problem;
        }
        $count = Demo::active() ? Demo::TOTAL : Snapshots::count($postId);
        if ($count !== null) {
            return '<span class="rvx-question-count">' . \esc_html(View::countLabel($count)) . '</span>';
        }
        Assets::ensure();
        // the number is filled in by the browser
        return '<span class="rvx-question-count" data-rvx-question-count="' . \esc_attr((string) $postId) . '" data-page="' . \esc_attr((string) \get_queried_object_id()) . '"></span>';
    }
}
