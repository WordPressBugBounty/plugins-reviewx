<?php

namespace ReviewX\Sync\Bulk;

\defined('ABSPATH') || exit;
// This file streams NDJSON to disk and cleans up its own temp parts: WP_Filesystem
// has no streaming API, so the native calls are deliberate. A trailing ignore does
// not survive php-scoper's reformatting, hence the file-level disable.
// phpcs:disable WordPress.WP.AlternativeFunctions
use ReviewX\Utilities\PrivateStorage;
/**
 * The files of one export, in the private sync directory (see PrivateStorage).
 *
 *  - `.part`  the JSONL written so far; renamed into place when it is whole,
 *  - `.ids`   the record ids of the step being exported, one fixed-width line each, so any
 *             position can be read without loading a store's worth of ids.
 *
 * Every write starts at a position the caller saved earlier. Whatever a process that died
 * wrote after that position is cut off first, so nothing is ever in the file twice.
 */
final class ExportFile
{
    private const ID_WIDTH = 21;
    // 20 digits and a newline
    private string $part;
    private string $ids;
    private string $final;
    public function __construct(string $postType, string $runId)
    {
        $this->final = self::path($postType);
        $this->part = $this->final . '.' . \sanitize_key($runId) . '.part';
        $this->ids = $this->final . '.' . \sanitize_key($runId) . '.ids';
    }
    public static function directory() : string
    {
        // Private, unguessable directory: the export holds customer and order data.
        return PrivateStorage::dir();
    }
    /** Fixed per-type file name: the pull endpoint (`synced/data`) serves it. */
    public static function fileName(string $postType) : string
    {
        return $postType === 'product' ? 'shop-bulk-data.jsonl' : $postType . '-cpt-bulk-data.jsonl';
    }
    public static function path(string $postType) : string
    {
        return self::directory() . '/' . self::fileName($postType);
    }
    /** The cloud has the data: do not keep customer and order data on disk. */
    public static function forget(string $postType) : void
    {
        $path = self::path(\sanitize_key($postType));
        if (\is_file($path)) {
            \wp_delete_file($path);
        }
    }
    /** Remove what interrupted exports left behind (also the names older versions used). */
    public static function deleteLeftovers() : void
    {
        foreach (['*.part', '*.ids'] as $pattern) {
            foreach (\glob(self::directory() . '/' . $pattern) ?: [] as $file) {
                \wp_delete_file($file);
            }
        }
    }
    /** @return int size of the file after the write */
    public function append(string $data, int $at) : int
    {
        return self::writeAt($this->part, $data, $at);
    }
    /** @param int[] $ids */
    public function appendIds(array $ids, int $count) : void
    {
        $data = '';
        foreach ($ids as $id) {
            $data .= \sprintf("%020d\n", $id);
        }
        self::writeAt($this->ids, $data, $count * self::ID_WIDTH);
    }
    /** @return int[] */
    public function readIds(int $from, int $count) : array
    {
        $fp = \is_file($this->ids) ? \fopen($this->ids, 'rb') : \false;
        if ($fp === \false) {
            throw new \ReviewX\Sync\Bulk\ExportLost('The list of records to export is gone.');
        }
        \fseek($fp, $from * self::ID_WIDTH);
        $data = (string) \stream_get_contents($fp, $count * self::ID_WIDTH);
        \fclose($fp);
        if (\strlen($data) !== $count * self::ID_WIDTH) {
            throw new \ReviewX\Sync\Bulk\ExportLost('The list of records to export is incomplete.');
        }
        return \array_map('intval', \explode("\n", \rtrim($data, "\n")));
    }
    /** Check the finished file against what was counted while writing it, and publish it. */
    public function seal(string $runId, string $postType, string $from, int $schema, int $bytes, int $lines) : \ReviewX\Sync\Bulk\Manifest
    {
        self::writeAt($this->part, '', $bytes);
        $manifest = \ReviewX\Sync\Bulk\Manifest::fromFile($this->part, $runId, $postType, $from, $schema);
        if ($manifest->bytes !== $bytes || $manifest->lines !== $lines) {
            throw new \ReviewX\Sync\Bulk\ExportLost(\sprintf('The export file does not match what was written to it (%d of %d lines).', (int) $manifest->lines, (int) $lines));
        }
        if (!@\rename($this->part, $this->final)) {
            throw new \RuntimeException('Failed to publish the sync file.');
        }
        \wp_delete_file($this->ids);
        $manifest->path = $this->final;
        return $manifest;
    }
    public function delete() : void
    {
        foreach ([$this->part, $this->ids] as $file) {
            if (\is_file($file)) {
                \wp_delete_file($file);
            }
        }
    }
    private static function writeAt(string $path, string $data, int $at) : int
    {
        $dir = \dirname($path);
        if (!\is_dir($dir)) {
            \wp_mkdir_p($dir);
        }
        \clearstatcache(\true, $path);
        if ($at > 0 && (!\is_file($path) || (int) \filesize($path) < $at)) {
            throw new \ReviewX\Sync\Bulk\ExportLost('The export file was removed or cut short while it was being written.');
        }
        $fp = \fopen($path, 'cb');
        if ($fp === \false) {
            throw new \RuntimeException('Unable to open the sync file for writing. Check the permissions of the uploads folder.');
        }
        $ok = \ftruncate($fp, $at) && \fseek($fp, $at) === 0;
        $left = $data;
        while ($ok && $left !== '') {
            $written = \fwrite($fp, $left);
            $ok = \is_int($written) && $written > 0;
            $left = $ok ? (string) \substr($left, $written) : $left;
        }
        $ok = $ok && \fflush($fp);
        $ok = \fclose($fp) && $ok;
        if (!$ok) {
            throw new \RuntimeException('Write error while generating the sync file (disk full?).');
        }
        return $at + \strlen($data);
    }
}
// phpcs:enable WordPress.WP.AlternativeFunctions
