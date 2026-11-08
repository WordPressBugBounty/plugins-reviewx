<?php

namespace ReviewX;

\defined('ABSPATH') || exit;
use ReviewX\Handlers\Customize\WCUserDashboardAddReview;
/**
 * "Add review" panel on My Account → Orders. Hidden until a row's button is
 * clicked (see the script at the bottom of orders.php); the form itself is the
 * storefront review form in `my-account` mode.
 */
?>
<div id="reviewxForm" class="rvx-d-none rvx-storefront" style="margin-top: 16px;">
    <div id="show-elem" class="rvx-space-y-space16">
        <button type="button" id="back-prev-elem"
                class="rvx-inline-flex rvx-items-center rvx-gap-[6px] rvx-h-control-md rvx-px-space12 rvx-rounded-control rvx-border rvx-border-line-strong rvx-bg-surface rvx-text-base rvx-font-semibold rvx-text-fg hover:rvx-bg-surface-sunken rvx-transition rvx-duration-fast">
            <svg class="rtl:-rvx-scale-x-100" width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M15.88 5.29a1 1 0 0 0-1.41 0l-6 6a1 1 0 0 0 0 1.42l6 6a1 1 0 0 0 1.41-1.42L10.71 12l5.17-5.29a1 1 0 0 0 0-1.42Z"/></svg>
            <span><?php 
\esc_html_e('Back to orders', 'reviewx');
?></span>
        </button>
        <div id="reviewx-order-form">
            <?php 
$reviewx_review_form = new WCUserDashboardAddReview();
$reviewx_review_form->renderRvxReviewForm();
?>
        </div>
    </div>
</div>

<style>
    .rvx-d-none {
        display: none !important;
    }
</style>
<?php 
