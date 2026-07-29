<?php

namespace ReviewX\Widgets\Classic;

\defined('ABSPATH') || exit;
use WP_Widget;
class ReviewSummaryWidget extends WP_Widget
{
    public function __construct()
    {
        parent::__construct('rvx_review_summary_widget', \__('ReviewX: Rating Summary', 'reviewx'), ['description' => \__('Display overall average star rating and review summary breakdown.', 'reviewx')]);
    }
    public function widget($args, $instance) : void
    {
        echo $args['before_widget'];
        $title = !empty($instance['title']) ? \apply_filters('widget_title', $instance['title']) : '';
        $productId = !empty($instance['product_id']) ? \esc_attr($instance['product_id']) : '';
        $postId = !empty($instance['post_id']) ? \esc_attr($instance['post_id']) : '';
        if (!empty($title)) {
            echo $args['before_title'] . \esc_html($title) . $args['after_title'];
        }
        $shortcode = '[rvx-summary';
        if ($productId) {
            $shortcode .= ' product_id="' . $productId . '"';
        } elseif ($postId) {
            $shortcode .= ' post_id="' . $postId . '"';
        }
        $shortcode .= ']';
        echo do_shortcode($shortcode);
        echo $args['after_widget'];
    }
    public function form($instance) : void
    {
        $title = $instance['title'] ?? \__('Customer Reviews Summary', 'reviewx');
        $productId = $instance['product_id'] ?? '';
        $postId = $instance['post_id'] ?? '';
        ?>
        <p>
            <label for="<?php 
        echo \esc_attr($this->get_field_id('title'));
        ?>"><?php 
        _e('Title:', 'reviewx');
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
        _e('Product ID (Optional):', 'reviewx');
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
        _e('Post ID (Optional):', 'reviewx');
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
    }
    public function update($new_instance, $old_instance) : array
    {
        $instance = [];
        $instance['title'] = !empty($new_instance['title']) ? \sanitize_text_field($new_instance['title']) : '';
        $instance['product_id'] = !empty($new_instance['product_id']) ? \absint($new_instance['product_id']) : '';
        $instance['post_id'] = !empty($new_instance['post_id']) ? \absint($new_instance['post_id']) : '';
        return $instance;
    }
}
