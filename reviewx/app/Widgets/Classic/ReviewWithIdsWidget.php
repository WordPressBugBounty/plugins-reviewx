<?php

namespace ReviewX\Widgets\Classic;

\defined('ABSPATH') || exit;
use WP_Widget;
class ReviewWithIdsWidget extends WP_Widget
{
    public function __construct()
    {
        parent::__construct('rvx_reviews_with_ids_widget', \__('ReviewX: Selected Reviews', 'reviewx'), ['description' => \__('Display specific selected reviews by Review ID list.', 'reviewx')]);
    }
    public function widget($args, $instance) : void
    {
        echo \wp_kses_post($args['before_widget']);
        $title = !empty($instance['title']) ? \apply_filters('widget_title', $instance['title']) : '';
        $reviewIds = !empty($instance['review_ids']) ? \esc_attr($instance['review_ids']) : '';
        if (!empty($title)) {
            echo \wp_kses_post($args['before_title']) . \esc_html($title) . \wp_kses_post($args['after_title']);
        }
        $shortcode = '[rvx-reviews';
        if ($reviewIds) {
            $shortcode .= ' review_ids="' . $reviewIds . '"';
        }
        $shortcode .= ' product="' . (!empty($instance['product']) ? 'on' : 'off') . '"]';
        // The shortcode returns the review widget's own markup, which its templates
        // already escape; running it through an escaper here would strip it.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo \do_shortcode(\ReviewX\Widgets\Classic\ThemeField::apply($shortcode, (array) $instance));
        echo \wp_kses_post($args['after_widget']);
    }
    public function form($instance) : void
    {
        $title = $instance['title'] ?? \__('Featured Reviews', 'reviewx');
        $reviewIds = $instance['review_ids'] ?? '';
        $product = isset($instance['product']) ? (bool) $instance['product'] : \true;
        ?>
        <p>
            <label for="<?php 
        echo \esc_attr($this->get_field_id('title'));
        ?>"><?php 
        \esc_html_e('Title:', 'reviewx');
        ?></label>
            <input class="widefat" id="<?php 
        echo \esc_attr($this->get_field_id('title'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('title'));
        ?>" type="text" value="<?php 
        echo \esc_attr($title);
        ?>">
        </p>
        <p>
            <label for="<?php 
        echo \esc_attr($this->get_field_id('review_ids'));
        ?>"><?php 
        \esc_html_e('Review IDs (Comma-separated, e.g. 1, 2, 3):', 'reviewx');
        ?></label>
            <input class="widefat" id="<?php 
        echo \esc_attr($this->get_field_id('review_ids'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('review_ids'));
        ?>" type="text" value="<?php 
        echo \esc_attr($reviewIds);
        ?>">
        </p>
        <p>
            <input class="checkbox" type="checkbox" <?php 
        \checked($product);
        ?> id="<?php 
        echo \esc_attr($this->get_field_id('product'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('product'));
        ?>" />
            <label for="<?php 
        echo \esc_attr($this->get_field_id('product'));
        ?>"><?php 
        \esc_html_e('Show reviewed product (link)', 'reviewx');
        ?></label>
        </p>
        <?php 
        \ReviewX\Widgets\Classic\ThemeField::render($this, (array) $instance);
    }
    public function update($new_instance, $old_instance) : array
    {
        $instance = [];
        $instance['title'] = !empty($new_instance['title']) ? \sanitize_text_field($new_instance['title']) : '';
        $instance['review_ids'] = !empty($new_instance['review_ids']) ? \sanitize_text_field($new_instance['review_ids']) : '';
        $instance['product'] = !empty($new_instance['product']) ? 1 : 0;
        $instance['theme'] = \ReviewX\Widgets\Classic\ThemeField::sanitize((array) $new_instance);
        return $instance;
    }
}
