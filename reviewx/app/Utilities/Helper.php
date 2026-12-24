<?php

namespace ReviewX\Utilities;

\defined("ABSPATH") || exit;
use ReviewX\Firebase\JWT\JWT;
use ReviewX\Utilities\Auth\Client;
use Throwable;
use ReviewX\WPDrill\Plugin;
use ReviewX\WPDrill\Response;
#[\AllowDynamicProperties]
class Helper
{
    /**
     * Optional file handle the JSONL buffer flushes into during a bulk data sync, so the
     * whole dataset is never held in memory at once (the old behaviour OOM-ed large stores
     * and was a major cause of sync failures). Null = plain in-memory buffering (default).
     *
     * @var resource|null
     */
    private static $jsonlSink = null;
    /** Set when any fwrite to the sink fails (disk full / short write) so the caller can abort. */
    private static bool $jsonlSinkError = \false;
    /** Flush the buffer to the sink once it grows past this many bytes (~1MB). */
    private const JSONL_FLUSH_BYTES = 1048576;
    /**
     * @param resource $handle
     */
    public static function setJsonlSink($handle) : void
    {
        self::$jsonlSink = \is_resource($handle) ? $handle : null;
        self::$jsonlSinkError = \false;
    }
    /** @var callable|null applied to every row before it is encoded (Sync\Payload\Line::shape) */
    private static $jsonlLineShaper = null;
    /**
     * Sources build rows in the v2 contract; the shaper renders them for the
     * schema the cloud accepts (v2 as-is, or the v1 shape for an old cloud).
     */
    public static function setJsonlLineShaper(?callable $shaper) : void
    {
        self::$jsonlLineShaper = $shaper;
    }
    /**
     * Flush whatever is left in $buffer to the sink and detach it.
     */
    public static function flushJsonlSink(string &$buffer) : void
    {
        if (self::$jsonlSink !== null && $buffer !== '') {
            // Streaming append to an open handle; WP_Filesystem cannot stream.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
            if (\fwrite(self::$jsonlSink, $buffer) === \false) {
                self::$jsonlSinkError = \true;
            }
            $buffer = '';
        }
        self::$jsonlSink = null;
    }
    /**
     * wpdb answers a failed query with an empty result, which an export reads as "no records".
     * Call it right after a query whose rows must not be missed.
     */
    public static function failOnDbError() : void
    {
        global $wpdb;
        if ((string) $wpdb->last_error !== '') {
            throw new \ReviewX\Sync\Bulk\DbError('Database error: ' . \esc_html(\mb_substr($wpdb->last_error, 0, 300)));
        }
    }
    /**
     * True if any write to the sink failed during the last sync — the generated file is
     * incomplete and must NOT be handed to SaaS.
     */
    public static function jsonlSinkHadError() : bool
    {
        return self::$jsonlSinkError;
    }
    public static function plugin() : Plugin
    {
        return Plugin::getInstance();
    }
    public static function rest($data = []) : Response
    {
        return new Response($data);
    }
    public static function pluginPath(string $path = "") : string
    {
        return REVIEWX_DIR_PATH . \ltrim($path, "/");
    }
    public static function resourcePath(string $path = "") : string
    {
        return self::pluginPath("resources/" . \ltrim($path, "/"));
    }
    public static function storagePath(string $path = "") : string
    {
        return self::pluginPath("storage/" . \ltrim($path, "/"));
    }
    public static function pluginFile() : string
    {
        return REVIEWX_FILE;
    }
    public static function getAuthToken() : string
    {
        if (!Client::has()) {
            return "";
        }
        $payload = ["iss" => isset($_SERVER["HTTP_HOST"]) ? \sanitize_text_field(\wp_unslash($_SERVER["HTTP_HOST"])) : '', "iat" => \time(), "exp" => \time() + 300, "nbf" => \time(), "jti" => \uniqid("", \true)];
        $additionalPayload = ["uid" => Client::getUid()];
        // Encode the payload and return the JWT token
        return JWT::encode(\array_merge($payload, $additionalPayload), Client::getSecret(), "HS256");
    }
    public static function getWpDomainNameOnly() : string
    {
        return \trim((string) \wp_parse_url(\home_url(), \PHP_URL_HOST), '/');
    }
    public static function getApiResponse($response)
    {
        try {
            if (!\is_object($response)) {
                return self::rest([])->fails('Invalid response from SaaS');
            }
            $parsed = $response->autoParse();
            $message = $parsed['message'] ?? '';
            $statusCode = $response->getStatusCode();
            if ($statusCode >= Response::HTTP_OK && $statusCode < 300) {
                return self::rest($response->getApiData())->success($message, $statusCode);
            }
            return self::rest($response->getApiData())->fails((string) $message, $statusCode);
        } catch (Throwable $th) {
            return self::rest([])->fails($th->getMessage());
        }
    }
    public static function rvxApi($data = [])
    {
        return new Response($data);
    }
    public static function saasResponse($response) : Response
    {
        $content = $response->autoParse();
        $statusCode = $response->getStatusCode();
        $data = $content['data'] ?? [];
        $message = $content['message'] ?? ($statusCode >= 400 ? 'SaaS API Error' : 'Success');
        if ($statusCode >= 200 && $statusCode < 300) {
            return self::rest($data)->success($message, $statusCode);
        } else {
            return self::rest($data)->fails((string) $message, $statusCode);
        }
    }
    public static function loggedIn()
    {
        return \is_user_logged_in() ? 1 : 0;
    }
    public static function getWpCurrentUser()
    {
        $user = \wp_get_current_user();
        return $user->ID > 0 ? $user : null;
    }
    public static function arrayGet($data, $accessor, $default = null)
    {
        $accessorArray = \is_array($accessor) ? $accessor : \explode(".", (string) $accessor);
        $value = $data[\array_shift($accessorArray)] ?? $default;
        foreach ($accessorArray as $key) {
            if (!isset($value[$key])) {
                return $default;
            }
            $value = $value[$key];
        }
        return $value;
    }
    public static function debugLog($message = "")
    {
        $logMessage = "Output is: " . self::stringifyLogMessage($message);
        return $logMessage;
    }
    public static function arrayValue($array, $key, $default = null)
    {
        if (!\is_array($array)) {
            return $default;
        }
        if (\is_null($key)) {
            return $array;
        }
        if (\array_key_exists($key, $array)) {
            return $array[$key];
        }
        foreach (\explode(".", (string) $key) as $segment) {
            if (\array_key_exists($segment, $array)) {
                $array = $array[$segment];
            } else {
                return $default;
            }
        }
        return $array;
    }
    public static function retrieveReviewId($order_id, $prod_id, $user_id)
    {
        if (isset($order_id, $prod_id, $user_id)) {
            $comments = \get_comments([
                'post_id' => $prod_id,
                'user_id' => $user_id,
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required to match review by order identifier
                'meta_key' => 'rvx_order',
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required to match review by order identifier
                'meta_value' => $order_id,
                'fields' => 'ids',
                'number' => 1,
                'no_found_rows' => \true,
            ]);
            if (!empty($comments)) {
                return $comments[0];
            }
        }
        return 0;
    }
    /**
     * Has a review been left for this order line? Matches either the order id the
     * My Account form stores (rvx_order) or the order-item uid the email/SaaS
     * path stores (rvx_comment_order_item), so both submission routes count.
     */
    public static function hasReviewForOrderItem(int $order_id, int $product_id, int $item_id, int $user_id) : bool
    {
        if ($user_id > 0 && self::retrieveReviewId($order_id, $product_id, $user_id)) {
            return \true;
        }
        if ($item_id <= 0 || !Client::has()) {
            return \false;
        }
        // Any site uid prefix: a review written before the site moved to another domain (new
        // uid) still belongs to this order line.
        $matches = \get_comments([
            'post_id' => $product_id,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required to match review by order item
            'meta_query' => [['key' => 'rvx_comment_order_item', 'value' => '-' . $item_id . '$', 'compare' => 'REGEXP']],
            'fields' => 'ids',
            'number' => 1,
            'no_found_rows' => \true,
        ]);
        return !empty($matches);
    }
    public static function getIpAddress()
    {
        $http_client_ip = isset($_SERVER["HTTP_CLIENT_IP"]) ? \sanitize_text_field(\wp_unslash($_SERVER["HTTP_CLIENT_IP"])) : null;
        $remote_addr = isset($_SERVER["REMOTE_ADDR"]) ? \sanitize_text_field(\wp_unslash($_SERVER["REMOTE_ADDR"])) : null;
        $ip_address = $http_client_ip ?? $remote_addr;
        return $ip_address !== null ? \explode(":", (string) $ip_address)[0] ?? null : null;
    }
    public static function loadTemplate($template_name, $data = [])
    {
        \extract($data);
        $template_path = REVIEWX_DIR_PATH . "widget/components/" . $template_name . ".php";
        if (\file_exists($template_path)) {
            include $template_path;
        } else {
            \printf(
                /* translators: %s: Template name */
                \esc_html__('Template file not found: %s', 'reviewx'),
                \esc_html($template_name)
            );
        }
    }
    public static function prepareLangArray() : array
    {
        $json_file_path = REVIEWX_DIR_PATH . "/translation.json";
        $json_content = \file_exists($json_file_path) ? \file_get_contents($json_file_path) : \false;
        $translations = \is_string($json_content) ? \json_decode($json_content, \true) : [];
        if (!\is_array($translations)) {
            $translations = [];
        }
        $result = [];
        foreach ($translations as $key => $text) {
            $result[$key] = $text;
        }
        return $result;
    }
    public static function rvxGetOrderStatus($orderStatus) : ?string
    {
        return \is_string($orderStatus) ? \str_replace('wc-', '', $orderStatus) : null;
    }
    /**
     * Whether a prefixed WordPress/WooCommerce table exists on this install.
     *
     * WooCommerce analytics lookup tables (wc_customer_lookup, wc_order_stats) are absent on
     * older WooCommerce versions and on installs where analytics was never built, so querying
     * them blind throws and takes the whole data sync down with it. Cached per request.
     *
     * @param string $table table name WITHOUT the WordPress prefix
     * @return bool
     */
    public static function tableExists(string $table) : bool
    {
        static $cache = [];
        if (isset($cache[$table])) {
            return $cache[$table];
        }
        global $wpdb;
        $fullTable = $wpdb->prefix . $table;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check, cached in-request
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullTable));
        return $cache[$table] = $found === $fullTable;
    }
    /**
     * The single source of truth for a customer's cross-system identity.
     *
     * Registered buyer -> "{site_uid}-{user_id}", guest -> "{site_uid}-md5(lowercase email)".
     * Returns NULL when neither is known (e.g. a blocks/Store-API draft order created before
     * the billing email is filled in). Returning null matters: the previous inline version
     * fell back to "{site_uid}-0", which collapsed every emailless guest into one shared
     * customer record on the SaaS side.
     *
     * @param int    $customer_id WP user id (0 for guests)
     * @param string $email
     * @return string|null
     */
    public static function customerWpUniqueId($customer_id, $email) : ?string
    {
        $customer_id = (int) $customer_id;
        if ($customer_id > 0) {
            return Client::getUid() . '-' . $customer_id;
        }
        $email = \is_string($email) ? \trim($email) : '';
        return $email !== '' ? Client::getUid() . '-' . \md5(\strtolower($email)) : null;
    }
    public static function appendToJsonl(&$buffer, $data, $jsonOptions = \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE)
    {
        if (self::$jsonlLineShaper !== null && \is_array($data)) {
            $data = (self::$jsonlLineShaper)($data);
        }
        $json = \wp_json_encode($data, $jsonOptions);
        if ($json === \false) {
            return \false;
        }
        // One JSON object per line, each line newline-terminated. The SaaS parser trims and
        // skips empty lines, so a trailing newline at EOF is harmless — and this keeps the
        // flush-to-file logic below trivial (no cross-chunk separator bookkeeping).
        $buffer .= $json . "\n";
        // During a bulk sync, spill to the file handle once the buffer gets large so peak
        // memory stays bounded regardless of store size.
        if (self::$jsonlSink !== null && \strlen($buffer) >= self::JSONL_FLUSH_BYTES) {
            // Record a failed mid-stream write (disk full) — jsonlSinkHadError() gates
            // publishing the file, and this spill path previously ignored the result.
            // Streaming append to an open handle; WP_Filesystem cannot stream.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
            if (\fwrite(self::$jsonlSink, $buffer) === \false) {
                self::$jsonlSinkError = \true;
            }
            $buffer = '';
        }
        return \true;
    }
    /**
     * The plugin's only route to the PHP error log.
     *
     * Silent unless the site turned WP_DEBUG_LOG on, so a production install stays
     * quiet, and every message carries the same prefix when it is on.
     */
    public static function rvxLog($message, $context = 'debug')
    {
        if (!(\defined('WP_DEBUG_LOG') && \WP_DEBUG_LOG)) {
            return;
        }
        $normalizedMessage = self::stringifyLogMessage($message);
        $formattedMessage = \sprintf("[ReviewX] [%s] [%s]: %s", \wp_date('Y-m-d H:i:s'), \strtoupper($context), \trim($normalizedMessage));
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        \error_log($formattedMessage);
    }
    public static function domainSupport()
    {
        // Get the full site URL including the subdomain and subdirectory (if present)
        $site_url = \get_site_url();
        // Parse the URL to extract the components
        $parsed_url = \wp_parse_url($site_url);
        if (!\is_array($parsed_url)) {
            return $site_url;
        }
        $scheme = $parsed_url['scheme'] ?? 'http';
        $host = $parsed_url['host'] ?? '';
        $full_domain = $host !== '' ? $scheme . '://' . $host : $site_url;
        // Add the path (subdirectory) if it exists
        if (isset($parsed_url['path'])) {
            $full_domain .= \rtrim($parsed_url['path'], '/');
        }
        return $full_domain;
    }
    public static function getRestAPIurl() : string
    {
        // If init hasn't fired yet → don't fallback
        if (!\did_action('init')) {
            // Return fallback REST API URL
            return \site_url('/?rest_route=/reviewx');
        }
        // init has fired, return proper REST API URL
        return \get_rest_url(null, 'reviewx');
    }
    public static function orderStatus($newStatus) : string
    {
        $statusMap = ['processing' => 'processing', 'pending' => 'pending', 'on-hold' => 'on_hold', 'completed' => 'completed', 'cancelled' => 'cancelled', 'refunded' => 'refunded', 'failed' => 'failed', 'checkout-draft' => 'draft', 'auto-draft' => 'auto_draft'];
        return \is_string($newStatus) && isset($statusMap[$newStatus]) ? $statusMap[$newStatus] : 'any';
    }
    public static function orderItemStatus($newStatus) : string
    {
        $statusMap = ['processing' => 'PROCESSING', 'pending' => 'PENDING_PAYMENT', 'on-hold' => 'ON_HOLD', 'completed' => 'COMPLETED', 'cancelled' => 'CANCELLED', 'refunded' => 'REFUNDED', 'failed' => 'FAILED', 'checkout-draft' => 'DRAFT', 'auto-draft' => 'AUTO-DRAFT'];
        return \is_string($newStatus) && isset($statusMap[$newStatus]) ? $statusMap[$newStatus] : 'any';
    }
    public static function validateReturnDate($dateString)
    {
        if (\is_numeric($dateString) && $dateString > 0) {
            $timestamp = (int) $dateString;
        } else {
            $timestamp = \strtotime($dateString);
        }
        if ($timestamp === \false || $timestamp < 0) {
            return null;
        }
        return \wp_date('Y-m-d H:i:s', $timestamp);
    }
    public static function formatToTwoDecimalPlaces($number)
    {
        if (empty($number)) {
            $number = 0;
        }
        return \number_format((float) $number, 2);
    }
    public static function getWpClientInfo() : array
    {
        $current_user = \wp_get_current_user();
        $first_name = $current_user->first_name ?: $current_user->user_login;
        $last_name = $current_user->last_name ?: '';
        return ['domain' => \ReviewX\Utilities\Helper::getWpDomainNameOnly(), 'url' => \home_url(), 'site_locale' => \get_locale(), 'first_name' => \sanitize_text_field($first_name), 'last_name' => \sanitize_text_field($last_name)];
    }
    private static function stringifyLogMessage($message) : string
    {
        if (\is_string($message)) {
            return $message;
        }
        if (\is_scalar($message) || null === $message) {
            return (string) $message;
        }
        $encodedMessage = \wp_json_encode($message, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
        return \false !== $encodedMessage ? $encodedMessage : '[unserializable log payload]';
    }
}
