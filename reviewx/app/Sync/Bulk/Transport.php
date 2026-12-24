<?php

namespace ReviewX\Sync\Bulk;

\defined('ABSPATH') || exit;
// This file streams NDJSON to disk and cleans up its own temp parts: WP_Filesystem
// has no streaming API, so the native calls are deliberate. A trailing ignore does
// not survive php-scoper's reformatting, hence the file-level disable.
// phpcs:disable WordPress.WP.AlternativeFunctions
use ReviewX\Api\SyncApi;
use ReviewX\Api\WebhookRequestApi;
use ReviewX\Sync\Payload\Line;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Helper;
/**
 * The requests that get an export file to the cloud. Each method makes one request and returns
 * the answer; Runner decides what follows.
 *
 * Order of preference: push (`v2/sync/upload`, chunked so it fits any upload
 * limit) → pull (`v2/sync/finished` with the manifest; the cloud downloads
 * from `synced/data`) → v1 pull (`webhooks/datasync/finished`) for a cloud
 * without v2. Whether the cloud speaks v2 is probed once an hour, before the
 * export, because it decides which schema the file is written in.
 */
final class Transport
{
    public const CHUNK_BYTES = 16 * 1024 * 1024;
    // nginx on the cloud caps a request at 50 MB
    public const PROBE_TRANSIENT = 'rvx_saas_sync_v2';
    /** A probe the cloud refused (401/403/426): asked again after REFUSED_TTL, not on every call. */
    public const REFUSED_TRANSIENT = 'rvx_saas_sync_probe_refused';
    public const REFUSED_TTL = 300;
    // 5 minutes
    /** ask(): no usable answer (network, cloud down). */
    public const UNREACHABLE = 0;
    /** ask(): the cloud does not accept this site's token, or the site is not connected. */
    public const REFUSED = -1;
    /** runStatus(): the cloud never got this run. */
    public const NO_RUN = 'none';
    /** @return int Line::SCHEMA_V2 when the cloud serves v2 sync, else SCHEMA_V1 (also without an answer) */
    public static function schema() : int
    {
        return \get_transient(self::REFUSED_TRANSIENT) ? Line::SCHEMA_V1 : \max(Line::SCHEMA_V1, self::ask());
    }
    /** @return int Line::SCHEMA_V2, Line::SCHEMA_V1, UNREACHABLE or REFUSED */
    public static function ask() : int
    {
        $cached = \get_transient(self::PROBE_TRANSIENT);
        if ($cached === 'v2') {
            return Line::SCHEMA_V2;
        }
        if ($cached === 'v1') {
            return Line::SCHEMA_V1;
        }
        // Not connected: there is no token, so the probe could only be refused (426). Same
        // answer as a refused probe, without asking: legacy hooks asked on every change.
        if (!Client::has()) {
            return self::REFUSED;
        }
        try {
            $code = (int) (new SyncApi())->status('product')->getStatusCode();
        } catch (\Throwable $e) {
            $code = 0;
        }
        // Only a real answer from the cloud settles this. A site that is not
        // connected yet (or was mid-reconnect) answers 401/426/0 — remembering
        // "no v2" from that would keep the plugin on the old contract long
        // after the connection is healthy.
        if (\in_array($code, [401, 403, 426], \true)) {
            // Still not remembered as "no v2" (see above), only as "do not ask again yet".
            \set_transient(self::REFUSED_TRANSIENT, 1, self::REFUSED_TTL);
            return self::REFUSED;
        }
        if ($code === 0 || $code === 429 || $code >= 500) {
            return self::UNREACHABLE;
        }
        $v2 = $code !== 404;
        \set_transient(self::PROBE_TRANSIENT, $v2 ? 'v2' : 'v1', $v2 ? \HOUR_IN_SECONDS : 10 * \MINUTE_IN_SECONDS);
        return $v2 ? Line::SCHEMA_V2 : Line::SCHEMA_V1;
    }
    public static function forgetProbe() : void
    {
        \delete_transient(self::PROBE_TRANSIENT);
        \delete_transient(self::REFUSED_TRANSIENT);
    }
    /**
     * True when the cloud was found, within the last probe, to lack API v2. Answers from the
     * remembered probe only and never calls the cloud, so a hook that fires on every request
     * can ask. An unknown answer counts as "has it": the dispatcher probes before it sends.
     */
    public static function knownWithoutLiveSync() : bool
    {
        return \get_transient(self::PROBE_TRANSIENT) === 'v1';
    }
    /** @return string|null the cloud's status of a run, NO_RUN, or null without an answer */
    public static function runStatus(string $postType, string $runId) : ?string
    {
        try {
            $response = (new SyncApi())->status($postType, $runId);
        } catch (\Throwable $e) {
            return null;
        }
        if ((int) $response->getStatusCode() !== 200) {
            return null;
        }
        $data = self::body($response)['data'] ?? [];
        return \is_array($data) && ($data['run_id'] ?? '') === $runId ? (string) ($data['status'] ?? '') : self::NO_RUN;
    }
    /** @return array{status:int, body:array} status 0 when the request could not be made */
    public function pushChunk(\ReviewX\Sync\Bulk\Manifest $manifest, int $index, int $count, int $bytes) : array
    {
        $chunk = \get_temp_dir() . 'rvx-' . $manifest->runId . '-' . $index . '.jsonl';
        $in = \fopen($manifest->path, 'rb');
        $out = $in === \false ? \false : \fopen($chunk, 'wb');
        $copied = \false;
        if ($in !== \false && $out !== \false) {
            $copied = \stream_copy_to_stream($in, $out, $bytes, $index * $bytes);
        }
        foreach ([$in, $out] as $handle) {
            if (\is_resource($handle)) {
                \fclose($handle);
            }
        }
        try {
            if ($copied !== \min($bytes, $manifest->bytes - $index * $bytes)) {
                // No room for a temporary file: not a cloud error, so the caller goes on to pull.
                return ['status' => 400, 'body' => ['message' => 'no temporary file on this site']];
            }
            $response = (new SyncApi())->upload($chunk, $manifest->fields() + ['chunk_index' => $index, 'chunk_count' => $count]);
            return ['status' => (int) $response->getStatusCode(), 'body' => self::body($response)];
        } finally {
            if (\is_file($chunk)) {
                \wp_delete_file($chunk);
            }
        }
    }
    /** @return array{transport:string, status:int, body:array} */
    public function pull(\ReviewX\Sync\Bulk\Manifest $manifest) : array
    {
        if ($manifest->schema >= Line::SCHEMA_V2) {
            $response = (new SyncApi())->finished($manifest->fields(), self::resourceUrl($manifest->postType));
            return ['transport' => 'pull', 'status' => (int) $response->getStatusCode(), 'body' => self::body($response)];
        }
        $response = (new WebhookRequestApi())->finishedWebhook(['total_objects' => $manifest->lines, 'status' => 'finished', 'from' => $manifest->from, 'post_type' => $manifest->postType, 'resource_url' => self::resourceUrl($manifest->postType)]);
        return ['transport' => 'v1', 'status' => (int) $response->getStatusCode(), 'body' => self::body($response)];
    }
    public static function resourceUrl(string $postType) : string
    {
        return Helper::getRestAPIurl() . '/api/v1/synced/data?post_type=' . \rawurlencode($postType);
    }
    private static function body($response) : array
    {
        try {
            $data = \json_decode((string) $response->getBody(), \true);
        } catch (\Throwable $e) {
            $data = null;
        }
        return \is_array($data) ? $data : [];
    }
}
// phpcs:enable WordPress.WP.AlternativeFunctions
