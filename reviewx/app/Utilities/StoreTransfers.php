<?php

namespace ReviewX\Utilities;

\defined('ABSPATH') || exit;
use ReviewX\Api\StoreTransferApi;
use ReviewX\Utilities\Auth\Client;
/**
 * Earlier stores (3.3.0). When this store is connected to a ReviewX account that had another store
 * (removed from its license, uninstalled, or on an old domain), ReviewX Cloud offers that store's
 * questions, answers and settings here, once. The admin moves them, says no for good, or decides
 * later. Shown on the dashboard and the ReviewX screens, to admins only.
 */
final class StoreTransfers
{
    public const TRANSIENT = 'rvx_store_transfers';
    public const AJAX_ACTION = 'rvx_store_transfer';
    public const SNOOZE_META = 'rvx_store_transfer_later';
    public const DONE_META = 'rvx_store_transfer_seen';
    /** Tags the notices are built from, for wp_kses on output. */
    private const ALLOWED_HTML = ['div' => ['class' => \true, 'data-rvx-transfer' => \true], 'p' => ['class' => \true], 'strong' => [], 'a' => ['href' => \true], 'span' => ['class' => \true, 'aria-hidden' => \true], 'h2' => ['id' => \true], 'dialog' => ['class' => \true, 'aria-labelledby' => \true], 'button' => ['type' => \true, 'class' => \true, 'role' => \true, 'aria-checked' => \true, 'data-rvx-transfer-do' => \true, 'data-rvx-transfer-switch' => \true, 'data-rvx-settings' => \true]];
    public static function boot() : void
    {
        \add_action('admin_notices', [self::class, 'render']);
        \add_action('wp_ajax_' . self::AJAX_ACTION, [self::class, 'decide']);
    }
    /** @return array{items: array<int, array>, settings_changed: bool} */
    public static function get() : array
    {
        $cached = \get_transient(self::TRANSIENT);
        if (\is_array($cached)) {
            return $cached;
        }
        $result = ['items' => [], 'settings_changed' => \false];
        if (!Client::has()) {
            return $result;
        }
        try {
            $response = (new StoreTransferApi())->list();
            if ((int) $response->getStatusCode() !== 200) {
                // An older cloud, or no answer: ask again later, quietly.
                \set_transient(self::TRANSIENT, $result, 15 * \MINUTE_IN_SECONDS);
                return $result;
            }
            $data = $response->getApiData();
        } catch (\Throwable $e) {
            return $result;
        }
        $result = ['items' => \array_values(\array_filter(\array_map([self::class, 'clean'], (array) ($data['items'] ?? [])))), 'settings_changed' => !empty($data['settings_changed'])];
        $moving = \array_filter($result['items'], static fn($i) => \in_array($i['status'], ['accepted', 'running'], \true));
        \set_transient(self::TRANSIENT, $result, $moving ? \MINUTE_IN_SECONDS : ($result['items'] ? \HOUR_IN_SECONDS : 15 * \MINUTE_IN_SECONDS));
        return $result;
    }
    public static function forget() : void
    {
        \delete_transient(self::TRANSIENT);
    }
    public static function uninstall() : void
    {
        self::forget();
        \delete_metadata('user', 0, self::SNOOZE_META, '', \true);
        \delete_metadata('user', 0, self::DONE_META, '', \true);
    }
    public static function render() : void
    {
        if (!\current_user_can('manage_options')) {
            return;
        }
        $screen = \function_exists('get_current_screen') ? \get_current_screen() : null;
        $screenId = $screen ? (string) $screen->id : '';
        if ($screenId !== 'dashboard' && \strpos($screenId, 'reviewx') === \false) {
            return;
        }
        $data = self::get();
        $userId = \get_current_user_id();
        $snoozed = (array) \get_user_meta($userId, self::SNOOZE_META, \true);
        $seen = (array) \get_user_meta($userId, self::DONE_META, \true);
        $inline = \strpos($screenId, 'reviewx') !== \false ? ' inline' : '';
        $printed = \false;
        foreach ($data['items'] as $item) {
            $uid = $item['uid'];
            $html = '';
            if ($item['status'] === 'offered' && (int) ($snoozed[$uid] ?? 0) < \time()) {
                $html = self::offer($item, !$data['settings_changed'], $inline);
            } elseif (\in_array($item['status'], ['accepted', 'running'], \true)) {
                $html = self::box('info', $uid, $inline, \sprintf(
                    /* translators: %s: domain of the earlier store */
                    \esc_html__('Moving the questions of %s to this store. This takes a minute or two.', 'reviewx'),
                    '<strong>' . \esc_html($item['from']) . '</strong>'
                ));
            } elseif ($item['status'] === 'done' && empty($seen[$uid])) {
                $html = self::done($item, $inline);
            } elseif ($item['status'] === 'failed') {
                $html = self::box('warning', $uid, $inline, \sprintf(
                    /* translators: %s: domain of the earlier store */
                    \esc_html__('Moving the questions of %s did not finish. Nothing was lost.', 'reviewx'),
                    '<strong>' . \esc_html($item['from']) . '</strong>'
                ) . ' <button type="button" class="button button-small" data-rvx-transfer-do="accept" data-rvx-settings="' . ($item['include_settings'] ? '1' : '0') . '">' . \esc_html__('Try again', 'reviewx') . '</button>');
            }
            if ($html !== '') {
                echo \wp_kses($html, self::ALLOWED_HTML);
                $printed = \true;
            }
        }
        if ($printed) {
            self::script();
        }
    }
    public static function decide() : void
    {
        if (!\current_user_can('manage_options') || !isset($_POST['nonce']) || !\wp_verify_nonce(\sanitize_text_field(\wp_unslash($_POST['nonce'])), self::AJAX_ACTION)) {
            \wp_send_json_error(['message' => \__('You are not allowed to do this.', 'reviewx')], 403);
        }
        $uid = isset($_POST['uid']) ? \sanitize_text_field(\wp_unslash($_POST['uid'])) : '';
        $decision = isset($_POST['decision']) ? \sanitize_key(\wp_unslash($_POST['decision'])) : '';
        if ($uid === '' || !\in_array($decision, ['accept', 'decline', 'later', 'seen'], \true)) {
            \wp_send_json_error(['message' => \__('Something went wrong. Please try again.', 'reviewx')], 422);
        }
        $userId = \get_current_user_id();
        if ($decision === 'later' || $decision === 'seen') {
            $meta = $decision === 'later' ? self::SNOOZE_META : self::DONE_META;
            $values = \array_slice((array) \get_user_meta($userId, $meta, \true), -50, null, \true);
            $values[$uid] = $decision === 'later' ? \time() + 3 * \DAY_IN_SECONDS : 1;
            \update_user_meta($userId, $meta, $values);
            \wp_send_json_success();
        }
        try {
            $response = (new StoreTransferApi(15.0))->decide($uid, ['decision' => $decision, 'include_settings' => !empty($_POST['settings'])]);
            $status = (int) $response->getStatusCode();
            $body = \json_decode((string) $response, \true);
        } catch (\Throwable $e) {
            $status = 503;
            $body = [];
        }
        self::forget();
        if ($status === 200) {
            \wp_send_json_success();
        }
        $reason = (string) ($body['data']['errors']['reason'] ?? '');
        $messages = ['already_decided' => \__('This was already decided, in WordPress or in the ReviewX portal.', 'reviewx'), 'already_moved' => \__('These questions were already moved to another store.', 'reviewx'), 'declined' => \__('You chose not to move these questions. That choice is final.', 'reviewx'), 'store_gone' => \__('The earlier store was deleted.', 'reviewx'), 'busy' => \__('A move is running. Please try again in a minute.', 'reviewx')];
        \wp_send_json_error(['message' => $messages[$reason] ?? \__('ReviewX Cloud did not answer. Please try again.', 'reviewx')], $status >= 400 ? $status : 503);
    }
    private static function offer(array $item, bool $settingsOn, string $inline) : string
    {
        $from = '<strong>' . \esc_html($item['from']) . '</strong>';
        $counts = \sprintf(
            /* translators: 1: number of questions, 2: number of answers */
            \esc_html__('%1$s questions and %2$s answers', 'reviewx'),
            \number_format_i18n($item['questions']),
            \number_format_i18n($item['answers'])
        );
        $text = \sprintf(
            /* translators: 1: domain of the earlier store, 2: "12 questions and 30 answers" */
            \esc_html__('We found your earlier store %1$s in your ReviewX account, with %2$s. Move them to this store? The earlier store is then deleted after 7 days.', 'reviewx'),
            $from,
            $counts
        );
        $switch = \sprintf('<button type="button" class="rvx-transfer-switch" role="switch" aria-checked="%1$s" data-rvx-transfer-switch><span class="rvx-transfer-switch__track" aria-hidden="true"></span>%2$s</button>', $settingsOn ? 'true' : 'false', \esc_html__('Also use its settings here (replaces this store\'s settings)', 'reviewx'));
        $buttons = '<button type="button" class="button button-primary" data-rvx-transfer-do="accept">' . \esc_html__('Move to this store', 'reviewx') . '</button> ' . '<button type="button" class="button" data-rvx-transfer-do="later">' . \esc_html__('Decide later', 'reviewx') . '</button> ' . '<button type="button" class="button button-link-delete" data-rvx-transfer-do="ask-decline">' . \esc_html__('No, never', 'reviewx') . '</button>';
        $dialog = '<dialog class="rvx-transfer-dialog" aria-labelledby="rvx-transfer-title-' . \esc_attr($item['uid']) . '">' . '<h2 id="rvx-transfer-title-' . \esc_attr($item['uid']) . '">' . \esc_html__('Never move these questions?', 'reviewx') . '</h2>' . '<p>' . \sprintf(
            /* translators: %s: domain of the earlier store */
            \esc_html__('The questions and settings of %s will never be moved to any of your stores. You can still export them in the ReviewX portal until the earlier store is deleted.', 'reviewx'),
            $from
        ) . '</p><p class="rvx-transfer-dialog__actions">' . '<button type="button" class="button" data-rvx-transfer-do="close">' . \esc_html__('Keep the choice open', 'reviewx') . '</button> ' . '<button type="button" class="button button-primary rvx-transfer-danger" data-rvx-transfer-do="decline">' . \esc_html__('Never move them', 'reviewx') . '</button></p></dialog>';
        return self::box('info', $item['uid'], $inline, '<strong>' . \esc_html__('Questions from your earlier store', 'reviewx') . '</strong> ' . $text, '<p>' . $switch . '</p><p class="rvx-transfer-actions">' . $buttons . '</p>' . $dialog);
    }
    private static function done(array $item, string $inline) : string
    {
        $text = \sprintf(
            /* translators: 1: domain of the earlier store, 2: number of questions, 3: number of answers */
            \esc_html__('The questions of %1$s are now on this store: %2$s questions and %3$s answers.', 'reviewx'),
            '<strong>' . \esc_html($item['from']) . '</strong>',
            \number_format_i18n($item['result_questions']),
            \number_format_i18n($item['result_answers'])
        );
        if ($item['unmatched'] > 0) {
            $text .= ' ' . \sprintf(
                /* translators: %s: number of questions */
                \esc_html__('%s of them belong to products that were not found here. Shoppers do not see them until you choose a page for each one:', 'reviewx'),
                \number_format_i18n($item['unmatched'])
            ) . ' <a href="' . \esc_url(\admin_url('admin.php?page=reviewx_questions')) . '">' . \esc_html__('open Questions', 'reviewx') . '</a>.';
        }
        return self::box('success', $item['uid'], $inline, $text, '', \true);
    }
    private static function box(string $level, string $uid, string $inline, string $text, string $extra = '', bool $dismissible = \false) : string
    {
        return \sprintf('<div class="notice notice-%1$s rvx-notice rvx-store-transfer%2$s%3$s" data-rvx-transfer="%4$s"><p>%5$s</p>%6$s</div>', \esc_attr($level), \esc_attr($inline), $dismissible ? ' is-dismissible' : '', \esc_attr($uid), $text, $extra);
    }
    /** Keep only what the notice needs, as plain values. */
    private static function clean($item) : ?array
    {
        if (!\is_array($item) || empty($item['uid']) || empty($item['status']) || empty($item['from']['domain'])) {
            return null;
        }
        $result = (array) ($item['result'] ?? []);
        return ['uid' => (string) $item['uid'], 'status' => (string) $item['status'], 'from' => (string) $item['from']['domain'], 'questions' => (int) ($item['from']['questions'] ?? 0), 'answers' => (int) ($item['from']['answers'] ?? 0), 'include_settings' => !empty($item['include_settings']), 'result_questions' => (int) ($result['questions'] ?? 0), 'result_answers' => (int) ($result['answers'] ?? 0), 'unmatched' => (int) ($result['unmatched'] ?? 0)];
    }
    private static function script() : void
    {
        ?>
<style>
.rvx-store-transfer .rvx-transfer-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.rvx-transfer-switch{display:inline-flex;align-items:center;gap:8px;background:none;border:0;padding:0;cursor:pointer;color:inherit;font:inherit}
.rvx-transfer-switch__track{position:relative;width:32px;height:18px;border-radius:9px;background:#8c8f94;transition:background .15s}
.rvx-transfer-switch__track::after{content:"";position:absolute;top:2px;left:2px;width:14px;height:14px;border-radius:50%;background:#fff;transition:transform .15s}
.rvx-transfer-switch[aria-checked="true"] .rvx-transfer-switch__track{background:#2271b1}
.rvx-transfer-switch[aria-checked="true"] .rvx-transfer-switch__track::after{transform:translateX(14px)}
[dir="rtl"] .rvx-transfer-switch[aria-checked="true"] .rvx-transfer-switch__track::after{transform:translateX(-14px)}
.rvx-transfer-switch:focus-visible{outline:2px solid #2271b1;outline-offset:2px;border-radius:4px}
.rvx-transfer-dialog{max-width:440px;border:0;border-radius:8px;padding:20px 24px;box-shadow:0 10px 30px rgba(0,0,0,.25)}
.rvx-transfer-dialog::backdrop{background:rgba(0,0,0,.4)}
.rvx-transfer-dialog h2{margin-top:0}
.rvx-transfer-dialog__actions{display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap}
.button.rvx-transfer-danger{background:#b32d2e;border-color:#b32d2e}
.rvx-store-transfer .rvx-transfer-error{color:#b32d2e}
</style>
<script>
(function(){
  var ajax=<?php 
        echo \wp_json_encode(\admin_url('admin-ajax.php'));
        ?>,nonce=<?php 
        echo \wp_json_encode(\wp_create_nonce(self::AJAX_ACTION));
        ?>,action=<?php 
        echo \wp_json_encode(self::AJAX_ACTION);
        ?>;
  function send(box,decision,settings){
    var d=new FormData();d.append('action',action);d.append('nonce',nonce);d.append('uid',box.getAttribute('data-rvx-transfer'));d.append('decision',decision);if(settings)d.append('settings','1');
    box.querySelectorAll('button').forEach(function(b){b.disabled=true;});
    return fetch(ajax,{method:'POST',credentials:'same-origin',body:d}).then(function(r){return r.json();}).then(function(res){
      if(res&&res.success){if(decision==='later'||decision==='seen'){box.remove();}else{window.location.reload();}return;}
      box.querySelectorAll('button').forEach(function(b){b.disabled=false;});
      var p=box.querySelector('.rvx-transfer-error')||box.appendChild(Object.assign(document.createElement('p'),{className:'rvx-transfer-error'}));
      p.setAttribute('role','alert');p.textContent=(res&&res.data&&res.data.message)||'';
    });
  }
  document.addEventListener('click',function(e){
    var sw=e.target.closest('[data-rvx-transfer-switch]');
    if(sw){sw.setAttribute('aria-checked',sw.getAttribute('aria-checked')==='true'?'false':'true');return;}
    var dismiss=e.target.closest('.rvx-store-transfer .notice-dismiss');
    if(dismiss){send(dismiss.closest('.rvx-store-transfer'),'seen');return;}
    var b=e.target.closest('[data-rvx-transfer-do]');if(!b)return;
    var box=b.closest('.rvx-store-transfer'),what=b.getAttribute('data-rvx-transfer-do'),dlg=box.querySelector('dialog');
    if(what==='ask-decline'){dlg&&dlg.showModal();return;}
    if(what==='close'){dlg&&dlg.close();return;}
    if(what==='decline'&&dlg)dlg.close();
    var on=b.hasAttribute('data-rvx-settings')?b.getAttribute('data-rvx-settings')==='1':((box.querySelector('[data-rvx-transfer-switch]')||{}).getAttribute&&box.querySelector('[data-rvx-transfer-switch]').getAttribute('aria-checked')==='true');
    send(box,what,on);
  });
})();
</script>
        <?php 
    }
}
