<?php

namespace ReviewX\Views;

\defined('ABSPATH') || exit;
use ReviewX\Utilities\StorefrontMarkup;
/**
 * WPDrill's view manager, with storefront output hardened against WordPress's
 * text filters (see StorefrontMarkup).
 *
 * Hooked at renderTwig(), the one method both render() and output() call — the
 * product reviews tab is printed with output(), which never passes through
 * render() — so no storefront render path can miss it.
 */
class ViewManager extends \ReviewX\WPDrill\Views\ViewManager
{
    protected function renderTwig(string $view, array $data = []) : string
    {
        $html = parent::renderTwig($view, $data);
        return \strpos($view, 'storefront/') === 0 ? StorefrontMarkup::harden($html) : $html;
    }
}
