<?php

namespace ReviewX\Appearance;

\defined('ABSPATH') || exit;
use WP_Customize_Control;
/**
 * Slider + numeric field + unit + clear button. Both inputs carry the
 * customize-setting link, so the Customizer keeps them and the setting in
 * sync without extra JS; the clear button empties the value ("use the design
 * token") which the controls script handles.
 */
class RangeControl extends WP_Customize_Control
{
    public $type = 'rvx-range';
    public function render_content() : void
    {
        $attrs = $this->input_attrs;
        $unit = $attrs['data-unit'] ?? 'px';
        $min = $attrs['min'] ?? 0;
        $max = $attrs['max'] ?? 100;
        $step = $attrs['step'] ?? 1;
        $value = (string) $this->value();
        $inputId = 'rvx-range-' . \sanitize_key($this->id);
        ?>
        <div class="rvx-cz-control rvx-cz-range" data-rvx-scope="<?php 
        echo \esc_attr($attrs['data-rvx-scope'] ?? '');
        ?>">
            <label class="customize-control-title" for="<?php 
        echo \esc_attr($inputId);
        ?>"><?php 
        echo \esc_html($this->label);
        ?></label>
            <div class="rvx-cz-range__row">
                <input id="<?php 
        echo \esc_attr($inputId);
        ?>" type="range" class="rvx-cz-range__slider"
                       min="<?php 
        echo \esc_attr($min);
        ?>" max="<?php 
        echo \esc_attr($max);
        ?>" step="<?php 
        echo \esc_attr($step);
        ?>"
                       value="<?php 
        echo \esc_attr($value === '' ? $min : $value);
        ?>" <?php 
        $this->link();
        ?> />
                <span class="rvx-cz-range__value">
                    <input type="number" class="rvx-cz-range__number" inputmode="numeric"
                           min="<?php 
        echo \esc_attr($min);
        ?>" max="<?php 
        echo \esc_attr($max);
        ?>" step="<?php 
        echo \esc_attr($step);
        ?>"
                           value="<?php 
        echo \esc_attr($value);
        ?>" placeholder="-" <?php 
        $this->link();
        ?> aria-label="<?php 
        echo \esc_attr($this->label);
        ?>" />
                    <span class="rvx-cz-range__unit"><?php 
        echo \esc_html($unit);
        ?></span>
                </span>
                <button type="button" class="rvx-cz-clear" title="<?php 
        \esc_attr_e('Use theme default', 'reviewx');
        ?>" aria-label="<?php 
        \esc_attr_e('Use theme default', 'reviewx');
        ?>">&times;</button>
            </div>
        </div>
        <?php 
    }
}
