<?php

namespace ReviewX\Utilities;

\defined('ABSPATH') || exit;
/**
 * Sanitizes SVG content by removing dangerous elements and attributes
 * that could lead to Stored XSS (script injection, event handlers, etc.).
 */
class SvgSanitizer
{
    /**
     * Elements that are always removed from the SVG.
     */
    private const DISALLOWED_ELEMENTS = ['script', 'foreignObject', 'use', 'set', 'animate', 'animateMotion', 'animateTransform', 'iframe', 'embed', 'object', 'applet', 'form', 'input', 'textarea', 'select', 'button', 'link', 'meta', 'base'];
    /**
     * Attribute prefixes that are always removed (event handlers).
     */
    private const DISALLOWED_ATTRIBUTE_PREFIXES = ['on'];
    /**
     * Specific attributes that are always removed.
     */
    private const DISALLOWED_ATTRIBUTES = ['xlink:href', 'href', 'formaction', 'action', 'data', 'srcdoc'];
    /**
     * Sanitize an SVG file in place.
     *
     * @param string $filePath Absolute path to the SVG file on disk.
     * @return bool True on success, false on failure.
     */
    public static function sanitizeFile(string $filePath) : bool
    {
        // Plain check on a file we are about to rewrite in place.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
        if (!\file_exists($filePath) || !\is_writable($filePath)) {
            return \false;
        }
        $raw = \file_get_contents($filePath);
        if ($raw === \false || \trim($raw) === '') {
            return \false;
        }
        $clean = self::sanitize($raw);
        if ($clean === null) {
            // Completely invalid SVG – remove the file.
            // Deletes an upload we have just rejected as unsafe.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
            @\unlink($filePath);
            return \false;
        }
        return \file_put_contents($filePath, $clean) !== \false;
    }
    /**
     * Sanitize an SVG string and return the cleaned version.
     *
     * @param string $svgContent Raw SVG markup.
     * @return string|null Cleaned SVG markup, or null if it cannot be parsed.
     */
    public static function sanitize(string $svgContent) : ?string
    {
        // Prevent XXE (XML External Entity) attacks.
        // libxml_disable_entity_loader() is deprecated in PHP 8.0+ where entity loading is disabled by default.
        if (\PHP_VERSION_ID < 80000) {
            $previousValue = \libxml_disable_entity_loader(\true);
        }
        \libxml_use_internal_errors(\true);
        $dom = new \DOMDocument();
        $dom->formatOutput = \false;
        $dom->preserveWhiteSpace = \true;
        $dom->strictErrorChecking = \false;
        // Load the SVG as XML.
        $loaded = $dom->loadXML($svgContent, \LIBXML_NOENT | \LIBXML_NONET | \LIBXML_COMPACT);
        // Restore previous libxml settings.
        if (\PHP_VERSION_ID < 80000 && isset($previousValue)) {
            \libxml_disable_entity_loader($previousValue);
        }
        \libxml_clear_errors();
        if (!$loaded) {
            return null;
        }
        // Remove the DOCTYPE if present (prevent entity expansion attacks).
        foreach ($dom->childNodes as $child) {
            if ($child instanceof \DOMDocumentType) {
                $dom->removeChild($child);
                break;
            }
        }
        // Remove processing instructions (e.g. <?xml-stylesheet ... )
        $xpathPI = new \DOMXPath($dom);
        $processingInstructions = $xpathPI->query('//processing-instruction()');
        if ($processingInstructions) {
            foreach ($processingInstructions as $pi) {
                if ($pi->parentNode) {
                    $pi->parentNode->removeChild($pi);
                }
            }
        }
        // Walk the entire tree and sanitize.
        self::sanitizeNode($dom->documentElement);
        $result = $dom->saveXML($dom->documentElement);
        return \is_string($result) ? $result : null;
    }
    /**
     * Recursively sanitize a DOM node and its children.
     */
    private static function sanitizeNode(\DOMNode $node) : void
    {
        if (!$node->hasChildNodes()) {
            self::cleanAttributes($node);
            return;
        }
        // Collect children first to avoid modifying the list while iterating.
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }
        foreach ($children as $child) {
            if ($child instanceof \DOMElement) {
                $localName = \strtolower($child->localName);
                // Remove disallowed elements entirely.
                if (\in_array($localName, self::DISALLOWED_ELEMENTS, \true)) {
                    $node->removeChild($child);
                    continue;
                }
                // Remove <style> elements (can contain CSS expressions / url() with JS).
                if ($localName === 'style') {
                    $node->removeChild($child);
                    continue;
                }
                self::cleanAttributes($child);
                self::sanitizeNode($child);
            } elseif ($child instanceof \DOMComment) {
                // Remove HTML comments (can contain conditional IE payloads).
                $node->removeChild($child);
            }
        }
        self::cleanAttributes($node);
    }
    /**
     * Remove dangerous attributes from a DOM node.
     */
    private static function cleanAttributes(\DOMNode $node) : void
    {
        if (!$node instanceof \DOMElement || !$node->hasAttributes()) {
            return;
        }
        $removeList = [];
        /** @var \DOMAttr $attr */
        foreach ($node->attributes as $attr) {
            $attrName = \strtolower($attr->name);
            $attrValue = \strtolower(\trim($attr->value));
            // Remove event-handler attributes (on*).
            foreach (self::DISALLOWED_ATTRIBUTE_PREFIXES as $prefix) {
                if (\strpos($attrName, $prefix) === 0 && \strlen($attrName) > \strlen($prefix)) {
                    $removeList[] = $attr->name;
                    continue 2;
                }
            }
            // Remove specific dangerous attributes.
            if (\in_array($attrName, self::DISALLOWED_ATTRIBUTES, \true)) {
                // Allow href/xlink:href only for safe protocols (within SVG <a> etc.)
                if (($attrName === 'href' || $attrName === 'xlink:href') && $node->localName !== 'use' && (\strpos($attrValue, '#') === 0 || \strpos($attrValue, 'http://') === 0 || \strpos($attrValue, 'https://') === 0)) {
                    // Safe URL – keep it.
                    continue;
                }
                $removeList[] = $attr->name;
                continue;
            }
            // Remove attributes containing javascript: or data: URIs.
            $stripped = \preg_replace('/\\s+/', '', $attrValue);
            if ($stripped !== null) {
                if (\strpos($stripped, 'javascript:') !== \false || \strpos($stripped, 'vbscript:') !== \false || \strpos($stripped, 'data:text/html') !== \false || \strpos($stripped, 'data:application') !== \false) {
                    $removeList[] = $attr->name;
                    continue;
                }
            }
        }
        foreach ($removeList as $attrName) {
            $node->removeAttribute($attrName);
        }
    }
}
