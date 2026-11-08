<?php

namespace ReviewX\Shortcodes\Products;

use ReviewX\Shortcodes\ShortcodeNotice;
use ReviewX\Utilities\StorefrontAssets;
use ReviewX\WPDrill\Contracts\ShortcodeContract;
class WooReviewsFormShortcode implements ShortcodeContract
{
    use ShortcodeNotice;
    public function render(array $attrs, ?string $content = null) : string
    {
        StorefrontAssets::ensure();
        $attrs = \shortcode_atts([
            'title' => null,
            'theme' => null,
            // auto | light | dark; left out = the post type's widget setting
            'post_id' => null,
            'product_id' => null,
            'graph' => 'on',
            'filter' => 'on',
            'list' => 'on',
            'form' => 'on',
        ], $attrs);
        // Check if both product_id and post_id are provided.
        if (!$this->synced()) {
            return $this->notice(\__('Please complete the synchronization process of ReviewX.', 'reviewx'));
        }
        if (($attrs['graph'] ?? '') == 'off' && ($attrs['list'] ?? '') == 'off' && ($attrs['form'] ?? '') == 'off') {
            return $this->notice(\__('Please provide one parameter (graph, list, form) value as `on` in the shortcode.', 'reviewx'));
        }
        if (!empty($attrs['post_id']) && !empty($attrs['product_id'])) {
            return $this->notice(\__('Please provide one parameter `post_id` or `product_id`. Both in the same shortcode isn\'t supported.', 'reviewx'));
        }
        $title = !empty($attrs['title']) ? \esc_attr($attrs['title']) : 'true';
        $type_name = !empty($attrs['product_id']) ? ' product_id="' . \esc_attr($attrs['product_id']) . '"' : (!empty($attrs['post_id']) ? ' post_id="' . \esc_attr($attrs['post_id']) . '"' : '');
        return \do_shortcode('[rvx-review-form title="' . $title . '" filter="' . \esc_attr($attrs['filter'] ?? 'on') . '"' . $type_name . ' graph="' . \esc_attr($attrs['graph'] ?? 'on') . '" list="' . \esc_attr($attrs['list'] ?? 'on') . '" form="' . \esc_attr($attrs['form'] ?? 'on') . '"' . \ReviewX\Appearance\ColorMode::themeAttribute($attrs['theme'] ?? '') . ']');
    }
}
