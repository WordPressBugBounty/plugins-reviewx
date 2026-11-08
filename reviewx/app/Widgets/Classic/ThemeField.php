<?php

namespace ReviewX\Widgets\Classic;

\defined('ABSPATH') || exit;
use ReviewX\Appearance\ColorMode;
use WP_Widget;
/**
 * "Light / dark mode" for the classic widgets: theme="…" on the shortcode they render.
 * Left on Automatic, the widget follows its post type's widget setting.
 */
final class ThemeField
{
    public static function render(WP_Widget $widget, array $instance) : void
    {
        $value = ColorMode::sanitizeTheme($instance['theme'] ?? '');
        $id = $widget->get_field_id('theme');
        ?>
        <p>
            <label for="<?php 
        echo \esc_attr($id);
        ?>"><?php 
        \esc_html_e('Light / dark mode:', 'reviewx');
        ?></label>
            <select class="widefat" id="<?php 
        echo \esc_attr($id);
        ?>" name="<?php 
        echo \esc_attr($widget->get_field_name('theme'));
        ?>">
                <?php 
        foreach (ColorMode::themeChoices() as $choice => $label) {
            ?>
                    <option value="<?php 
            echo \esc_attr($choice);
            ?>" <?php 
            selected($value, $choice);
            ?>><?php 
            echo \esc_html($label);
            ?></option>
                <?php 
        }
        ?>
            </select>
        </p>
        <?php 
    }
    public static function sanitize(array $new_instance) : string
    {
        return ColorMode::sanitizeTheme($new_instance['theme'] ?? '');
    }
    public static function apply(string $shortcode, array $instance) : string
    {
        return ColorMode::withTheme($shortcode, $instance['theme'] ?? '');
    }
}
