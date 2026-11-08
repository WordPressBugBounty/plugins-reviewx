<?php

namespace ReviewX\Handlers\Customize;

use ReviewX\Form\StorefrontConfig;
use ReviewX\Utilities\StorefrontAssets;
use ReviewX\WPDrill\Facades\View;
class WCUserDashboardAddReview
{
    /**
     * Renders the REVIEWX review form on the WooCommerce user dashboard.
     *
     * This outputs the review form view for the WooCommerce user dashboard.
     *
     */
    public function renderRvxReviewForm()
    {
        if (!\ReviewX\CPT\CptHelper::productReviewsEnabled()) {
            return '';
        }
        StorefrontAssets::ensure();
        View::output('storefront/my-account/review-form', ['config' => StorefrontConfig::build(['mode' => 'my-account', 'product' => ['id' => null, 'postType' => 'product', 'postTitle' => '']])]);
        return '';
    }
}
