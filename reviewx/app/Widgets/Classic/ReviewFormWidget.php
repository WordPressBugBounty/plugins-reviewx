<?php

namespace ReviewX\Widgets\Classic;

\defined('ABSPATH') || exit;
use WP_Widget;
class ReviewFormWidget extends WP_Widget
{
    public function __construct()
    {
        parent::__construct('rvx_review_form_widget', \__('ReviewX: Review Form & List', 'reviewx'), ['description' => \__('Display complete review form, criteria graph, and review list with customizable controls.', 'reviewx')]);
    }
    public function widget($args, $instance) : void
    {
        echo \wp_kses_post($args['before_widget']);
        $title = !empty($instance['title']) ? \apply_filters('widget_title', $instance['title']) : '';
        $productId = !empty($instance['product_id']) ? \esc_attr($instance['product_id']) : '';
        $postId = !empty($instance['post_id']) ? \esc_attr($instance['post_id']) : '';
        $graph = !empty($instance['graph']) ? 'on' : 'off';
        $filter = !empty($instance['filter']) ? 'on' : 'off';
        $list = !empty($instance['list']) ? 'on' : 'off';
        $form = !empty($instance['form']) ? 'on' : 'off';
        $sortBy = !empty($instance['sort_by']) ? 'on' : 'off';
        $rating = !empty($instance['rating']) ? 'on' : 'off';
        $attachment = !empty($instance['attachment']) ? 'on' : 'off';
        $perPage = !empty($instance['per_page']) ? \absint($instance['per_page']) : 10;
        if (!empty($title)) {
            echo \wp_kses_post($args['before_title']) . \esc_html($title) . \wp_kses_post($args['after_title']);
        }
        $shortcode = '[rvx-review-form';
        if ($productId) {
            $shortcode .= ' product_id="' . $productId . '"';
        } elseif ($postId) {
            $shortcode .= ' post_id="' . $postId . '"';
        }
        $shortcode .= ' graph="' . $graph . '" filter="' . $filter . '" list="' . $list . '" form="' . $form . '" sort_by="' . $sortBy . '" rating="' . $rating . '" attachment="' . $attachment . '" per_page="' . $perPage . '"]';
        // The shortcode returns the review widget's own markup, which its templates
        // already escape; running it through an escaper here would strip it.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo \do_shortcode(\ReviewX\Widgets\Classic\ThemeField::apply($shortcode, (array) $instance));
        echo \wp_kses_post($args['after_widget']);
    }
    public function form($instance) : void
    {
        $title = $instance['title'] ?? \__('Submit a Review', 'reviewx');
        $productId = $instance['product_id'] ?? '';
        $postId = $instance['post_id'] ?? '';
        $graph = isset($instance['graph']) ? (bool) $instance['graph'] : \true;
        $filter = isset($instance['filter']) ? (bool) $instance['filter'] : \true;
        $list = isset($instance['list']) ? (bool) $instance['list'] : \true;
        $form = isset($instance['form']) ? (bool) $instance['form'] : \true;
        $sortBy = isset($instance['sort_by']) ? (bool) $instance['sort_by'] : \true;
        $rating = isset($instance['rating']) ? (bool) $instance['rating'] : \true;
        $attachment = isset($instance['attachment']) ? (bool) $instance['attachment'] : \true;
        $perPage = $instance['per_page'] ?? 10;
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
        <p>
            <label for="<?php 
        echo \esc_attr($this->get_field_id('per_page'));
        ?>"><?php 
        \esc_html_e('Reviews Per Page:', 'reviewx');
        ?></label>
            <input class="widefat" id="<?php 
        echo \esc_attr($this->get_field_id('per_page'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('per_page'));
        ?>" type="number" min="1" max="100" value="<?php 
        echo \esc_attr($perPage);
        ?>">
        </p>
        <p>
            <input class="checkbox" type="checkbox" <?php 
        \checked($form);
        ?> id="<?php 
        echo \esc_attr($this->get_field_id('form'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('form'));
        ?>" />
            <label for="<?php 
        echo \esc_attr($this->get_field_id('form'));
        ?>"><?php 
        \esc_html_e('Show Review Form', 'reviewx');
        ?></label>
        </p>
        <p>
            <input class="checkbox" type="checkbox" <?php 
        \checked($graph);
        ?> id="<?php 
        echo \esc_attr($this->get_field_id('graph'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('graph'));
        ?>" />
            <label for="<?php 
        echo \esc_attr($this->get_field_id('graph'));
        ?>"><?php 
        \esc_html_e('Show Rating Graph', 'reviewx');
        ?></label>
        </p>
        <p>
            <input class="checkbox" type="checkbox" <?php 
        \checked($list);
        ?> id="<?php 
        echo \esc_attr($this->get_field_id('list'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('list'));
        ?>" />
            <label for="<?php 
        echo \esc_attr($this->get_field_id('list'));
        ?>"><?php 
        \esc_html_e('Show Review List', 'reviewx');
        ?></label>
        </p>
        <p>
            <input class="checkbox" type="checkbox" <?php 
        \checked($filter);
        ?> id="<?php 
        echo \esc_attr($this->get_field_id('filter'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('filter'));
        ?>" />
            <label for="<?php 
        echo \esc_attr($this->get_field_id('filter'));
        ?>"><?php 
        \esc_html_e('Enable Filters Bar', 'reviewx');
        ?></label>
        </p>
        <p>
            <input class="checkbox" type="checkbox" <?php 
        \checked($sortBy);
        ?> id="<?php 
        echo \esc_attr($this->get_field_id('sort_by'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('sort_by'));
        ?>" />
            <label for="<?php 
        echo \esc_attr($this->get_field_id('sort_by'));
        ?>"><?php 
        \esc_html_e('Enable Sorting Dropdown', 'reviewx');
        ?></label>
        </p>
        <p>
            <input class="checkbox" type="checkbox" <?php 
        \checked($rating);
        ?> id="<?php 
        echo \esc_attr($this->get_field_id('rating'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('rating'));
        ?>" />
            <label for="<?php 
        echo \esc_attr($this->get_field_id('rating'));
        ?>"><?php 
        \esc_html_e('Enable Rating Filter', 'reviewx');
        ?></label>
        </p>
        <p>
            <input class="checkbox" type="checkbox" <?php 
        \checked($attachment);
        ?> id="<?php 
        echo \esc_attr($this->get_field_id('attachment'));
        ?>" name="<?php 
        echo \esc_attr($this->get_field_name('attachment'));
        ?>" />
            <label for="<?php 
        echo \esc_attr($this->get_field_id('attachment'));
        ?>"><?php 
        \esc_html_e('Enable Attachment Filter', 'reviewx');
        ?></label>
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
        $instance['per_page'] = !empty($new_instance['per_page']) ? \absint($new_instance['per_page']) : 10;
        $instance['graph'] = !empty($new_instance['graph']) ? 1 : 0;
        $instance['filter'] = !empty($new_instance['filter']) ? 1 : 0;
        $instance['list'] = !empty($new_instance['list']) ? 1 : 0;
        $instance['form'] = !empty($new_instance['form']) ? 1 : 0;
        $instance['sort_by'] = !empty($new_instance['sort_by']) ? 1 : 0;
        $instance['rating'] = !empty($new_instance['rating']) ? 1 : 0;
        $instance['attachment'] = !empty($new_instance['attachment']) ? 1 : 0;
        $instance['theme'] = \ReviewX\Widgets\Classic\ThemeField::sanitize((array) $new_instance);
        return $instance;
    }
}
