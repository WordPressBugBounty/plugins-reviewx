<?php

namespace ReviewX\Qa;

\defined('ABSPATH') || exit;
use ReviewX\Api\QaApi;
/**
 * "Questions: default, on, off" on the edit screen of a single post.
 *
 * Kept as post meta, and sent to the cloud as two lists of ids, because the cloud refuses questions
 * for a post type that is switched off and must know which posts differ. The ids are also kept in
 * one option, so building the lists never has to search the post meta table.
 */
final class PostSwitch
{
    public const META = '_rvx_questions';
    public const LIST_OPTION = 'rvx_qa_post_switches';
    private const NONCE = 'rvx_questions_switch';
    private const MAX = 2000;
    public static function boot() : void
    {
        \add_action('add_meta_boxes', [self::class, 'addBox']);
        \add_action('save_post', [self::class, 'save'], 20, 2);
    }
    /** '' = follow the post type. */
    public static function get(int $postId) : string
    {
        $value = (string) \get_post_meta($postId, self::META, \true);
        return \in_array($value, ['on', 'off'], \true) ? $value : '';
    }
    public static function addBox(string $postType) : void
    {
        if (\ReviewX\Qa\Settings::active() && \in_array($postType, \ReviewX\Qa\Scope::types(), \true)) {
            \add_meta_box('rvx-questions', \__('Questions', 'reviewx'), [self::class, 'render'], $postType, 'side');
        }
    }
    public static function render(\WP_Post $post) : void
    {
        $current = self::get($post->ID);
        $choices = ['' => \ReviewX\Qa\Settings::typeEnabled($post->post_type) ? \__('Default (on)', 'reviewx') : \__('Default (off)', 'reviewx'), 'on' => \__('On', 'reviewx'), 'off' => \__('Off', 'reviewx')];
        \wp_nonce_field(self::NONCE, self::NONCE);
        echo '<style>.rvx-qa-switch{display:flex;border:1px solid #c3c4c7;border-radius:4px;overflow:hidden}' . '.rvx-qa-switch label{flex:1;position:relative}.rvx-qa-switch input{position:absolute;opacity:0;inset:0;width:100%;height:100%;margin:0;cursor:pointer}' . '.rvx-qa-switch span{display:block;padding:6px 4px;text-align:center;white-space:nowrap}.rvx-qa-switch input:checked+span{background:#2271b1;color:#fff}' . '.rvx-qa-switch input:focus-visible+span{box-shadow:inset 0 0 0 2px #fff,inset 0 0 0 3px #2271b1}</style>' . '<div class="rvx-qa-switch" role="radiogroup" aria-label="' . \esc_attr__('Questions', 'reviewx') . '">';
        foreach ($choices as $value => $label) {
            \printf('<label><input type="radio" name="rvx_questions" value="%s"%s><span>%s</span></label>', \esc_attr($value), \checked($current, $value, \false), \esc_html($label));
        }
        echo '</div><p class="description">' . \esc_html__('Shoppers can ask questions on this page.', 'reviewx') . '</p>';
    }
    public static function save(int $postId, \WP_Post $post) : void
    {
        if (!isset($_POST[self::NONCE], $_POST['rvx_questions']) || \wp_is_post_revision($postId) || \wp_is_post_autosave($postId) || !\wp_verify_nonce(\sanitize_text_field(\wp_unslash($_POST[self::NONCE])), self::NONCE) || !\current_user_can('edit_post', $postId)) {
            return;
        }
        self::set($postId, \sanitize_key(\wp_unslash($_POST['rvx_questions'])));
    }
    public static function set(int $postId, string $value) : void
    {
        $value = \in_array($value, ['on', 'off'], \true) ? $value : '';
        if ($value === self::get($postId)) {
            return;
        }
        $value === '' ? \delete_post_meta($postId, self::META) : \update_post_meta($postId, self::META, $value);
        $stored = self::stored();
        foreach (\array_keys($stored) as $list) {
            $stored[$list] = \array_values(\array_diff($stored[$list], [$postId]));
        }
        if ($value !== '') {
            $stored[$value][] = $postId;
        }
        \update_option(self::LIST_OPTION, $stored, \false);
        \ReviewX\Qa\Scope::reset();
        self::push();
        \ReviewX\Qa\Snapshots::changed([$postId]);
    }
    /** @return array{on: int[], off: int[]} Posts that still exist, are of a type with questions and keep their switch. */
    public static function lists() : array
    {
        $stored = self::stored();
        $ids = \array_merge($stored['on'], $stored['off']);
        $lists = ['on' => [], 'off' => []];
        if ($ids === []) {
            return $lists;
        }
        $live = \array_map('intval', \get_posts(['post_type' => \ReviewX\Qa\Scope::types(), 'post_status' => 'any', 'post__in' => $ids, 'fields' => 'ids', 'posts_per_page' => self::MAX, 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => \true, 'suppress_filters' => \true]));
        update_postmeta_cache($live);
        foreach ($live as $id) {
            $value = self::get($id);
            if ($value !== '') {
                $lists[$value][] = $id;
            }
        }
        return $lists;
    }
    /** @return array{on: int[], off: int[]} */
    private static function stored() : array
    {
        $stored = (array) \get_option(self::LIST_OPTION, []);
        return ['on' => \array_values(\array_unique(\array_map('intval', (array) ($stored['on'] ?? [])))), 'off' => \array_values(\array_unique(\array_map('intval', (array) ($stored['off'] ?? []))))];
    }
    /** A push that failed is repeated the next time the settings are read (12 hours at most). */
    public static function pushWhenDifferent(array $cloud) : void
    {
        $sorted = static function (array $lists) : array {
            $on = \array_map('intval', (array) ($lists['on'] ?? []));
            $off = \array_map('intval', (array) ($lists['off'] ?? []));
            \sort($on);
            \sort($off);
            return [$on, $off];
        };
        $lists = self::lists();
        if ($sorted($lists) !== $sorted($cloud)) {
            self::push($lists);
        }
    }
    private static function push(?array $lists = null) : void
    {
        (new QaApi(5.0))->send('settings', ['posts' => $lists ?? self::lists()]);
    }
}
