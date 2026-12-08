<?php

namespace ReviewX\Services;

\defined("ABSPATH") || exit;
use Exception;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Helper;
use ReviewX\Sync\Payload\DiscountPayload;
use WC_Coupon;
use ReviewX\WPDrill\Facades\DB;
class DiscountSyncService extends \ReviewX\Services\Service
{
    protected $discountCount = 0;
    protected $usedbyRelation;
    protected $maximumAmountRelation;
    protected $minimumAmountRelation;
    protected $freeShippingRelation;
    protected $dateExpiresRelation;
    protected $usageLimitPerUserRelation;
    protected $usageLimitRelation;
    protected $couponAmountRelation;
    protected $discountTypeRelation;
    protected $individualUseRelation;
    protected $usageCountRelation = [];
    /** @var array<int, int> coupon id => review-reward type (DiscountService::REWARD_TYPE_META) */
    protected $rewardTypeRelation = [];
    protected $rewardCodeTypeRelation = [];
    /** One coupon in the sync payload shape (live sync). */
    public function singleDiscount(int $id) : ?array
    {
        $post = \get_post($id);
        if (!$post) {
            return null;
        }
        $this->syncPostMeta([$id]);
        return $this->processDiscount($post);
    }
    public function processDiscountForSync(&$file) : int
    {
        return $this->syncPost($file);
    }
    public function syncPostMeta(array $discountIds = [])
    {
        try {
            $this->resetDiscountMetaState();
            $query = DB::table('postmeta')->whereIn('meta_key', ['_used_by', 'maximum_amount', 'minimum_amount', 'free_shipping', 'date_expires', 'usage_limit_per_user', 'usage_limit', 'coupon_amount', 'discount_type', 'individual_use', 'usage_count', \ReviewX\Services\DiscountService::REWARD_TYPE_META, \ReviewX\Services\DiscountService::REWARD_CODE_TYPE_META]);
            if (!empty($discountIds)) {
                $query->whereIn('post_id', $discountIds);
            }
            // chunk() pages with LIMIT/OFFSET; without a unique order MySQL can return
            // the same row on two pages and skip another, dropping coupon fields.
            $query->orderBy('meta_id')->chunk(100, function ($allPostMeta) {
                foreach ($allPostMeta as $postMetas) {
                    switch ($postMetas->meta_key) {
                        case \ReviewX\Services\DiscountService::REWARD_TYPE_META:
                            $this->rewardTypeRelation[$postMetas->post_id] = (int) $postMetas->meta_value;
                            break;
                        case \ReviewX\Services\DiscountService::REWARD_CODE_TYPE_META:
                            $this->rewardCodeTypeRelation[$postMetas->post_id] = (int) $postMetas->meta_value;
                            break;
                        case '_used_by':
                            $this->usedbyRelation[$postMetas->post_id] = $postMetas->meta_value;
                            break;
                        case 'maximum_amount':
                            $this->maximumAmountRelation[$postMetas->post_id] = $postMetas->meta_value;
                            break;
                        case 'minimum_amount':
                            $this->minimumAmountRelation[$postMetas->post_id] = $postMetas->meta_value;
                            break;
                        case 'free_shipping':
                            $this->freeShippingRelation[$postMetas->post_id] = $postMetas->meta_value;
                            break;
                        case 'date_expires':
                            $this->dateExpiresRelation[$postMetas->post_id] = $postMetas->meta_value;
                            break;
                        case 'usage_limit_per_user':
                            $this->usageLimitPerUserRelation[$postMetas->post_id] = $postMetas->meta_value;
                            break;
                        case 'usage_limit':
                            $this->usageLimitRelation[$postMetas->post_id] = $postMetas->meta_value;
                            break;
                        case 'coupon_amount':
                            $this->couponAmountRelation[$postMetas->post_id] = $postMetas->meta_value;
                            break;
                        case 'discount_type':
                            $this->discountTypeRelation[$postMetas->post_id] = $postMetas->meta_value;
                            break;
                        case 'individual_use':
                            $this->individualUseRelation[$postMetas->post_id] = $postMetas->meta_value;
                            break;
                        case 'usage_count':
                            $this->usageCountRelation[$postMetas->post_id] = (int) $postMetas->meta_value;
                            break;
                    }
                }
            });
        } catch (Exception $e) {
            throw new Exception(\esc_html($e->getMessage()));
        }
    }
    private function resetDiscountMetaState()
    {
        $this->usedbyRelation = [];
        $this->maximumAmountRelation = [];
        $this->minimumAmountRelation = [];
        $this->freeShippingRelation = [];
        $this->dateExpiresRelation = [];
        $this->usageLimitPerUserRelation = [];
        $this->usageLimitRelation = [];
        $this->couponAmountRelation = [];
        $this->discountTypeRelation = [];
        $this->individualUseRelation = [];
        $this->usageCountRelation = [];
        $this->rewardTypeRelation = [];
        $this->rewardCodeTypeRelation = [];
    }
    public function syncPost(&$file)
    {
        $discountCount = 0;
        DB::table('posts')->select(['ID', 'post_type', 'post_title', 'post_name', 'post_status', 'post_modified'])->orderBy('ID')->whereIn('post_type', ['shop_coupon'])->chunk(100, function ($discounts) use(&$file, &$discountCount) {
            $discountIds = [];
            foreach ($discounts as $discount) {
                $discountIds[] = (int) $discount->ID;
            }
            $this->syncPostMeta($discountIds);
            foreach ($discounts as $discount) {
                $formatedDiscount = $this->processDiscount($discount);
                $hasCode = !empty($formatedDiscount['single_code']);
                $hasType = !empty($formatedDiscount['type']);
                if ($hasCode && $hasType) {
                    Helper::appendToJsonl($file, $formatedDiscount);
                    $discountCount++;
                } else {
                    \ReviewX\Utilities\Helper::rvxLog(\sprintf('ReviewX: Skipping coupon ID %d for sync: single_code=%s, type=%s', $discount->ID, $hasCode ? 'yes' : 'no', $hasType ? 'yes' : 'no'));
                }
            }
        });
        return $discountCount;
    }
    public function processDiscount($discount) : array
    {
        $start_date = \wp_date('Y-m-d', \strtotime($discount->post_modified)) ?? null;
        $end_meta = $this->dateExpiresRelation[$discount->ID] ?? null;
        $end_date = $end_meta ? \wp_date('Y-m-d', $end_meta) : null;
        $exper_day = $this->discountExperDay($start_date, $end_date);
        $includedProductIds = [];
        $excludedProductIds = [];
        try {
            $coupon = new WC_Coupon((int) $discount->ID);
            $includedProductIds = \array_values(\array_map('intval', $coupon->get_product_ids()));
            $excludedProductIds = \array_values(\array_map('intval', $coupon->get_excluded_product_ids()));
        } catch (\Throwable $e) {
            $includedProductIds = [];
        }
        $includedProductIds = \array_values(\array_diff($includedProductIds, $excludedProductIds));
        return DiscountPayload::build([
            'rid' => 'rid://Discount/' . (int) $discount->ID,
            // A review-reward setup carries its type; any other coupon carries none (the cloud
            // used to treat every coupon as the follow-up reward because 2 was always sent).
            "request_type" => $this->rewardTypeRelation[$discount->ID] ?? null,
            "reward_setup" => isset($this->rewardTypeRelation[$discount->ID]),
            "wp_id" => (int) $discount->ID,
            "wp_unique_id" => Client::getUid() . '-' . (int) $discount->ID,
            "site_id" => Client::getSiteId(),
            "code_type" => $this->rewardCodeTypeRelation[$discount->ID] ?? 2,
            // 2 = single fixed code
            "status" => $this->discountStatus($discount->post_status),
            "single_code" => !empty($discount->post_title) ? $discount->post_title : null,
            "title" => !empty($discount->post_title) ? $discount->post_title : null,
            "type" => $this->discountType($this->discountTypeRelation[$discount->ID] ?? null) ?? null,
            "value" => (int) \round((float) ($this->couponAmountRelation[$discount->ID] ?? 0)),
            "free_shipping" => $this->dataTypeConvert($this->freeShippingRelation[$discount->ID] ?? null) ?? \false,
            "can_be_used_with_other_coupon" => !$this->dataTypeConvert($this->individualUseRelation[$discount->ID] ?? null),
            "exclude_sale_items_from_discount" => \true,
            "minimum_amount" => Helper::formatToTwoDecimalPlaces($this->minimumAmountRelation[$discount->ID] ?? 0),
            "maximum_amount" => Helper::formatToTwoDecimalPlaces($this->maximumAmountRelation[$discount->ID] ?? 0),
            "usage_limit_per_coupon" => (int) ($this->usageLimitRelation[$discount->ID] ?? 0),
            "usage_limit_per_user" => (int) ($this->usageLimitPerUserRelation[$discount->ID] ?? 0),
            "start_date" => $start_date,
            "start_time" => \wp_date('H:i', \strtotime($discount->post_modified)) ?? null,
            "expires_in" => $exper_day,
            "end_date" => $end_date,
            "end_time" => $this->dateExpiresRelation[$discount->ID] ?? null ? \wp_date('H:i', $this->dateExpiresRelation[$discount->ID]) : null,
            "included_product_ids" => !empty($includedProductIds) ? $includedProductIds : null,
            "excluded_product_ids" => !empty($excludedProductIds) ? $excludedProductIds : null,
        ], (int) ($this->usageCountRelation[$discount->ID] ?? 0));
    }
    public function discountStatus($status) : int
    {
        switch ($status) {
            case 'publish':
                return 1;
            case 'private':
                return 2;
            default:
                return 3;
        }
    }
    public function discountType($type) : string
    {
        switch ($type) {
            case 'fixed_cart':
                return 'fixed_amount';
            case 'fixed_product':
                return 'fixed_product';
            case 'percent':
                return 'percentage';
            default:
                return '';
        }
    }
    public function dataTypeConvert($data) : bool
    {
        if ($data === 'yes') {
            return \true;
        }
        return \false;
    }
    public function discountExperDay($start_date, $end_date)
    {
        if ($start_date && $end_date) {
            $start_timestamp = \strtotime($start_date);
            $end_timestamp = \strtotime($end_date);
            $difference_in_seconds = $end_timestamp - $start_timestamp;
            return \floor($difference_in_seconds / (60 * 60 * 24));
        }
        return null;
    }
}
