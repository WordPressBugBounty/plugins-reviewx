<?php

namespace ReviewX\Sync\Bulk;

\defined('ABSPATH') || exit;
use ReviewX\Services\CacheServices;
use ReviewX\Sync\Payload\Line;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Helper;
use ReviewX\Utilities\SiteMove;
/**
 * Exports the store and hands the file to ReviewX Cloud, a little per request.
 *
 * One request used to do all of it. On a large store that request ran out of memory or was
 * killed by the host, nothing was sent, and nobody was told. Here a request does small units
 * (list some ids, write some records, send one chunk) for a few seconds and saves its place
 * after each one, so a request that dies costs one unit and the next request goes on from there.
 *
 * tick() is safe to call from anywhere at any time: one process works, the others return.
 * Who calls it, and when, is Ticker's business.
 */
final class Runner
{
    /** tick(): another process is working on it. */
    public const BUSY = -1;
    private const SLICE_SECONDS = 20;
    private const MIN_SLICE_SECONDS = 5;
    private const MEMORY_SHARE = 0.8;
    private const CLAIM_TTL = 120;
    /** For units that cannot be split: listing every order id, sending a chunk (HTTP timeout 300 s). */
    private const LONG_CLAIM_TTL = 360;
    private const BATCH = 100;
    /** A batch slower than this is halved, one faster than FAST_BATCH_SECONDS doubled. */
    private const SLOW_BATCH_SECONDS = 5.0;
    private const FAST_BATCH_SECONDS = 1.0;
    /** The same unit killed the process this many times: do without it. */
    private const MAX_CRASHES = 3;
    private const MAX_CONSECUTIVE_SKIPS = 10;
    private const MAX_RESTARTS = 3;
    private const MAX_ERRORS = 20;
    private const MIN_CHUNK_BYTES = 4 * 1024 * 1024;
    /** Seconds to wait after the 1st, 2nd, ... failure in a row. The last one repeats. */
    private const BACKOFF = [15, 30, 60, 120, 300, 600];
    /** About a day of the above. */
    private const PATIENT = 150;
    /** The cloud works on one run per post type; ask again this often, for six hours. */
    private const CLOUD_BUSY_WAIT = 120;
    private const CLOUD_BUSY_LIMIT = 180;
    /** A failed run starts again by itself after this many seconds, then gives up. */
    private const RETRY_AFTER = [600, 3600, 21600];
    private ?string $claim = null;
    /** @var array budget, waiting time and crash marker; saved together with $run */
    private array $state = [];
    /** @var array|null the export being worked on, changed in memory while a unit runs */
    private ?array $run = null;
    /** @var array state and run as last saved */
    private array $saved = [];
    /** @var array<string, array> Sources::steps() per post type */
    private array $steps = [];
    /** Freed in the shutdown handler, which has to work after "Allowed memory size exhausted". */
    private ?string $reserve = null;
    /* ---- entry points ----------------------------------------------------- */
    /**
     * Work for one slice.
     *
     * @param int|null $seconds shorter slice, for a request somebody is waiting for
     * @return int|null seconds until there is more to do (0: now), null when everything is done, BUSY
     */
    public function tick(?int $seconds = null) : ?int
    {
        if (!\ReviewX\Sync\Bulk\JobStore::active()) {
            return null;
        }
        if (SiteMove::isMoved()) {
            return 600;
            // paused until the admin resyncs on the new domain
        }
        $this->claim = \ReviewX\Sync\Bulk\JobStore::acquire(self::CLAIM_TTL);
        if ($this->claim === null) {
            return self::BUSY;
        }
        $budget = $this->prepareProcess();
        try {
            return $this->slice(\min($seconds ?? $budget, $budget));
        } catch (\ReviewX\Sync\Bulk\ClaimLost $e) {
            $this->claim = null;
            return self::BUSY;
        } finally {
            if ($this->claim !== null) {
                \ReviewX\Sync\Bulk\JobStore::release($this->claim);
                $this->claim = null;
            }
            $this->reserve = null;
        }
    }
    /** Forget all waiting and half-done work, unless a process is on it right now. */
    public static function abandon() : bool
    {
        $claim = \ReviewX\Sync\Bulk\JobStore::acquire(self::CLAIM_TTL);
        if ($claim === null) {
            return \false;
        }
        \ReviewX\Sync\Bulk\ExportFile::deleteLeftovers();
        \ReviewX\Sync\Bulk\JobStore::wipe();
        return \true;
    }
    /** Ask for the failed run once more, a while later. False when it was tried often enough. */
    public static function retryLater(string $postType, string $from, int $retry) : bool
    {
        if (!isset(self::RETRY_AFTER[$retry])) {
            return \false;
        }
        foreach (\ReviewX\Sync\Bulk\JobStore::requests() as $request) {
            if ($request['type'] === $postType) {
                return \true;
                // somebody already asked for a newer one
            }
        }
        \ReviewX\Sync\Bulk\JobStore::request($postType, $from, \time() + self::RETRY_AFTER[$retry], $retry + 1);
        \ReviewX\Sync\Bulk\Ticker::arm(self::RETRY_AFTER[$retry]);
        return \true;
    }
    /**
     * What this site is doing right now, for the screens.
     *
     * @return array{phase:string, post_type:string, since:int, progress_at:int, percentage:int, message:string}|null
     */
    public static function current() : ?array
    {
        if (!\ReviewX\Sync\Bulk\JobStore::active()) {
            return null;
        }
        $state = \ReviewX\Sync\Bulk\JobStore::state();
        $run = $state['run'] ?? null;
        if (!\is_array($run)) {
            foreach (\ReviewX\Sync\Bulk\JobStore::requests() as $request) {
                if ((int) $request['retry'] === 0 || (int) $request['not_before'] <= \time()) {
                    return ['phase' => 'scheduled', 'post_type' => (string) $request['type'], 'since' => (int) $request['at'], 'progress_at' => \max((int) $request['at'], (int) $request['not_before']), 'percentage' => 0, 'message' => \__('Starting the sync', 'reviewx')];
                }
            }
            return null;
        }
        $exporting = $run['phase'] === 'export' || $run['phase'] === 'probe';
        $percentage = 95;
        $message = \__('Checking the export file', 'reviewx');
        if ($exporting) {
            $done = $run['mode'] === 'rows' && $run['total'] > 0 ? $run['pos'] / $run['total'] : 0;
            $percentage = (int) \floor(90 * \min(1, ($run['step'] + $done) / \max(1, $run['step_count'])));
            $message = $run['mode'] === 'rows' && $run['total'] > 0 ? \sprintf(\__('Preparing %1$s: %2$s of %3$s', 'reviewx'), $run['label'], \number_format_i18n($run['pos']), \number_format_i18n($run['total'])) : \__('Preparing your store data', 'reviewx');
        } elseif ($run['phase'] === 'push' && $run['manifest']) {
            $chunks = self::chunkCount($run);
            $percentage = 95 + (int) \floor(5 * $run['chunk'] / $chunks);
            /* translators: 1: part being sent, 2: number of parts */
            $message = \sprintf(\__('Sending to ReviewX Cloud: part %1$d of %2$d', 'reviewx'), \min($chunks, $run['chunk'] + 1), $chunks);
        } elseif ($run['phase'] === 'pull') {
            $percentage = 98;
            $message = \__('Handing the data to ReviewX Cloud', 'reviewx');
        }
        if ((int) ($state['not_before'] ?? 0) > \time() && !empty($run['waiting_for'])) {
            $message = (string) $run['waiting_for'];
        }
        return ['phase' => $exporting ? 'exporting' : 'sending', 'post_type' => (string) $run['type'], 'since' => (int) $run['started_at'], 'progress_at' => \max((int) $run['progress_at'], (int) ($state['not_before'] ?? 0)), 'percentage' => $percentage, 'message' => $message, 'run_id' => (string) $run['run_id']];
    }
    /* ---- slice ------------------------------------------------------------ */
    /** @return int seconds one slice may take */
    private function prepareProcess() : int
    {
        $limit = (int) \ini_get('max_execution_time');
        // The slice limits itself; the guard keeps this safe on hosts where the function is disabled.
        if (\function_exists('set_time_limit')) {
            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
            @\set_time_limit(0);
        }
        if (\function_exists('ignore_user_abort')) {
            @\ignore_user_abort(\true);
        }
        // Full float precision in the exported JSON; without it ratings round badly.
        // phpcs:ignore WordPress.PHP.IniSet.Risky, Squiz.PHP.DiscouragedFunctions.Discouraged
        @\ini_set('serialize_precision', '-1');
        \wp_raise_memory_limit('admin');
        $this->reserve = \str_repeat('x', 1048576);
        \register_shutdown_function([$this, 'onShutdown']);
        /** Seconds the sync may work in one request. */
        $seconds = (int) \apply_filters('reviewx_sync_slice_seconds', self::SLICE_SECONDS);
        if ($limit > 0) {
            $seconds = \min($seconds, (int) \floor($limit / 2));
        }
        return \max(1, $seconds);
    }
    /** The process ended inside a unit (fatal error, exit() in a hook): let the next one start at once. */
    public function onShutdown() : void
    {
        $this->reserve = null;
        if ($this->claim === null) {
            return;
        }
        $error = \error_get_last();
        if ($error && \in_array($error['type'], [\E_ERROR, \E_CORE_ERROR, \E_COMPILE_ERROR, \E_USER_ERROR, \E_RECOVERABLE_ERROR], \true)) {
            $this->saved['last_error'] = \mb_substr((string) \strtok((string) $error['message'], "\n"), 0, 300);
            \ReviewX\Sync\Bulk\JobStore::saveState($this->saved);
        }
        \ReviewX\Sync\Bulk\JobStore::release($this->claim);
        $this->claim = null;
        \ReviewX\Sync\Bulk\Ticker::kick();
    }
    private function slice(int $seconds) : ?int
    {
        $this->saved = (\ReviewX\Sync\Bulk\JobStore::state() ?? []) + ['run' => null, 'open' => \false, 'budget' => self::SLICE_SECONDS, 'not_before' => 0, 'last_error' => ''];
        $this->state = $this->saved;
        $this->run = $this->saved['run'];
        unset($this->state['run']);
        if ($this->state['open']) {
            $this->afterCrash();
            // the previous slice never came to its end
        }
        $wait = (int) $this->state['not_before'] - \time();
        if ($wait > 0) {
            $this->state['open'] = \false;
            $this->save();
            return $wait;
        }
        $this->state['open'] = \true;
        $this->save();
        $deadline = \microtime(\true) + \min($seconds, (int) $this->state['budget']);
        do {
            if ($this->run === null) {
                $next = $this->next();
                if ($next !== 0) {
                    \ReviewX\Sync\Bulk\JobStore::finish();
                    return $next;
                }
            } else {
                $this->unit();
            }
            $this->save();
        } while ($this->state['not_before'] <= \time() && \microtime(\true) < $deadline && self::memoryLeft());
        $this->state['open'] = \false;
        $this->save();
        return \max(0, (int) $this->state['not_before'] - \time());
    }
    /** Saves only while the claim is ours, so a process that was given up on cannot turn back the clock. */
    private function save() : void
    {
        $this->hold(self::CLAIM_TTL);
        $next = ['run' => $this->run] + $this->state;
        if (!\ReviewX\Sync\Bulk\JobStore::saveState($next)) {
            global $wpdb;
            throw new \ReviewX\Sync\Bulk\ClaimLost('Could not save the sync position: ' . \esc_html($wpdb->last_error));
        }
        $this->saved = $next;
    }
    private function hold(int $ttl) : void
    {
        $claim = \ReviewX\Sync\Bulk\JobStore::renew((string) $this->claim, $ttl);
        if ($claim === null) {
            throw new \ReviewX\Sync\Bulk\ClaimLost('Another process continued this sync.');
        }
        $this->claim = $claim;
    }
    private static function memoryLeft() : bool
    {
        $limit = \wp_convert_hr_to_bytes((string) \ini_get('memory_limit'));
        return $limit <= 0 || \memory_get_usage() < $limit * self::MEMORY_SHARE;
    }
    /* ---- run -------------------------------------------------------------- */
    /** Start the next waiting request. @return int|null 0 when a run started, else as tick() */
    private function next() : ?int
    {
        $wait = null;
        foreach (\ReviewX\Sync\Bulk\JobStore::requests() as $request) {
            $delay = (int) $request['not_before'] - \time();
            if ($delay > 0) {
                $wait = $wait === null ? $delay : \min($wait, $delay);
                continue;
            }
            \ReviewX\Sync\Bulk\ExportFile::deleteLeftovers();
            $this->state['budget'] = self::SLICE_SECONDS;
            $this->state['last_error'] = '';
            $this->state['not_before'] = 0;
            $this->run = $this->fresh(\sanitize_key($request['type']), \sanitize_key($request['from']) ?: 'default', (int) $request['retry']);
            $run = $this->run;
            // Saved before the request is taken off the list: dying in between repeats it, never loses it.
            $this->save();
            \ReviewX\Sync\Bulk\Reporter::start($run['run_id'], $run['type'], $run['from'], $run['retry']);
            \ReviewX\Sync\Bulk\JobStore::take($request);
            return 0;
        }
        return $wait;
    }
    private function fresh(string $type, string $from, int $retry) : array
    {
        return [
            'run_id' => \ReviewX\Sync\Bulk\Manifest::newRunId($type),
            'uid' => (string) Client::getUid(),
            'type' => $type,
            'from' => $from,
            'retry' => $retry,
            'schema' => 0,
            'phase' => 'probe',
            // export position
            'step' => 0,
            'step_count' => 1,
            'label' => '',
            'mode' => 'list',
            'after' => 0,
            'total' => 0,
            'pos' => 0,
            'bytes' => 0,
            'lines' => 0,
            // export pace
            'batch' => self::BATCH,
            'max_batch' => self::BATCH,
            'single_until' => 0,
            'skips' => 0,
            // sending
            'manifest' => null,
            'chunk' => 0,
            'push_fails' => 0,
            'unsure' => \false,
            // trouble
            'crash_at' => '',
            'crashes' => 0,
            'waits' => 0,
            'waiting_for' => '',
            'restarts' => 0,
            'errors' => [],
            'started_at' => \time(),
            'progress_at' => \time(),
        ];
    }
    private function unit() : void
    {
        $before = $this->place();
        try {
            if ($this->run['uid'] !== (string) Client::getUid()) {
                // Connected to another cloud site meanwhile: every id in the file belongs to the old one.
                $this->restart(\__('The site was connected again while its data was being exported.', 'reviewx'));
                return;
            }
            switch ($this->run['phase']) {
                case 'probe':
                    $this->probe();
                    break;
                case 'export':
                    $this->export();
                    break;
                case 'seal':
                    $this->seal();
                    break;
                case 'push':
                    $this->push();
                    break;
                default:
                    $this->pull();
            }
        } catch (\ReviewX\Sync\Bulk\ClaimLost $e) {
            throw $e;
        } catch (\ReviewX\Sync\Bulk\ExportLost $e) {
            $this->restart($e->getMessage());
        } catch (\Throwable $e) {
            Helper::rvxLog('ReviewX sync (' . $before . '): ' . $e->getMessage());
            if ($this->run === null) {
                return;
                // it had ended already
            }
            $this->run = \array_merge($this->saved['run'], ['errors' => $this->run['errors'] ?? []]);
            $this->onError($e);
        }
        if ($this->run !== null && $this->state['not_before'] <= \time() && $this->place() !== $before) {
            $this->run['progress_at'] = \time();
            $this->run['waits'] = 0;
            $this->run['waiting_for'] = '';
        }
    }
    /** The unit the run is at, as a string. */
    private function place() : string
    {
        $run = $this->run;
        if ($run === null) {
            return '';
        }
        return \implode(':', [$run['run_id'], $run['phase'], $run['step'], $run['mode'], $run['mode'] === 'rows' ? $run['pos'] : $run['after'], $run['chunk']]);
    }
    /* ---- units ------------------------------------------------------------ */
    /** Which format the cloud reads. Asked first: it decides how every line is written. */
    private function probe() : void
    {
        $answer = \ReviewX\Sync\Bulk\Transport::ask();
        if ($answer === \ReviewX\Sync\Bulk\Transport::UNREACHABLE) {
            $this->postpone(\__('ReviewX Cloud could not be reached. Trying again shortly.', 'reviewx'), self::PATIENT);
            return;
        }
        if ($answer === \ReviewX\Sync\Bulk\Transport::REFUSED) {
            $this->refused();
            return;
        }
        $this->run['schema'] = $answer;
        $this->run['phase'] = 'export';
        $this->enter(0);
    }
    private function export() : void
    {
        $step = $this->steps()[$this->run['step']] ?? null;
        if ($step === null) {
            $this->run['phase'] = 'seal';
            return;
        }
        $file = new \ReviewX\Sync\Bulk\ExportFile($this->run['type'], $this->run['run_id']);
        if ($this->run['mode'] === 'list') {
            $this->hold(self::LONG_CLAIM_TTL);
            $ids = $step['ids']($this->run['after']);
            Helper::failOnDbError();
            $this->hold(self::CLAIM_TTL);
            $file->appendIds($ids, $this->run['total']);
            $this->run['total'] += \count($ids);
            $this->run['after'] = $ids ? (int) \end($ids) : $this->run['after'];
            if (!$ids || !empty($step['whole'])) {
                $this->run['mode'] = 'rows';
            }
            return;
        }
        if ($this->run['pos'] >= $this->run['total']) {
            $this->enter($this->run['step'] + 1);
            return;
        }
        $size = $this->run['pos'] < $this->run['single_until'] ? 1 : (int) $this->run['batch'];
        $ids = $file->readIds($this->run['pos'], \min($size, $this->run['total'] - $this->run['pos']));
        $started = \microtime(\true);
        $out = '';
        $schema = (int) $this->run['schema'];
        Helper::setJsonlLineShaper(static function (array $row) use($schema) : array {
            return Line::shape($row, $schema);
        });
        try {
            $lines = $step['render']($ids, $out);
        } finally {
            Helper::setJsonlLineShaper(null);
        }
        \ReviewX\Sync\Bulk\Sources::freeMemory();
        $this->hold(self::CLAIM_TTL);
        $this->run['bytes'] = $file->append($out, $this->run['bytes']);
        $this->run['lines'] += $lines;
        $this->run['pos'] += \count($ids);
        $this->run['skips'] = 0;
        $took = \microtime(\true) - $started;
        if ($size > 1 && $took > self::SLOW_BATCH_SECONDS) {
            $this->run['batch'] = (int) \max(1, \floor($this->run['batch'] / 2));
        } elseif ($took < self::FAST_BATCH_SECONDS && $this->run['pos'] >= $this->run['single_until']) {
            $this->run['batch'] = (int) \min($this->run['max_batch'], $this->run['batch'] * 2);
        }
    }
    private function enter(int $index) : void
    {
        $steps = $this->steps();
        $step = $steps[$index] ?? null;
        $this->run['step'] = $index;
        $this->run['step_count'] = \count($steps);
        $this->run['label'] = $step['label'] ?? '';
        $this->run['pos'] = 0;
        $this->run['after'] = 0;
        $this->run['single_until'] = 0;
        $this->run['skips'] = 0;
        $this->run['mode'] = empty($step['reuse']) ? 'list' : 'rows';
        if ($this->run['mode'] === 'list') {
            $this->run['total'] = 0;
        }
    }
    private function steps() : array
    {
        $type = $this->run['type'];
        return $this->steps[$type] ?? ($this->steps[$type] = \ReviewX\Sync\Bulk\Sources::steps($type));
    }
    private function seal() : void
    {
        if ($this->run['lines'] === 0 && $this->run['errors']) {
            $this->fail((string) \end($this->run['errors']));
            return;
        }
        $this->hold(self::LONG_CLAIM_TTL);
        $manifest = (new \ReviewX\Sync\Bulk\ExportFile($this->run['type'], $this->run['run_id']))->seal($this->run['run_id'], $this->run['type'], $this->run['from'], $this->run['schema'], $this->run['bytes'], $this->run['lines']);
        $this->run['manifest'] = $manifest->fields();
        $this->run['chunk'] = 0;
        $this->run['phase'] = $this->run['schema'] >= Line::SCHEMA_V2 ? 'push' : 'pull';
        // Saved at once: the file has its final name now, sealing it again would not find it.
        $this->save();
        \ReviewX\Sync\Bulk\Reporter::update($this->run['run_id'], ['status' => 'exported', 'schema' => $manifest->schema, 'lines' => $manifest->lines, 'bytes' => $manifest->bytes, 'sha256' => $manifest->sha256, 'errors' => $this->run['errors'], 'exported_at' => \gmdate('c')]);
    }
    /** One chunk per unit; the cloud keeps the ones it has. */
    private function push() : void
    {
        if ($this->alreadyAccepted('push')) {
            return;
        }
        $this->hold(self::LONG_CLAIM_TTL);
        $count = self::chunkCount($this->run);
        $answer = (new \ReviewX\Sync\Bulk\Transport())->pushChunk($this->manifest(), $this->run['chunk'], $count, self::chunkBytes($this->run));
        $code = $answer['status'];
        if ($code >= 200 && $code < 300) {
            $this->run['chunk']++;
            $this->run['push_fails'] = 0;
            if ($this->run['chunk'] >= $count) {
                $this->accepted('push');
            }
            return;
        }
        if ($code === 422 && ($answer['body']['data']['reason'] ?? '') === 'checksum_mismatch') {
            $this->restart(\__('ReviewX Cloud received a damaged copy of the export.', 'reviewx'));
            return;
        }
        if ($this->refusedOrBusy($code)) {
            return;
        }
        // Lost on the way or a cloud error. The chunk may have arrived, which is only a question
        // for the last one: that one starts the import.
        $this->run['push_fails']++;
        $this->run['unsure'] = $this->run['chunk'] >= $count - 1;
        $temporary = $code === 0 || $code >= 500;
        if (!$temporary || $this->run['push_fails'] >= 3 || ($answer['body']['data']['reason'] ?? '') === 'storage_unavailable') {
            $this->note(\sprintf('push skipped: chunk %d/%d answered %d %s', $this->run['chunk'] + 1, $count, $code, \mb_substr((string) ($answer['body']['message'] ?? ''), 0, 120)));
            $this->run['phase'] = 'pull';
            return;
        }
        $this->postpone(\__('ReviewX Cloud could not be reached. Trying again shortly.', 'reviewx'), self::PATIENT);
    }
    /** Tell the cloud where to fetch the file. */
    private function pull() : void
    {
        if ($this->alreadyAccepted('pull')) {
            return;
        }
        $this->hold(self::LONG_CLAIM_TTL);
        $answer = (new \ReviewX\Sync\Bulk\Transport())->pull($this->manifest());
        $code = $answer['status'];
        if ($code >= 200 && $code < 300) {
            $this->accepted($answer['transport']);
            return;
        }
        if ($code === 404 && $this->run['schema'] >= Line::SCHEMA_V2) {
            // The probe said v2 but the cloud disagrees now (rollback?). The file is in v2 shape.
            \ReviewX\Sync\Bulk\Transport::forgetProbe();
            $this->restart('ReviewX Cloud no longer serves sync v2.');
            return;
        }
        if ($this->refusedOrBusy($code)) {
            return;
        }
        $this->run['unsure'] = \true;
        /* translators: %d: HTTP status code */
        $this->postpone(\sprintf(\__('ReviewX Cloud did not accept the data (%d). Trying again shortly.', 'reviewx'), $code), $code === 0 || $code >= 500 ? self::PATIENT : 5);
    }
    /** An answer got lost: ask before sending the same run twice. */
    private function alreadyAccepted(string $transport) : bool
    {
        if (!$this->run['unsure'] || $this->run['schema'] < Line::SCHEMA_V2) {
            return \false;
        }
        $status = \ReviewX\Sync\Bulk\Transport::runStatus($this->run['type'], $this->run['run_id']);
        if ($status === null) {
            $this->postpone(\__('ReviewX Cloud could not be reached. Trying again shortly.', 'reviewx'), self::PATIENT);
            return \true;
        }
        $this->run['unsure'] = \false;
        if (!\in_array($status, ['received', 'verifying', 'processing', 'completed', 'partial'], \true)) {
            if ($status !== \ReviewX\Sync\Bulk\Transport::NO_RUN) {
                $this->run['chunk'] = 0;
                // it refused the run and dropped the chunks
            }
            return \false;
        }
        $this->accepted($transport);
        return \true;
    }
    private function refusedOrBusy(int $code) : bool
    {
        if (\in_array($code, [401, 403, 426], \true)) {
            $this->refused();
            return \true;
        }
        if ($code === 409) {
            // The cloud dropped the uploaded chunks when it refused the last one.
            $this->run['chunk'] = 0;
            $this->postpone(\__('ReviewX Cloud is still working on the previous sync. This one follows.', 'reviewx'), self::CLOUD_BUSY_LIMIT, self::CLOUD_BUSY_WAIT);
            return \true;
        }
        if ($code === 429) {
            $this->postpone(\__('ReviewX Cloud asked to slow down. Continuing shortly.', 'reviewx'), self::PATIENT, 60);
            return \true;
        }
        return \false;
    }
    private function refused() : void
    {
        \ReviewX\Sync\Bulk\Transport::forgetProbe();
        $this->postpone(\__('ReviewX Cloud did not accept this site\'s connection. Reconnect ReviewX and sync again.', 'reviewx'), 3, 60);
    }
    private function manifest() : \ReviewX\Sync\Bulk\Manifest
    {
        $run = $this->run;
        $m = $run['manifest'];
        $path = \ReviewX\Sync\Bulk\ExportFile::path($run['type']);
        \clearstatcache(\true, $path);
        if (!\is_file($path) || \filesize($path) !== (int) $m['bytes']) {
            throw new \ReviewX\Sync\Bulk\ExportLost('The finished export file was removed before it was sent.');
        }
        return new \ReviewX\Sync\Bulk\Manifest($m['run_id'], $m['post_type'], $m['from'], (int) $m['schema'], (int) $m['lines'], (int) $m['bytes'], $m['sha256'], $path);
    }
    /** Small enough for a slow uplink; few enough for the cloud's limit of calls per minute. */
    private static function chunkBytes(array $run) : int
    {
        return (int) \min(\ReviewX\Sync\Bulk\Transport::CHUNK_BYTES, \max(self::MIN_CHUNK_BYTES, \ceil((int) $run['manifest']['bytes'] / 40)));
    }
    private static function chunkCount(array $run) : int
    {
        return (int) \max(1, \ceil((int) $run['manifest']['bytes'] / self::chunkBytes($run)));
    }
    /* ---- outcomes --------------------------------------------------------- */
    private function accepted(string $transport) : void
    {
        $run = $this->run;
        \ReviewX\Sync\Bulk\Reporter::update($run['run_id'], ['status' => 'processing', 'transport' => $transport, 'errors' => $run['errors'], 'incomplete' => (bool) \array_filter($run['errors'], static function (string $error) : bool {
            return \strpos($error, 'push skipped') !== 0;
        })]);
        \ReviewX\Sync\Bulk\Reporter::clearNotice();
        if ($transport === 'push') {
            \ReviewX\Sync\Bulk\ExportFile::forget($run['type']);
        }
        $this->run = null;
        $this->state['not_before'] = 0;
        $this->save();
        try {
            (new CacheServices())->refreshPendingReviewNoticeSummary();
        } catch (\Throwable $e) {
            Helper::rvxLog('ReviewX sync: ' . $e->getMessage());
        }
    }
    /** Try the same unit again later. After $limit times in a row the run fails with $why. */
    private function postpone(string $why, int $limit, int $seconds = 0) : void
    {
        if ($this->run['waits'] >= $limit) {
            $this->fail($why);
            return;
        }
        $this->state['not_before'] = \time() + ($seconds ?: self::BACKOFF[\min($this->run['waits'], \count(self::BACKOFF) - 1)]);
        $this->run['waits']++;
        $this->run['waiting_for'] = $why;
    }
    private function restart(string $why) : void
    {
        $run = $this->run;
        if ($run['restarts'] >= self::MAX_RESTARTS || !Client::has()) {
            $this->fail($why);
            return;
        }
        (new \ReviewX\Sync\Bulk\ExportFile($run['type'], $run['run_id']))->delete();
        $again = $this->fresh($run['type'], $run['from'], $run['retry']);
        $again['restarts'] = $run['restarts'] + 1;
        $again['started_at'] = $run['started_at'];
        $again['max_batch'] = $run['max_batch'];
        $this->run = $again;
        // A new run id: the cloud may hold chunks or a verdict under the old one.
        \ReviewX\Sync\Bulk\Reporter::update($run['run_id'], ['run_id' => $again['run_id'], 'status' => 'exporting', 'lines' => 0, 'bytes' => 0, 'errors' => []]);
        Helper::rvxLog('ReviewX sync starts over: ' . $why);
    }
    private function fail(string $why) : void
    {
        $run = $this->run;
        (new \ReviewX\Sync\Bulk\ExportFile($run['type'], $run['run_id']))->delete();
        \ReviewX\Sync\Bulk\Reporter::fail($run['run_id'], $why);
        $this->run = null;
        $this->state['not_before'] = 0;
        $this->save();
        if (Client::has()) {
            self::retryLater($run['type'], $run['from'], $run['retry']);
        }
    }
    /** The unit threw. The run is back at the position before it. */
    private function onError(\Throwable $e) : void
    {
        if ($e instanceof \ReviewX\Sync\Bulk\DbError) {
            $this->postpone(\__('The database did not answer. Trying again shortly.', 'reviewx'), 20);
            return;
        }
        if ($this->run['phase'] !== 'export') {
            $this->postpone($e->getMessage(), 5);
            return;
        }
        if ($e instanceof \RuntimeException && \strpos($e->getMessage(), 'sync file') !== \false) {
            $this->postpone($e->getMessage(), 5);
            // disk full, folder not writable
            return;
        }
        if ($this->run['mode'] === 'list') {
            $this->dropStep($e->getMessage());
            return;
        }
        if ($this->run['pos'] >= $this->run['single_until'] && $this->run['batch'] > 1) {
            // One of these records is broken: go through them one by one.
            $this->run['single_until'] = \min($this->run['total'], $this->run['pos'] + $this->run['batch']);
            return;
        }
        $this->skipRecord($e->getMessage());
    }
    /** The previous process died in the unit the saved position points at. */
    private function afterCrash() : void
    {
        $why = $this->state['last_error'] !== '' ? $this->state['last_error'] : 'The server stopped the process.';
        $this->state['last_error'] = '';
        if ($this->run === null) {
            return;
        }
        $place = $this->place();
        $this->run['crashes'] = $this->run['crash_at'] === $place ? $this->run['crashes'] + 1 : 1;
        $this->run['crash_at'] = $place;
        $this->state['budget'] = (int) \max(self::MIN_SLICE_SECONDS, \floor($this->state['budget'] / 2));
        Helper::rvxLog(\sprintf('ReviewX sync was interrupted (%s, %d. time): %s', $place, $this->run['crashes'], $why));
        switch ($this->run['phase']) {
            case 'export':
                if ($this->run['mode'] === 'list') {
                    if ($this->run['crashes'] >= self::MAX_CRASHES) {
                        $this->stepCrashed($why);
                    }
                    return;
                }
                if ($this->run['crashes'] >= self::MAX_CRASHES) {
                    $this->skipRecord($why, \true);
                    return;
                }
                $this->run['max_batch'] = (int) \max(10, \floor($this->run['max_batch'] / 2));
                if ($this->run['crashes'] === 1) {
                    $this->run['batch'] = (int) \max(1, \floor($this->run['batch'] / 5));
                } else {
                    $this->run['single_until'] = \min($this->run['total'], $this->run['pos'] + \max(1, $this->run['batch']));
                }
                return;
            case 'push':
                $this->run['unsure'] = $this->run['chunk'] >= self::chunkCount($this->run) - 1;
                if ($this->run['crashes'] >= self::MAX_CRASHES) {
                    $this->note('push skipped: ' . $why);
                    $this->run['phase'] = 'pull';
                }
                return;
            default:
                $this->run['unsure'] = $this->run['phase'] === 'pull';
                if ($this->run['crashes'] > self::MAX_CRASHES) {
                    $this->fail($why);
                }
        }
    }
    private function skipRecord(string $why, bool $crashed = \false) : void
    {
        $id = (new \ReviewX\Sync\Bulk\ExportFile($this->run['type'], $this->run['run_id']))->readIds($this->run['pos'], 1)[0];
        /* translators: 1: kind of record, 2: record id, 3: error message */
        $this->note(\sprintf(\__('%1$s: record %2$d was left out: %3$s', 'reviewx'), $this->run['label'], $id, $why));
        $this->run['pos']++;
        if (++$this->run['skips'] >= self::MAX_CONSECUTIVE_SKIPS) {
            $crashed ? $this->stepCrashed($why) : $this->dropStep($why);
        }
    }
    /**
     * Not one broken record but every one: the site itself is short of memory or time. That often
     * passes, so the whole run is tried again later; only the last try sends what could be exported.
     */
    private function stepCrashed(string $why) : void
    {
        if (isset(self::RETRY_AFTER[$this->run['retry']])) {
            /* translators: 1: kind of record, 2: error message */
            $this->fail(\sprintf(\__('%1$s could not be exported: %2$s', 'reviewx'), $this->run['label'], $why));
            return;
        }
        $this->dropStep($why);
    }
    private function dropStep(string $why) : void
    {
        /* translators: 1: kind of record, 2: error message */
        $this->note(\sprintf(\__('%1$s could not be exported completely: %2$s', 'reviewx'), $this->run['label'], $why));
        $this->enter($this->run['step'] + 1);
    }
    private function note(string $error) : void
    {
        if (\count($this->run['errors']) < self::MAX_ERRORS) {
            $this->run['errors'][] = \mb_substr($error, 0, 300);
        }
    }
}
