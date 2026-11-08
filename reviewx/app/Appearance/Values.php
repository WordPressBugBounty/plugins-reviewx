<?php

namespace ReviewX\Appearance;

\defined('ABSPATH') || exit;
use ReviewX\CPT\CptHelper;
/**
 * Stored appearance values, per post type.
 *
 *   rvx_appearance = [
 *     'version'    => 2,
 *     'default'    => [ id => value, … ],          // Product + every inheriting type
 *     'post_types' => [ 'post' => [ 'inherit' => false, id => value, … ], … ],
 *   ]
 *
 * Plugin-owned option (theme switches keep it). Sites upgrading from 2.x had
 * the same controls as theme_mods; they are copied into `default` on first
 * read and the theme_mods left untouched (a downgrade still finds them).
 */
final class Values
{
    public const DEFAULT = 'default';
    private const MIGRATED = 'rvx_appearance_migrated';
    private static ?array $cache = null;
    public static function all() : array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $stored = \get_option(\ReviewX\Appearance\Schema::OPTION, null);
        if (!\is_array($stored)) {
            $stored = self::migrateFromThemeMods();
        }
        $stored += ['version' => \ReviewX\Appearance\Schema::VERSION, 'default' => [], 'post_types' => []];
        $stored['default'] = \is_array($stored['default']) ? $stored['default'] : [];
        $stored['post_types'] = \is_array($stored['post_types']) ? $stored['post_types'] : [];
        return self::$cache = $stored;
    }
    public static function forget() : void
    {
        self::$cache = null;
    }
    /** Raw values of one scope ('default' or a post type) — no inheritance applied. */
    public static function scope(string $scope) : array
    {
        $all = self::all();
        if ($scope === self::DEFAULT || $scope === 'product' || $scope === '') {
            return $all['default'];
        }
        $row = $all['post_types'][$scope] ?? [];
        return \is_array($row) ? $row : [];
    }
    public static function inherits(string $postType) : bool
    {
        if ($postType === self::DEFAULT || $postType === 'product' || $postType === '') {
            return \false;
        }
        $row = self::scope($postType);
        return !\array_key_exists('inherit', $row) || \filter_var($row['inherit'], \FILTER_VALIDATE_BOOLEAN);
    }
    /** Effective value for a control on a post type (override → default → schema default). */
    public static function get(string $id, string $postType = self::DEFAULT) : string
    {
        $control = \ReviewX\Appearance\Schema::controls()[$id] ?? null;
        if (!$control) {
            return '';
        }
        if (!self::inherits($postType)) {
            $own = self::scope($postType);
            if (isset($own[$id]) && (string) $own[$id] !== '') {
                return (string) $own[$id];
            }
        }
        $default = self::scope(self::DEFAULT);
        if (isset($default[$id]) && (string) $default[$id] !== '') {
            return (string) $default[$id];
        }
        return (string) ($control['default'] ?? '');
    }
    /** Post types that can carry their own appearance: product first, then enabled/used CPTs. */
    public static function postTypes() : array
    {
        $types = ['product' => \__('Product (default)', 'reviewx')];
        foreach ((new CptHelper())->usedCPT('used') as $slug) {
            if ($slug === 'product') {
                continue;
            }
            $object = \get_post_type_object($slug);
            $types[$slug] = $object && !empty($object->labels->singular_name) ? $object->labels->singular_name : \ucfirst($slug);
        }
        return $types;
    }
    /** Scopes that produce CSS: default always; a type only when it opted out of inheriting. */
    public static function overridingPostTypes() : array
    {
        $out = [];
        foreach (\array_keys(self::all()['post_types']) as $type) {
            if ($type !== 'product' && !self::inherits((string) $type)) {
                $out[] = (string) $type;
            }
        }
        return $out;
    }
    /**
     * One-time copy of the 2.x theme_mods into the option. Only values that
     * differ from the old hard-coded defaults are kept — the old handler
     * printed every default as !important CSS, which is exactly the look the
     * 3.0 storefront no longer wants pinned.
     */
    private static function migrateFromThemeMods() : array
    {
        $default = [];
        foreach (\ReviewX\Appearance\Schema::legacyMap() as $legacyId => $newId) {
            $mod = \get_theme_mod($legacyId, null);
            if ($mod === null || $mod === \false || $mod === '') {
                continue;
            }
            $old = \ReviewX\Appearance\LegacyDefaults::VALUES[$legacyId] ?? null;
            if ($old !== null && \strtolower(\trim((string) $mod)) === \strtolower(\trim((string) $old))) {
                continue;
            }
            $default[$newId] = (string) $mod;
        }
        $option = ['version' => \ReviewX\Appearance\Schema::VERSION, 'default' => $default, 'post_types' => []];
        \update_option(\ReviewX\Appearance\Schema::OPTION, $option, \false);
        \update_option(self::MIGRATED, \time(), \false);
        return $option;
    }
}
