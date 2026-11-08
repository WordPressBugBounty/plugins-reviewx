<?php

namespace ReviewX\Widgets;

\defined('ABSPATH') || exit;
use ReviewX\WPDrill\ServiceProvider;
use ReviewX\Widgets\Classic\ReviewListWidget;
use ReviewX\Widgets\Classic\ReviewFormWidget;
use ReviewX\Widgets\Classic\ReviewSummaryWidget;
use ReviewX\Widgets\Classic\ReviewGraphWidget;
use ReviewX\Widgets\Classic\ReviewStatsWidget;
use ReviewX\Widgets\Classic\ReviewStarCountWidget;
use ReviewX\Widgets\Classic\GoogleReviewsWidget;
use ReviewX\Widgets\Classic\ReviewWithIdsWidget;
use ReviewX\Widgets\Blocks\ReviewXBlocks;
class WidgetServiceProvider extends ServiceProvider
{
    public function register() : void
    {
    }
    public function boot() : void
    {
        // Register Classic WordPress Widgets
        \add_action('widgets_init', function () {
            \register_widget(ReviewListWidget::class);
            \register_widget(ReviewFormWidget::class);
            \register_widget(ReviewSummaryWidget::class);
            \register_widget(ReviewGraphWidget::class);
            \register_widget(ReviewStatsWidget::class);
            \register_widget(ReviewStarCountWidget::class);
            \register_widget(GoogleReviewsWidget::class);
            \register_widget(ReviewWithIdsWidget::class);
        });
        // Register Modern Gutenberg Blocks
        \add_action('init', function () {
            (new ReviewXBlocks())->register();
        });
    }
}
