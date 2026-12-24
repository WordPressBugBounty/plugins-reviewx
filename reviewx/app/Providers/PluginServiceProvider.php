<?php

namespace ReviewX\Providers;

\defined('ABSPATH') || exit;
use ReviewX\CPT\CptAverageRating;
use ReviewX\CPT\CptCommentsLinkMeta;
use ReviewX\CPT\CptRichSchemaHandler;
// use ReviewX\CPT\CommentsRatingColumn;
use ReviewX\CPT\Shared\CommentsReviewsMetaBoxRemover;
use ReviewX\CPT\Shared\CommentsReviewsFilter;
use ReviewX\CPT\Shared\CommentsReviewsRowActionRemover;
use ReviewX\CPT\Shared\WooReviewsRedirectHandler;
use ReviewX\CPT\Shared\CommentEditBlockHandler;
use ReviewX\CPT\Shared\CptPostHandler;
use ReviewX\CPT\Shared\PostsRatingColumn;
use ReviewX\Api\ReviewsApi;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Form\ReviewForm;
use ReviewX\Handlers\BulkAction\CustomBulkActionsForReviewsHandler;
use ReviewX\Handlers\BulkAction\RegisterBulkActionsForReviewsHandler;
use ReviewX\Handlers\BulkAction\ReviewTrashScreenHandler;
use ReviewX\Handlers\CategoryCreateHandler;
use ReviewX\Handlers\Coupon\CouponLinkHandler;
use ReviewX\Handlers\CategoryDeleteHandler;
use ReviewX\Handlers\CategoryUpdateHandler;
use ReviewX\Handlers\MigrationRollback\UpgradeDBSettings;
use ReviewX\Handlers\Notice\ReviewxAdminNoticeHandler;
use ReviewX\Handlers\OrderCreateHandler;
use ReviewX\Handlers\OrderDeleteHandler;
use ReviewX\Handlers\OrderStatusChangedHandler;
use ReviewX\Handlers\OrderUpdateHandler;
use ReviewX\Handlers\OrderUpdateProcessHandler;
use ReviewX\Handlers\PluginRemovalHandler;
use ReviewX\Handlers\Product\ProductImportHandler;
use ReviewX\Handlers\Product\ProductUntrashHandler;
use ReviewX\Handlers\ProductDeleteHandler;
use ReviewX\Handlers\ReplyCommentHandler;
use ReviewX\Handlers\RichSchema\WoocommerceRichSchemaHandler;
use ReviewX\Handlers\ReviewXInit\PageBuilderHandler;
use ReviewX\Handlers\ReviewXInit\RepairCommentApprovedHandler;
use ReviewX\Handlers\ReviewXInit\ResetProductMetaHandler;
use ReviewX\Handlers\ReviewXInit\ReviewXoldPluginDeactivateHandler;
use ReviewX\Handlers\ReviewXInit\UpgradeReviewxDeactiveProHandler;
use ReviewX\Handlers\UserDeleteHandler;
use ReviewX\Handlers\UserHandler;
use ReviewX\Handlers\UserUpdateHandler;
use ReviewX\Handlers\WChooks\StorefrontReviewLinkClickScroll;
use ReviewX\Handlers\WcTemplates\WcAccountDetails;
use ReviewX\Handlers\WcTemplates\WcAccountFormTag;
use ReviewX\Handlers\WcTemplates\WcEditAccountForm;
use ReviewX\Handlers\WcTemplates\WoocommerceLocateTemplateHandler;
use ReviewX\Handlers\WooCommerceReviewEditForm;
use ReviewX\Handlers\WoocommerceSettingsSaveHandler;
use ReviewX\Handlers\WooReviewTableHandler;
use ReviewX\Models\Site;
use ReviewX\Utilities\Auth\ClientManager;
use ReviewX\Utilities\Auth\WpUserManager;
use ReviewX\Utilities\Auth\WpUser;
use ReviewX\Utilities\UploadMimeSupport;
use ReviewX\Utilities\StorefrontAssets;
use ReviewX\Services\ReviewService;
use ReviewX\Services\ImportExportServices;
use ReviewX\Services\CacheServices;
use ReviewX\Services\DataSyncService;
use ReviewX\WPDrill\ServiceProvider;
// use ReviewX\Handlers\WcTemplates\WcAccountDetailsError;
class PluginServiceProvider extends ServiceProvider
{
    public function register() : void
    {
        $this->plugin->bind(ClientManager::class, function () {
            global $wpdb;
            $table_name = $wpdb->prefix . 'rvx_sites';
            $site = null;
            $table_exists = \wp_cache_get('rvx_sites_table_exists', 'reviewx');
            if (\false === $table_exists) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table existence check is cached
                $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name)) === $table_name;
                \wp_cache_set('rvx_sites_table_exists', $table_exists, 'reviewx', 3600);
                // Cache for 1 hour
            }
            if ($table_exists) {
                $site = Site::first();
            }
            return new ClientManager($site);
        });
        $this->plugin->bind(WpUserManager::class, function () {
            return new WpUserManager();
        });
        // Storefront HTML is hardened against wptexturize (block themes run it over the
        // whole page). Registered after WPDrill's own ViewServiceProvider, so this wins.
        $this->plugin->bind(\ReviewX\WPDrill\Views\ViewManager::class, function () {
            return new \ReviewX\Views\ViewManager($this->plugin);
        });
    }
    public function boot() : void
    {
        UploadMimeSupport::bootstrapGlobalHooks();
        StorefrontAssets::boot();
        \ReviewX\Handlers\StorefrontPreviewHandler::boot();
        \ReviewX\Handlers\ShortcodePreviewHandler::boot();
        \ReviewX\Handlers\Upgrade\UpgradeRunner::boot();
        \ReviewX\Cache\Headers::boot();
        \ReviewX\Cache\MemberCookie::boot();
        \ReviewX\Cache\ShortcodePages::boot();
        \ReviewX\Sync\Hooks::boot();
        \ReviewX\Sync\Bulk\AdminNotice::boot();
        \ReviewX\Sync\Bulk\Ticker::boot();
        \ReviewX\Utilities\Plan::boot();
        \ReviewX\Utilities\BillingNotices::boot();
        \ReviewX\Handlers\Dashboard\AdminDashboardWidget::boot();
        \ReviewX\Utilities\SiteCapabilities::boot();
        \ReviewX\Utilities\SiteMove::boot();
        \ReviewX\Utilities\StoreTransfers::boot();
        \ReviewX\Qa\Module::boot();
        \add_action(ImportExportServices::IMPORT_EVENT_HOOK, [new ImportExportServices(), 'processScheduledImport'], 10, 1);
        \add_action(DataSyncService::SCHEDULED_SYNC_HOOK, [new DataSyncService(), 'processScheduledDataSync'], 10, 2);
        \add_action(DataSyncService::SCHEDULED_INITIAL_SYNC_HOOK, [new DataSyncService(), 'processScheduledInitialDataSync'], 10, 2);
        \add_action('plugins_loaded', function () {
            if (\is_admin() && \get_transient('rvx_reset_sync_flag')) {
                (new \ReviewX\Handlers\IsAlreadySyncSucess())->resetSyncFlag();
            }
            require_once \ABSPATH . 'wp-admin/includes/image.php';
        }, 15);
        \add_action('rest_api_init', function () {
            WpUser::setLoggedInStatus(\is_user_logged_in());
            WpUser::setAbility(\is_user_logged_in() && (\current_user_can('manage_options') || \current_user_can('edit_others_posts') || \current_user_can('manage_woocommerce')) ? \true : \false);
        }, 5);
        \add_action('init', new ReviewXoldPluginDeactivateHandler(), 10);
        \ReviewX\Utilities\ConnectionState::register();
        // The cloud no longer accepts this store's key: ask an administrator to reconnect.
        \add_action('admin_notices', function () {
            if (!\ReviewX\Utilities\ConnectionState::needsReconnect() || !\current_user_can('manage_options')) {
                return;
            }
            \printf('<div class="notice notice-error"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>', \esc_html__('ReviewX is disconnected from ReviewX Cloud.', 'reviewx'), \esc_html__('Reviews and settings cannot sync until you reconnect this site.', 'reviewx'), \esc_url(\admin_url('admin.php?page=reviewx')), \esc_html__('Reconnect ReviewX', 'reviewx'));
        });
        // Older versions left sync exports (customer and order data) at fixed public URLs.
        \add_action('init', [\ReviewX\Utilities\PrivateStorage::class, 'purgeLegacyFiles'], 5);
        \add_action('init', new PageBuilderHandler(), 20);
        // add_action('upgrader_process_complete', new ResetProductMetaHandler(), 5, 2);
        \add_action('upgrader_process_complete', new UpgradeReviewxDeactiveProHandler(), 10, 2);
        // add_action('admin_notices', [new ReviewxAdminNoticeHandler(), 'adminNoticeHandler']);
        // add_action('wp_ajax_rvx_dismiss_notice', [new ReviewxAdminNoticeHandler(), 'rvx_admin_deal_notice_until']);
        // Upgrade the WP DB to new v2.1.6
        \add_action('admin_init', [new UpgradeDBSettings(), 'run_upgrade']);
        // One-time repair of reviews stored with 'approve' instead of 1 (see handler).
        \add_action('admin_init', [new RepairCommentApprovedHandler(), 'run']);
        \add_action('wp_trash_post', new ProductDeleteHandler(), 10, 1);
        \add_action('untrash_post', new ProductUntrashHandler(), 10, 1);
        // Opens the coupon from a reward email on the shopper's own cart (?rvx_coupon=CODE)
        (new CouponLinkHandler())->register();
        \add_action('woocommerce_new_order', new OrderCreateHandler());
        \add_action('woocommerce_order_status_changed', new OrderStatusChangedHandler(), 10, 4);
        \add_action('woocommerce_delete_order', new OrderDeleteHandler());
        /**
         * Category Hook
         */
        \add_action('create_term', new CategoryCreateHandler());
        \add_action('delete_term', [new CategoryDeleteHandler(), 'deleteHandler'], 10, 5);
        \add_action('edited_term', new CategoryUpdateHandler());
        /**
         * Customer Hook
         */
        \add_action('user_register', new UserHandler());
        \add_action('delete_user', new UserDeleteHandler());
        \add_action('profile_update', new UserUpdateHandler());
        \add_action('woocommerce_update_order', new OrderUpdateHandler(), 10, 1);
        \add_action('process_order_update', new OrderUpdateProcessHandler(), 20);
        /**
         * Importd product
         */
        \add_action('woocommerce_product_import_inserted_product_object', new ProductImportHandler(), 20, 2);
        /**
         * Woocommerce Hooks
         */
        \add_action('wp_footer', [new StorefrontReviewLinkClickScroll(), 'addScrollScript'], 10, 2);
        /**
         * Woocommerce review table sync with saas
         */
        \add_action('transition_comment_status', new WooReviewTableHandler(), 10, 3);
        /**
         * Woocommerce review replay comments
         */
        \add_action('comment_post', new ReplyCommentHandler(), 10, 3);
        /**
         * CPT Posts - Create/Update
         */
        \add_action('save_post', new CptPostHandler(), 10, 3);
        // Ensure rating is calculated BEFORE sync (priority 9 < 10)
        \add_action('save_post', [CptAverageRating::class, 'update_average_rating'], 9, 3);
        // add_action('transition_post_status', new ProductHandler(), 10, 3);
        // add_action('woocommerce_update_product', new ProductUpdateHandler());
        // Remove Comment / Review Meta box from Add/Edit page (post/product)
        \add_action('add_meta_boxes', [new CommentsReviewsMetaBoxRemover(), 'removeCommentsReviewsMetaBox'], 99);
        // Remove the 'comment_row_actions' filter
        \add_filter('comment_row_actions', [new CommentsReviewsRowActionRemover(), 'removeCommentsReviewsRowActions'], 999, 2);
        // Filter comments for ReviewX-enabled post types from WP Comments admin page
        \add_action('pre_get_comments', [new CommentsReviewsFilter(), 'filterCommentsForReviewxPostTypes'], 10);
        // WooCommerce Reviews page redirect notice and filtering (Products -> Reviews)
        \add_action('admin_notices', [new WooReviewsRedirectHandler(), 'displayRedirectNotice']);
        \add_filter('comments_clauses', [new WooReviewsRedirectHandler(), 'filterWooReviewsClauses'], 100, 2);
        // Block editing of comments/reviews for ReviewX-enabled post types on WP Comment Edit page
        \add_action('admin_init', [new CommentEditBlockHandler(), 'blockCommentEditPage']);
        // Add the new column for rating
        // add_filter('manage_edit-comments_columns', [new CommentsRatingColumn(), 'addRatingColumn']);
        // Populate the new column with rating data
        // add_action('manage_comments_custom_column', [new CommentsRatingColumn(), 'populateRatingColumn'], 10, 2);
        // Add sorting functionality to comments (ReviewX Rating) Column
        //add_filter('manage_edit-comments_sortable_columns', [new CommentsRatingColumn(), 'makeRatingColumnSortable']);
        // add_action('pre_get_comments', [new CommentsRatingColumn(), 'sortCommentsByRating']);
        // Rating column for CPT/ Product
        // Hook into the admin_init action to instantiate the PostsRatingColumn class
        \add_action('admin_init', [new PostsRatingColumn(), 'addColumn']);
        /**
         * CPT comments / reviews
         */
        \add_action('wp_insert_comment', function ($comment_id, $comment) {
            if (ImportExportServices::shouldSuspendCommentSideEffects()) {
                return;
            }
            if ($comment && $comment->comment_post_ID) {
                // 1. Refresh count, rating and the per-post storefront caches.
                //    WordPress only bumps comment_count itself for comments inserted already
                //    approved, and CacheServices::removeCache() never touches the per-post
                //    transients the storefront reads — so without this a newly approved
                //    review neither counted nor appeared until the transients expired.
                (new ReviewService())->refreshPostReviewState($comment->comment_post_ID);
                // 2. Sync updated post data to SaaS
                $post = \get_post($comment->comment_post_ID);
                if ($post) {
                    (new CptPostHandler())->__invoke($post->ID, $post, \true);
                }
            }
        }, 999, 2);
        \add_action('comment_post', function ($comment_id, $comment_approved, $comment) {
            if (ImportExportServices::shouldSuspendCommentSideEffects()) {
                return;
            }
            // 1. Update average rating locally
            CptAverageRating::handle_comment_rating($comment_id, $comment_approved, $comment);
            // 2. Sync updated post data to SaaS if we have a comment object
            if ($comment) {
                $post_id = $comment->comment_post_ID;
                // Keep the post's review count and the storefront's per-post caches in step
                // with the comment that was just posted.
                (new ReviewService())->refreshPostReviewState($post_id);
                $post = \get_post($post_id);
                if ($post) {
                    (new CptPostHandler())->__invoke($post->ID, $post, \true);
                }
            }
        }, 999, 3);
        \add_action('get_comments_number', [new CptCommentsLinkMeta(), 'replace_total_comments_count'], 999, 2);
        \add_action('edit_comment', function ($comment_id) {
            $comment = \get_comment($comment_id);
            if ($comment && $comment->comment_post_ID) {
                // 1. Refresh count, rating and per-post caches locally
                (new ReviewService())->refreshPostReviewState($comment->comment_post_ID);
                // 2. Sync updated post data to SaaS
                $post = \get_post($comment->comment_post_ID);
                if ($post) {
                    (new CptPostHandler())->__invoke($post->ID, $post, \true);
                }
            }
        }, 999);
        \add_action('wp_set_comment_status', function ($comment_id, $status) {
            // 1. Update average rating locally
            CptAverageRating::handle_comment_status_change($comment_id, $status);
            // 2. Sync updated post data to SaaS
            $comment = \get_comment($comment_id);
            if ($comment) {
                // Approving/unapproving changes the visible review count, and the storefront
                // reads per-post transients that nothing else here invalidates.
                (new ReviewService())->refreshPostReviewState($comment->comment_post_ID);
                $post = \get_post($comment->comment_post_ID);
                if ($post) {
                    (new CptPostHandler())->__invoke($post->ID, $post, \true);
                }
            }
        }, 999, 2);
        // Removed redundant save_post hook for CptAverageRating as it's now registered above with correct priority
        /**
         * Coupon Save Hook - sync coupon create/update to SaaS
         */
        \add_action('save_post_shop_coupon', new \ReviewX\Handlers\CouponSaveHandler(), 20, 3);
        // Also catch coupons created via WC REST API / block editor (woocommerce_new_coupon fires there too)
        \add_action('woocommerce_new_coupon', new \ReviewX\Handlers\CouponCreateHandler(), 20, 1);
        // Coupon delete hook - notify SaaS
        \add_action('before_delete_post', new \ReviewX\Handlers\CouponDeleteHandler(), 10, 1);
        \add_action('deleted_comment', function ($comment_id, $comment) {
            if ($comment && $comment->comment_post_ID) {
                if (!ReviewService::shouldSkipDeletedCommentSync()) {
                    // 1. Sync deletion to SaaS
                    $reviewsApi = new ReviewsApi();
                    if ($comment->comment_parent > 0) {
                        // It's a reply
                        $wpUniqueId = Client::getUid() . '-' . $comment->comment_parent;
                        $reviewsApi->deleteCommentReply($wpUniqueId);
                    } else {
                        // It's a review
                        $wpUniqueId = Client::getUid() . '-' . $comment_id;
                        $reviewsApi->deleteReviewData($wpUniqueId);
                    }
                }
                // 2. Update average rating locally
                CptAverageRating::update_average_rating($comment->comment_post_ID);
                // 3. Sync updated post data to SaaS
                $post = \get_post($comment->comment_post_ID);
                if ($post) {
                    (new CptPostHandler())->__invoke($post->ID, $post, \true);
                }
                $cacheServices = new \ReviewX\Services\CacheServices();
                $cacheServices->removeCache();
                // The other places a deleted review shows: the product's own storefront copies, the
                // site-wide lists, and the cached pages that carry its star rating or embed reviews.
                // (Every other review write already goes through here; a delete did not.) Once per
                // post and request: emptying the trash would otherwise purge the same pages per comment.
                static $refreshed = [];
                $postId = (int) $comment->comment_post_ID;
                if (!isset($refreshed[$postId])) {
                    $refreshed[$postId] = \true;
                    (new ReviewService())->refreshPostReviewState($postId);
                }
            }
        }, 999, 2);
        /**
         * Rich Schema
         */
        if (!\is_admin()) {
            \add_action('wp_head', [CptRichSchemaHandler::class, 'addCustomRichSchema'], 10, 2);
            \add_action('woocommerce_structured_data_product', new WoocommerceRichSchemaHandler(), 10, 2);
        }
        /**
         * Woocommerce Comment status
         */
        // add_action('wp_set_comment_status', new WoocommerceCommentStatusChangeHandler(), 10, 2);
        \add_filter('bulk_actions-edit-comments', new CustomBulkActionsForReviewsHandler());
        \add_filter('handle_bulk_actions-edit-comments', new RegisterBulkActionsForReviewsHandler(), 10, 3);
        \add_action('admin_init', [new ReviewTrashScreenHandler(), 'maybeHandleEmptyTrash'], 15);
        \add_action('admin_head', [new ReviewTrashScreenHandler(), 'styleEmptyTrashButton']);
        \add_action('admin_footer', [new ReviewTrashScreenHandler(), 'printActionLoaderScript']);
        \add_action('woocommerce_settings_save_products', [new WoocommerceSettingsSaveHandler(), 'wooProductSaveHandler'], 10);
        /**
         * Woocommerce Edit Comment/Review
         */
        \add_action('edit_comment', new WooCommerceReviewEditForm(), 10, 2);
        /**
         * Woocommerce Template Modify
         */
        \add_filter('woocommerce_locate_template', new WoocommerceLocateTemplateHandler(), 10, 3);
        //Woocommerce Avatar
        \add_action('woocommerce_edit_account_form', new WcEditAccountForm(), 10);
        // add_action('woocommerce_save_account_details_errors', new WcAccountDetailsError(), 10, 1);
        \add_action('woocommerce_save_account_details', new WcAccountDetails(), 20, 1);
        \add_action('woocommerce_edit_account_form_tag', new WcAccountFormTag(), 20, 1);
        /*
         * Load Appearance -> Customize - ReviewX
         */
        // Appearance → Customize → ReviewX (per post type; see app/Appearance).
        \ReviewX\Appearance\Customizer::boot();
        \ReviewX\Appearance\Output::boot();
        \ReviewX\Appearance\ColorMode::boot();
        /*
         * Comment / Review Form Injection on Front-end
         */
        \add_action('init', [ReviewForm::class, 'post_type_support']);
        \add_filter('comments_template', [ReviewForm::class, 'comments_template_init'], \PHP_INT_MAX);
        // Load plugin textdomain removed - handled by WordPress.org
        // Defer localization until scripts are enqueued
        \add_action('init', [$this, 'schedulePendingReviewNoticeSummarySync'], 20);
        \add_action(CacheServices::PENDING_REVIEW_NOTICE_SYNC_HOOK, [$this, 'refreshPendingReviewNoticeSummarySync']);
        \add_action('admin_enqueue_scripts', [$this, 'localizeScripts'], 20);
        \add_action('admin_enqueue_scripts', [$this, 'enqueuePendingReviewNoticeScript'], 20);
        \add_action('wp_ajax_rvx_pending_review_summary', [$this, 'handlePendingReviewSummaryAjax']);
    }
    public function localizeScripts() : void
    {
        $pendingReviewNotice = $this->getPendingReviewNoticeConfig();
        $locals = [
            'rvx_localization_data_for_admin' => \ReviewX\Utilities\Helper::prepareLangArray(),
            'rvx_full_domain_name' => \ReviewX\Utilities\Helper::domainSupport(),
            'rvx_full_domain_api' => \ReviewX\Utilities\Helper::getRestAPIurl(),
            // Sent as X-WP-Nonce on every admin REST call (CSRF protection).
            'rvx_rest_nonce' => \wp_create_nonce('wp_rest'),
            'rvx_pending_review_notice' => $pendingReviewNotice,
            'rvx_capabilities' => (new \ReviewX\Utilities\SiteCapabilities())->toArray(),
            'rvx_storefront_preview' => ['url' => \ReviewX\Handlers\StorefrontPreviewHandler::url()],
            // ReviewX → Shortcodes configurator (live preview + post picker).
            'rvx_shortcode_preview' => ['url' => \ReviewX\Handlers\ShortcodePreviewHandler::url(), 'postsUrl' => \ReviewX\Handlers\ShortcodePreviewHandler::postsUrl(), 'postTypes' => \ReviewX\Handlers\ShortcodePreviewHandler::postTypes()],
            // ReviewX → Questions, its dashboard tile and its shortcodes.
            'rvx_questions' => ['enabled' => \ReviewX\Qa\Settings::active(), 'counts' => (object) \ReviewX\Qa\Counts::known(), 'types' => \ReviewX\Qa\Scope::labels(), 'paid' => \ReviewX\Qa\Settings::can('advanced')],
            // Lets the sync overlay skip its check on a site whose first sync the cloud
            // already confirmed (is_saas_sync), unless an export is running right now.
            'rvx_site_synced' => Client::getSync() && !(new DataSyncService())->isProductSyncPending(),
            // Set when this site runs on another domain than the one ReviewX Cloud has on
            // file: the admin apps then show the resync panel instead of their pages.
            'rvx_site_moved' => \ReviewX\Utilities\SiteMove::forScript(),
        ];
        // Admin only. The storefront bundle receives everything it needs through
        // each root's data-rvx-config (Form\StorefrontConfig), so no 20 KB of admin
        // translations is inlined into shop pages.
        \wp_localize_script('rvx_user_access_script', 'rvx_locals', $locals);
    }
    public function enqueuePendingReviewNoticeScript() : void
    {
        if (!\is_admin() || !$this->canAccessPendingReviewNotice()) {
            return;
        }
        \wp_enqueue_script('reviewx-admin-pending-review-notice', REVIEWX_URL . 'resources/js/reviewx-admin-pending-review-notice.js', [], REVIEWX_VERSION, \true);
        \wp_localize_script('reviewx-admin-pending-review-notice', 'reviewxPendingReviewNotice', $this->getPendingReviewNoticeConfig());
    }
    public function handlePendingReviewSummaryAjax() : void
    {
        if (!$this->canAccessPendingReviewNotice()) {
            \wp_send_json_error(['message' => \__('You are not allowed to access pending review summary.', 'reviewx')], 403);
        }
        \check_ajax_referer('reviewx_pending_review_notice');
        $summary = (new CacheServices())->pendingReviewNoticeSummary();
        \wp_send_json_success($summary);
    }
    private function getPendingReviewNoticeConfig() : array
    {
        $initialCount = 0;
        if ($this->canAccessPendingReviewNotice()) {
            $summary = (new CacheServices())->pendingReviewNoticeSummary();
            $initialCount = (int) ($summary['pending'] ?? 0);
        }
        return ['ajaxUrl' => \admin_url('admin-ajax.php'), 'nonce' => \wp_create_nonce('reviewx_pending_review_notice'), 'initialCount' => $initialCount, 'pollInterval' => (int) \apply_filters('reviewx_pending_review_notice_poll_interval', 15000)];
    }
    public function schedulePendingReviewNoticeSummarySync() : void
    {
        if (!Client::has()) {
            return;
        }
        if (!\wp_next_scheduled(CacheServices::PENDING_REVIEW_NOTICE_SYNC_HOOK)) {
            \wp_schedule_event(\time() + \HOUR_IN_SECONDS, 'hourly', CacheServices::PENDING_REVIEW_NOTICE_SYNC_HOOK);
        }
    }
    public function refreshPendingReviewNoticeSummarySync() : void
    {
        if (!Client::has()) {
            return;
        }
        (new CacheServices())->refreshPendingReviewNoticeSummary();
    }
    private function canAccessPendingReviewNotice() : bool
    {
        return Client::has() && (new CacheServices())->currentUserCanAccessReviewx();
    }
}
