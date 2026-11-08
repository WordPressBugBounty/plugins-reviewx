<?php

namespace ReviewX;

// Global namespace like the other Elementor elements (registered by Traits\Addons).
// If this file is called directly, abort. The `||` form is the one that survives
// php-scoper: it rewrites `!defined(...)` to `!\defined(...)`, which hides the
// guard from WordPress's Plugin Check.
\defined('ABSPATH') || exit;
use Elementor\Controls_Manager;
use Elementor\Widget_Base;
/**
 * Elementor widget for the site-wide review feed ([rvx-review-list]).
 * Every shortcode parameter is a control here so the three surfaces
 * (shortcode, block, Elementor) stay feature-equal.
 */
class Rvx_Review_List_Widget extends Widget_Base
{
    public function get_name()
    {
        return 'rvx-review-list';
    }
    public function get_title()
    {
        return \__('ReviewX Review List', 'reviewx');
    }
    public function get_icon()
    {
        return 'eicon-review';
    }
    public function get_categories()
    {
        return ['rx-addons-elementor'];
    }
    public function get_keywords()
    {
        return ['review', 'reviews', 'reviewx', 'testimonial', 'rating'];
    }
    protected function register_controls()
    {
        $this->start_controls_section('rvx_source', ['label' => \__('Source', 'reviewx')]);
        $this->add_control('title', ['label' => \__('Title', 'reviewx'), 'type' => Controls_Manager::TEXT, 'default' => '', 'description' => \__('Leave empty to hide.', 'reviewx')]);
        $this->add_control('post_type', ['label' => \__('Post type', 'reviewx'), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => 'product', 'description' => \__('Empty = every enabled post type.', 'reviewx')]);
        $this->add_control('product_id', ['label' => \__('Single product ID', 'reviewx'), 'type' => Controls_Manager::NUMBER, 'default' => '', 'description' => \__('Show one product\'s reviews instead of the site-wide feed.', 'reviewx')]);
        $this->add_control('post_id', ['label' => \__('Single post ID (custom post type)', 'reviewx'), 'type' => Controls_Manager::NUMBER, 'default' => '']);
        $this->add_control('per_page', ['label' => \__('Reviews per page', 'reviewx'), 'type' => Controls_Manager::NUMBER, 'min' => 1, 'max' => 50, 'default' => 10]);
        $this->add_control('theme', ['label' => \__('Light / dark mode', 'reviewx'), 'type' => Controls_Manager::SELECT, 'default' => '', 'options' => \ReviewX\Appearance\ColorMode::themeChoices(), 'description' => \__('Automatic matches your theme (or uses the mode set for this post type in Widget settings).', 'reviewx')]);
        $this->end_controls_section();
        $this->start_controls_section('rvx_display', ['label' => \__('Display', 'reviewx')]);
        foreach (['graph' => \__('Rating summary & graph', 'reviewx'), 'list' => \__('Review cards', 'reviewx'), 'product' => \__('Show reviewed product (link)', 'reviewx'), 'filter' => \__('Filter bar', 'reviewx'), 'sort_by' => \__('Sort options', 'reviewx'), 'rating' => \__('Rating filter', 'reviewx'), 'attachment' => \__('Media filter', 'reviewx')] as $key => $label) {
            $this->add_control($key, ['label' => $label, 'type' => Controls_Manager::SWITCHER, 'return_value' => 'on', 'default' => 'on', 'label_on' => \__('On', 'reviewx'), 'label_off' => \__('Off', 'reviewx')]);
        }
        $this->end_controls_section();
    }
    protected function render()
    {
        $s = $this->get_settings_for_display();
        $on = static fn($v) => $v === 'on' ? 'on' : 'off';
        $shortcode = '[rvx-review-list';
        $shortcode .= ' title="' . \esc_attr($s['title'] !== '' ? $s['title'] : 'false') . '"';
        if (!empty($s['product_id'])) {
            $shortcode .= ' product_id="' . \absint($s['product_id']) . '"';
        } elseif (!empty($s['post_id'])) {
            $shortcode .= ' post_id="' . \absint($s['post_id']) . '"';
        } elseif (!empty($s['post_type'])) {
            $shortcode .= ' post_type="' . \esc_attr(\sanitize_key($s['post_type'])) . '"';
        }
        foreach (['graph', 'list', 'product', 'filter', 'sort_by', 'rating', 'attachment'] as $key) {
            $shortcode .= ' ' . $key . '="' . $on($s[$key] ?? 'on') . '"';
        }
        $shortcode .= ' per_page="' . \max(1, \absint($s['per_page'] ?: 10)) . '"]';
        echo \do_shortcode(\ReviewX\Appearance\ColorMode::withTheme($shortcode, $s['theme'] ?? ''));
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcode output
    }
    public function render_plain_content()
    {
    }
}
/**
 * Elementor widget for the site-wide review feed ([rvx-review-list]).
 * Every shortcode parameter is a control here so the three surfaces
 * (shortcode, block, Elementor) stay feature-equal.
 */
\class_alias('ReviewX\\Rvx_Review_List_Widget', 'Rvx_Review_List_Widget', \false);
