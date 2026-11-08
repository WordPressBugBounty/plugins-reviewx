<?php

namespace ReviewX\Widgets\Classic;

\defined('ABSPATH') || exit;
use WP_Widget;
class GoogleReviewsWidget extends WP_Widget
{
    public function __construct()
    {
        parent::__construct('rvx_google_reviews_widget', \__('ReviewX: Google Reviews', 'reviewx'), ['description' => \__('Display Google Place reviews in a grid with load more options and custom cache duration.', 'reviewx')]);
    }
    public function widget($args, $instance) : void
    {
        echo \wp_kses_post($args['before_widget']);
        $title = !empty($instance['title']) ? \apply_filters('widget_title', $instance['title']) : '';
        $placeId = !empty($instance['id']) ? \esc_attr($instance['id']) : '';
        $limit = !empty($instance['limit']) ? \absint($instance['limit']) : 3;
        $truncate = !empty($instance['truncate']) ? \absint($instance['truncate']) : 300;
        $loadmore = !empty($instance['loadmore']) ? 'true' : 'false';
        $cache = !empty($instance['cache']) ? \absint($instance['cache']) : 86400;
        if (!empty($title)) {
            echo \wp_kses_post($args['before_title']) . \esc_html($title) . \wp_kses_post($args['after_title']);
        }
        $shortcode = \sprintf('[rvx-google-review title="false"%s limit="%d" truncate="%d" loadmore="%s" cache="%d"]', $placeId ? ' id="' . $placeId . '"' : '', $limit, $truncate, $loadmore, $cache);
        // The shortcode returns the review widget's own markup, which its templates
        // already escape; running it through an escaper here would strip it.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo \do_shortcode(\ReviewX\Widgets\Classic\ThemeField::apply($shortcode, (array) $instance));
        echo \wp_kses_post($args['after_widget']);
    }
    public function form($instance) : void
    {
        $title = $instance['title'] ?? \__('Google Reviews', 'reviewx');
        $placeId = $instance['id'] ?? '';
        $limit = $instance['limit'] ?? 3;
        $truncate = $instance['truncate'] ?? 300;
        $loadmore = isset($instance['loadmore']) ? (bool) $instance['loadmore'] : \true;
        $cache = $instance['cache'] ?? 86400;
        ?>
        <p>
            <label for="<?php 
        echo \esc_attr($this->get_field_id('title'));
        ?>"><?php 
        \esc_html_e('Widget Title:', 'reviewx');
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
        echo \esc_attr($this->get_field_id('id'));
        ?>"><?php 
        \esc_html_e('Google Place ID or URL (Optional Override):', 'reviewx');
        ?></label>
            <input class="widefat" id="<?php 
        echo \esc_attr($this->get_field_id('id'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('id'));
        ?>" type="text" value="<?php 
        echo \esc_attr($placeId);
        ?>">
        </p>
        <p>
            <label for="<?php 
        echo \esc_attr($this->get_field_id('limit'));
        ?>"><?php 
        \esc_html_e('Reviews Limit:', 'reviewx');
        ?></label>
            <input class="widefat" id="<?php 
        echo \esc_attr($this->get_field_id('limit'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('limit'));
        ?>" type="number" min="1" max="20" value="<?php 
        echo \esc_attr($limit);
        ?>">
        </p>
        <p>
            <label for="<?php 
        echo \esc_attr($this->get_field_id('truncate'));
        ?>"><?php 
        \esc_html_e('Truncate Character Limit:', 'reviewx');
        ?></label>
            <input class="widefat" id="<?php 
        echo \esc_attr($this->get_field_id('truncate'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('truncate'));
        ?>" type="number" min="50" max="1000" value="<?php 
        echo \esc_attr($truncate);
        ?>">
        </p>
        <p>
            <label for="<?php 
        echo \esc_attr($this->get_field_id('cache'));
        ?>"><?php 
        \esc_html_e('Cache Duration (Seconds):', 'reviewx');
        ?></label>
            <input class="widefat" id="<?php 
        echo \esc_attr($this->get_field_id('cache'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('cache'));
        ?>" type="number" min="60" value="<?php 
        echo \esc_attr($cache);
        ?>">
        </p>
        <p>
            <input class="checkbox" type="checkbox" <?php 
        \checked($loadmore);
        ?> id="<?php 
        echo \esc_attr($this->get_field_id('loadmore'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('loadmore'));
        ?>" />
            <label for="<?php 
        echo \esc_attr($this->get_field_id('loadmore'));
        ?>"><?php 
        \esc_html_e('Enable Load More Button', 'reviewx');
        ?></label>
        </p>
        <?php 
        \ReviewX\Widgets\Classic\ThemeField::render($this, (array) $instance);
    }
    public function update($new_instance, $old_instance) : array
    {
        $instance = [];
        $instance['title'] = !empty($new_instance['title']) ? \sanitize_text_field($new_instance['title']) : '';
        $instance['id'] = !empty($new_instance['id']) ? \sanitize_text_field($new_instance['id']) : '';
        $instance['limit'] = !empty($new_instance['limit']) ? \absint($new_instance['limit']) : 3;
        $instance['truncate'] = !empty($new_instance['truncate']) ? \absint($new_instance['truncate']) : 300;
        $instance['cache'] = !empty($new_instance['cache']) ? \absint($new_instance['cache']) : 86400;
        $instance['loadmore'] = !empty($new_instance['loadmore']) ? 1 : 0;
        $instance['theme'] = \ReviewX\Widgets\Classic\ThemeField::sanitize((array) $new_instance);
        return $instance;
    }
}
