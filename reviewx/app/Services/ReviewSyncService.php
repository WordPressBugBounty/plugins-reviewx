<?php

namespace ReviewX\Services;

\defined("ABSPATH") || exit;
use ReviewX\Handlers\MigrationRollback\MigrationPrompt;
use ReviewX\Handlers\MigrationRollback\ReviewXChecker;
use ReviewX\Utilities\Helper;
use ReviewX\Sync\Payload\ReviewPayload;
use ReviewX\Utilities\Auth\Client;
use ReviewX\WPDrill\Facades\DB;
use ReviewX\Services\ReviewService;
class ReviewSyncService extends \ReviewX\Services\Service
{
    protected $reviewMetaTitle;
    protected $reviewRelationId;
    protected $reviewids;
    protected $reviewMetaRating;
    protected $reviewMetaVerified;
    protected $reviewMetaAttachmentsAll;
    protected $reviewMetaRecommended;
    protected $reviewMetaAnonymous;
    protected $reviewMultiCriteriasRating;
    protected $reviewTrashStatus;
    protected $reviewTrashTime;
    protected $reviewMetaOrder;
    protected $reviewMetaOrderItem;
    // order id => the order customer's wp_unique_id (see orderIdentity()).
    protected array $orderIdentity = [];
    protected $criteria;
    protected $procesedReviews;
    protected $commentReplyRelation;
    protected $reviewMetaIdsSeen;
    protected $reviewMetaTitleV2;
    protected $reviewMetaCommentTitleV2;
    protected $reviewMetaTitleV1;
    protected $reviewMetaAttachmentsV2;
    protected $reviewMetaAttachmentsV1;
    protected $reviewMetaRecommendedV2;
    protected $reviewMetaRecommendedV1;
    protected $reviewMetaAnonymousV2;
    protected $reviewMetaAnonymousV1;
    protected $reviewMetaCriteriaV2;
    protected $reviewMetaCriteriaV1;
    protected $reviewMetaCriteriaWC;
    /** Overall rating carried by 1.x `reviewx_rating` when it holds a single number. */
    protected $reviewMetaRatingV1;
    /** Lazily built map of legacy criterion identifiers to the a-j slots ReviewX uses now. */
    private ?array $legacyCriteriaSlots = null;
    protected ReviewService $reviewService;
    protected MigrationPrompt $migrationData;
    public function __construct()
    {
        $this->reviewService = new ReviewService();
        $this->migrationData = new MigrationPrompt();
        if (ReviewXChecker::isReviewXExists() && !ReviewXChecker::isReviewXSaasExists()) {
            $this->criteria = \get_option('_rx_option_review_criteria') ?? [];
        } elseif (ReviewXChecker::isReviewXSaasExists()) {
            $this->criteria = (new \ReviewX\Services\SettingService())->getReviewSettings('product')['reviews']['multicriteria']["criterias"] ?? [];
        } else {
            $this->criteria = [];
        }
    }
    public function getCriteria()
    {
        return $this->criteria;
    }
    public function processReviewForSync(&$buffer, $post_type) : int
    {
        return $this->syncReview($buffer, $post_type);
    }
    public function syncReview(&$buffer, $post_type) : int
    {
        $this->procesedReviews = [];
        $this->reviewids = [];
        $this->reviewRelationId = [];
        $reviewCount = 0;
        //WC Reviews / CPT Reviews
        $review_type = $post_type === 'product' ? ['review'] : ['comment'];
        DB::table('comments')->join('posts', 'posts.ID', '=', 'comments.comment_post_ID')->where('posts.post_type', $post_type)->where('comment_parent', '=', 0)->whereIn('comment_type', $review_type)->whereIn('comment_approved', ['0', '1', 'spam', 'trash'])->orderBy('comments.comment_ID')->chunk(100, function ($comments) use(&$buffer, &$reviewCount, $post_type) {
            $commentIds = [];
            foreach ($comments as $comment) {
                $commentIds[] = (int) $comment->comment_ID;
            }
            $this->syncReviewMata($commentIds);
            $this->loadCommentReplyRelation($commentIds);
            foreach ($comments as $comment) {
                $this->procesedReviews = $this->processReview($comment);
                if (Helper::appendToJsonl($buffer, $this->procesedReviews)) {
                    $reviewCount++;
                }
            }
        });
        // Review sync count is returned to the caller.
        return $reviewCount;
    }
    /**
     * One review in the sync payload shape (live sync).
     *
     * Deliberately the same code path as the bulk export, so a review written
     * by ReviewX 1.x (meta keys `reviewx_*`) and one written by the current
     * plugin (`rvx_*`) are read the same way live as they are in a full sync.
     */
    public function singleReview(int $commentId) : ?array
    {
        $comment = \get_comment($commentId);
        if (!$comment || (int) $comment->comment_parent !== 0) {
            return null;
        }
        $this->syncReviewMata([$commentId]);
        $this->loadCommentReplyRelation([$commentId]);
        return $this->processReview($comment);
    }
    public function syncReviewsByIds(&$buffer, array $commentIds) : int
    {
        $commentIds = \array_values(\array_unique(\array_filter(\array_map('intval', $commentIds))));
        if (empty($commentIds)) {
            return 0;
        }
        $this->procesedReviews = [];
        $this->reviewids = [];
        $this->reviewRelationId = [];
        $reviewCount = 0;
        $this->syncReviewMata($commentIds);
        $this->loadCommentReplyRelation($commentIds);
        DB::table('comments')->join('posts', 'posts.ID', '=', 'comments.comment_post_ID')->whereIn('comments.comment_ID', $commentIds)->where('comment_parent', '=', 0)->orderBy('comments.comment_ID')->chunk(100, function ($comments) use(&$buffer, &$reviewCount) {
            foreach ($comments as $comment) {
                $this->procesedReviews = $this->processReview($comment);
                if (Helper::appendToJsonl($buffer, $this->procesedReviews)) {
                    $reviewCount++;
                }
            }
        });
        return $reviewCount;
    }
    /**
     * Who wrote the review. A review saved from the admin, by an import, or by another plugin for a
     * signed-in user can have an empty author name and e-mail on the comment itself while its user
     * account has both; WordPress shows the account's details, so the cloud gets them too instead
     * of nothing.
     *
     * @return array{email: ?string, name: ?string}
     */
    private function reviewAuthor($comment) : array
    {
        $email = (string) ($comment->comment_author_email ?? '');
        $name = (string) ($comment->comment_author ?? '');
        $userId = (int) ($comment->user_id ?? 0);
        if (($email === '' || $name === '') && $userId > 0) {
            $user = \get_userdata($userId);
            if ($user) {
                $email = $email !== '' ? $email : (string) ($user->user_email ?? '');
                $name = $name !== '' ? $name : (string) ($user->display_name ?? '');
            }
        }
        return ['email' => $email !== '' ? $email : null, 'name' => $name !== '' ? $name : null];
    }
    public function processReview($comment) : array
    {
        $reply = null;
        $repliedAt = null;
        if (!empty($this->commentReplyRelation[$comment->comment_ID]) && \is_array($this->commentReplyRelation[$comment->comment_ID])) {
            $replyData = $this->commentReplyRelation[$comment->comment_ID][0] ?? null;
            $reply = \is_array($replyData) ? $replyData['reply'] ?? null : null;
            $repliedAt = \is_array($replyData) ? $replyData['replied_at'] ?? null : null;
        }
        $trashed_at = null;
        if ($comment->comment_approved === 'trash') {
            $status = $this->getTrashedCommentStatus((int) $comment->comment_ID);
            $trashed_at = $this->reviewTrashTime[$comment->comment_ID] ?? null;
            // unix timestamp (_wp_trash_meta_time)
        } else {
            $status = $this->getCommentStatus($comment);
        }
        $author = $this->reviewAuthor($comment);
        return ReviewPayload::build([
            'wp_id' => (int) $comment->comment_ID,
            'wp_post_id' => (int) $comment->comment_post_ID,
            'rating' => $this->reviewMetaRating[$comment->comment_ID] ?? 0,
            'reviewer_email' => $author['email'],
            'reviewer_name' => $author['name'],
            // Native WP/Woo review submission runs kses on comment data, storing chars like
            // & ' " < > as HTML entities. SaaS escapes on display, so syncing the entities
            // verbatim double-escaped them (&amp;#039; shown to users). Decode before sync.
            'title' => $this->reviewMetaTitle[$comment->comment_ID] ?? null,
            'feedback' => $comment->comment_content ?? null,
            'verified' => !empty($this->reviewMetaVerified[$comment->comment_ID]),
            'attachments' => $this->reviewMetaAttachmentsAll[$comment->comment_ID] ?? [],
            'is_recommended' => !empty($this->reviewMetaRecommended[$comment->comment_ID]),
            'is_anonymous' => !empty($this->reviewMetaAnonymous[$comment->comment_ID]),
            'status' => $status,
            'reply' => $reply,
            'replied_at' => $repliedAt,
            'trashed_at' => $trashed_at,
            'created_at' => $comment->comment_date_gmt ?: $comment->comment_date,
            'customer_id' => $this->getReviewCustomerId($comment),
            'order_wp_unique_id' => isset($this->reviewMetaOrder[$comment->comment_ID]) ? Client::getUid() . '-' . $this->reviewMetaOrder[$comment->comment_ID] : null,
            // Stored with the site uid of the day; after a move to a new domain (new uid) it must
            // point at this site's order items.
            'order_item_wp_unique_id' => \ReviewX\Sync\Payload\Line::rebaseUniqueId($this->reviewMetaOrderItem[$comment->comment_ID] ?? null),
            'ip' => $comment->comment_author_IP ?? null,
            // Resolved here, not in the cloud: a bulk sync would otherwise make one
            // outbound geolocation request per review.
            'country_code' => \ReviewX\Utilities\Geo::countryCode($comment->comment_author_IP ?? null, ['order_id' => (int) ($this->reviewMetaOrder[$comment->comment_ID] ?? 0), 'user_id' => (int) ($comment->user_id ?? 0), 'email' => (string) ($comment->comment_author_email ?? '')]),
            'criterias' => $this->reviewMultiCriteriasRating[$comment->comment_ID] ?? null,
        ]);
    }
    /**
     * The order's customer as the cloud knows it, same rule as OrderPayload: the account when
     * the order has one, else the billing email (guest).
     */
    private static function orderIdentity(int $orderId) : ?string
    {
        if ($orderId <= 0 || !\function_exists('wc_get_order')) {
            return null;
        }
        $order = \wc_get_order($orderId);
        if (!$order instanceof \WC_Order) {
            return null;
        }
        $userId = (int) $order->get_customer_id();
        if ($userId > 0) {
            return \ReviewX\Sync\Payload\Line::uniqueId($userId);
        }
        $email = (string) $order->get_billing_email();
        return $email !== '' ? \ReviewX\Sync\Payload\Line::guestUniqueId($email) : null;
    }
    private function getReviewCustomerId($comment) : ?string
    {
        $orderId = $this->reviewMetaOrder[$comment->comment_ID] ?? null;
        // If we have an order ID, resolve the order's customer to the same identity the
        // customer records are synced with: user_id for registered, md5(email) for guests.
        if ($orderId && isset($this->orderIdentity[(int) $orderId])) {
            return $this->orderIdentity[(int) $orderId];
        }
        // Fallback to comment user_id, but only if it's not likely to be an admin
        if ($comment->user_id) {
            // For now, we'll trust user_id if no order is linked.
            return Client::getUid() . '-' . $comment->user_id;
        }
        // Guest reviewer (no WP user): use the same deterministic md5(email) identity that
        // guest customer records are synced with, so the review still links to a customer.
        if (!empty($comment->comment_author_email)) {
            return Client::getUid() . '-' . \md5(\strtolower($comment->comment_author_email));
        }
        return null;
    }
    public function syncReviewMata(array $commentIds = []) : void
    {
        $this->resetReviewMetaState();
        $query = DB::table('commentmeta')->whereIn('meta_key', [
            'rvx_review_version',
            'rvx_title',
            'rvx_comment_title',
            'reviewx_title',
            'verified',
            'rating',
            'rvx_criterias',
            'reviewx_rating',
            'rvx_attachments',
            'reviewx_attachments',
            'reviewx_video_url',
            'is_recommended',
            'reviewx_recommended',
            'is_anonymous',
            'reviewx_anonymous',
            '_wp_trash_meta_status',
            '_wp_trash_meta_time',
            // The order a review was written for: `rvx_order` from the ReviewX 2.x/3.x forms
            // (My Account, request email), `reviewx_order` from ReviewX 1.x.
            'rvx_order',
            'reviewx_order',
            'rvx_comment_order_item',
        ]);
        if (!empty($commentIds)) {
            $query->whereIn('comment_id', $commentIds);
        }
        // chunk() pages with LIMIT/OFFSET and adds no order. Without one, MySQL returned
        // some meta rows on two pages and never returned others, so a verified review
        // (or its rating, title...) reached the Cloud without that value on every sync.
        $query->orderBy('meta_id')->chunk(100, function ($allCommentMeta) {
            $orderIds = [];
            foreach ($allCommentMeta as $commentMeta) {
                $commentId = $commentMeta->comment_id;
                $this->reviewMetaIdsSeen[$commentId] = \true;
                // Only `reviewx_order` used to be read, so reviews from the current forms were
                // synced without their order. `rvx_order` wins when a review has both.
                if (($commentMeta->meta_key === 'rvx_order' || $commentMeta->meta_key === 'reviewx_order' && !isset($this->reviewMetaOrder[$commentId])) && (int) $commentMeta->meta_value > 0) {
                    $this->reviewMetaOrder[$commentId] = (int) $commentMeta->meta_value;
                    $orderIds[] = (int) $commentMeta->meta_value;
                }
                if ($commentMeta->meta_key === 'rvx_comment_order_item') {
                    $this->reviewMetaOrderItem[$commentId] = $commentMeta->meta_value;
                }
                // Process each meta_key
                if ($commentMeta->meta_key === 'rvx_title') {
                    $this->reviewMetaTitleV2[$commentId] = $commentMeta->meta_value;
                }
                if ($commentMeta->meta_key === 'rvx_comment_title') {
                    $this->reviewMetaCommentTitleV2[$commentId] = $commentMeta->meta_value;
                }
                if ($commentMeta->meta_key === 'reviewx_title') {
                    $this->reviewMetaTitleV1[$commentId] = $commentMeta->meta_value;
                }
                if ($commentMeta->meta_key === 'verified') {
                    $this->reviewMetaVerified[$commentId] = $this->parseBooleanMetaValue($commentMeta->meta_value);
                }
                if ($commentMeta->meta_key === 'rating') {
                    $this->reviewMetaRating[$commentId] = $commentMeta->meta_value;
                    if (!ReviewXChecker::isReviewXExists() && !ReviewXChecker::isReviewXSaasExists()) {
                        $criteria = $this->criteriaMappingWC($commentId, $commentMeta->meta_value);
                        if ($this->criteriaHasUsableData($criteria)) {
                            $this->reviewMetaCriteriaWC[$commentId] = $criteria;
                        }
                    }
                }
                if ($commentMeta->meta_key === 'rvx_criterias') {
                    $criteria = $this->criteriaMappingV2($commentId, $commentMeta->meta_value);
                    if ($this->criteriaHasUsableData($criteria)) {
                        $this->reviewMetaCriteriaV2[$commentId] = $criteria;
                    }
                }
                if ($commentMeta->meta_key === 'rvx_attachments') {
                    $this->reviewMetaAttachmentsV2[$commentId] = $this->mergeAttachmentSets($this->reviewMetaAttachmentsV2[$commentId] ?? [], $this->attachmentsV2($commentId, $commentMeta->meta_value));
                }
                if ($commentMeta->meta_key === 'reviewx_rating') {
                    // ReviewX 1.x wrote either a per-criterion map or, with multi-criteria
                    // switched off, a single overall number. Both must survive the migration.
                    $legacy = $this->decodeMetaValue($commentMeta->meta_value);
                    if (\is_numeric($legacy)) {
                        $this->reviewMetaRatingV1[$commentId] = (float) $legacy;
                    } else {
                        $criteria = $this->criteriaMappingV1($commentId, $commentMeta->meta_value);
                        if ($this->criteriaHasUsableData($criteria)) {
                            $this->reviewMetaCriteriaV1[$commentId] = $criteria;
                        }
                    }
                }
                if (\in_array($commentMeta->meta_key, ['reviewx_attachments', 'reviewx_video_url'], \true)) {
                    $metaData = ['reviewx_attachments' => $commentMeta->meta_key === 'reviewx_attachments' ? $commentMeta->meta_value : null, 'reviewx_video_url' => $commentMeta->meta_key === 'reviewx_video_url' ? $commentMeta->meta_value : null];
                    $this->reviewMetaAttachmentsV1[$commentId] = $this->mergeAttachmentSets($this->reviewMetaAttachmentsV1[$commentId] ?? [], $this->attachmentsV1($commentId, $metaData));
                }
                if ($commentMeta->meta_key === 'is_recommended') {
                    $this->reviewMetaRecommendedV2[$commentId] = $this->parseBooleanMetaValue($commentMeta->meta_value);
                }
                if ($commentMeta->meta_key === 'reviewx_recommended') {
                    $this->reviewMetaRecommendedV1[$commentId] = $this->parseBooleanMetaValue($commentMeta->meta_value);
                }
                if ($commentMeta->meta_key === 'is_anonymous') {
                    $this->reviewMetaAnonymousV2[$commentId] = $this->parseBooleanMetaValue($commentMeta->meta_value);
                }
                if ($commentMeta->meta_key === 'reviewx_anonymous') {
                    $this->reviewMetaAnonymousV1[$commentId] = $this->parseBooleanMetaValue($commentMeta->meta_value);
                }
                if ($commentMeta->meta_key === '_wp_trash_meta_status') {
                    $this->reviewTrashStatus[$commentId] = $commentMeta->meta_value;
                }
                if ($commentMeta->meta_key === '_wp_trash_meta_time') {
                    $this->reviewTrashTime[$commentId] = $commentMeta->meta_value;
                }
            }
            // The customer of each linked order, keyed the way customers are synced
            // (user id, or md5 of the email for guests). Read from the order itself:
            // WooCommerce Analytics tables (wc_order_stats) are missing or empty when
            // Analytics is off, which used to abort the whole reviews export.
            foreach (\array_unique($orderIds) as $orderId) {
                if (isset($this->orderIdentity[(int) $orderId])) {
                    continue;
                }
                $identity = self::orderIdentity((int) $orderId);
                if ($identity !== null) {
                    $this->orderIdentity[(int) $orderId] = $identity;
                }
            }
        });
        $this->resolveCollectedReviewMeta();
    }
    private function resetReviewMetaState() : void
    {
        $this->reviewMetaTitle = [];
        $this->reviewMetaRating = [];
        $this->reviewMetaVerified = [];
        $this->reviewMetaAttachmentsAll = [];
        $this->reviewMetaRecommended = [];
        $this->reviewMetaAnonymous = [];
        $this->reviewMultiCriteriasRating = [];
        $this->reviewTrashStatus = [];
        $this->reviewTrashTime = [];
        $this->reviewMetaOrder = [];
        $this->reviewMetaOrderItem = [];
        $this->orderIdentity = [];
        $this->reviewMetaIdsSeen = [];
        $this->reviewMetaTitleV2 = [];
        $this->reviewMetaCommentTitleV2 = [];
        $this->reviewMetaTitleV1 = [];
        $this->reviewMetaAttachmentsV2 = [];
        $this->reviewMetaAttachmentsV1 = [];
        $this->reviewMetaRecommendedV2 = [];
        $this->reviewMetaRecommendedV1 = [];
        $this->reviewMetaAnonymousV2 = [];
        $this->reviewMetaAnonymousV1 = [];
        $this->reviewMetaCriteriaV2 = [];
        $this->reviewMetaCriteriaV1 = [];
        $this->reviewMetaCriteriaWC = [];
        $this->reviewMetaRatingV1 = [];
    }
    private function resolveCollectedReviewMeta() : void
    {
        foreach (\array_keys($this->reviewMetaIdsSeen ?? []) as $commentId) {
            $resolvedTitle = $this->firstUsableText([$this->reviewMetaTitleV2[$commentId] ?? null, $this->reviewMetaCommentTitleV2[$commentId] ?? null, $this->reviewMetaTitleV1[$commentId] ?? null]);
            if ($resolvedTitle !== null) {
                $this->reviewMetaTitle[$commentId] = $resolvedTitle;
            }
            $v2Attachments = $this->reviewMetaAttachmentsV2[$commentId] ?? [];
            $v1Attachments = $this->reviewMetaAttachmentsV1[$commentId] ?? [];
            if (!empty($v2Attachments)) {
                $this->reviewMetaAttachmentsAll[$commentId] = $v2Attachments;
            } elseif (!empty($v1Attachments)) {
                $this->reviewMetaAttachmentsAll[$commentId] = $v1Attachments;
            }
            if (\array_key_exists($commentId, $this->reviewMetaRecommendedV2)) {
                $this->reviewMetaRecommended[$commentId] = $this->reviewMetaRecommendedV2[$commentId];
            } elseif (\array_key_exists($commentId, $this->reviewMetaRecommendedV1)) {
                $this->reviewMetaRecommended[$commentId] = $this->reviewMetaRecommendedV1[$commentId];
            }
            if (\array_key_exists($commentId, $this->reviewMetaAnonymousV2)) {
                $this->reviewMetaAnonymous[$commentId] = $this->reviewMetaAnonymousV2[$commentId];
            } elseif (\array_key_exists($commentId, $this->reviewMetaAnonymousV1)) {
                $this->reviewMetaAnonymous[$commentId] = $this->reviewMetaAnonymousV1[$commentId];
            }
            if (isset($this->reviewMetaCriteriaV2[$commentId])) {
                $this->reviewMultiCriteriasRating[$commentId] = $this->reviewMetaCriteriaV2[$commentId];
            } elseif (isset($this->reviewMetaCriteriaV1[$commentId])) {
                $this->reviewMultiCriteriasRating[$commentId] = $this->reviewMetaCriteriaV1[$commentId];
            } elseif (isset($this->reviewMetaCriteriaWC[$commentId])) {
                $this->reviewMultiCriteriasRating[$commentId] = $this->reviewMetaCriteriaWC[$commentId];
            }
            // A review migrated from 1.x has no `rating` meta — that key belongs to
            // WooCommerce and ReviewX 2.x. Its overall score comes from the legacy
            // scalar, or from averaging the per-criterion ratings, which is how 1.x
            // presented it. Without this the review syncs with rating 0 and is
            // counted in the total but lands in no star bucket.
            $missingRating = !isset($this->reviewMetaRating[$commentId]) || !\is_numeric($this->reviewMetaRating[$commentId]) || (float) $this->reviewMetaRating[$commentId] <= 0;
            if ($missingRating && isset($this->reviewMetaRatingV1[$commentId]) && $this->reviewMetaRatingV1[$commentId] > 0) {
                $this->reviewMetaRating[$commentId] = $this->reviewMetaRatingV1[$commentId];
                $missingRating = \false;
            }
            if ($missingRating && isset($this->reviewMultiCriteriasRating[$commentId]) && $this->criteriaHasUsableData($this->reviewMultiCriteriasRating[$commentId])) {
                $this->reviewMetaRating[$commentId] = $this->reviewService->calculateAverageRating($this->reviewMultiCriteriasRating[$commentId]);
            }
        }
    }
    private function getCommentStatus($comment) : ?string
    {
        switch ($comment->comment_approved) {
            case '1':
                return 'published';
            case '0':
                return 'pending';
            case 'spam':
                return 'spam';
            default:
                return null;
        }
    }
    private function getTrashedCommentStatus(int $comment_id) : string
    {
        $status = $this->reviewTrashStatus[$comment_id] ?? null;
        if ($status === 0 || $status === '0' || $status === 'hold' || $status === 'pending' || $status === 'unapproved') {
            return 'pending';
        }
        if ($status === 'spam') {
            return 'spam';
        }
        return 'published';
    }
    private function criteriaMappingWC($commentId, $metaValue)
    {
        unset($commentId);
        $metaValue = \maybe_unserialize($metaValue) ?? 0;
        if (!\is_array($metaValue) && !\is_numeric($metaValue)) {
            return null;
        }
        if (\is_numeric($metaValue)) {
            $metaValue = [$metaValue];
        }
        $keys = ["a", "b", "c", "d", "e", "f", "g", "h", "i", "j"];
        $newArray = [];
        $i = 0;
        foreach ($keys as $key) {
            $newArray[$key] = isset($metaValue[$i]) ? (int) $metaValue[$i] : 0;
            $i++;
        }
        return $this->criteriaHasUsableData($newArray) ? $newArray : null;
    }
    /**
     * Map a ReviewX 1.x `reviewx_rating` map onto the a-j criterion slots used now.
     *
     * 1.x keyed each score by its own criterion id (`ctr_h8S1`, `ctr_h8S2`, …) and the
     * migration turns the Nth configured criterion into the Nth letter. Resolving those
     * ids used to be attempted against whatever `getCriteria()` returned, keyed by the
     * settings array's own keys — which are `ctr_h8S…` only while the 1.x plugin is
     * still installed. On a migrated site the settings come from the cloud as a list of
     * `['key' => 'a', 'name' => …]`, so the lookup was keyed 0,1,2 and matched nothing:
     * every legacy score was dropped, taking the overall rating down with it.
     *
     * The lookup now accepts any identifier a legacy row can carry — the 1.x criterion
     * id, the criterion name, the slot letter, or the position — so migrated data maps
     * whichever plugin generation wrote it.
     */
    private function criteriaMappingV1($commentId, $metaValue)
    {
        unset($commentId);
        $metaValue = $this->decodeMetaValue($metaValue);
        if (!\is_array($metaValue) || $metaValue === []) {
            return null;
        }
        $slots = $this->legacyCriteriaSlots();
        $allKeys = ["a", "b", "c", "d", "e", "f", "g", "h", "i", "j"];
        $newCriteria = \array_fill_keys($allKeys, 0);
        $position = 0;
        $matched = \false;
        foreach ($metaValue as $key => $value) {
            $rawKey = \strtolower(\trim((string) $key));
            $slot = $slots[$rawKey] ?? null;
            // 1.x numbers its criterion ids sequentially from one (`ctr_h8S1`, `ctr_h8S2`, …)
            // and the migration hands the Nth criterion the Nth letter, so the trailing
            // number places a score even when the 1.x settings are long gone. This matters
            // for a partial map, where counting positions would shift every score up.
            if ($slot === null && !\ctype_digit($rawKey) && \preg_match('/(\\d+)$/', $rawKey, $matches)) {
                $ordinal = (int) $matches[1] - 1;
                $slot = $allKeys[$ordinal] ?? null;
            }
            // Nothing recognised the identifier: fall back to the order the scores were
            // written in, which is the order the criteria were configured in.
            if ($slot === null && isset($allKeys[$position])) {
                $slot = $allKeys[$position];
            }
            $position++;
            if ($slot === null || !\is_numeric($value)) {
                continue;
            }
            $newCriteria[$slot] = (int) $value;
            $matched = \true;
        }
        if (!$matched) {
            return null;
        }
        return $this->criteriaHasUsableData($newCriteria) ? $newCriteria : null;
    }
    /**
     * Every identifier a stored criterion can be referenced by, mapped to its slot
     * letter: the settings key (`a` on the cloud, `ctr_h8S1` on 1.x), the display name
     * and the zero-based position.
     *
     * @return array<string, string>
     */
    private function legacyCriteriaSlots() : array
    {
        if ($this->legacyCriteriaSlots !== null) {
            return $this->legacyCriteriaSlots;
        }
        $allKeys = ["a", "b", "c", "d", "e", "f", "g", "h", "i", "j"];
        $slots = [];
        $index = 0;
        foreach ((array) $this->getCriteria() as $key => $entry) {
            if ($index >= \count($allKeys)) {
                break;
            }
            // Cloud shape: ['key' => 'a', 'name' => 'Quality']. 1.x shape: 'ctr_h8S1' => 'Quality'.
            $sourceKey = \is_array($entry) ? $entry['key'] ?? '' : (string) $key;
            $name = \is_array($entry) ? $entry['name'] ?? '' : (string) $entry;
            $slot = $allKeys[$index];
            foreach ([$sourceKey, $name, (string) $index, $slot] as $token) {
                $token = \strtolower(\trim((string) $token));
                if ($token !== '' && !isset($slots[$token])) {
                    $slots[$token] = $slot;
                }
            }
            $index++;
        }
        // A site whose criteria settings are empty can still carry legacy scores; letting
        // the letters resolve to themselves keeps those rows mappable.
        foreach ($allKeys as $slot) {
            if (!isset($slots[$slot])) {
                $slots[$slot] = $slot;
            }
        }
        return $this->legacyCriteriaSlots = $slots;
    }
    /**
     * Read a stored meta value that may be a PHP-serialised array, a JSON document or a
     * plain scalar. 1.x rows exist in all three shapes depending on how they were written.
     *
     * @return mixed
     */
    private function decodeMetaValue($metaValue)
    {
        $value = \maybe_unserialize($metaValue);
        if (\is_string($value)) {
            $trimmed = \trim($value);
            if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
                $decoded = \json_decode($trimmed, \true);
                if (\is_array($decoded)) {
                    return $decoded;
                }
            }
        }
        return $value;
    }
    private function criteriaMappingV2($commentId, $metaValue)
    {
        unset($commentId);
        $metaValue = \maybe_unserialize($metaValue);
        if (!\is_array($metaValue)) {
            return null;
        }
        $newCriteria = $metaValue;
        $allKeys = ["a", "b", "c", "d", "e", "f", "g", "h", "i", "j"];
        foreach ($allKeys as $key) {
            if (!isset($newCriteria[$key])) {
                $newCriteria[$key] = 0;
            } else {
                $newCriteria[$key] = (int) $newCriteria[$key];
            }
        }
        return $this->criteriaHasUsableData($newCriteria) ? $newCriteria : null;
    }
    private function attachmentsV1($commentId, array $metaData) : array
    {
        unset($commentId);
        $links = [];
        foreach ($metaData as $metaKey => $metaValue) {
            if ($metaValue === null) {
                continue;
                // Skip if no value provided for this meta key
            }
            $data = \is_string($metaValue) ? \maybe_unserialize($metaValue) : $metaValue;
            if ($metaKey === 'reviewx_attachments') {
                if (\is_array($data) && isset($data['images']) && \is_array($data['images'])) {
                    foreach ($data['images'] as $image_id) {
                        $image_url = \wp_get_attachment_url($image_id);
                        $normalizedUrl = $this->normalizeAttachmentUrl((string) $image_url);
                        if ($normalizedUrl !== null) {
                            $links[] = $normalizedUrl;
                        }
                    }
                } elseif (\is_array($data)) {
                    foreach ($data as $attachmentValue) {
                        if (\is_numeric($attachmentValue)) {
                            $image_url = \wp_get_attachment_url((int) $attachmentValue);
                            $normalizedUrl = $this->normalizeAttachmentUrl((string) $image_url);
                            if ($normalizedUrl !== null) {
                                $links[] = $normalizedUrl;
                            }
                            continue;
                        }
                        $links = \array_merge($links, $this->extractAttachmentUrls($attachmentValue));
                    }
                } elseif (\is_string($data)) {
                    $links = \array_merge($links, $this->extractAttachmentUrls($data));
                }
            }
            if ($metaKey === 'reviewx_video_url') {
                // Process video attachments
                $videoLinks = [];
                if (\is_array($data)) {
                    foreach ($data as $video_url) {
                        $normalizedUrl = $this->normalizeAttachmentUrl((string) $video_url);
                        if ($normalizedUrl !== null) {
                            $videoLinks[] = $normalizedUrl;
                        }
                    }
                } elseif (\is_string($data)) {
                    $normalizedUrl = $this->normalizeAttachmentUrl($data);
                    if ($normalizedUrl !== null) {
                        $videoLinks[] = $normalizedUrl;
                    }
                }
                // Merge video links into links
                $links = \array_merge($links, $videoLinks);
            }
        }
        $links = $this->cleanAttachmentUrls($links);
        return $links;
    }
    private function attachmentsV2($commentId, $metaValue) : array
    {
        unset($commentId);
        $normalizedMetaValue = \is_string($metaValue) ? \trim(\html_entity_decode($metaValue, \ENT_QUOTES | \ENT_HTML5, 'UTF-8')) : $metaValue;
        $data = \is_string($normalizedMetaValue) ? \maybe_unserialize($normalizedMetaValue) : $normalizedMetaValue;
        if ($data === \false && \is_string($normalizedMetaValue) && $normalizedMetaValue !== 'b:0;') {
            return $this->extractAttachmentUrlsFromString($normalizedMetaValue);
        }
        $links = $this->extractAttachmentUrls($data);
        if (empty($links) && \is_string($normalizedMetaValue)) {
            $links = $this->extractAttachmentUrlsFromString($normalizedMetaValue);
        }
        return $this->cleanAttachmentUrls($links);
    }
    private function mergeAttachmentSets(array $existingLinks, array $newLinks) : array
    {
        return $this->cleanAttachmentUrls(\array_merge($existingLinks, $newLinks));
    }
    private function extractAttachmentUrls($value) : array
    {
        if (\is_array($value)) {
            $links = [];
            foreach ($value as $item) {
                $links = \array_merge($links, $this->extractAttachmentUrls($item));
            }
            return $links;
        }
        if (\is_object($value)) {
            return $this->extractAttachmentUrls((array) $value);
        }
        if (\is_numeric($value)) {
            $attachmentUrl = \wp_get_attachment_url((int) $value);
            $normalizedUrl = \is_string($attachmentUrl) ? $this->normalizeAttachmentUrl($attachmentUrl) : null;
            return $normalizedUrl !== null ? [$normalizedUrl] : [];
        }
        if (!\is_string($value)) {
            return [];
        }
        $trimmedValue = \trim($value);
        if ($trimmedValue !== '' && \ctype_digit($trimmedValue)) {
            $attachmentUrl = \wp_get_attachment_url((int) $trimmedValue);
            $normalizedUrl = \is_string($attachmentUrl) ? $this->normalizeAttachmentUrl($attachmentUrl) : null;
            return $normalizedUrl !== null ? [$normalizedUrl] : [];
        }
        $normalizedUrl = $this->normalizeAttachmentUrl($value);
        if ($normalizedUrl !== null) {
            return [$normalizedUrl];
        }
        $decodedJson = \json_decode($value, \true);
        if (\is_array($decodedJson)) {
            return $this->extractAttachmentUrls($decodedJson);
        }
        return $this->extractAttachmentUrlsFromString($value);
    }
    private function extractAttachmentUrlsFromString(string $value) : array
    {
        $value = \trim(\html_entity_decode($value, \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
        if ($value === '') {
            return [];
        }
        \preg_match_all('/(?:https?:)?\\/\\/[^\\s"\'<>|]+/i', $value, $matches);
        if (!empty($matches[0])) {
            return $this->cleanAttachmentUrls($matches[0]);
        }
        $normalizedValue = \str_replace(["\r\n", "\r", "\n", ';', '|'], ',', $value);
        return $this->cleanAttachmentUrls(\str_getcsv($normalizedValue, ',', '"', '\\'));
    }
    private function cleanAttachmentUrls(array $links) : array
    {
        $cleanedLinks = [];
        foreach ($links as $link) {
            $normalizedUrl = \is_string($link) ? $this->normalizeAttachmentUrl($link) : null;
            if ($normalizedUrl !== null) {
                $cleanedLinks[] = $normalizedUrl;
            }
        }
        return \array_values(\array_unique($cleanedLinks));
    }
    private function normalizeAttachmentUrl(string $url) : ?string
    {
        $url = \trim($url, " \t\n\r\x00\v\"'");
        $url = \rtrim($url, ',;');
        if ($url === '') {
            return null;
        }
        if (\strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        }
        $url = \str_replace(' ', '%20', $url);
        return \filter_var($url, \FILTER_VALIDATE_URL) ? $url : null;
    }
    private function parseBooleanMetaValue($metaValue) : bool
    {
        return !\in_array($metaValue, ['', '0', 'false', 0, \false], \true);
    }
    private function firstUsableText(array $values) : ?string
    {
        foreach ($values as $value) {
            if (!\is_string($value)) {
                continue;
            }
            $value = \trim($value);
            if ($value !== '') {
                return $value;
            }
        }
        return null;
    }
    private function criteriaHasUsableData($criteria) : bool
    {
        if (!\is_array($criteria) || $criteria === []) {
            return \false;
        }
        foreach ($criteria as $value) {
            if (\is_numeric($value) && (int) $value > 0) {
                return \true;
            }
        }
        return \false;
    }
    private function loadCommentReplyRelation(?array $commentIds = null, ?string $postType = null) : void
    {
        $this->commentReplyRelation = [];
        $query = DB::table('comments')->join('posts', 'posts.ID', '=', 'comments.comment_post_ID')->where('comment_parent', '!=', 0)->orderBy('comments.comment_date_gmt')->orderBy('comments.comment_ID');
        if (!empty($commentIds)) {
            $query->whereIn('comment_parent', \array_values(\array_unique(\array_map('intval', $commentIds))));
        } elseif (!empty($postType)) {
            $query->where('posts.post_type', $postType);
        }
        $query->chunk(100, function ($comments) {
            foreach ($comments as $comment) {
                $this->commentReplyRelation[$comment->comment_parent][] = ['reply' => $comment->comment_content, 'replied_at' => $comment->comment_date_gmt ?: $comment->comment_date];
            }
        });
    }
}
