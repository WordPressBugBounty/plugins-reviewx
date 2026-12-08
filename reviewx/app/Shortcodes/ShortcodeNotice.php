<?php

namespace ReviewX\Shortcodes;

\defined('ABSPATH') || exit;
use ReviewX\Utilities\StorefrontAssets;
/**
 * Configuration errors for shortcodes/blocks (missing id, disabled post type,
 * not synced…). Shown only to users who can edit content, styled like the rest
 * of the storefront; shoppers see nothing instead of an unstyled "Error:" box.
 */
trait ShortcodeNotice
{
    /**
     * Shortcodes need the first sync to have data to show. The admin preview
     * (ReviewX → Shortcodes) renders sample data, so it does not.
     */
    protected function synced() : bool
    {
        return \ReviewX\Utilities\Auth\Client::getSync() || \ReviewX\Handlers\ShortcodePreviewHandler::active();
    }
    protected function notice(string $message) : string
    {
        if (!\current_user_can('edit_posts')) {
            return '';
        }
        if (\ReviewX\Utilities\SiteMove::isMoved()) {
            $message = \ReviewX\Utilities\SiteMove::storefrontMessage();
        }
        StorefrontAssets::ensure();
        return '<div class="rvx-storefront rvx-shortcode-notice">' . '<div class="rvx-flex rvx-items-start rvx-gap-space12 rvx-rounded-card rvx-border rvx-border-warning-line rvx-bg-warning-soft rvx-px-space16 rvx-py-space12 rvx-text-warning" role="note">' . '<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" class="rvx-shrink-0 rvx-mt-[2px]"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2Zm0 11c-.55 0-1-.45-1-1V8c0-.55.45-1 1-1s1 .45 1 1v4c0 .55-.45 1-1 1Zm1 4h-2v-2h2v2Z"/></svg>' . '<div class="rvx-min-w-0 rvx-text-base"><p class="rvx-font-semibold">' . \esc_html__('ReviewX shortcode', 'reviewx') . '</p>' . '<p>' . \esc_html($message) . '</p>' . '<p class="rvx-text-xs rvx-text-fg-subtle rvx-mt-[4px]">' . \esc_html__('Only visible to editors and administrators.', 'reviewx') . '</p></div>' . '</div></div>';
    }
}
