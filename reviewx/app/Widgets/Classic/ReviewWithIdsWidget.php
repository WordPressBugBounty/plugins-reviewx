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
        echo $args['before_widget'];
        $title = !empty($instance['title']) ? \apply_filters('widget_title', $instance['title']) : '';
        $reviewIds = !empty($instance['review_ids']) ? \esc_attr($instance['review_ids']) : '';
        if (!empty($title)) {
            echo $args['before_title'] . \esc_html($title) . $args['after_title'];
        }
        $shortcode = '[rvx-reviews';
        if ($reviewIds) {
            $shortcode .= ' review_ids="' . $reviewIds . '"';
        }
        $shortcode .= ']';
        echo do_shortcode($shortcode);
        echo $args['after_widget'];
    }
    public function form($instance) : void
    {
        $title = $instance['title'] ?? \__('Featured Reviews', 'reviewx');
        $reviewIds = $instance['review_ids'] ?? '';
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
        echo \esc_attr($this->get_field_id('review_ids'));
        ?>"><?php 
        _e('Review IDs (Comma-separated, e.g. 1, 2, 3):', 'reviewx');
        ?></label>
            <input class="widefat" id="<?php 
        echo \esc_attr($this->get_field_id('review_ids'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('review_ids'));
        ?>" type="text" value="<?php 
        echo \esc_attr($reviewIds);
        ?>">
        </p>
        <?php 
    }
    public function update($new_instance, $old_instance) : array
    {
        $instance = [];
        $instance['title'] = !empty($new_instance['title']) ? \sanitize_text_field($new_instance['title']) : '';
        $instance['review_ids'] = !empty($new_instance['review_ids']) ? \sanitize_text_field($new_instance['review_ids']) : '';
        return $instance;
    }
}
