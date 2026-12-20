<?php

namespace ReviewX\Shortcodes\Questions;

\defined('ABSPATH') || exit;
use ReviewX\Qa\View;
/** [rvx-question-form] the ask form alone. */
class QuestionFormShortcode extends \ReviewX\Shortcodes\Questions\QuestionShortcode
{
    public function render(array $attrs, ?string $content = null) : string
    {
        $attrs = \shortcode_atts(['title' => null, 'theme' => null, 'post_id' => null, 'product_id' => null], $attrs);
        $postId = $this->postId($attrs);
        return $this->problem($postId) ?? View::section(['mode' => View::FORM, 'post_id' => $postId, 'title' => $this->title($attrs) ?? \__('Ask a question', 'reviewx'), 'theme' => $attrs['theme']]);
    }
}
