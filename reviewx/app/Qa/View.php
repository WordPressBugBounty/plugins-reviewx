<?php

namespace ReviewX\Qa;

\defined('ABSPATH') || exit;
use ReviewX\Services\SettingService;
use ReviewX\WPDrill\Facades\View as Twig;
/**
 * HTML of the questions section. The same templates print it in the page and answer the browser's
 * requests, so there is one place where text from shoppers is escaped.
 *
 * Nothing here depends on who is looking: the page may sit in a page cache. Controls that are not
 * for everyone are printed hidden (data-rvx-for) and shown by resources/js/reviewx-questions.js.
 */
final class View
{
    public const SECTION = 'section';
    public const FORM = 'form';
    public const LIST = 'list';
    /** accordion (default): questions that open to their conversation; pairs: Q and the top answer; threads: all open. */
    public const STYLES = ['accordion', 'pairs', 'threads'];
    public const SORTS = ['activity', 'newest', 'oldest', 'helpful', 'replies'];
    /**
     * The whole section for one post, its ask form alone, or a list of questions from several posts.
     *
     * @param array $options mode, post_id, title, theme, form, per_page, sort, query (list only), more
     */
    public static function section(array $options) : string
    {
        \ReviewX\Qa\Assets::ensure();
        $mode = $options['mode'] ?? self::SECTION;
        $postId = (int) ($options['post_id'] ?? 0);
        $postType = $postId > 0 ? (string) \get_post_type($postId) : 'product';
        $perPage = \max(1, \min(50, (int) ($options['per_page'] ?? 0) ?: (int) \ReviewX\Qa\Settings::get('per_page')));
        $sort = \in_array($options['sort'] ?? '', self::SORTS, \true) ? $options['sort'] : 'activity';
        // Only the plain first page is kept as a snapshot; every other view is fetched by the browser.
        $data = null;
        if (\ReviewX\Qa\Demo::active()) {
            $data = $mode === self::FORM ? null : \ReviewX\Qa\Demo::page($postId, $perPage);
        } elseif ($mode === self::SECTION && $perPage === (int) \ReviewX\Qa\Settings::get('per_page') && $sort === 'activity') {
            $data = self::inEditor() ? \ReviewX\Qa\Snapshots::load($postId)['data'] : \ReviewX\Qa\Snapshots::first($postId);
        }
        $count = \ReviewX\Qa\Demo::active() ? \ReviewX\Qa\Demo::TOTAL : ($postId > 0 ? \ReviewX\Qa\Snapshots::count($postId) : null);
        return Twig::render('storefront/qa/section', ['mode' => $mode, 'title' => \array_key_exists('title', $options) && $options['title'] !== null ? (string) $options['title'] : \ReviewX\Qa\Settings::title(), 'color_mode' => \ReviewX\Appearance\ColorMode::sanitizeTheme($options['theme'] ?? ''), 'post_type' => $postType, 'brand' => self::brand($postType), 'asks' => $mode !== self::LIST && ($options['form'] ?? \true), 'tools' => $mode === self::SECTION && \ReviewX\Qa\Settings::can('search_sort'), 'sort' => $sort, 'sorts' => self::sortLabels(), 'count' => $count, 'list' => $data === null ? null : self::questions($data, $mode === self::LIST), 'summary' => $mode === self::SECTION && $data !== null ? self::summary($data['summary'] ?? null) : '', 'max_width' => \max(0, (int) \ReviewX\Qa\Settings::get('max_width')), 'style' => self::style(), 'empty' => $data !== null && empty($data['questions']), 'more' => $data !== null && $data['meta']['page'] < $data['meta']['last_page'], 'checks' => \ReviewX\Qa\Visitor::checks($postType), 'login_url' => \wp_login_url($postId > 0 ? (string) \get_permalink($postId) : ''), 'register_url' => \get_option('users_can_register') ? \wp_registration_url() : '', 'config' => ['mode' => $mode, 'post' => $postId, 'page' => (int) \get_queried_object_id(), 'perPage' => $perPage, 'sort' => $sort, 'query' => (object) ($options['query'] ?? []), 'load' => $mode !== self::FORM && $data === null, 'pages' => $data === null ? 0 : (int) $data['meta']['last_page'], 'more' => $options['more'] ?? \true, 'ask' => (string) \ReviewX\Qa\Settings::get('who_can_ask'), 'answer' => (string) \ReviewX\Qa\Settings::get('who_can_answer'), 'can' => ['solve' => \ReviewX\Qa\Settings::can('asker_solve'), 'best' => \ReviewX\Qa\Settings::can('best_answer')]]]);
    }
    /**
     * Above a post's questions: how many there are, the answered share as a bar, and how fast the
     * store usually answers. Empty when switched off in the settings or nothing was asked yet.
     */
    /** How the questions are laid out on the shop page. */
    public static function style() : string
    {
        $style = (string) \ReviewX\Qa\Settings::get('style');
        return \in_array($style, self::STYLES, \true) ? $style : 'accordion';
    }
    public static function summary(?array $summary) : string
    {
        if (!$summary || !\ReviewX\Qa\Settings::get('show_stats') || (int) ($summary['total'] ?? 0) < 1) {
            return '';
        }
        $total = (int) $summary['total'];
        $answered = \min($total, (int) ($summary['answered'] ?? 0));
        $hours = isset($summary['median_hours']) ? (float) $summary['median_hours'] : null;
        return Twig::render('storefront/qa/summary', [
            'total' => $total,
            'noun' => \_n('question', 'questions', $total, 'reviewx'),
            /* translators: %d: number of questions with an answer */
            'answered' => \sprintf(\_n('%d answered', '%d answered', $answered, 'reviewx'), $answered),
            'percent' => (int) \round($answered / $total * 100),
            'speed' => $hours === null ? '' : self::speed($hours),
        ]);
    }
    /** 0.3 -> "within an hour", 5 -> "within 5 hours", 50 -> "within 3 days" */
    private static function speed(float $hours) : string
    {
        if ($hours <= 1) {
            return \__('Usually answered within an hour', 'reviewx');
        }
        if ($hours < 48) {
            $n = (int) \ceil($hours);
            /* translators: %d: number of hours */
            return \sprintf(\_n('Usually answered within %d hour', 'Usually answered within %d hours', $n, 'reviewx'), $n);
        }
        $n = (int) \ceil($hours / 24);
        /* translators: %d: number of days */
        return \sprintf(\_n('Usually answered within %d day', 'Usually answered within %d days', $n, 'reviewx'), $n);
    }
    /** The question cards of one page of results. */
    public static function questions(array $data, bool $withPost = \false) : string
    {
        $cards = [];
        foreach ((array) ($data['questions'] ?? []) as $question) {
            // Questions of a post that is now a draft, protected or switched off stay in the cloud.
            if (\is_array($question) && (\ReviewX\Qa\Demo::active() || \ReviewX\Qa\Scope::open((int) ($question['post_id'] ?? 0)))) {
                $cards[] = self::card($question, $withPost);
            }
        }
        return $cards ? Twig::render('storefront/qa/list', ['questions' => $cards, 'can' => self::can(), 'style' => self::style()]) : '';
    }
    private static function can() : array
    {
        return ['votes' => \ReviewX\Qa\Settings::can('votes'), 'best' => \ReviewX\Qa\Settings::can('best_answer')];
    }
    private static function card(array $question, bool $withPost) : array
    {
        $store = !empty($question['author']['is_store']);
        $hidden = (int) ($question['hidden_replies'] ?? 0);
        $postId = (int) $question['post_id'];
        $replies = \array_map([self::class, 'reply'], (array) ($question['replies'] ?? []));
        $total = \count($replies) + $hidden;
        return [
            'uid' => (string) $question['uid'],
            'post_id' => $postId,
            'body' => \ReviewX\Qa\Text::html((string) $question['body'], !$store),
            'details' => \ReviewX\Qa\Text::html((string) ($question['details'] ?? ''), !$store),
            'author' => self::author((array) $question['author']),
            'date' => self::date((string) ($question['created_at'] ?? '')),
            'progress' => (string) $question['progress'],
            'pinned' => !empty($question['is_pinned']),
            'replies' => $replies,
            /* translators: %s: number of replies that are not shown yet */
            'hidden' => $hidden > 0 ? \sprintf(\_n('Show %s more reply', 'Show %s more replies', $hidden, 'reviewx'), \number_format_i18n($hidden)) : '',
            /* translators: %s: name of the person who asked */
            'asked_by' => \sprintf(\__('Asked by %s', 'reviewx'), self::author((array) $question['author'])['name']),
            'top' => self::top($replies),
            'answers' => self::answers(\count(\array_filter($replies, static function (array $r) : bool {
                return $r['answer'] && !$r['removed'];
            })) + $hidden),
            /* translators: %s: number of replies to a question */
            'all' => $total > 1 ? \sprintf(\_n('See all %s reply', 'See all %s replies', $total, 'reviewx'), \number_format_i18n($total)) : '',
            'post' => $withPost ? ['title' => \ReviewX\Sync\Text::plain(\get_the_title($postId)), 'url' => (string) \get_permalink($postId)] : null,
        ];
    }
    /**
     * The answer shown first in the Q & A style: the best answer, else the store's,
     * else the one shoppers found most helpful, else the first. Null while nobody answered.
     */
    private static function top(array $replies) : ?array
    {
        $answers = \array_values(\array_filter($replies, static function (array $r) : bool {
            return $r['answer'] && !$r['removed'];
        }));
        if (!$answers) {
            return null;
        }
        foreach ($answers as $r) {
            if ($r['best']) {
                return $r;
            }
        }
        foreach ($answers as $r) {
            if ($r['author']['store']) {
                return $r;
            }
        }
        $top = $answers[0];
        foreach ($answers as $r) {
            if ($r['helpful'] > $top['helpful']) {
                $top = $r;
            }
        }
        return $top;
    }
    /** How many answers a question has, beside it in the accordion style. */
    private static function answers(int $count) : string
    {
        /* translators: %s: number of answers to a question */
        return $count > 0 ? \sprintf(\_n('%s answer', '%s answers', $count, 'reviewx'), \number_format_i18n($count)) : \__('No answers yet', 'reviewx');
    }
    private static function reply(array $reply) : array
    {
        $removed = !empty($reply['removed']);
        $depth = \max(1, (int) ($reply['depth'] ?? 1));
        $to = \is_array($reply['reply_to'] ?? null) ? self::author($reply['reply_to'])['name'] : '';
        return [
            'uid' => (string) $reply['uid'],
            'removed' => $removed,
            'body' => $removed ? '' : \ReviewX\Qa\Text::html((string) $reply['body'], empty($reply['author']['is_store'])),
            'author' => $removed ? null : self::author((array) $reply['author']),
            'date' => self::date((string) ($reply['created_at'] ?? '')),
            'best' => !empty($reply['is_best']),
            'helpful' => (int) ($reply['helpful_count'] ?? 0),
            'answer' => $depth === 1,
            // Four indents on wide screens, two on phones. Past the last one the reply names who it answers.
            'wide' => \min($depth, 4),
            'narrow' => \min($depth, 2),
            /* translators: %s: name of the person this reply answers */
            'to' => $to === '' ? '' : \sprintf(\__('replying to %s', 'reviewx'), $to),
            'to_wide' => $depth > 4 || $depth >= \ReviewX\Qa\Settings::maxDepth(),
            'to_narrow' => $depth > 2 || $depth >= \ReviewX\Qa\Settings::maxDepth(),
        ];
    }
    /** @return array{name: string, initial: string, store: bool, verified: bool} */
    private static function author(array $author) : array
    {
        $name = \trim((string) ($author['name'] ?? ''));
        // The shop knows its own name; the cloud may only know the web address.
        $shop = \trim(\wp_strip_all_tags((string) \get_bloginfo('name')));
        if (!empty($author['is_store']) && $shop !== '') {
            $name = $shop;
        }
        return ['name' => $name !== '' ? $name : (!empty($author['is_store']) ? $shop : \__('Anonymous', 'reviewx')), 'initial' => $name !== '' ? \ReviewX\Qa\Text::initial($name) : '', 'store' => !empty($author['is_store']), 'verified' => !empty($author['is_verified_buyer'])];
    }
    /** @return array{iso: string, text: string} */
    private static function date(string $iso) : array
    {
        $time = $iso === '' ? \false : \strtotime($iso);
        return $time === \false ? ['iso' => '', 'text' => ''] : ['iso' => $iso, 'text' => (string) \wp_date((string) \get_option('date_format'), $time)];
    }
    public static function countLabel(int $count) : string
    {
        /* translators: %s: number of questions */
        return \sprintf(\_n('%s question', '%s questions', $count, 'reviewx'), \number_format_i18n($count));
    }
    /** @return array<string, string> */
    public static function sortLabels() : array
    {
        return ['activity' => \__('Latest activity', 'reviewx'), 'newest' => \__('Newest first', 'reviewx'), 'oldest' => \__('Oldest first', 'reviewx'), 'helpful' => \__('Most helpful', 'reviewx'), 'replies' => \__('Most replies', 'reviewx')];
    }
    /** The merchant's button colours, as the review widget sets them on its root. */
    private static function brand(string $postType) : string
    {
        $widget = (new SettingService())->getWidgetSettings($postType);
        $style = '';
        foreach (['--rvx-sf-brand' => 'brand_color_code', '--rvx-sf-brand-fg' => 'button_font_color_code'] as $property => $key) {
            $value = \trim((string) ($widget[$key] ?? ''));
            if (\preg_match('/^(#[0-9a-f]{3,8}|rgba?\\([0-9.,%\\s\\/]+\\))$/i', $value)) {
                $style .= $property . ':' . $value . ';';
            }
        }
        return $style;
    }
    /** The block editor renders the block through REST, for someone who can wait for the cloud. */
    private static function inEditor() : bool
    {
        return \defined('REST_REQUEST') && \REST_REQUEST && \current_user_can('edit_posts');
    }
}
