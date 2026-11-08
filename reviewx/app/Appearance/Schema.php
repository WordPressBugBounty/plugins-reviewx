<?php

namespace ReviewX\Appearance;

\defined('ABSPATH') || exit;
/**
 * Single source of truth for Appearance → Customize → ReviewX.
 *
 * Every control lists the CSS it drives ("rules": selector, property, value
 * template) so the same table registers the Customizer controls, compiles the
 * storefront CSS (PHP) and drives the live preview (JS receives this as JSON).
 *
 * Values are stored per post type (see Values): the "default" set is what
 * Product uses and what every other post type inherits unless it opts out.
 *
 * Control shape:
 *   id        stable key inside the option (also the Customizer setting suffix)
 *   label     UI label
 *   type      color | range | select | font
 *   default   value used when the merchant never touched the control ('' = leave
 *             the design token alone; no CSS is emitted)
 *   rules     [[selector, property, template], …] — template placeholders:
 *             {v} raw value, {v}px, {v}% … ; selector '' = the storefront root
 *   legacy    theme_mod id used before 3.0 (migrated once)
 *   min/max/step/unit for range, choices for select/font
 */
final class Schema
{
    public const OPTION = 'rvx_appearance';
    public const VERSION = 2;
    /** @return array<string, array{title:string, description?:string, controls:array<int,array>}> */
    public static function sections() : array
    {
        static $sections = null;
        if ($sections !== null) {
            return $sections;
        }
        $font = ['' => \__('Inherit from theme', 'reviewx'), 'system' => \__('System UI', 'reviewx'), 'inter' => 'Inter', 'roboto' => 'Roboto', 'open-sans' => 'Open Sans', 'lato' => 'Lato', 'poppins' => 'Poppins', 'montserrat' => 'Montserrat', 'nunito' => 'Nunito', 'georgia' => 'Georgia (serif)', 'playfair' => 'Playfair Display (serif)'];
        // Logical values: "left" follows the reading direction (start) so RTL sites mirror.
        $align = ['' => \__('Default', 'reviewx'), 'start' => \__('Left', 'reviewx'), 'center' => \__('Center', 'reviewx'), 'end' => \__('Right', 'reviewx')];
        $shadow = ['' => \__('Default', 'reviewx'), 'none' => \__('None', 'reviewx'), 'sm' => \__('Subtle', 'reviewx'), 'md' => \__('Soft', 'reviewx'), 'lg' => \__('Elevated', 'reviewx')];
        $weight = ['' => \__('Default', 'reviewx'), '400' => \__('Regular', 'reviewx'), '500' => \__('Medium', 'reviewx'), '600' => \__('Semibold', 'reviewx'), '700' => \__('Bold', 'reviewx')];
        $avatar = ['' => \__('Circle', 'reviewx'), 'rounded' => \__('Rounded square', 'reviewx'), 'square' => \__('Square', 'reviewx'), 'hidden' => \__('Hidden', 'reviewx')];
        $color = static fn(string $id, string $label, array $rules, string $legacy = '', string $default = '') => ['id' => $id, 'label' => $label, 'type' => 'color', 'default' => $default, 'rules' => $rules, 'legacy' => $legacy];
        $range = static fn(string $id, string $label, array $rules, int $min, int $max, string $legacy = '', string $unit = 'px', int $step = 1) => ['id' => $id, 'label' => $label, 'type' => 'range', 'default' => '', 'rules' => $rules, 'legacy' => $legacy, 'min' => $min, 'max' => $max, 'step' => $step, 'unit' => $unit];
        $select = static fn(string $id, string $label, array $choices, array $rules, string $legacy = '') => ['id' => $id, 'label' => $label, 'type' => 'select', 'default' => '', 'rules' => $rules, 'legacy' => $legacy, 'choices' => $choices];
        // Text pair helpers (colour + size) used all over the old panel.
        $text = static function (string $prefix, string $label, string $sel, string $legacyPrefix = '', int $min = 10, int $max = 40) use($color, $range) {
            return [
                /* translators: %s: the name of the element being styled, e.g. Average rating. */
                $color("{$prefix}_color", \sprintf(\__('%s: colour', 'reviewx'), $label), [[$sel, 'color', '{v}']], $legacyPrefix ? "{$legacyPrefix}_text_color" : ''),
                /* translators: %s: the name of the element being styled, e.g. Average rating. */
                $range("{$prefix}_size", \sprintf(\__('%s: size', 'reviewx'), $label), [[$sel, 'font-size', '{v}px']], $min, $max, $legacyPrefix ? "{$legacyPrefix}_text_font_size" : ''),
            ];
        };
        // Button set (text / background / border / radius) used for filter, sort, write, submit…
        $button = static function (string $prefix, string $label, string $sel, string $legacyPrefix = '') use($color, $range) {
            return [
                /* translators: %s: the name of the element being styled, e.g. Average rating. */
                $color("{$prefix}_text", \sprintf(\__('%s: text', 'reviewx'), $label), [[$sel, 'color', '{v}']], $legacyPrefix ? "{$legacyPrefix}_text_color" : ''),
                /* translators: %s: the name of the element being styled, e.g. Average rating. */
                $color("{$prefix}_bg", \sprintf(\__('%s: background', 'reviewx'), $label), [[$sel, 'background-color', '{v}']], $legacyPrefix ? "{$legacyPrefix}_background_color" : ''),
                /* translators: %s: the name of the element being styled, e.g. Average rating. */
                $color("{$prefix}_border", \sprintf(\__('%s: border', 'reviewx'), $label), [[$sel, 'border-color', '{v}'], [$sel, 'border-width', '1px'], [$sel, 'border-style', 'solid']], $legacyPrefix ? "{$legacyPrefix}_border_color" : ''),
                /* translators: %s: the name of the element being styled, e.g. Average rating. */
                $range("{$prefix}_radius", \sprintf(\__('%s: corner radius', 'reviewx'), $label), [[$sel, 'border-radius', '{v}px']], 0, 40, $legacyPrefix ? "{$legacyPrefix}_border_radius" : ''),
            ];
        };
        $box = static function (string $prefix, string $label, string $sel, string $legacyPrefix = '') use($color, $range) {
            return [
                /* translators: %s: the name of the element being styled, e.g. Average rating. */
                $color("{$prefix}_bg", \sprintf(\__('%s: background', 'reviewx'), $label), [[$sel, 'background-color', '{v}']], $legacyPrefix ? "{$legacyPrefix}_background_color" : ''),
                /* translators: %s: the name of the element being styled, e.g. Average rating. */
                $color("{$prefix}_border", \sprintf(\__('%s: border', 'reviewx'), $label), [[$sel, 'border-color', '{v}'], [$sel, 'border-width', '1px'], [$sel, 'border-style', 'solid']], $legacyPrefix ? "{$legacyPrefix}_border_color" : ''),
                /* translators: %s: the name of the element being styled, e.g. Average rating. */
                $range("{$prefix}_radius", \sprintf(\__('%s: corner radius', 'reviewx'), $label), [[$sel, 'border-radius', '{v}px']], 0, 40, $legacyPrefix ? "{$legacyPrefix}_border_radius" : ''),
            ];
        };
        $card = '.rvx-review-card';
        $sections = ['general' => ['title' => \__('General', 'reviewx'), 'description' => \__('Type, text and shape shared by every ReviewX element. Brand, star and button colours live in ReviewX → Settings → Widget (per post type).', 'reviewx'), 'controls' => [$color('star_empty_color', \__('Empty star colour', 'reviewx'), [['.rvx-reviewer__star-inactive, .rvx-review-form__star-inactive', 'color', '{v}']]), $range('star_size', \__('Star size (rating rows)', 'reviewx'), [['.rvx-stars__star, .rvx-stars__star svg', 'width', '{v}px'], ['.rvx-stars__star, .rvx-stars__star svg', 'height', '{v}px']], 10, 32), $color('text_color', \__('Body text colour', 'reviewx'), [['', 'color', '{v}']]), $color('muted_text_color', \__('Secondary text colour', 'reviewx'), [['.rvx-text-fg-muted, .rvx-text-fg-subtle', 'color', '{v}']]), $select('font_family', \__('Font family', 'reviewx'), $font, [['', 'font-family', '{font}']]), $range('base_font_size', \__('Base font size', 'reviewx'), [['', 'font-size', '{v}px']], 12, 20), $range('card_radius_scale', \__('Corner radius (cards & panels)', 'reviewx'), [['', '--rvx-radius-card', '{v}px'], ['', '--rvx-radius-panel', '{v}px']], 0, 32), $range('control_radius_scale', \__('Corner radius (buttons & inputs)', 'reviewx'), [['', '--rvx-radius-control', '{v}px']], 0, 32), $range('max_width', \__('Widget max width', 'reviewx'), [['', 'max-width', '{v}px'], ['', 'margin-inline', 'auto']], 480, 1600, '', 'px', 10), $range('section_gap', \__('Space between sections', 'reviewx'), [['> * + *', 'margin-top', '{v}px']], 0, 96)]], 'overview' => ['title' => \__('Reviews overview', 'reviewx'), 'description' => \__('The rating summary, distribution bars, recommendation and criteria.', 'reviewx'), 'controls' => \array_merge($text('overview_rating', \__('Average rating', 'reviewx'), '.rvx-rating-out-of', 'rvx_reviews_overview_rating_out_of', 20, 96), $text('overview_out_of', \__('"/5" suffix', 'reviewx'), '.rvx-rating-total', 'rvx_reviews_overview_rating_out_of_total', 10, 40), [$color('overview_badge_bg', \__('Rating badge: background', 'reviewx'), [['.rvx-rating-badge', 'background-color', '{v}']], 'rvx_reviews_overview_rating_badge_background_color'), $color('overview_badge_text', \__('Rating badge: text', 'reviewx'), [['.rvx-rating-badge', 'color', '{v}']], 'rvx_reviews_overview_rating_badge_text_color')], $text('overview_total', \__('Total reviews', 'reviewx'), '.rvx-total-review', 'rvx_reviews_overview_total_reviews', 10, 32), $text('overview_chart', \__('Distribution rows', 'reviewx'), '.rvx-aggregation__row span', 'rvx_reviews_overview_rating_overview_chart', 10, 24), [$color('overview_bar_fill', \__('Distribution bars: fill', 'reviewx'), [['.rvx-aggregation__progressbar-active', 'background-color', '{v}']]), $color('overview_bar_track', \__('Distribution bars: track', 'reviewx'), [['.rvx-aggregation__progressbar, .rvx-aggregation__progressbar-inactive', 'background-color', '{v}']]), $range('overview_bar_height', \__('Distribution bars: thickness', 'reviewx'), [['.rvx-aggregation__progressbar', 'height', '{v}px']], 4, 20)], $box('overview_recommend', \__('Recommendation box', 'reviewx'), '.rvx-recommendation-count', 'rvx_reviews_overview_product_recommendation'), $text('overview_recommend', \__('Recommendation text', 'reviewx'), '.rvx-recommendation-count p', 'rvx_reviews_overview_product_recommendation', 10, 24), [$color('overview_recommend_icon', \__('Recommendation icon', 'reviewx'), [['.rvx-recommendation-count__icon', 'color', '{v}']]), $color('overview_recommend_bar', \__('Recommendation bar fill', 'reviewx'), [['.rvx-recommendation-count .rvx-bg-merchant', 'background-color', '{v}']])], $text('overview_criteria', \__('Criteria labels', 'reviewx'), '.rvx-aggregation-multicriteria span', 'rvx_reviews_overview_review_criteria', 10, 24), [$color('overview_criteria_bar', \__('Criteria bar fill', 'reviewx'), [['.rvx-aggregation-multicriteria .rvx-bg-merchant', 'background-color', '{v}']])])], 'filters' => ['title' => \__('Filter & sort', 'reviewx'), 'description' => \__('Toolbar buttons, dropdown menus and the Write a review button.', 'reviewx'), 'controls' => \array_merge($button('filter_button', \__('Filter button', 'reviewx'), '.rvx-review-filter__button', 'rvx_filter_button'), $box('filter_menu', \__('Filter menu', 'reviewx'), '.rvx-review-filter-wrapper', 'rvx_filter_dropdown_menu'), [$color('filter_menu_text', \__('Filter menu: text', 'reviewx'), [['.rvx-review-filter-wrapper', 'color', '{v}']], 'rvx_filter_dropdown_menu_text_color'), $range('filter_menu_size', \__('Filter menu: text size', 'reviewx'), [['.rvx-review-filter-wrapper', 'font-size', '{v}px']], 10, 24, 'rvx_filter_dropdown_menu_text_font_size')], $text('filter_title', \__('"Filter by" heading', 'reviewx'), '.rvx-review-filter-wrapper .rvx-review-filter-wrapper__title', 'rvx_filter_by', 10, 24), $button('filter_reset', \__('Reset filters button', 'reviewx'), '.rvx-review-filter-wrapper__footer-reset-button', 'rvx_filter_reset_button'), $button('filter_apply', \__('Apply filters button', 'reviewx'), '.rvx-review-filter-wrapper__footer-save-button', 'rvx_filter_apply_button'), $button('sort_button', \__('Sort button', 'reviewx'), '.rvx-review-sort__button', 'rvx_sort_button'), $box('sort_menu', \__('Sort menu', 'reviewx'), '.rvx-review-sort-wrapper__outer', 'rvx_sort_dropdown_menu'), [$color('sort_menu_text', \__('Sort menu: text', 'reviewx'), [['.rvx-review-sort-wrapper__outer', 'color', '{v}']], 'rvx_sort_dropdown_menu_text_color'), $range('sort_menu_size', \__('Sort menu: text size', 'reviewx'), [['.rvx-review-sort-wrapper__outer', 'font-size', '{v}px']], 10, 24, 'rvx_sort_dropdown_menu_text_font_size')], $button('write_button', \__('Write a review button', 'reviewx'), '.rvx-review-write__button', 'rvx_write_review_button'), [$color('write_button_hover_bg', \__('Write a review button: hover background', 'reviewx'), [['.rvx-review-write__button:hover', 'background-color', '{v}']]), $range('write_button_size', \__('Write a review button: text size', 'reviewx'), [['.rvx-review-write__button', 'font-size', '{v}px']], 10, 24)])], 'cards' => ['title' => \__('Review cards', 'reviewx'), 'description' => \__('Each review in the list: card, reviewer, text, media, replies and actions.', 'reviewx'), 'controls' => \array_merge([
            $color('card_bg', \__('Card: background', 'reviewx'), [[$card, 'background-color', '{v}']], 'rvx_reviews_items_card_background_color'),
            $color('card_border', \__('Card: border', 'reviewx'), [[$card, 'border-color', '{v}'], [$card, 'border-width', '1px'], [$card, 'border-style', 'solid']], 'rvx_reviews_items_card_border_color'),
            $range('card_radius', \__('Card: corner radius', 'reviewx'), [[$card, 'border-radius', '{v}px']], 0, 40, 'rvx_reviews_items_card_border_radius'),
            // Not migrated from 2.x: the old "inline padding" applied to the whole card
            // (image included) and its default squeezed the new layout.
            $range('card_padding', \__('Card: inner padding', 'reviewx'), [[$card . ' .rvx-review-inner', 'padding', '{v}px']], 0, 48),
            $select('card_shadow', \__('Card: shadow', 'reviewx'), $shadow, [[$card, 'box-shadow', '{shadow}']]),
            $range('card_gap', \__('Space between cards', 'reviewx'), [['.rvx-review-wrapper', 'gap', '{v}px']], 0, 48),
            $select('avatar_shape', \__('Reviewer avatar', 'reviewx'), $avatar, [['.rvx-review-user__avatar', 'border-radius', '{avatar}'], ['.rvx-review-user__avatar', 'display', '{avatar_display}']]),
            $range('avatar_size', \__('Reviewer avatar: size', 'reviewx'), [['.rvx-review-user__avatar', 'width', '{v}px'], ['.rvx-review-user__avatar', 'height', '{v}px']], 24, 72),
        ], $text('reviewer_name', \__('Reviewer name', 'reviewx'), '.rvx-review-wrapper .rvx-review-card .rvx-review-user__name', 'rvx_reviews_items_reviewer_name', 10, 28), [$select('reviewer_name_weight', \__('Reviewer name: weight', 'reviewx'), $weight, [['.rvx-review-user__name', 'font-weight', '{v}']]), $color('verified_color', \__('Verified badge colour', 'reviewx'), [['.rvx-review-user__verify', 'color', '{v}']])], $text('review_title', \__('Review title', 'reviewx'), '.rvx-review-wrapper .rvx-review-card .rvx-review-info__title', 'rvx_reviews_items_title', 10, 32), [$select('review_title_weight', \__('Review title: weight', 'reviewx'), $weight, [['.rvx-review-info__title', 'font-weight', '{v}']])], $text('review_date', \__('Review date', 'reviewx'), '.rvx-review-wrapper .rvx-review-card .rvx-review-info__date', 'rvx_reviews_items_date', 10, 20), $text('review_text', \__('Review text', 'reviewx'), '.rvx-review-wrapper .rvx-review-card .rvx-review-info__feedback', 'rvx_reviews_items_description', 10, 24), [$range('review_text_line_height', \__('Review text: line height', 'reviewx'), [['.rvx-review-info__feedback', 'line-height', '{v}%']], 110, 220, '', '%', 5), $range('media_radius', \__('Photos & videos: corner radius', 'reviewx'), [['.rvx-review-info__image', 'border-radius', '{v}px']], 0, 24), $range('media_size', \__('Photo thumbnails: size', 'reviewx'), [['.rvx-review-info__image', 'width', '{v}px'], ['.rvx-review-info__image', 'height', '{v}px']], 40, 160), $color('reply_bg', \__('Store reply: background', 'reviewx'), [['.rvx-review-owner-replay', 'background-color', '{v}']]), $color('reply_accent', \__('Store reply: accent line', 'reviewx'), [['.rvx-review-owner-replay', 'border-color', '{v}']]), $color('reply_text', \__('Store reply: text', 'reviewx'), [['.rvx-review-owner-replay, .rvx-review-owner-replay__feedback', 'color', '{v}']]), $color('product_chip_bg', \__('Product chip: background', 'reviewx'), [['.rvx-review-product', 'background-color', '{v}']]), $color('product_chip_text', \__('Product chip: text', 'reviewx'), [['.rvx-review-product, .rvx-review-product__title', 'color', '{v}']]), $color('vote_color', \__('Helpful votes: colour', 'reviewx'), [['.rvx-review-footer__thumbs', 'color', '{v}']]), $color('vote_active_color', \__('Helpful votes: active colour', 'reviewx'), [['.rvx-review-footer__thumbs--active, .rvx-review-footer__thumbs[aria-pressed="true"]', 'color', '{v}']]), $color('share_color', \__('Share button: colour', 'reviewx'), [['.rvx-review-share__button', 'color', '{v}']]), $color('load_more_text', \__('Load more button: text', 'reviewx'), [['.rvx-review-load-more', 'color', '{v}']]), $color('load_more_bg', \__('Load more button: background', 'reviewx'), [['.rvx-review-load-more', 'background-color', '{v}']]), $color('load_more_border', \__('Load more button: border', 'reviewx'), [['.rvx-review-load-more', 'border-color', '{v}']]), $range('load_more_radius', \__('Load more button: corner radius', 'reviewx'), [['.rvx-review-load-more', 'border-radius', '{v}px']], 0, 40)])], 'form' => ['title' => \__('Review form', 'reviewx'), 'description' => \__('The write-a-review form: panel, labels, inputs and the submit button.', 'reviewx'), 'controls' => \array_merge($box('form', \__('Form panel', 'reviewx'), '.rvx-review-form__wrapper'), [$range('form_padding', \__('Form panel: padding', 'reviewx'), [['.rvx-review-form__wrapper', 'padding', '{v}px']], 0, 64), $select('form_shadow', \__('Form panel: shadow', 'reviewx'), $shadow, [['.rvx-review-form__wrapper', 'box-shadow', '{shadow}']])], $text('form_heading', \__('Form heading', 'reviewx'), '.rvx-review-form__title', 'rvx_input_form_title', 12, 32), [$select('form_title_align', \__('Form heading: alignment', 'reviewx'), $align, [['.rvx-review-form__title', 'text-align', '{v}']]), $range('form_title_padding', \__('Form heading: padding', 'reviewx'), [['.rvx-review-form__title', 'padding', '{v}px']], 0, 40)], $text('form_product', \__('Product name', 'reviewx'), '.rvx-review-form__product--title', 'rvx_input_form_product_name', 12, 28), $text('form_criteria', \__('Criteria labels', 'reviewx'), '.rvx-review-form__multicriteria--name', 'rvx_input_form_criteria_title', 10, 24), $text('form_title_label', \__('"Review title" label', 'reviewx'), '.rvx-review-form__title--name', 'rvx_input_form_review_title', 10, 24), $text('form_desc_label', \__('"Description" label', 'reviewx'), '.rvx-review-form__description--title', 'rvx_input_form_description_title', 10, 24), $text('form_name_label', \__('"Full name" label', 'reviewx'), '.rvx-review-form__user--name', 'rvx_input_form_full_name', 10, 24), $text('form_email_label', \__('"Email" label', 'reviewx'), '.rvx-review-form__email--name', 'rvx_input_form_email_address', 10, 24), $text('form_attach_label', \__('"Attachment" label', 'reviewx'), '.rvx-review-form__attachment--name', 'rvx_input_form_attachment_title', 10, 24), $text('form_anon_label', \__('"Anonymous" label', 'reviewx'), '.rvx-review-form__mark-anonymous', 'rvx_input_form_mark_anonymous', 10, 24), $text('form_recommend_label', \__('"Recommend" label', 'reviewx'), '.rvx-review-form__recommended--name', 'rvx_input_form_recommended', 10, 24), [$select('form_label_weight', \__('Labels: weight', 'reviewx'), $weight, [['.rvx-review-form__title--name, .rvx-review-form__description--title, .rvx-review-form__user--name, .rvx-review-form__email--name, .rvx-review-form__attachment--name, .rvx-review-form__multicriteria--name, .rvx-review-form__recommended--name', 'font-weight', '{v}']]), $color('input_bg', \__('Inputs: background', 'reviewx'), [['.rvx-input', 'background-color', '{v}']]), $color('input_text', \__('Inputs: text', 'reviewx'), [['.rvx-input', 'color', '{v}']]), $color('input_border', \__('Inputs: border', 'reviewx'), [['.rvx-input', 'border-color', '{v}']]), $color('input_focus', \__('Inputs: focus ring', 'reviewx'), [['.rvx-input:focus, .rvx-input:focus-visible', 'border-color', '{v}'], ['.rvx-input:focus, .rvx-input:focus-visible', 'box-shadow', '0 0 0 3px color-mix(in srgb, {v} 25%, transparent)']]), $range('input_radius', \__('Inputs: corner radius', 'reviewx'), [['.rvx-input', 'border-radius', '{v}px']], 0, 30), $range('input_height', \__('Inputs: height', 'reviewx'), [['.rvx-input:not(textarea)', 'min-height', '{v}px']], 32, 64), $color('checkbox_color', \__('Checkboxes & radios: colour', 'reviewx'), [['input[type="checkbox"]:checked, input[type="radio"]:checked', 'background-color', '{v}'], ['input[type="checkbox"]:checked, input[type="radio"]:checked', 'border-color', '{v}']]), $range('form_star_size', \__('Rating stars: size', 'reviewx'), [['.rvx-star-input__star svg', 'width', '{v}px'], ['.rvx-star-input__star svg', 'height', '{v}px']], 16, 48)], $button('submit', \__('Submit button', 'reviewx'), '.rvx-review-form__submit--button', 'rvx_submit_review_button'), [$color('submit_hover_bg', \__('Submit button: hover background', 'reviewx'), [['.rvx-review-form__submit--button:hover', 'background-color', '{v}']]), $range('submit_size', \__('Submit button: text size', 'reviewx'), [['.rvx-review-form__submit--button', 'font-size', '{v}px']], 10, 24)])], 'modal' => ['title' => \__('Pop-ups', 'reviewx'), 'description' => \__('The review detail and success dialogs.', 'reviewx'), 'controls' => [$color('modal_overlay', \__('Backdrop colour', 'reviewx'), [['.rvx-modal__overlay', 'background-color', '{v}']]), $range('modal_overlay_opacity', \__('Backdrop opacity', 'reviewx'), [['.rvx-modal__overlay', 'opacity', '{v}%']], 10, 100, '', '%', 5), $color('modal_bg', \__('Dialog: background', 'reviewx'), [['.rvx-modal__panel', 'background-color', '{v}']]), $range('modal_radius', \__('Dialog: corner radius', 'reviewx'), [['.rvx-modal__panel', 'border-radius', '{v}px']], 0, 40), $range('modal_width', \__('Dialog: max width', 'reviewx'), [['.rvx-modal__panel', 'max-width', '{v}px']], 400, 1400, '', 'px', 10)]]];
        // Dark mode: every colour control gets a dark twin ("dark_<id>") with the same CSS.
        // Output applies the light colours only outside dark mode and the twins only in it;
        // type, size and shape controls are shared by both modes.
        foreach ($sections as &$section) {
            $controls = [];
            foreach ($section['controls'] as $control) {
                if ($control['type'] !== 'color') {
                    $controls[] = $control;
                    continue;
                }
                $controls[] = $control + ['mode' => 'light'];
                $controls[] = \array_merge($control, ['id' => 'dark_' . $control['id'], 'mode' => 'dark', 'legacy' => '', 'default' => '']);
            }
            $section['controls'] = $controls;
        }
        unset($section);
        return $sections;
    }
    /** Flat id → control map. */
    public static function controls() : array
    {
        static $flat = null;
        if ($flat === null) {
            $flat = [];
            foreach (self::sections() as $sectionId => $section) {
                foreach ($section['controls'] as $control) {
                    $control['section'] = $sectionId;
                    $flat[$control['id']] = $control;
                }
            }
        }
        return $flat;
    }
    /** legacy theme_mod id → new id */
    public static function legacyMap() : array
    {
        $map = [];
        foreach (self::controls() as $id => $control) {
            if (!empty($control['legacy'])) {
                $map[$control['legacy']] = $id;
            }
        }
        // Old ids that changed shape.
        $map['rvx_submit_review_button_border_color'] = 'submit_border';
        $map['rvx_submit_review_button_border_radius'] = 'submit_radius';
        return $map;
    }
    /** Value → CSS value for the {…} placeholders used in rule templates. */
    public static function resolveTemplate(string $template, array $control, string $value) : ?string
    {
        if ($value === '') {
            return null;
        }
        $repl = ['{v}' => $value];
        switch ($control['type']) {
            case 'select':
                if (\strpos($template, '{font}') !== \false) {
                    $repl['{font}'] = self::fontStack($value);
                } elseif (\strpos($template, '{shadow}') !== \false) {
                    $repl['{shadow}'] = self::shadowValue($value);
                } elseif (\strpos($template, '{avatar') !== \false) {
                    $repl['{avatar}'] = ['rounded' => '10px', 'square' => '0', 'hidden' => '9999px'][$value] ?? '9999px';
                    $repl['{avatar_display}'] = $value === 'hidden' ? 'none' : 'grid';
                }
                break;
            case 'color':
                if (!\preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value) && !\preg_match('/^rgba?\\([\\d\\s.,%]+\\)$/i', $value)) {
                    return null;
                }
                break;
            case 'range':
                if (!\is_numeric($value)) {
                    return null;
                }
                break;
        }
        $out = \strtr($template, $repl);
        return \strpos($out, '{') === \false ? $out : null;
    }
    public static function fontStack(string $key) : string
    {
        return ['system' => "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif", 'inter' => "'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif", 'roboto' => "'Roboto', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif", 'open-sans' => "'Open Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif", 'lato' => "'Lato', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif", 'poppins' => "'Poppins', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif", 'montserrat' => "'Montserrat', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif", 'nunito' => "'Nunito', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif", 'georgia' => "Georgia, 'Times New Roman', serif", 'playfair' => "'Playfair Display', Georgia, serif"][$key] ?? 'inherit';
    }
    public static function shadowValue(string $key) : string
    {
        return ['none' => 'none', 'sm' => '0 1px 2px rgba(15, 23, 42, 0.06)', 'md' => '0 4px 12px rgba(15, 23, 42, 0.08)', 'lg' => '0 12px 32px rgba(15, 23, 42, 0.12)'][$key] ?? 'none';
    }
    /** Google-hosted families we offer; loaded on the storefront only when chosen. */
    public static function googleFont(string $key) : ?string
    {
        return ['inter' => 'Inter:wght@400;500;600;700', 'roboto' => 'Roboto:wght@400;500;700', 'open-sans' => 'Open+Sans:wght@400;500;600;700', 'lato' => 'Lato:wght@400;700', 'poppins' => 'Poppins:wght@400;500;600;700', 'montserrat' => 'Montserrat:wght@400;500;600;700', 'nunito' => 'Nunito:wght@400;600;700', 'playfair' => 'Playfair+Display:wght@400;600;700'][$key] ?? null;
    }
    /** JSON-safe export for the Customizer preview/controls scripts. */
    public static function export() : array
    {
        $sections = [];
        foreach (self::sections() as $id => $section) {
            $sections[] = ['id' => $id, 'title' => $section['title'], 'controls' => \array_map(static fn($c) => ['id' => $c['id'], 'type' => $c['type'], 'rules' => $c['rules'], 'mode' => $c['mode'] ?? null, 'min' => $c['min'] ?? null, 'max' => $c['max'] ?? null, 'unit' => $c['unit'] ?? null], $section['controls'])];
        }
        return ['sections' => $sections, 'fonts' => \array_combine(\array_keys(self::controls()['font_family']['choices']), \array_map([self::class, 'fontStack'], \array_keys(self::controls()['font_family']['choices']))), 'shadows' => ['none' => 'none', 'sm' => self::shadowValue('sm'), 'md' => self::shadowValue('md'), 'lg' => self::shadowValue('lg')], 'googleFonts' => \array_filter(\array_map([self::class, 'googleFont'], ['inter' => 'inter', 'roboto' => 'roboto', 'open-sans' => 'open-sans', 'lato' => 'lato', 'poppins' => 'poppins', 'montserrat' => 'montserrat', 'nunito' => 'nunito', 'playfair' => 'playfair']))];
    }
}
