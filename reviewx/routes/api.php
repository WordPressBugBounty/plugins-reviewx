<?php

namespace ReviewX;

\defined('ABSPATH') || exit;
use ReviewX\Rest\Middleware\AdminMiddleware;
use ReviewX\WPDrill\Facades\Route;
use ReviewX\Rest\Middleware\AuthMiddleware;
use ReviewX\Rest\Middleware\StorefrontNonceMiddleware;
use ReviewX\Rest\Controllers\UserController;
use ReviewX\Rest\Controllers\AuthController;
use ReviewX\Rest\Controllers\ReviewController;
use ReviewX\Rest\Controllers\SettingController;
use ReviewX\Rest\Controllers\CategoryController;
use ReviewX\Rest\Controllers\DiscountController;
use ReviewX\Rest\Controllers\DashboardController;
use ReviewX\Rest\Controllers\GoogleReviewController;
use ReviewX\Rest\Controllers\ImportExportController;
use ReviewX\Rest\Controllers\EmailTemplateController;
use ReviewX\Rest\Controllers\Products\ProductController;
use ReviewX\Rest\Controllers\StoreFrontReviewController;
use ReviewX\Rest\Controllers\CacheController;
use ReviewX\Rest\Controllers\AccessController;
use ReviewX\Rest\Controllers\DataSyncController;
use ReviewX\Rest\Controllers\LogController;
use ReviewX\Rest\Controllers\CptController;
use ReviewX\Rest\Controllers\PingController;
use ReviewX\Rest\Controllers\QuestionsAdminController;
use ReviewX\Rest\Controllers\QuestionsController;
use ReviewX\Rest\Controllers\ReachabilityController;
use ReviewX\Rest\Middleware\AuthSaasMiddleware;
Route::group(['prefix' => '/api/v1'], function () {
    /**
     * Site reachability. `challenge` is called by the SaaS before this site has
     * any credentials, so it is public — the single-use challenge authenticates
     * it. The admin-side `verify` trigger lives in the AdminMiddleware group.
     */
    Route::get('/reachability', [ReachabilityController::class, 'challenge']);
    /**
     * Frontend API — Storefront (Read-Only / Public)
     */
    Route::get('/storefront/(?P<product_id>[a-zA-Z0-9-]+)/reviews', [StoreFrontReviewController::class, 'getWidgetReviewsForProduct']);
    Route::get('/storefront/(?P<product_id>[a-zA-Z0-9-]+)/reviews/shortcode', [StoreFrontReviewController::class, 'getWidgetReviewsListShortcode']);
    Route::get('/storefront/(?P<product_id>[a-zA-Z0-9-]+)/insight', [StoreFrontReviewController::class, 'getWidgetInsight']);
    Route::get('/storefront/(?P<product_id>[a-zA-Z0-9-]+)/wp', [StoreFrontReviewController::class, 'wpLocalStorageData']);
    Route::get('/storefront/thanks/message', [StoreFrontReviewController::class, 'thanksMessage']);
    Route::get('/storefront/wp/settings', [StoreFrontReviewController::class, 'getLocalSettings']);
    Route::get('/storefront/session', [StoreFrontReviewController::class, 'session']);
    Route::get('/storefront/all/insight', [StoreFrontReviewController::class, 'getWidgetAllInsightForSite']);
});
/**
 * Storefront Write Endpoints — Protected by StorefrontNonceMiddleware.
 * Requires either a valid SaaS JWT token OR a logged-in WP user with REST nonce.
 */
