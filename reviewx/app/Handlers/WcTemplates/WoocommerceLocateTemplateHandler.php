<?php

namespace ReviewX\Handlers\WcTemplates;

class WoocommerceLocateTemplateHandler
{
    public function __invoke($template, $template_name, $template_path)
    {
        // Product reviews switched off: leave WooCommerce's own My Account templates alone.
        if (!\ReviewX\CPT\CptHelper::productReviewsEnabled()) {
            return $template;
        }
        $plugin_path = REVIEWX_DIR_PATH . 'woocommerce/';
        if (\file_exists($plugin_path . $template_name)) {
            $template = $plugin_path . $template_name;
        }
        return $template;
    }
}
