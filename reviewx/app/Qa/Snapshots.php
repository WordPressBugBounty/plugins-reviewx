<?php

namespace ReviewX\Qa;

\defined('ABSPATH') || exit;
use ReviewX\Api\QaApi;
use ReviewX\Cache\Purger;
use ReviewX\Cache\ShortcodePages;
use ReviewX\Cache\Store;
/**
 * What WordPress remembers of the questions in ReviewX Cloud. Published questions only.
 *
 *  counts         post id => number of questions, for every post that has some (12 hours)
 *  first_{post}   first page of a post's questions, printed in the page HTML (12 hours)
 *  last_{post}    the same page kept 7 days, shown only while the cloud does not answer
 *
 * Rendering a page never calls the cloud. A missing copy is built when a browser asks for it.
 */
final class Snapshots
{
    private const GROUP = Store::QA;
    private const TTL = 12 * \HOUR_IN_SECONDS;
    private const KEEP = 7 * \DAY_IN_SECONDS;
    /** After a failed call the cloud is left alone this long, so visitors do not wait one by one. */
    private const PAUSE = 30;
    /** @return array<int, int>|null null = not known now */
    public static function counts() : ?array
    {
        $counts = Store::get('counts', self::GROUP);
        return \is_array($counts) ? $counts : null;
    }
    public static function count(int $postId) : ?int
    {
        $first = Store::get("first_{$postId}", self::GROUP);
        if (\is_array($first)) {
            return (int) ($first['meta']['total'] ?? 0);
        }
        $counts = self::counts();
        return $counts === null ? null : (int) ($counts[$postId] ?? 0);
    }
    /** The first page as it can be printed now; null when a browser has to ask for it. */
    public static function first(int $postId) : ?array
    {
        $first = Store::get("first_{$postId}", self::GROUP);
        if (\is_array($first)) {
            return $first;
        }
        return self::count($postId) === 0 ? self::nothing() : null;
    }
    /**
     * The first page for a browser that found no copy: from here, the cloud, or the last good copy.
     *
     * @return array{data: array|null, offline: bool}
     */
    public static function load(int $postId) : array
    {
        $first = self::first($postId);
        if ($first !== null) {
            return ['data' => $first, 'offline' => \false];
        }
        if (self::counts() === null && ($counts = self::loadCounts()) !== null && empty($counts[$postId])) {
            return ['data' => self::nothing(), 'offline' => \false];
        }
        $data = self::read('storefront/questions', ['post_id' => $postId, 'per_page' => (int) \ReviewX\Qa\Settings::get('per_page')]);
        if (!isset($data['questions'])) {
            $last = Store::get("last_{$postId}", self::GROUP);
            return ['data' => \is_array($last) ? $last : null, 'offline' => \true];
        }
        Store::set("first_{$postId}", $data, self::TTL, self::GROUP);
        Store::set("last_{$postId}", $data, self::KEEP, self::GROUP);
        return ['data' => $data, 'offline' => \false];
    }
    /** @return array<int, int>|null the list of posts with questions, read from the cloud when there is no copy */
    public static function loadCounts() : ?array
    {
        $counts = self::counts();
        if ($counts === null) {
            $posts = self::read('storefront/posts');
            if (isset($posts['posts'])) {
                $counts = \array_map('intval', \array_column($posts['posts'], 'questions', 'post_id'));
                Store::set('counts', $counts, self::TTL, self::GROUP);
            }
        }
        return $counts;
    }
    /** A live read with a short time limit; null when the cloud does not answer. */
    public static function read(string $path, array $query = []) : ?array
    {
        if (\get_transient('rvx_qa_cloud_pause')) {
            return null;
        }
        $response = (new QaApi(QaApi::QUICK))->fetch($path, $query);
        $status = (int) $response->getStatusCode();
        if ($status === 200) {
            return $response->getApiData();
        }
        if ($status >= 500) {
            \set_transient('rvx_qa_cloud_pause', 1, self::PAUSE);
        } elseif ($status === 403 && self::reason($response) === 'qa_unavailable') {
            \ReviewX\Qa\Settings::unavailable();
        }
        return null;
    }
    /** The cloud's reason code of a refused call. */
    public static function reason($response) : string
    {
        $body = \json_decode((string) $response, \true);
        return \is_array($body) ? (string) ($body['data']['errors']['reason'] ?? $body['data']['reason'] ?? '') : '';
    }
    /**
     * Something shoppers can see changed on these posts. Votes and messages waiting for approval
     * do not come here: they change nothing that is cached, or may catch up later.
     *
     * @param int[] $postIds
     * @param bool $counts whether the number of questions may have changed too
     */
    public static function changed(array $postIds, bool $counts = \true) : void
    {
        $postIds = \array_values(\array_unique(\array_filter(\array_map('intval', $postIds))));
        if (!$postIds) {
            return;
        }
        if ($counts) {
            Store::forget('counts', self::GROUP);
        }
        foreach ($postIds as $postId) {
            self::forget($postId);
            Purger::post($postId);
        }
        // Pages that show these questions through a shortcode or the block.
        ShortcodePages::purgeWith(['[rvx-question', 'wp:reviewx/questions'], $postIds);
    }
    public static function forget(int $postId) : void
    {
        Store::forget("first_{$postId}", self::GROUP);
        Store::forget("last_{$postId}", self::GROUP);
        Store::forget("printed_{$postId}", self::GROUP);
    }
    /**
     * A page was cached without its questions (no copy existed yet) and the copy exists now: have the
     * page built again, so the next visitor and search engines get the questions in the HTML.
     */
    public static function printOn(int $pageId) : void
    {
        if ($pageId > 0 && !Store::get("printed_{$pageId}", self::GROUP)) {
            Store::set("printed_{$pageId}", 1, \HOUR_IN_SECONDS, self::GROUP);
            Purger::post($pageId);
        }
    }
    public static function flush() : void
    {
        Store::flush(self::GROUP);
        \delete_transient('rvx_qa_cloud_pause');
    }
    private static function nothing() : array
    {
        return ['questions' => [], 'meta' => ['total' => 0, 'page' => 1, 'per_page' => (int) \ReviewX\Qa\Settings::get('per_page'), 'last_page' => 1]];
    }
}