Route::group(['prefix' => '/api/v1', 'middleware' => StorefrontNonceMiddleware::class], function () {
    Route::post('/storefront/reviews', [StoreFrontReviewController::class, 'saveWidgetReviewsForProduct']);
    // A review email's link to the product page: pre-fills the form for that order item.
    Route::get('/storefront/review-link', [\ReviewX\Rest\Controllers\ReviewLinkController::class, 'show']);
    Route::post('/storefront/request/review/email/attachments/items', [StoreFrontReviewController::class, 'requestReviewEmailAttachment']);
    Route::post('/storefront/reviews/(?P<uniq_id>[a-zA-Z0-9-]+)/preference', [StoreFrontReviewController::class, 'likeDislikePreference']);
    Route::post('/storefront/request/review/email/(?P<uid>[a-zA-Z0-9-]+)/store/items', [StoreFrontReviewController::class, 'reviewRequestStoreItem']);
    Route::post('/storefront/widgets/short/code/reviews', [StoreFrontReviewController::class, 'getSpecificReviewItem']);
    Route::post('/storefront/all/reviews/shortcode', [StoreFrontReviewController::class, 'getWidgetAllReviewsListForSite']);
    /**
     * Questions & answers. Reads are here too: a member's nonce decides what they may do.
     */
    Route::get('/storefront/questions', [QuestionsController::class, 'index']);
    Route::get('/storefront/questions/session', [QuestionsController::class, 'session']);
    Route::get('/storefront/questions/similar', [QuestionsController::class, 'similar']);
    Route::get('/storefront/questions/count', [QuestionsController::class, 'count']);
    Route::get('/storefront/questions/(?P<uid>qq-[a-zA-Z0-9_-]+)', [QuestionsController::class, 'show']);
    Route::post('/storefront/questions', [QuestionsController::class, 'ask']);
    Route::post('/storefront/questions/(?P<uid>qq-[a-zA-Z0-9_-]+)/replies', [QuestionsController::class, 'reply']);
    Route::post('/storefront/questions/(?P<uid>qq-[a-zA-Z0-9_-]+)/progress', [QuestionsController::class, 'progress']);
    Route::post('/storefront/questions/replies/(?P<uid>[a-zA-Z0-9_-]+)/vote', [QuestionsController::class, 'vote']);
    // Anonymous shopper applies a discount code to their own cart from an emailed link.
    Route::post('discount/wp/apply', [DiscountController::class, 'wpApplyCoupon']);
    //local WC apply
});
Route::group(['prefix' => '/api/v1', 'middleware' => AuthMiddleware::class], function () {
    /**
     * Reviews API
     */
    Route::get('/reviews', [ReviewController::class, 'index']);
    Route::get('/user/current/plan', [SettingController::class, 'userCurrentPlan']);
    Route::post('/reviews/create/manual', [ReviewController::class, 'store']);
    Route::get('/reviews/list', [ReviewController::class, 'reviewList']);
    Route::post('/reviews/bulk/trash', [ReviewController::class, 'reviewBulkTrash']);
    Route::put('/reviews/(?P<WpUniqueId>[a-zA-Z0-9-]+)/trash', [ReviewController::class, 'reviewMoveToTrash']);
    Route::delete('/reviews/empty/trash', [ReviewController::class, 'reviewEmptyTrash']);
    Route::delete('/reviews/empty/spam', [ReviewController::class, 'reviewEmptySpam']);
    Route::get('/reviews/duplicates', [ReviewController::class, 'duplicateReviewList']);
    Route::post('/reviews/duplicates/scan', [ReviewController::class, 'scanDuplicateReviews']);
    Route::post('/reviews/duplicates/remove', [ReviewController::class, 'removeDuplicateReviews']);
    Route::get('/reviews/orphans', [ReviewController::class, 'orphanReviewList']);
    Route::post('/reviews/orphans/scan', [ReviewController::class, 'scanOrphanReviews']);
    Route::post('/reviews/orphans/remove', [ReviewController::class, 'removeOrphanReviews']);
    Route::get('/reviews/(?P<wpUniqueId>[a-zA-Z0-9-]+)', [ReviewController::class, 'show']);
    Route::put('/reviews/(?P<wpUniqueId>[a-zA-Z0-9-]+)/update', [ReviewController::class, 'update']);
    Route::delete('/reviews/(?P<wpUniqueId>[a-zA-Z0-9-]+)/delete', [ReviewController::class, 'delete']);
    Route::put('/reviews/(?P<wpUniqueId>[a-zA-Z0-9-]+)/restore', [ReviewController::class, 'restoreReview']);
    Route::put('/reviews/(?P<wpUniqueId>[a-zA-Z0-9-]+)/verify', [ReviewController::class, 'verify']);
    Route::put('/reviews/(?P<wpUniqueId>[a-zA-Z0-9-]+)/visibility', [ReviewController::class, 'visibility']);
    Route::post('/reviews/(?P<wpUniqueId>[a-zA-Z0-9-]+)/send/update/request/email', [ReviewController::class, 'updateReqEmail']);
    Route::post('/reviews/bulk/status/update', [ReviewController::class, 'reviewBulkUpdate']);
    Route::post('/reviews/bulk/delete', [ReviewController::class, 'reviewBulkSoftDelete']);
    Route::post('/reviews/approve/all', [ReviewController::class, 'reviewApproveAll']);
    Route::get('/reviews/get/aggregation', [ReviewController::class, 'reviewAggregation']);
    Route::get('/wp/products', [ProductController::class, 'wpProducts']);
    Route::get('/products/selectable', [ProductController::class, 'selectable']);
    Route::put('/reviews/(?P<wpUniqueId>[a-zA-Z0-9-]+)/highlight', [ReviewController::class, 'highlight']);
    Route::post('bulk/restore/trash', [ReviewController::class, 'restoreTrashItem']);
    /**
     * Multi-Criteria
     */
    Route::get('reviews/list/multi/criteria', [ReviewController::class, 'reviewListMultiCriteria']);
    Route::post('/reviews/(?P<wpUniqueId>[a-zA-Z0-9-]+)/replies', [ReviewController::class, 'replies']);
    Route::put('/reviews/(?P<wpUniqueId>[a-zA-Z0-9-]+)/update/replies', [ReviewController::class, 'repliesUpdate']);
    Route::delete('/reviews/(?P<wpUniqueId>[a-zA-Z0-9-]+)/delete/reply', [ReviewController::class, 'replyDelete']);
    /**
     * Reviews API
     */
    Route::post('/reviews/create/ai', [ReviewController::class, 'aiReview']);
    Route::get('reviews/ai/count', [ReviewController::class, 'aiReviewCount']);
    /**
     * Reviews Import and Export
     */
    Route::get('/admin/import/history', [ImportExportController::class, 'importHistory']);
    Route::get('/admin/import/status', [ImportExportController::class, 'importStatus']);
    Route::post('/admin/import/supported/app/store', [ImportExportController::class, 'importSupportedAppStore']);
    Route::post('/reviews/import/store', [ImportExportController::class, 'importStore']);
    Route::post('/admin/import/rollback/(?P<uid>[a-zA-Z0-9-]+)', [ImportExportController::class, 'importRollback']);
    Route::get('/reviews/exports/history', [ImportExportController::class, 'exportHistory']);
    Route::post('/reviews/exports/generate/csv', [ImportExportController::class, 'exportCsv']);
    /**
     * Dashboard insight reviews
     */
    Route::get('/insight/reviews', [DashboardController::class, 'insight']);
    Route::get('/insight/review/request/email', [DashboardController::class, 'requestEmail']);
    Route::get('/insight/reviewx/user', [DashboardController::class, 'requestUserData']);
    Route::get('/dashboard/chart', [DashboardController::class, 'chart']);
    // Orders list for the Review Reminder "Orders" tab (proxied to SaaS)
    Route::get('/orders', [DashboardController::class, 'orders']);
    /**
     * Questions & answers (ReviewX > Questions)
     */
    Route::get('/questions', [QuestionsAdminController::class, 'index']);
    Route::post('/questions', [QuestionsAdminController::class, 'store']);
    Route::get('/questions/counts', [QuestionsAdminController::class, 'counts']);
    Route::get('/questions/stats', [QuestionsAdminController::class, 'stats']);
    Route::get('/questions/settings', [QuestionsAdminController::class, 'settings']);
    Route::post('/questions/settings', [QuestionsAdminController::class, 'saveSettings']);
    Route::get('/questions/export', [QuestionsAdminController::class, 'export']);
    Route::post('/questions/import', [QuestionsAdminController::class, 'import']);
    Route::post('/questions/actions', [QuestionsAdminController::class, 'act']);
    Route::post('/questions/replies/actions', [QuestionsAdminController::class, 'actOnReplies']);
    Route::put('/questions/replies/(?P<uid>[a-zA-Z0-9_-]+)', [QuestionsAdminController::class, 'updateReply']);
    Route::get('/questions/(?P<uid>qq-[a-zA-Z0-9_-]+)', [QuestionsAdminController::class, 'show']);
    Route::put('/questions/(?P<uid>qq-[a-zA-Z0-9_-]+)', [QuestionsAdminController::class, 'update']);
    Route::post('/questions/(?P<uid>qq-[a-zA-Z0-9_-]+)/replies', [QuestionsAdminController::class, 'reply']);
    Route::post('/questions/(?P<uid>qq-[a-zA-Z0-9_-]+)/best-answer', [QuestionsAdminController::class, 'bestAnswer']);
    /**
     * Review Settings
     */
    Route::get('/reviews/settings/get', [SettingController::class, 'getApiReviewSettings']);
    Route::post('/reviews/settings/save', [SettingController::class, 'saveApiReviewSettings']);
    /**
     * Widget Settings
     */
    Route::get('/settings/widget/get', [SettingController::class, 'getAPiWidgetSettings']);
    Route::get('/settings/capabilities', [SettingController::class, 'capabilities']);
    Route::post('/settings/widget/save', [SettingController::class, 'saveApiWidgetSettings']);
    /**
     * General Settings
     */
    Route::get('/settings/general/get', [SettingController::class, 'getApiGeneralSettings']);
    Route::post('/settings/general/save', [SettingController::class, 'saveApiGeneralSettings']);
    /**
     * Security Settings
     */
    Route::get('/settings/security/get', [SettingController::class, 'getApiSecuritySettings']);
    Route::post('/settings/security/save', [SettingController::class, 'saveApiSecuritySettings']);
    /**
     * Custom SMTP Settings (own provider). Proxied to SaaS; emails stay tracked.
     */
    Route::get('/settings/smtp/get', [SettingController::class, 'getSmtpSettings']);
    Route::post('/settings/smtp/save', [SettingController::class, 'saveSmtpSettings']);
    Route::post('/settings/smtp/test', [SettingController::class, 'testSmtpSettings']);
    /**
     * WooCommerce Product Settings
     */
    Route::get('/woo/review/rating/verification/label', [SettingController::class, 'wooCommerceVerificationRating']);
    Route::post('/woo/review/rating/verification/change', [SettingController::class, 'wooCommerceVerificationRatingUpdate']);
    Route::get('/woo/review/rating/verification/required', [SettingController::class, 'wooVerificationRatingRequired']);
    Route::post('/woo/review/rating/verification/required/update', [SettingController::class, 'wooVerificationRating']);
    /**
     * Customer
     */
    Route::get('users', [UserController::class, 'getUser']);
    Route::get('customer/selectable', [UserController::class, 'selectable']);
    /**
     * Category
     */
    Route::get('category/selectable', [CategoryController::class, 'selectable']);
    Route::get('categories', [CategoryController::class, 'getCategory']);
    Route::get('category/all', [CategoryController::class, 'getCategoryAll']);
    Route::post('category/store', [CategoryController::class, 'storeCategory']);
    /**
     * Email Template
     */
    Route::get('email/templates', [EmailTemplateController::class, 'index']);
    Route::post('email/templates', [EmailTemplateController::class, 'store']);
    Route::get('email/templates/(?P<id>[a-zA-Z0-9-]+)', [EmailTemplateController::class, 'show']);
    Route::post('email/templates/(?P<id>[a-zA-Z0-9-]+)', [EmailTemplateController::class, 'update']);
    Route::post('email/templates', [EmailTemplateController::class, 'trash']);
    /**
     * Review Request Email Template
     */
    Route::get('review/request/emails', [EmailTemplateController::class, 'mailRequest']);
    Route::get('review/email/contents', [EmailTemplateController::class, 'mailContents']);
    Route::post('review/email/request/contents', [EmailTemplateController::class, 'saveEmailRequest']);
    Route::post('review/email/followup/contents', [EmailTemplateController::class, 'followup']);
    Route::post('review/email/photo/contents', [EmailTemplateController::class, 'photoReview']);
    Route::post('review/email/thankyou/contents', [EmailTemplateController::class, 'thankYouReview']);
    Route::post('review/email/send/test', [EmailTemplateController::class, 'testMail']);
    Route::post('orders/(?P<wp_unique_id>[a-zA-Z0-9-]+)/send-review-email', [EmailTemplateController::class, 'sendReviewEmailForOrder']);
    Route::post('/review/request/email/mark/done/(?P<uid>[a-zA-Z0-9-]+)', [EmailTemplateController::class, 'markAsDone']);
    Route::post('/review/request/email/bulk/mark/done', [EmailTemplateController::class, 'bulkMarkAsDone']);
    Route::post('/review/request/email/cancel/(?P<uid>[a-zA-Z0-9-]+)', [EmailTemplateController::class, 'requestEmailCancel']);
    Route::post('/review/request/email/send/(?P<uid>[a-zA-Z0-9-]+)', [EmailTemplateController::class, 'requestEmailSend']);
    Route::post('/review/request/email/resend/(?P<uid>[a-zA-Z0-9-]+)', [EmailTemplateController::class, 'requestEmailResend']);
    Route::post('/review/request/email/retry/(?P<uid>[a-zA-Z0-9-]+)', [EmailTemplateController::class, 'requestEmailRetry']);
    Route::post('/review/request/email/unsubscribe', [EmailTemplateController::class, 'requestEmailUnsubscribe']);
    // Allow authenticated WP users (admins/shop managers) to read/save review reminder settings
    Route::get('review/request/settings', [EmailTemplateController::class, 'reviewRequestSettings']);
    Route::post('review/request/settings', [EmailTemplateController::class, 'allReminderSettings']);
    Route::get('review/request/email-quota', [EmailTemplateController::class, 'emailQuota']);
    /**
     * Coupon
     */
    Route::get('discount', [DiscountController::class, 'getDiscount']);
    //form saas
    Route::get('discount/coupon-codes', [DiscountController::class, 'couponCodes']);
    //from saas cache
    Route::post('discount/coupon-codes/delete', [DiscountController::class, 'couponCodesDelete']);
    //local + saas
    Route::get('discount/settings', [DiscountController::class, 'discountSetting']);
    //form saas
    Route::post('discount/wp/create', [DiscountController::class, 'wpDiscountCreate']);
    //local
    Route::post('discount/settings', [DiscountController::class, 'discountSettingsSave']);
    //form saas
    Route::post('discount', [DiscountController::class, 'saveDiscount']);
    //form saas
    Route::get('discount/template', [DiscountController::class, 'discountTemplateGet']);
    //form saas
    Route::post('discount/template', [DiscountController::class, 'discountTemplatePost']);
    //form saas
    Route::post('discount/message', [DiscountController::class, 'discountMessage']);
    //form saas
    Route::get('discount/emails', [DiscountController::class, 'discountEmails']);
    //proxy to saas
    Route::post('discount/manual-send', [DiscountController::class, 'manualSendDiscountEmail']);
    //proxy to saas
    /**
     * CPT
     */
    Route::get('custom/get', [CptController::class, 'cptGet']);
    Route::post('custom/store', [CptController::class, 'cptStore']);
    Route::post('custom/(?P<uid>[a-zA-Z0-9-]+)/update', [CptController::class, 'cptUpdate']);
    Route::post('custom/(?P<uid>[a-zA-Z0-9-]+)/delete', [CptController::class, 'cptDelete']);
    Route::post('custom/product/status', [CptController::class, 'productStatusChange']);
    Route::post('custom/(?P<uid>[a-zA-Z0-9-]+)/status', [CptController::class, 'cptStatusChange']);
    // WordPress custom post show this route
    Route::get('custom/wp/get', [CptController::class, 'customPostTypes']);
    /**
     * Google Review
     */
    Route::get('google/review/get', [GoogleReviewController::class, 'googleReviewGet']);
    Route::post('google/place/key/store', [GoogleReviewController::class, 'googleReviewKey']);
    Route::post('google/place/setting/store', [GoogleReviewController::class, 'googleReviewSetting']);
    Route::get('google/settings/placeapi/get', [GoogleReviewController::class, 'googleReviewPlaceApi']);
    Route::post('storefront/google/recaptcha/verify', [GoogleReviewController::class, 'googleRecaptchaVerify']);
    /**
     * Google Rich Schema
     */
    Route::post('google/rich/schma', [GoogleReviewController::class, 'googleRichSchma']);
    /**
     * Data / CPT Sync
     */
    Route::get('/data/sync', [DataSyncController::class, 'dataSync']);
    Route::get('/sync/status', [DataSyncController::class, 'syncStatus']);
    Route::get('/sync/log', [DataSyncController::class, 'syncLog']);
    Route::post('/sync/run', [DataSyncController::class, 'syncRun']);
    Route::post('/sync/notice/dismiss', [DataSyncController::class, 'dismissSyncNotice']);
    Route::post('/sync/log/clear', [DataSyncController::class, 'clearSyncLog']);
    Route::get('/site/sync/status', [SettingController::class, 'dataSyncStatus']);
    Route::get('/backend/(?P<product_id>[a-zA-Z0-9-]+)/reviews', [ReviewController::class, 'getSingleProductAllReviews']);
    /**
     * Cache Management
     */
    Route::post('/cache/all/clear', [CacheController::class, 'clearAllCache']);
    Route::get('/cache/diagnostics', [CacheController::class, 'diagnostics']);
    Route::post('/cache/admin/clear', [CacheController::class, 'clearAdminCache']);
    Route::post('/cache/product/clear', [CacheController::class, 'clearProductCache']);
    Route::post('/cache/shortcode/clear', [CacheController::class, 'clearShortcodeCache']);
});
Route::group(['prefix' => '/api/v1', 'middleware' => AuthSaasMiddleware::class], function () {
    Route::get('/synced/data', [DataSyncController::class, 'syncedData']);
    Route::post('/admin/access/control', [AccessController::class, 'adminAccess']);
    Route::post('/reviews/bulk/ten/response', [ReviewController::class, 'bulkTenReviews']);
    Route::post('/reviews/bulk/action/product/meta', [ReviewController::class, 'bulkActionProductMeta']);
    Route::post('/reviews/import/rollback', [ImportExportController::class, 'rollbackReviews']);
    /**
     * Review mutations made in the SaaS dashboard, applied to this site so WordPress (which
     * the data sync treats as the source of truth) does not revert them on the next sync.
     */
    Route::post('/reviews/saas/apply', [ReviewController::class, 'applyFromSaas']);
    /**
     * Settings sync from SaaS
     */
    Route::post('/user/plan/access', [SettingController::class, 'userSettingsAccess']);
    // Questions changed outside WordPress (emailed link, portal, admin panel).
    Route::post('/qa/changed', [QuestionsController::class, 'changed']);
    // Questions moving here from the owner's earlier store: map its post ids to this store's.
    Route::post('/qa/transfer/map', [QuestionsController::class, 'mapPosts']);
    Route::post('/site/all/settings', [SettingController::class, 'allSettingsSave']);
    Route::post('data/sync/complete', [DataSyncController::class, 'dataSynComplete']);
    Route::post('data/sync/report', [DataSyncController::class, 'dataSyncReport']);
    Route::post('data/sync/nudge', [DataSyncController::class, 'syncNudge']);
    Route::post('reviews/single/action/product/meta', [StoreFrontReviewController::class, 'singleActionProductMata']);
    Route::post('/setting/meta', [StoreFrontReviewController::class, 'settingMeta']);
    // Pushed by the cloud only; it never carries an admin cookie, so it needs the site token.
    Route::post('/reviews/product/aggregation/meta', [ReviewController::class, 'aggregationMeta']);
    /**
     * Remove/Update table and user/site information
     */
    Route::post('/user/credentials/remove', [SettingController::class, 'removeCredentials']);
    Route::post('/user/credentials/update', [SettingController::class, 'updateSiteData']);
    /**
     * Plugin meta data gather
     */
    Route::get('/ping', [PingController::class, 'ping']);
});
Route::group(['prefix' => '/api/v1', 'middleware' => AdminMiddleware::class], function () {
    /**
     * Onboarding: connect this site to a ReviewX account. Administrators only.
     * These were public, which let anyone bind a store to their own account and
     * receive its customers, orders and reviews through the next sync.
     */
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/login/key', [AuthController::class, 'license_key']);
    Route::post('/forget/password', [AuthController::class, 'forgetPassword']);
    Route::post('/reset/password', [AuthController::class, 'resetPassword']);
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/reachability/verify', [ReachabilityController::class, 'verify']);
    Route::get('/migration/prompt', [AuthController::class, 'migrationPrompt']);
    Route::get('/reviewx/error/log/', [LogController::class, 'rvxRecentLog']);
    Route::get('/append/json/', [LogController::class, 'appendJsonSync']);
    Route::get('/data/manual/sync', [DataSyncController::class, 'dataManualSync']);
    // A site that moved to another domain: resync it there, or disconnect a staging copy.
    Route::post('/site/moved/resync', [\ReviewX\Rest\Controllers\SiteMoveController::class, 'resync']);
    Route::post('/site/moved/disconnect', [\ReviewX\Rest\Controllers\SiteMoveController::class, 'disconnect']);
});
