<?php

namespace ReviewX\Rest\Controllers;

\defined('ABSPATH') || exit;
use ReviewX\Api\QaApi;
use ReviewX\Qa\Counts;
use ReviewX\Qa\Import;
use ReviewX\Qa\Messages;
use ReviewX\Qa\Scope;
use ReviewX\Qa\Settings;
use ReviewX\Qa\Snapshots;
use ReviewX\Qa\Visitor;
use ReviewX\Sync\Text;
use WP_REST_Request;
use WP_REST_Response;
/**
 * ReviewX > Questions (frontend/apps/questions). Everything is a live call to the cloud; what changes
 * for shoppers is cleared here at once, so nobody waits for a push.
 */
class QuestionsAdminController
{
    private const FILTERS = ['tab', 'search', 'post_type', 'post_id', 'no_post', 'sort', 'page', 'per_page'];
    private const SETTINGS = ['enabled', 'post_types', 'title', 'who_can_ask', 'who_can_answer', 'approve_questions', 'approve_answers', 'name_display', 'alert_enabled', 'alert_email', 'per_page', 'max_width', 'show_stats', 'style'];
    public function index(WP_REST_Request $request) : WP_REST_Response
    {
        return $this->answer((new QaApi())->fetch('questions', $this->pick($request, self::FILTERS)));
    }
    public function counts() : WP_REST_Response
    {
        return $this->answer((new QaApi())->fetch('counts'));
    }
    /** Numbers and a chart for the Questions page: period 7d, 30d, 90d or 12m. */
    public function stats(WP_REST_Request $request) : WP_REST_Response
    {
        $period = (string) $request->get_param('period');
        return $this->answer((new QaApi())->fetch('stats', ['period' => \in_array($period, ['7d', '30d', '90d', '12m'], \true) ? $period : '30d']));
    }
    public function show(WP_REST_Request $request) : WP_REST_Response
    {
        return $this->answer((new QaApi())->fetch('questions/' . $request['uid']));
    }
    /** A question written by the store, usually with its answer. */
    public function store(WP_REST_Request $request) : WP_REST_Response
    {
        $post = $this->postFor($request);
        if (!$post) {
            return Messages::error('post_missing', 422);
        }
        return $this->answer((new QaApi())->send('questions', ['post' => $post, 'actor' => Visitor::actor(0, \true), 'pinned' => (bool) $request->get_param('pinned')] + $this->texts($request, ['question', 'details', 'answer'])));
    }
    public function update(WP_REST_Request $request) : WP_REST_Response
    {
        $data = $this->texts($request, ['question', 'details']);
        // Another post for the question (one moved from an earlier store whose product was not found here)
        if ($request->get_param('post_id') !== null) {
            $post = $this->postFor($request);
            if (!$post) {
                return Messages::error('post_missing', 422);
            }
            $data['post'] = $post;
        }
        $response = (new QaApi())->change('questions/' . $request['uid'], $data);
        if (isset($data['post'])) {
            Snapshots::changed([(int) $data['post']['id']]);
            Counts::outdated();
        }
        return $this->answer($response);
    }
    /** A published post of a type that has questions, as the cloud stores it; null otherwise. */
    private function postFor(WP_REST_Request $request) : ?array
    {
        $post = \get_post(\absint($request->get_param('post_id')));
        if (!$post || $post->post_status !== 'publish' || !\in_array($post->post_type, Scope::types(), \true)) {
            return null;
        }
        return ['id' => $post->ID, 'type' => $post->post_type, 'title' => Text::plain(\get_the_title($post)), 'url' => (string) \get_permalink($post)];
    }
    public function reply(WP_REST_Request $request) : WP_REST_Response
    {
        return $this->answer((new QaApi())->send("questions/{$request['uid']}/replies", \array_filter(['actor' => Visitor::actor(0, \true), 'parent_uid' => \sanitize_text_field((string) $request->get_param('parent_uid')), 'approve' => (bool) $request->get_param('approve')]) + $this->texts($request, ['reply'])));
    }
    public function bestAnswer(WP_REST_Request $request) : WP_REST_Response
    {
        $reply = \sanitize_text_field((string) $request->get_param('reply_uid'));
        return $this->answer((new QaApi())->send("questions/{$request['uid']}/best-answer", ['reply_uid' => $reply !== '' ? $reply : null]));
    }
    public function act(WP_REST_Request $request) : WP_REST_Response
    {
        return $this->answer((new QaApi())->send('questions/actions', $this->action($request)));
    }
    public function updateReply(WP_REST_Request $request) : WP_REST_Response
    {
        return $this->answer((new QaApi())->change('replies/' . $request['uid'], $this->texts($request, ['reply'])));
    }
    public function actOnReplies(WP_REST_Request $request) : WP_REST_Response
    {
        return $this->answer((new QaApi())->send('replies/actions', $this->action($request)));
    }
    public function settings() : WP_REST_Response
    {
        return $this->settingsAnswer((new QaApi())->fetch('settings'));
    }
    public function saveSettings(WP_REST_Request $request) : WP_REST_Response
    {
        if (!$this->manages()) {
            return Messages::error('forbidden', 403);
        }
        return $this->settingsAnswer((new QaApi())->send('settings', $this->pick($request, self::SETTINGS)));
    }
    /** One page of rows; the browser asks for the next one until `next` is empty and builds the file. */
    public function export(WP_REST_Request $request) : WP_REST_Response
    {
        return $this->manages() ? $this->answer((new QaApi(30.0))->fetch('export', ['after' => \absint($request->get_param('after'))])) : Messages::error('forbidden', 403);
    }
    /** Rows of the file, sent by the browser in batches and in the order of the file. */
    public function import(WP_REST_Request $request) : WP_REST_Response
    {
        if (!$this->manages()) {
            return Messages::error('forbidden', 403);
        }
        if (!Settings::can('import')) {
            return Messages::error('feature_unavailable', 403);
        }
        $prepared = Import::prepare((array) $request->get_param('rows'));
        $result = ['imported' => 0, 'duplicates' => 0, 'failed' => []];
        if ($prepared['rows']) {
            $response = (new QaApi(60.0))->send('import', ['rows' => \array_values($prepared['rows'])]);
            if ((int) $response->getStatusCode() !== 200) {
                return Messages::refused($response);
            }
            $result = $response->getApiData();
            Snapshots::changed((array) ($result['post_ids'] ?? []));
            Counts::outdated();
        }
        return new WP_REST_Response(['data' => ['imported' => (int) $result['imported'], 'duplicates' => (int) $result['duplicates'], 'failed' => Import::failures($prepared, (array) $result['failed'])]]);
    }
    private function settingsAnswer($response) : WP_REST_Response
    {
        if ((int) $response->getStatusCode() !== 200) {
            return Messages::refused($response);
        }
        $data = $response->getApiData();
        Settings::store((array) $data['effective'], (array) ($data['features'] ?? []));
        $types = [];
        foreach (Scope::labels() as $type => $label) {
            $types[] = ['type' => $type, 'label' => $label, 'tab' => $type === 'product'];
        }
        return new WP_REST_Response(['data' => $data + ['types' => $types]]);
    }
    /** Passes the cloud's answer on, with what only WordPress knows, and clears what shoppers see. */
    private function answer($response) : WP_REST_Response
    {
        if ((int) $response->getStatusCode() !== 200) {
            return Messages::refused($response);
        }
        $data = (array) $response->getApiData();
        if (isset($data['counts'])) {
            Counts::remember((array) $data['counts']);
        } elseif (isset($data['post_ids'])) {
            Counts::outdated();
        }
        if (!empty($data['post_ids'])) {
            Snapshots::changed((array) $data['post_ids']);
        }
        if (isset($data['question'])) {
            $data['question'] = $this->withPost((array) $data['question']);
        }
        if (isset($data['questions'])) {
            $data['questions'] = \array_map([$this, 'withPost'], $data['questions']);
        }
        return new WP_REST_Response(['data' => $data]);
    }
    /** The title, address and edit link as they are now; the cloud keeps those of the day it was asked. */
    private function withPost(array $question) : array
    {
        $post = \get_post((int) $question['post']['id']);
        $type = \get_post_type_object((string) $question['post']['type']);
        $question['post']['type_label'] = $type ? (string) $type->labels->singular_name : (string) $question['post']['type'];
        $question['post']['edit'] = null;
        if ($post && $post->post_type === $question['post']['type']) {
            $question['post']['title'] = Text::plain(\get_the_title($post));
            $question['post']['url'] = $post->post_status === 'publish' ? (string) \get_permalink($post) : null;
            $question['post']['edit'] = \get_edit_post_link($post, 'raw');
        }
        return $question;
    }
    private function pick(WP_REST_Request $request, array $keys) : array
    {
        return \array_filter(\array_intersect_key($request->get_params(), \array_flip($keys)), static function ($value) {
            return $value !== null;
        });
    }
    /** Plain text with its line breaks. The cloud removes markup; every output escapes. */
    private function texts(WP_REST_Request $request, array $fields) : array
    {
        $texts = [];
        foreach ($fields as $field) {
            if ($request->get_param($field) !== null) {
                $texts[$field] = \mb_substr(\wp_check_invalid_utf8((string) $request->get_param($field)), 0, 5001);
            }
        }
        return $texts;
    }
    private function action(WP_REST_Request $request) : array
    {
        return ['action' => \sanitize_key((string) $request->get_param('action')), 'uids' => \array_slice(\array_map('sanitize_text_field', \array_map('strval', (array) $request->get_param('uids'))), 0, 100)];
    }
    /** Settings and files with customer addresses are for those who manage the shop, not for every editor. */
    private function manages() : bool
    {
        return \current_user_can('manage_options') || \current_user_can('manage_woocommerce');
    }
}
