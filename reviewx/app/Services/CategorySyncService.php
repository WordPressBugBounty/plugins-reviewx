<?php

namespace ReviewX\Services;

\defined("ABSPATH") || exit;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Helper;
use ReviewX\WPDrill\Facades\DB;
use ReviewX\Handlers\DataSyncHandler;
class CategorySyncService extends \ReviewX\Services\Service
{
    protected $categories;
    protected $taxonomyRelation;
    protected $descriptionRelation;
    protected $parentRelation;
    protected $selectedTerms;
    protected $syncedCategories;
    protected $postTermRelation = [];
    protected $taxonomyTerm;
    protected $dataSyncHandler;
    public function __construct()
    {
        $this->dataSyncHandler = new DataSyncHandler();
    }
    public function syncCategory(&$buffer)
    {
        $catCount = 0;
        $this->syncTermTaxonomy();
        $this->syncTermTaxonomyRelation();
        // Unique order so LIMIT/OFFSET paging cannot skip a term.
        DB::table('terms')->orderBy('term_id')->chunk(100, function ($allTerms) use(&$buffer, &$catCount) {
            foreach ($allTerms as $term) {
                if (\in_array((int) $term->term_id, $this->selectedTerms, \true)) {
                    $formatedTerm = $this->formatCategoryData($term);
                    $this->setSyncCategories($formatedTerm);
                    if (Helper::appendToJsonl($buffer, $formatedTerm)) {
                        $catCount++;
                    }
                }
            }
        });
        return $catCount;
    }
    public function getPostTermRelation()
    {
        return $this->postTermRelation;
    }
    public function setSyncCategories($syncedCategories) : void
    {
        $this->syncedCategories[] = $syncedCategories;
    }
    public function setPostTermRelation($postTermRelation)
    {
        return $this->postTermRelation = $postTermRelation;
    }
    public function resetPostTermRelation() : void
    {
        $this->postTermRelation = [];
    }
    public function syncTermTaxonomyRelation(array $objectIds = []) : void
    {
        if (empty($this->taxonomyTerm)) {
            $this->syncTermTaxonomy();
        }
        if (empty($this->taxonomyTerm)) {
            return;
        }
        $query = DB::table('term_relationships')->whereIn('term_taxonomy_id', \array_keys($this->taxonomyTerm));
        if (!empty($objectIds)) {
            $query->whereIn('object_id', $objectIds);
        }
        // Unique order (the table's composite key) so paging cannot skip a relation.
        $query->orderBy(['object_id', 'term_taxonomy_id'])->chunk(100, function ($allTermTaxonomyRelations) {
            foreach ($allTermTaxonomyRelations as $termTaxonomyRelation) {
                $objectId = (int) $termTaxonomyRelation->object_id;
                $ttId = (int) $termTaxonomyRelation->term_taxonomy_id;
                if (!isset($this->postTermRelation[$objectId])) {
                    $this->postTermRelation[$objectId] = [];
                }
                if (!\in_array($ttId, $this->postTermRelation[$objectId], \true)) {
                    $this->postTermRelation[$objectId][] = $ttId;
                }
            }
        });
        $this->setPostTermRelation($this->postTermRelation);
    }
    public function syncTermTaxonomy() : void
    {
        DB::table('term_taxonomy')->select(['term_taxonomy_id', 'term_id', 'taxonomy', 'parent'])->whereIn('taxonomy', $this->dataSyncHandler->getProductTaxonomies())->orderBy('term_taxonomy_id')->chunk(100, function ($allTermTaxonomy) {
            foreach ($allTermTaxonomy as $termTaxonomy) {
                $this->taxonomyTerm[$termTaxonomy->term_taxonomy_id] = (int) $termTaxonomy->term_id;
                $this->selectedTerms[] = (int) $termTaxonomy->term_id;
                $this->taxonomyRelation[$termTaxonomy->term_id] = $termTaxonomy->taxonomy;
                $this->parentRelation[$termTaxonomy->term_id] = $termTaxonomy->parent;
            }
        });
    }
    private function formatCategoryData($category) : array
    {
        return ['rid' => 'rid://Category/' . (int) $category->term_id, 'wp_id' => (int) $category->term_id, 'title' => $category->name ?? null, 'slug' => $category->slug ?? null, 'taxonomy' => $this->taxonomyRelation[$category->term_id] ?? null, 'description' => null, 'parent_wp_unique_id' => isset($this->parentRelation[$category->term_id]) ? Client::getUid() . '-' . $this->parentRelation[$category->term_id] : ''];
    }
}
