<?php

namespace ReviewX\Sync\Bulk;

\defined('ABSPATH') || exit;
// This file streams NDJSON to disk and cleans up its own temp parts: WP_Filesystem
// has no streaming API, so the native calls are deliberate. A trailing ignore does
// not survive php-scoper's reformatting, hence the file-level disable.
// phpcs:disable WordPress.WP.AlternativeFunctions
/**
 * What the plugin knows about an exported file: enough for the cloud to
 * verify it arrived intact (sha256 + line count) and to label the run.
 */
final class Manifest
{
    // Plain properties set once in the constructor (readonly and promoted
    // properties need PHP 8; the plugin supports PHP 7.4). Treat them as read-only.
    /** @var string */
    public $runId;
    /** @var string */
    public $postType;
    /** @var string */
    public $from;
    /** @var int */
    public $schema;
    /** @var int */
    public $lines;
    /** @var int */
    public $bytes;
    /** @var string */
    public $sha256;
    /** @var string */
    public $path;
    public function __construct(string $runId, string $postType, string $from, int $schema, int $lines, int $bytes, string $sha256, string $path)
    {
        $this->runId = $runId;
        $this->postType = $postType;
        $this->from = $from;
        $this->schema = $schema;
        $this->lines = $lines;
        $this->bytes = $bytes;
        $this->sha256 = $sha256;
        $this->path = $path;
    }
    /** Stream the finished file once: sha256 over the bytes, non-empty lines counted. */
    public static function fromFile(string $path, string $runId, string $postType, string $from, int $schema) : self
    {
        $hash = \hash_init('sha256');
        $lines = 0;
        $bytes = 0;
        $fp = \fopen($path, 'rb');
        if ($fp === \false) {
            throw new \RuntimeException('Cannot read export file: ' . \esc_html($path));
        }
        while (($line = \fgets($fp)) !== \false) {
            \hash_update($hash, $line);
            $bytes += \strlen($line);
            if (\trim($line) !== '') {
                $lines++;
            }
        }
        \fclose($fp);
        return new self($runId, $postType, $from, $schema, $lines, $bytes, \hash_final($hash), $path);
    }
    public static function newRunId(string $postType) : string
    {
        return 'run-' . \gmdate('Ymd-His') . '-' . \substr(\md5($postType . \wp_rand() . \microtime(\true)), 0, 10);
    }
    /** Fields sent alongside the file / the pull notification. */
    public function fields() : array
    {
        return ['run_id' => $this->runId, 'post_type' => $this->postType, 'from' => $this->from, 'schema' => $this->schema, 'lines' => $this->lines, 'bytes' => $this->bytes, 'sha256' => $this->sha256];
    }
}
// phpcs:enable WordPress.WP.AlternativeFunctions
