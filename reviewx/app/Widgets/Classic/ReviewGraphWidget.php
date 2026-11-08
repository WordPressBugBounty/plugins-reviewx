<?php

namespace ReviewX\Widgets\Classic;

\defined('ABSPATH') || exit;
use WP_Widget;
class ReviewGraphWidget extends WP_Widget
{
    public function __construct()
    {
        parent::__construct('rvx_review_graph_widget', \__('ReviewX: Criteria Rating Graph', 'reviewx'), ['description' => \__('Display criteria rating bar graphs for product or post reviews.', 'reviewx')]);
    }
    public function widget($args, $instance) : void
    {
        echo \wp_kses_post($args['before_widget']);
        $title = !empty($instance['title']) ? \apply_filters('widget_title', $instance['title']) : '';
        $productId = !empty($instance['product_id']) ? \esc_attr($instance['product_id']) : '';
        $postId = !empty($instance['post_id']) ? \esc_attr($instance['post_id']) : '';
        if (!empty($title)) {
            echo \wp_kses_post($args['before_title']) . \esc_html($title) . \wp_kses_post($args['after_title']);
        }
        $shortcode = '[rvx-criteria-graph';
        if ($productId) {
            $shortcode .= ' product_id="' . $productId . '"';
        } elseif ($postId) {
            $shortcode .= ' post_id="' . $postId . '"';
        }
        $shortcode .= ']';
        // The shortcode returns the review widget's own markup, which its templates
        // already escape; running it through an escaper here would strip it.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo \do_shortcode(\ReviewX\Widgets\Classic\ThemeField::apply($shortcode, (array) $instance));
        echo \wp_kses_post($args['after_widget']);
    }
    public function form($instance) : void
    {
        $title = $instance['title'] ?? \__('Rating Breakdown', 'reviewx');
        $productId = $instance['product_id'] ?? '';
        $postId = $instance['post_id'] ?? '';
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
        echo \esc_attr($this->get_field_id('product_id'));
        ?>"><?php 
        \esc_html_e('Product ID (Optional):', 'reviewx');
        ?></label>
            <input class="widefat" id="<?php 
        echo \esc_attr($this->get_field_id('product_id'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('product_id'));
        ?>" type="number" value="<?php 
        echo \esc_attr($productId);
        ?>">
        </p>
        <p>
            <label for="<?php 
        echo \esc_attr($this->get_field_id('post_id'));
        ?>"><?php 
        \esc_html_e('Post ID (Optional):', 'reviewx');
        ?></label>
            <input class="widefat" id="<?php 
        echo \esc_attr($this->get_field_id('post_id'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('post_id'));
        ?>" type="number" value="<?php 
        echo \esc_attr($postId);
        ?>">
        </p>
        <?php 
        \ReviewX\Widgets\Classic\ThemeField::render($this, (array) $instance);
    }
    public function update($new_instance, $old_instance) : array
    {
        $instance = [];
        $instance['title'] = !empty($new_instance['title']) ? \sanitize_text_field($new_instance['title']) : '';
        $instance['product_id'] = !empty($new_instance['product_id']) ? \absint($new_instance['product_id']) : '';
        $instance['post_id'] = !empty($new_instance['post_id']) ? \absint($new_instance['post_id']) : '';
        $instance['theme'] = \ReviewX\Widgets\Classic\ThemeField::sanitize((array) $new_instance);
        return $instance;
    }
}
