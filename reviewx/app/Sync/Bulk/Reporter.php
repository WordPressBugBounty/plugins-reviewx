<?php

namespace ReviewX\Sync\Bulk;

\defined('ABSPATH') || exit;
/**
 * Sync run log (`rvx_sync_log` option, newest first, last 20 runs).
 *
 * Every run ends up here whatever happens — exported, pushed, pulled, failed
 * locally, rejected by the cloud, or reported back with per-line reasons —
 * so Tools → Data sync can always say what the last sync did.
 */
final class Reporter
{
    public const OPTION = 'rvx_sync_log';
    public const NOTICE_OPTION = 'rvx_sync_notice';
    public const KEEP = 20;
    /** @return array<int, array> */
    public static function all() : array
    {
        $log = \get_option(self::OPTION, []);
        return \is_array($log) ? \array_values($log) : [];
    }
    public static function find(string $runId) : ?array
    {
        foreach (self::all() as $entry) {
            if (($entry['run_id'] ?? '') === $runId) {
                return $entry;
            }
        }
        return null;
    }
    /** Whether the cloud has yet to finish a run it accepted. */
    public static function hasOpen() : bool
    {
        return \in_array('processing', \array_column(self::all(), 'status'), \true);
    }
    /** The newest run of a post type. */
    public static function latest(string $postType) : ?array
    {
        foreach (self::all() as $entry) {
            if (($entry['post_type'] ?? '') === $postType) {
                return $entry;
            }
        }
        return null;
    }
    public static function start(string $runId, string $postType, string $from, int $retry = 0) : array
    {
        $entry = ['run_id' => $runId, 'post_type' => $postType, 'from' => $from, 'retry' => $retry, 'status' => 'exporting', 'transport' => null, 'schema' => null, 'lines' => 0, 'bytes' => 0, 'sha256' => null, 'total' => 0, 'success' => 0, 'failed' => 0, 'reasons' => [], 'sample' => [], 'errors' => [], 'started_at' => \gmdate('c'), 'exported_at' => null, 'finished_at' => null];
        self::put($entry);
        return $entry;
    }
    public static function update(string $runId, array $patch) : void
    {
        // A finished run rewrote the cloud's copy of this site's data.
        if (\in_array($patch['status'] ?? '', ['completed', 'partial'], \true)) {
            (new \ReviewX\Services\CacheServices())->markCloudChanged();
        }
        $log = self::all();
        foreach ($log as $i => $entry) {
            if (($entry['run_id'] ?? '') === $runId) {
                $log[$i] = \array_merge($entry, $patch);
                \update_option(self::OPTION, \array_slice($log, 0, self::KEEP), \false);
                return;
            }
        }
        self::put(\array_merge(['run_id' => $runId], $patch));
    }
    /** Terminal local failure: exporter/transport threw. */
    public static function fail(string $runId, string $message) : void
    {
        self::update($runId, ['status' => 'failed', 'errors' => \array_merge(self::find($runId)['errors'] ?? [], [\mb_substr($message, 0, 500)]), 'finished_at' => \gmdate('c')]);
        self::notice(\sprintf(
            /* translators: %s: error message */
            \__('ReviewX data sync failed: %s', 'reviewx'),
            $message
        ));
    }
    /** Apply the cloud's completion report (`data/sync/report`). */
    public static function applyReport(array $report) : void
    {
        $runId = (string) ($report['run_id'] ?? '');
        if ($runId === '') {
            return;
        }
        if (($report['error'] ?? '') === 'superseded') {
            // Not lost: a newer run of the same data took over, and that one reports the result.
            self::update($runId, ['status' => 'stale', 'errors' => [\__('A newer sync took over.', 'reviewx')], 'finished_at' => \gmdate('c')]);
            return;
        }
        $entry = self::find($runId);
        $failed = (int) ($report['failed'] ?? 0);
        $status = (string) ($report['status'] ?? ($failed > 0 ? 'partial' : 'completed'));
        if ($status === 'completed' && !empty($entry['incomplete'])) {
            $status = 'partial';
            // the cloud took everything it got, but the export left something out
        }
        self::update($runId, ['post_type' => (string) ($report['post_type'] ?? self::find($runId)['post_type'] ?? 'product'), 'status' => $status, 'transport' => $report['transport'] ?? self::find($runId)['transport'] ?? null, 'total' => (int) ($report['total'] ?? 0), 'success' => (int) ($report['success'] ?? 0), 'failed' => $failed, 'reasons' => \array_values(\array_map(static fn($r) => ['code' => \sanitize_key((string) ($r['code'] ?? '')), 'count' => (int) ($r['count'] ?? 0), 'label' => \sanitize_text_field((string) ($r['label'] ?? ''))], (array) ($report['reasons'] ?? []))), 'sample' => \array_slice(\array_values(\array_map(static fn($s) => ['rid' => \sanitize_text_field((string) ($s['rid'] ?? '')), 'reason' => \sanitize_key((string) ($s['reason'] ?? '')), 'excerpt' => \sanitize_text_field((string) ($s['excerpt'] ?? ''))], (array) ($report['sample'] ?? []))), 0, 10), 'errors' => !empty($report['error']) ? [\sanitize_text_field((string) $report['error'])] : self::find($runId)['errors'] ?? [], 'finished_at' => \gmdate('c')]);
        if ($status === 'checksum_mismatch' || $status === 'failed') {
            self::retry($entry);
            self::notice(\sprintf(
                /* translators: 1: post type, 2: status */
                \__('ReviewX data sync for "%1$s" did not complete (%2$s). See Tools → Data sync.', 'reviewx'),
                (string) ($report['post_type'] ?? 'product'),
                $status
            ));
        } elseif ($failed > 0) {
            self::notice(\sprintf(
                /* translators: 1: number of failed lines, 2: post type */
                \_n('%1$d record could not be synced for "%2$s". See Tools → Data sync.', '%1$d records could not be synced for "%2$s". See Tools → Data sync.', $failed, 'reviewx'),
                $failed,
                (string) ($report['post_type'] ?? 'product')
            ), 'warning');
        } else {
            self::clearNotice();
        }
    }
    /** The cloud lost or refused a run it had accepted: export again, a while later. */
    public static function retry(?array $entry) : void
    {
        if ($entry !== null && ($entry['status'] ?? '') === 'processing') {
            \ReviewX\Sync\Bulk\Runner::retryLater((string) $entry['post_type'], (string) ($entry['from'] ?? 'default'), (int) ($entry['retry'] ?? 0));
        }
    }
    /** Tools → Data sync → "Clear history". */
    public static function clear() : void
    {
        \delete_option(self::OPTION);
        self::clearNotice();
    }
    public static function notice(string $message, string $level = 'error') : void
    {
        \update_option(self::NOTICE_OPTION, ['message' => $message, 'level' => $level, 'at' => \gmdate('c')], \false);
    }
    public static function clearNotice() : void
    {
        \delete_option(self::NOTICE_OPTION);
    }
    public static function currentNotice() : ?array
    {
        $n = \get_option(self::NOTICE_OPTION);
        return \is_array($n) && !empty($n['message']) ? $n : null;
    }
    private static function put(array $entry) : void
    {
        $log = self::all();
        \array_unshift($log, $entry);
        \update_option(self::OPTION, \array_slice($log, 0, self::KEEP), \false);
    }
}
