<?php

namespace ReviewX\Rest\Controllers;

\defined('ABSPATH') || exit;
use ReviewX\Api\QaApi;
use ReviewX\Cache\Purger;
use ReviewX\Cache\ShortcodePages;
use ReviewX\Qa\Counts;
use ReviewX\Qa\Messages;
use ReviewX\Qa\Scope;
use ReviewX\Qa\Settings;
use ReviewX\Qa\Snapshots;
use ReviewX\Qa\View;
use ReviewX\Qa\Visitor;
use WP_REST_Request;
use WP_REST_Response;
/**
 * Questions & answers for the shop page (resources/js/reviewx-questions.js). The browser talks to
 * WordPress, WordPress to the cloud. Who somebody is gets decided here, from their login and never
 * from what they send; what they may do is checked again in the cloud.
 */
class QuestionsController
{
    /** One page of questions as HTML: a post's own, or a list from several posts. */
    public function index(WP_REST_Request $request) : WP_REST_Response
    {
        if (!Settings::active()) {
            return $this->fail('qa_unavailable', 404);
        }
        $list = (bool) $request->get_param('list');
        $postId = \absint($request->get_param('post_id'));
        $query = ['page' => \max(1, \absint($request->get_param('page'))), 'per_page' => \max(1, \min(50, \absint($request->get_param('per_page')) ?: (int) Settings::get('per_page'))), 'sort' => \in_array($request->get_param('sort'), View::SORTS, \true) ? $request->get_param('sort') : 'activity', 'search' => \mb_substr(\sanitize_text_field((string) $request->get_param('search')), 0, 100), 'solved' => $request->get_param('solved') ? 1 : 0];
        if ($list) {
            $filter = Settings::can('question_list') ? $this->listFilter($request) : null;
            if ($filter === null) {
                return $this->fail('not_found', 404);
            }
            $query += $filter;
        } elseif (!Scope::open($postId)) {
            return $this->fail('not_found', 404);
        } else {
            $query['post_id'] = $postId;
            if ($query['page'] === 1 && $query['sort'] === 'activity' && $query['search'] === '' && !$query['solved'] && $query['per_page'] === (int) Settings::get('per_page')) {
                return $this->firstPage($postId, \absint($request->get_param('on')));
            }
        }
        if (!Visitor::within('read', 60, \MINUTE_IN_SECONDS)) {
            return $this->fail('too_many', 429);
        }
        $data = Snapshots::read('storefront/questions', \array_filter($query));
        return isset($data['questions']) ? $this->page($data, \false, $list) : $this->fail('offline', 503);
    }
    private function firstPage(int $postId, int $pageId) : WP_REST_Response
    {
        $loaded = Snapshots::load($postId);
        if ($loaded['data'] === null) {
            return $this->fail('offline', 503);
        }
        if (!$loaded['offline'] && ($pageId === $postId || \in_array($pageId, ShortcodePages::ids(), \true))) {
            Snapshots::printOn($pageId);
        }
        return $this->page($loaded['data'], $loaded['offline'], \false);
    }
    private function page(array $data, bool $offline, bool $list) : WP_REST_Response
    {
        return new WP_REST_Response(['html' => View::questions($data, $list), 'summary' => $list ? '' : View::summary($data['summary'] ?? null), 'total' => (int) ($data['meta']['total'] ?? 0), 'pages' => (int) ($data['meta']['last_page'] ?? 1), 'offline' => $offline]);
    }
    /** The attributes of [rvx-question-list]. Null when none of the posts asked for show questions. */
    private function listFilter(WP_REST_Request $request) : ?array
    {
        $split = static function ($value) : array {
            return \array_slice(\array_values(\array_filter(\array_map('trim', \explode(',', (string) $value)))), 0, 100);
        };
        $filter = ['pinned' => $request->get_param('pinned') ? 1 : 0];
        $uids = \array_filter($split($request->get_param('ids')), static function ($uid) {
            return (bool) \preg_match('/^qq-[A-Za-z0-9_-]{1,40}$/', $uid);
        });
        if ($uids) {
            $filter['uids'] = \array_values($uids);
        }
        $asked = \array_map('absint', $split($request->get_param('post_id')));
        if ($asked) {
            $filter['post_ids'] = \array_values(\array_filter($asked, [Scope::class, 'open']));
            if (!$filter['post_ids']) {
                return null;
            }
        }
        $type = \sanitize_key((string) $request->get_param('post_type'));
        if ($type !== '' && $type !== 'all') {
            $filter['post_type'] = $type;
        }
        return $filter;
    }
    /** One question with its whole thread. */
    public function show(WP_REST_Request $request) : WP_REST_Response
    {
        if (!Settings::active()) {
            return $this->fail('qa_unavailable', 404);
        }
        if (!Visitor::within('read', 60, \MINUTE_IN_SECONDS)) {
            return $this->fail('too_many', 429);
        }
        $question = $this->question((string) $request['uid']);
        $html = $question ? View::questions(['questions' => [$question]], (bool) $request->get_param('list')) : '';
        return $html === '' ? $this->fail('not_found', 404) : new WP_REST_Response(['html' => $html]);
    }
    /** What the signed-in person may do on this post. Guests never need this call. */
    public function session(WP_REST_Request $request) : WP_REST_Response
    {
        $postId = \absint($request->get_param('post_id'));
        $member = \is_user_logged_in();
        $open = $member && Scope::open($postId);
        return new WP_REST_Response(['member' => $member, 'staff' => $open && Visitor::isStaff(), 'answer' => $open && Visitor::mayAnswer($postId)]);
    }
    /** Questions like the one being typed, so it is not asked twice. Only a hint: errors stay quiet. */
    public function similar(WP_REST_Request $request) : WP_REST_Response
    {
        $postId = \absint($request->get_param('post_id'));
        $text = \mb_substr(\sanitize_text_field((string) $request->get_param('text')), 0, 500);
        $questions = [];
        if ($text !== '' && Scope::open($postId) && Snapshots::count($postId) !== 0 && Visitor::within('similar', 30, \MINUTE_IN_SECONDS)) {
            foreach ((array) (Snapshots::read('storefront/similar', ['post_id' => $postId, 'text' => $text])['questions'] ?? []) as $question) {
                $questions[] = ['uid' => (string) $question['uid'], 'body' => (string) $question['body']];
            }
        }
        return new WP_REST_Response(['questions' => $questions]);
    }
    /** "12 questions" for pages that were built while the numbers were not known. */
    public function count(WP_REST_Request $request) : WP_REST_Response
    {
        $labels = [];
        $counts = Settings::active() ? Snapshots::loadCounts() : null;
        if ($counts !== null) {
            foreach (\array_slice(\array_map('absint', \explode(',', (string) $request->get_param('post_ids'))), 0, 100) as $postId) {
                if (Scope::open($postId)) {
                    $labels[$postId] = View::countLabel((int) ($counts[$postId] ?? 0));
                }
            }
            $pageId = \absint($request->get_param('on'));
            if (\in_array($pageId, ShortcodePages::ids(), \true)) {
                Snapshots::printOn($pageId);
            }
        }
        return new WP_REST_Response(['labels' => (object) $labels]);
    }
    public function ask(WP_REST_Request $request) : WP_REST_Response
    {
        $postId = \absint($request->get_param('post_id'));
        if (!Scope::open($postId)) {
            return $this->fail('post_type_off', 403);
        }
        if (!Visitor::mayAsk()) {
            return $this->fail('login_required', 403);
        }
        $post = \get_post($postId);
        if (!Visitor::isStaff() && ($failed = Visitor::failedCheck($request, $post->post_type))) {
            return $this->fail($failed, 422);
        }
        // Staff asking here ask like anybody else; questions written by the store come from the admin screen.
        $response = (new QaApi())->send('storefront/questions', ['actor' => $this->actor($request, $postId, \false), 'post' => ['id' => $postId, 'type' => $post->post_type, 'title' => \ReviewX\Sync\Text::plain(\get_the_title($post)), 'url' => (string) \get_permalink($post)], 'question' => $this->text($request, 'question'), 'details' => $this->text($request, 'details'), 'locale' => \get_locale()]);
        if ((int) $response->getStatusCode() !== 200) {
            return $this->refused($response);
        }
        Counts::outdated();
        $data = $response->getApiData();
        $published = $data['status'] === 'published';
        if ($published) {
            Snapshots::changed([$postId]);
        }
        return new WP_REST_Response(['uid' => $data['uid'], 'status' => $data['status'], 'token' => $data['asker_token'], 'message' => $published ? \__('Thanks. Your question is online. We will email you when it is answered.', 'reviewx') : \__('Thanks. Your question will appear once it is approved. We will email you when it is answered.', 'reviewx')]);
    }
    public function reply(WP_REST_Request $request) : WP_REST_Response
    {
        $uid = (string) $request['uid'];
        $postId = $this->postOf($uid, \absint($request->get_param('post_id')));
        if ($postId === null) {
            return $this->fail('offline', 503);
        }
        if (!Scope::open($postId)) {
            return $this->fail('not_found', 404);
        }
        $staff = Visitor::isStaff();
        if (!$staff && ($failed = Visitor::failedCheck($request, (string) \get_post_type($postId)))) {
            return $this->fail($failed, 422);
        }
        $response = (new QaApi())->send("storefront/questions/{$uid}/replies", \array_filter(['actor' => $this->actor($request, $postId, $staff), 'reply' => $this->text($request, 'reply'), 'parent_uid' => \sanitize_text_field((string) $request->get_param('parent_uid')), 'asker_token' => \sanitize_text_field((string) $request->get_param('asker_token'))]));
        if ((int) $response->getStatusCode() !== 200) {
            return $this->refused($response);
        }
        Counts::outdated();
        $status = (string) $response->getApiData()['status'];
        if ($status === 'published') {
            Snapshots::changed([$postId], \false);
        }
        return new WP_REST_Response(['status' => $status, 'message' => $status === 'published' ? \__('Thanks. Your reply is online.', 'reviewx') : \__('Thanks. Your reply will appear once it is approved.', 'reviewx')]);
    }
    /** Solved, reopened, best answer: by the store or the person who asked. */
    public function progress(WP_REST_Request $request) : WP_REST_Response
    {
        if (!Settings::active()) {
            return $this->fail('qa_unavailable', 404);
        }
        $response = (new QaApi())->send("storefront/questions/{$request['uid']}/progress", \array_filter(['actor' => Visitor::actor(0, Visitor::isStaff()), 'action' => \sanitize_key((string) $request->get_param('action')), 'reply_uid' => \sanitize_text_field((string) $request->get_param('reply_uid')), 'asker_token' => \sanitize_text_field((string) $request->get_param('asker_token'))]));
        if ((int) $response->getStatusCode() !== 200) {
            return $this->refused($response);
        }
        Counts::outdated();
        $data = $response->getApiData();
        Snapshots::changed((array) $data['post_ids'], \false);
        return new WP_REST_Response(['progress' => $data['progress']]);
    }
    /** Nothing is cleared for a vote: the numbers catch up when the copies expire. */
    public function vote(WP_REST_Request $request) : WP_REST_Response
    {
        if (!Settings::active() || !Settings::can('votes')) {
            return $this->fail('not_found', 404);
        }
        $response = (new QaApi(5.0))->send("storefront/replies/{$request['uid']}/vote", ['actor' => Visitor::actor(0, Visitor::isStaff()), 'helpful' => \filter_var($request->get_param('helpful'), \FILTER_VALIDATE_BOOLEAN)]);
        return (int) $response->getStatusCode() === 200 ? new WP_REST_Response(['count' => (int) $response->getApiData()['helpful_count']]) : $this->refused($response);
    }
    /** The cloud: these posts changed. No ids = the settings did, so everything is dropped. */
    public function changed(WP_REST_Request $request) : WP_REST_Response
    {
        Counts::outdated();
        $postIds = \array_map('absint', (array) $request->get_param('post_ids'));
        if ($postIds) {
            Snapshots::changed($postIds);
        } else {
            Snapshots::flush();
            Settings::refresh();
            Purger::all();
        }
        return new WP_REST_Response(['success' => \true]);
    }
    /**
     * The cloud is moving questions from the owner's earlier store to this one: which post here is
     * each of the earlier store's posts? Answers 0 when none is found. Signed by the cloud.
     */
    public function mapPosts(WP_REST_Request $request) : WP_REST_Response
    {
        $map = [];
        foreach (\array_slice((array) $request->get_param('posts'), 0, 200) as $post) {
            if (!\is_array($post) || empty($post['id'])) {
                continue;
            }
            $map[\absint($post['id'])] = \ReviewX\Qa\PostMap::find(\absint($post['id']), \sanitize_key((string) ($post['type'] ?? '')), \esc_url_raw((string) ($post['url'] ?? '')), \sanitize_text_field((string) ($post['title'] ?? '')));
        }
        return new WP_REST_Response(['success' => \true, 'data' => ['map' => (object) $map]]);
    }
    private function actor(WP_REST_Request $request, int $postId, bool $asStore) : array
    {
        return Visitor::actor($postId, $asStore, \sanitize_text_field((string) $request->get_param('name')), \sanitize_email((string) $request->get_param('email')));
    }
    /** Plain text with its line breaks. The cloud removes markup; every output escapes. */
    private function text(WP_REST_Request $request, string $field) : string
    {
        return \mb_substr(\wp_check_invalid_utf8((string) $request->get_param($field)), 0, 5001);
    }
    private function question(string $uid) : ?array
    {
        $question = Snapshots::read('storefront/questions/' . $uid)['question'] ?? null;
        return \is_array($question) ? $question : null;
    }
    /**
     * The post a question belongs to. It decides who is a verified buyer, so the id the browser
     * sends only tells where to look first.
     */
    private function postOf(string $uid, int $hint) : ?int
    {
        $first = $hint > 0 ? Snapshots::first($hint) : null;
        if ($first && \in_array($uid, \array_column($first['questions'], 'uid'), \true)) {
            return $hint;
        }
        $question = $this->question($uid);
        return $question ? (int) $question['post_id'] : null;
    }
    private function refused($response) : WP_REST_Response
    {
        return Messages::refused($response);
    }
    private function fail(string $reason, int $status) : WP_REST_Response
    {
        return Messages::error($reason, $status);
    }
}
