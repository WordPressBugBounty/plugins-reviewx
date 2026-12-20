<?php

namespace ReviewX\Shortcodes\Questions;

\defined('ABSPATH') || exit;
use ReviewX\Qa\View;
/** [rvx-questions] the whole section of one post: ask form and threads. */
class QuestionsShortcode extends \ReviewX\Shortcodes\Questions\QuestionShortcode
{
    public function render(array $attrs, ?string $content = null) : string
    {
        $attrs = \shortcode_atts([
            'title' => null,
            'theme' => null,
            // auto | light | dark
            'post_id' => null,
            'product_id' => null,
            'form' => 'on',
            'per_page' => null,
            'sort' => null,
        ], $attrs);
        $postId = $this->postId($attrs);
        return $this->problem($postId) ?? View::section(['post_id' => $postId, 'title' => $this->title($attrs), 'theme' => $attrs['theme'], 'form' => $this->on($attrs['form']), 'per_page' => \absint($attrs['per_page']), 'sort' => \strtolower((string) $attrs['sort'])]);
    }
}
