<?php

namespace ReviewX\CPT;

use ReviewX\CPT\CptHelper;
class CptCommentsLinkMeta
{
    protected $cptHelper;
    public function __construct()
    {
        $this->cptHelper = new CptHelper();
    }
    /**
     * Modify the comment count output with custom review logic
     */
    public function replace_total_comments_count($count, $post_id)
    {
        // List of post types to target
        $enabled_post_types = $this->cptHelper->enabledCPT();
        unset($enabled_post_types['product']);
        // Unset Product
        $post_type = \get_post_type($post_id);
        // Exclude post type
        if (!isset($enabled_post_types[$post_type])) {
            return $count;
            // No changes
        }
        $reviewCount = (new \ReviewX\CPT\CptReviewsCount())->newCount($post_id);
        if (\is_array($reviewCount) && !empty($reviewCount[0]) && $reviewCount[0] > 0) {
            // Return the filtered review count without replies
            return $reviewCount[0];
        } else {
            return $count;
        }
    }
}
