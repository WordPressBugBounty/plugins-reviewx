<?php

namespace ReviewX\Sync\Bulk;

\defined('ABSPATH') || exit;
// This file streams NDJSON to disk and cleans up its own temp parts: WP_Filesystem
// has no streaming API, so the native calls are deliberate. A trailing ignore does
// not survive php-scoper's reformatting, hence the file-level disable.
// phpcs:disable WordPress.WP.AlternativeFunctions
use ReviewX\Api\BaseApi;
use ReviewX\Api\SyncApi;
use ReviewX\Api\WebhookRequestApi;
use ReviewX\Sync\Payload\Line;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Helper;
/**
 * Gets an export file to the cloud.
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
    /** @var string[] why a preferred transport was skipped (kept in the run log) */
    private array $notes = [];
    public function notes() : array
    {
        return $this->notes;
    }
    /** @return int Line::SCHEMA_V2 when the cloud serves v2 sync, else SCHEMA_V1 */
    public static function schema() : int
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
            return Line::SCHEMA_V1;
        }
        if (\get_transient(self::REFUSED_TRANSIENT)) {
            return Line::SCHEMA_V1;
        }
        try {
            $response = (new SyncApi())->status('product');
            $code = (int) $response->getStatusCode();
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
            return Line::SCHEMA_V1;
        }
        if ($code === 0 || $code >= 500) {
            return Line::SCHEMA_V1;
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
    /**
     * @return array{transport:string, status:int, body:array} how the file went and what the cloud said
     * @throws \RuntimeException when every transport failed
     */
    public function send(\ReviewX\Sync\Bulk\Manifest $manifest, int $totalObjects) : array
    {
        if ($manifest->schema < Line::SCHEMA_V2) {
            return $this->pullV1($manifest, $totalObjects);
        }
        try {
            $push = $this->push($manifest);
        } catch (\Throwable $e) {
            $this->notes[] = 'push failed: ' . $e->getMessage();
            $push = null;
        }
        if ($push !== null) {
            return $push;
        }
        return $this->pullV2($manifest);
    }
    /** @return array|null null → push unavailable, fall back to pull */
    private function push(\ReviewX\Sync\Bulk\Manifest $manifest) : ?array
    {
        $api = new SyncApi();
        $count = \max(1, (int) \ceil($manifest->bytes / self::CHUNK_BYTES));
        $fp = \fopen($manifest->path, 'rb');
        if ($fp === \false) {
            return null;
        }
        $tmpDir = \get_temp_dir();
        try {
            for ($i = 0; $i < $count; $i++) {
                $chunk = $tmpDir . 'rvx-' . $manifest->runId . '-' . $i . '.jsonl';
                $out = \fopen($chunk, 'wb');
                if ($out === \false) {
                    return null;
                }
                $copied = \stream_copy_to_stream($fp, $out, self::CHUNK_BYTES);
                \fclose($out);
                if ($copied === \false) {
                    @\unlink($chunk);
                    return null;
                }
                $response = $api->upload($chunk, $manifest->fields() + ['chunk_index' => $i, 'chunk_count' => $count]);
                @\unlink($chunk);
                $code = (int) $response->getStatusCode();
                $body = self::body($response);
                if ($code === 422 && ($body['data']['reason'] ?? '') === 'checksum_mismatch') {
                    return ['transport' => 'push', 'status' => $code, 'body' => $body];
                }
                if ($code === 409) {
                    return ['transport' => 'push', 'status' => $code, 'body' => $body];
                }
                if ($code < 200 || $code >= 300) {
                    // 404 (no v2), 413 (too big), 5xx, network — try pull.
                    $this->notes[] = \sprintf('push skipped: chunk %d/%d answered %d %s', $i + 1, $count, $code, \mb_substr((string) ($body['message'] ?? ''), 0, 120));
                    return null;
                }
            }
        } finally {
            \fclose($fp);
        }
        return ['transport' => 'push', 'status' => 200, 'body' => $body ?? []];
    }
    private function pullV2(\ReviewX\Sync\Bulk\Manifest $manifest) : array
    {
        $response = (new SyncApi())->finished($manifest->fields(), self::resourceUrl($manifest->postType));
        $code = (int) $response->getStatusCode();
        if (BaseApi::isV2Missing($response)) {
            // The probe said v2 but the cloud disagrees now (rollback?). Refresh and fail loudly:
            // the file is in v2 shape, a v1 pull would ingest wrong dates.
            self::forgetProbe();
            throw new \RuntimeException('ReviewX Cloud no longer serves sync v2; the export will be retried with v1.');
        }
        if ($code < 200 || $code >= 300) {
            throw new \RuntimeException('Cloud refused the sync notification (' . \esc_html((string) $code) . ')');
        }
        return ['transport' => 'pull', 'status' => $code, 'body' => self::body($response)];
    }
    private function pullV1(\ReviewX\Sync\Bulk\Manifest $manifest, int $totalObjects) : array
    {
        $response = (new WebhookRequestApi())->finishedWebhook(['total_objects' => $totalObjects, 'status' => 'finished', 'from' => $manifest->from, 'post_type' => $manifest->postType, 'resource_url' => self::resourceUrl($manifest->postType)]);
        $code = (int) $response->getStatusCode();
        if ($code < 200 || $code >= 300) {
            throw new \RuntimeException('Cloud refused the sync notification (' . \esc_html((string) $code) . ')');
        }
        return ['transport' => 'v1', 'status' => $code, 'body' => self::body($response)];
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
