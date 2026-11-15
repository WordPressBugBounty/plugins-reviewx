<?php

namespace ReviewX\Utilities;

\defined('ABSPATH') || exit;
class UploadMimeSupport
{
    private static int $activeScopes = 0;
    /**
     * Number of open scopes that explicitly allow SVG. SVG is never allowed by default:
     * it is XML (entity attacks) and can carry script, so only trusted, sanitised
     * admin flows opt in.
     */
    private static int $svgScopes = 0;
    public static function bootstrapGlobalHooks() : void
    {
        \add_filter('upload_mimes', [self::class, 'filterUploadMimes']);
        \add_filter('wp_check_filetype_and_ext', [self::class, 'fixSvgFiletype'], 10, 4);
        \add_filter('wp_prepare_attachment_for_js', [self::class, 'prepareAttachmentForJs'], 10, 3);
    }
    /**
     * Run an upload with the plugin's media types allowed.
     *
     * @param bool $allowSvg Only for trusted admin uploads that are run through SvgSanitizer.
     *                       Never pass true for storefront visitors or emailed customers.
     */
    public static function withAllowedUploads(callable $callback, bool $allowSvg = \false)
    {
        self::enable($allowSvg);
        try {
            return $callback();
        } finally {
            self::disable($allowSvg);
        }
    }
    public static function getAllowedUploadMimes(bool $allowSvg = \false) : array
    {
        $mimes = ['jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'ogg' => 'video/ogg'];
        if ($allowSvg) {
            $mimes['svg'] = 'image/svg+xml';
        }
        return $mimes;
    }
    public static function getAllowedAttachmentMimeTypesForValidation(bool $allowSvg = \false) : array
    {
        return \array_values(\array_unique(\array_values(self::getAllowedUploadMimes($allowSvg))));
    }
    public static function isAllowedAttachmentFile(string $fileName = '', string $mimeType = '', bool $allowSvg = \false) : bool
    {
        // The file name decides: a client-declared mime type alone is never trusted.
        if ($fileName === '') {
            return \false;
        }
        if (!$allowSvg && self::hasSvgExtension($fileName)) {
            return \false;
        }
        $fileType = \wp_check_filetype($fileName, self::getAllowedUploadMimes($allowSvg));
        if (empty($fileType['type'])) {
            return \false;
        }
        $mimeType = \strtolower(\trim($mimeType));
        if (!$allowSvg && self::isSvgMimeType($mimeType)) {
            return \false;
        }
        return \true;
    }
    public static function getWpHandleUploadOverrides(array $overrides = [], bool $allowSvg = \false) : array
    {
        return \array_merge(['test_form' => \false, 'mimes' => self::getAllowedUploadMimes($allowSvg)], $overrides);
    }
    public static function generateAttachmentMetadata(int $attachmentId, string $filePath, ?string $mimeType = null) : array
    {
        $mimeType = \is_string($mimeType) ? $mimeType : '';
        if (self::isSvgMimeType($mimeType) || self::hasSvgExtension($filePath)) {
            return [];
        }
        $metadata = \wp_generate_attachment_metadata($attachmentId, $filePath);
        return \is_array($metadata) ? $metadata : [];
    }
    public static function filterUploadMimes(array $mimes) : array
    {
        return \array_merge($mimes, self::getAllowedUploadMimes(self::$svgScopes > 0));
    }
    public static function fixSvgFiletype($data, $file, $filename, $mimes)
    {
        unset($file, $mimes);
        if (!\is_string($filename)) {
            return $data;
        }
        $extension = \strtolower((string) \pathinfo($filename, \PATHINFO_EXTENSION));
        if ($extension === 'svg' && self::$svgScopes > 0) {
            $data['ext'] = $extension;
            $data['type'] = 'image/svg+xml';
            $data['proper_filename'] = $filename;
        }
        if ($extension === 'webp') {
            $data['ext'] = 'webp';
            $data['type'] = 'image/webp';
            $data['proper_filename'] = $filename;
        }
        return $data;
    }
    public static function prepareAttachmentForJs(array $response, $attachment, $meta) : array
    {
        unset($meta);
        if (!isset($attachment->ID)) {
            return $response;
        }
        $mimeType = (string) \get_post_mime_type($attachment->ID);
        if (!self::isSvgMimeType($mimeType)) {
            return $response;
        }
        $url = \wp_get_attachment_url($attachment->ID);
        if (!$url) {
            return $response;
        }
        $response['url'] = $url;
        $response['icon'] = $url;
        $response['type'] = 'image';
        $response['subtype'] = 'svg+xml';
        $response['mime'] = 'image/svg+xml';
        $response['filename'] = $response['filename'] ?? \basename((string) \get_attached_file($attachment->ID));
        $response['sizes'] = $response['sizes'] ?? [];
        $response['sizes']['full'] = ['url' => $url, 'width' => $response['width'] ?? 0, 'height' => $response['height'] ?? 0, 'orientation' => 'landscape'];
        return $response;
    }
    private static function enable(bool $allowSvg = \false) : void
    {
        if ($allowSvg) {
            self::$svgScopes++;
        }
        if (self::$activeScopes === 0) {
            \add_filter('upload_mimes', [self::class, 'filterUploadMimes']);
            \add_filter('wp_check_filetype_and_ext', [self::class, 'fixSvgFiletype'], 10, 4);
        }
        self::$activeScopes++;
    }
    private static function disable(bool $allowSvg = \false) : void
    {
        if ($allowSvg && self::$svgScopes > 0) {
            self::$svgScopes--;
        }
        if (self::$activeScopes <= 0) {
            self::$activeScopes = 0;
            return;
        }
        self::$activeScopes--;
        if (self::$activeScopes === 0) {
            \remove_filter('upload_mimes', [self::class, 'filterUploadMimes']);
            \remove_filter('wp_check_filetype_and_ext', [self::class, 'fixSvgFiletype'], 10);
        }
    }
    private static function isSvgMimeType(string $mimeType) : bool
    {
        return \strtolower($mimeType) === 'image/svg+xml';
    }
    private static function hasSvgExtension(string $filePath) : bool
    {
        $extension = \strtolower((string) \pathinfo($filePath, \PATHINFO_EXTENSION));
        return $extension === 'svg' || $extension === 'svgz';
    }
}
