<?php

namespace ReviewX\Shortcodes\Questions;

\defined('ABSPATH') || exit;
use ReviewX\Qa\Demo;
use ReviewX\Qa\Settings;
use ReviewX\Qa\View;
/** [rvx-question-list] questions of one post, several posts, a post type or chosen ones: a FAQ page. Paid. */
class QuestionListShortcode extends \ReviewX\Shortcodes\Questions\QuestionShortcode
{
    public function render(array $attrs, ?string $content = null) : string
    {
        $attrs = \shortcode_atts([
            'title' => null,
            'theme' => null,
            'post_id' => null,
            // one or several, separated by commas
            'post_type' => null,
            'ids' => null,
            // question ids, separated by commas
            'pinned' => 'off',
            // only pinned questions
            'solved' => 'off',
            // only solved questions
            'sort' => null,
            'per_page' => null,
            'limit' => null,
        ], $attrs);
        if (!Settings::active() && !Demo::active()) {
            return $this->notice(\__('Questions are switched off in ReviewX.', 'reviewx'));
        }
        if (!Settings::can('question_list') && !Demo::active()) {
            return $this->notice(\__('Question lists need a paid ReviewX plan.', 'reviewx'));
        }
        $limit = \absint($attrs['limit']);
        return View::section(['mode' => View::LIST, 'title' => $this->title($attrs), 'theme' => $attrs['theme'], 'per_page' => $limit ?: \absint($attrs['per_page']), 'more' => $limit === 0, 'sort' => \strtolower((string) $attrs['sort']), 'query' => \array_filter(['post_id' => \implode(',', \array_filter(\array_map('absint', \explode(',', (string) $attrs['post_id'])))), 'post_type' => \sanitize_key((string) $attrs['post_type']), 'ids' => \preg_replace('/[^A-Za-z0-9_,-]/', '', (string) $attrs['ids']), 'pinned' => $this->on($attrs['pinned']) ? 1 : 0, 'solved' => $this->on($attrs['solved']) ? 1 : 0])]);
    }
}
