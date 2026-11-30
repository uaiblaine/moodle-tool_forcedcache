<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace tool_forcedcache\local;

use cache_exception;

/**
 * The shape a forced cache configuration must have before any part of it is used.
 *
 * Both sources, the array in config.php and the JSON file, go through validate(), so a
 * rule holds for either. The configuration is declarative: it chooses stores and routes
 * definitions to them, and never sets what core would load as code or what keeps one
 * site's or one user's cached data apart from another's.
 *
 * @package    tool_forcedcache
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class config_schema {
    /** @var string[] The modes a rule set may be declared for. */
    public const MODES = ['application', 'session', 'request'];

    /** @var string[] Core's default store instances, which a rule may name without declaring them. */
    public const DEFAULT_STORES = ['default_application', 'default_session', 'default_request'];

    /**
     * Definition properties an override may set, with the type each takes.
     *
     * Performance and routing only. Core loads code from overrideclass, overrideclassfile,
     * datasource and datasourcefile, keeps sites and users apart through the sharing options and
     * userinputsharingkey, and drops stale data through invalidationevents: none of those may be
     * set from here.
     *
     * @var array
     */
    public const OVERRIDES = [
        'canuselocalstore' => 'bool',
        'mappingsonly' => 'bool',
        'maxsize' => 'int',
        'simpledata' => 'bool',
        'staticacceleration' => 'bool',
        'staticaccelerationsize' => 'int',
        'ttl' => 'int',
    ];

    /** @var string The store names core's own form accepts (cachestore_addinstance_form). */
    public const STORE_NAME = '/^[a-zA-Z0-9\-_ ]+$/D';

    /**
     * Checks a whole configuration and returns it with the optional parts filled in.
     *
     * @param mixed $config The configuration as read from config.php or decoded from JSON.
     * @return array The configuration, with every mode and definitionoverrides present.
     * @throws cache_exception When any part of it has the wrong shape.
     */
    public static function validate($config): array {
        if (
            !is_array($config)
            || !isset($config['stores']) || !is_array($config['stores'])
            || !isset($config['rules']) || !is_array($config['rules'])
        ) {
            throw new cache_exception('config_array_parse_fail', 'tool_forcedcache');
        }

        $stores = [];
        $position = 0;
        foreach ($config['stores'] as $name => $store) {
            $position++;
            // PHP turns a numeric key ("1") into an integer; it is still a valid name.
            $name = is_int($name) ? (string) $name : $name;
            if (!is_string($name) || !preg_match(self::STORE_NAME, $name) || in_array($name, self::DEFAULT_STORES, true)) {
                throw new cache_exception('store_bad_name', 'tool_forcedcache', '', $position);
            }
            if (
                !is_array($store)
                || !array_key_exists('type', $store) || !is_string($store['type'])
                || !array_key_exists('config', $store) || !is_array($store['config'])
            ) {
                throw new cache_exception('store_missing_fields', 'tool_forcedcache', '', $name);
            }
            self::require_verified_transport($name, $store['type'], $store['config']);
            $stores[] = $name;
        }

        foreach (array_keys($config['rules']) as $mode) {
            if (!in_array($mode, self::MODES, true)) {
                throw new cache_exception('config_invalid', 'tool_forcedcache', '', 'rules');
            }
        }
        $known = array_merge($stores, self::DEFAULT_STORES);
        foreach (self::MODES as $mode) {
            $rules = $config['rules'][$mode] ?? [];
            if (!is_array($rules)) {
                throw new cache_exception('config_invalid', 'tool_forcedcache', '', "rules.$mode");
            }
            $index = 0;
            foreach ($rules as $rule) {
                if (!self::is_valid_rule($rule, $known)) {
                    throw new cache_exception('config_invalid', 'tool_forcedcache', '', "rules.{$mode}[{$index}]");
                }
                $index++;
            }
            $config['rules'][$mode] = $rules;
        }

        $overrides = $config['definitionoverrides'] ?? [];
        if (!is_array($overrides)) {
            throw new cache_exception('config_invalid', 'tool_forcedcache', '', 'definitionoverrides');
        }
        foreach ($overrides as $definition => $items) {
            if (!is_string($definition) || !is_array($items)) {
                throw new cache_exception('config_invalid', 'tool_forcedcache', '', 'definitionoverrides');
            }
            foreach ($items as $key => $value) {
                self::require_allowed_override($definition, $key, $value);
            }
        }
        $config['definitionoverrides'] = $overrides;

        return $config;
    }

    /**
     * Refuses a definition override that is not on the allowlist or has the wrong type.
     *
     * The one rule for overrides: validate() calls it while reading the configuration, and
     * {@see \tool_forcedcache_cache_config::apply_definition_overrides()} again where the value is
     * written into the definition.
     *
     * @param string $definition The definition the override is for.
     * @param mixed $key The property the override sets.
     * @param mixed $value The value it sets.
     * @return void
     * @throws cache_exception When the property may not be overridden or the value has the wrong type.
     */
    public static function require_allowed_override(string $definition, $key, $value): void {
        $type = is_string($key) ? (self::OVERRIDES[$key] ?? null) : null;
        // Core casts booleans with (bool): 0 and 1 mean what they say, a string never does.
        $valid = ($type === 'bool' && (is_bool($value) || $value === 0 || $value === 1))
            || ($type === 'int' && is_int($value) && $value >= 0);
        if (!$valid) {
            throw new cache_exception(
                'definition_override_not_allowed',
                'tool_forcedcache',
                '',
                (object) ['definition' => $definition, 'allowed' => implode(', ', array_keys(self::OVERRIDES))],
                'Override key: ' . (is_string($key) ? $key : gettype($key))
            );
        }
    }

    /**
     * Refuses a Redis store whose encryption would not verify the server, or whose address core cannot parse.
     *
     * Core's cachestore_redis (new_redis()) sets verify_peer and verify_peer_name to false when
     * "encryption" is on and "cafile" is empty, which encrypts the connection without knowing who is
     * at the other end; and it splits each server line on ":" for the port, so "tls://host:port"
     * breaks. The TLS switch is "encryption", the trust anchor is "cafile".
     *
     * @param string $name The store's name.
     * @param string $type The store's type.
     * @param array $config The store's configuration.
     * @return void
     * @throws cache_exception When the store would connect without verifying the server, or names it with a scheme.
     */
    public static function require_verified_transport(string $name, string $type, array $config): void {
        if ($type !== 'redis') {
            return;
        }

        $servers = is_string($config['server'] ?? null) ? explode("\n", $config['server']) : [];
        foreach ($servers as $server) {
            $server = strtolower(trim($server));
            if (preg_match('~^[a-z][a-z0-9+.\-]*://~', $server) && !str_starts_with($server, 'unix://')) {
                throw new cache_exception('store_tls_scheme', 'tool_forcedcache', '', $name);
            }
        }

        // The same test core applies: (bool) of the value.
        if (empty($config['encryption'])) {
            return;
        }
        $cafile = $config['cafile'] ?? '';
        if (!is_string($cafile) || trim($cafile) === '') {
            throw new cache_exception('store_tls_needs_cafile', 'tool_forcedcache', '', $name);
        }
        if (!is_file($cafile) || !is_readable($cafile)) {
            throw new cache_exception('store_tls_cafile_unreadable', 'tool_forcedcache', '', $name, "cafile: $cafile");
        }
    }

    /**
     * Resolves the JSON file's path and refuses one the web server could serve.
     *
     * @param string $configured The path from $CFG->tool_forcedcache_config_path.
     * @return string The canonical path of a readable file outside the code directory.
     * @throws cache_exception When the file cannot be read, or lies inside $CFG->dirroot.
     */
    public static function require_config_path(string $configured): string {
        global $CFG;

        $path = realpath($configured);
        if ($path === false || !is_file($path) || !is_readable($path)) {
            throw new cache_exception('config_json_missing', 'tool_forcedcache');
        }

        // Both sides canonical: a dirroot reached through a symlink must still match.
        foreach (array_unique([$CFG->dirroot, realpath($CFG->dirroot)]) as $codedir) {
            if (!is_string($codedir) || $codedir === '') {
                continue;
            }
            $codedir = rtrim($codedir, DIRECTORY_SEPARATOR);
            if ($path === $codedir || str_starts_with($path, $codedir . DIRECTORY_SEPARATOR)) {
                throw new cache_exception('config_json_path_invalid', 'tool_forcedcache', '', null, "$path is inside $codedir");
            }
        }

        return $path;
    }

    /**
     * Whether one rule of a mode has the shape the mapping code reads.
     *
     * Keys other than stores and conditions are not read, so they are allowed (a comment, a label).
     * An empty store list is allowed too: the matching definitions keep core's default store.
     *
     * @param mixed $rule The rule.
     * @param array $known Store names a rule may route to.
     * @return bool
     */
    private static function is_valid_rule($rule, array $known): bool {
        if (!is_array($rule) || !isset($rule['stores']) || !is_array($rule['stores'])) {
            return false;
        }
        foreach ($rule['stores'] as $store) {
            if (!is_string($store) || !in_array($store, $known, true)) {
                return false;
            }
        }
        if (array_key_exists('conditions', $rule)) {
            if (!is_array($rule['conditions'])) {
                return false;
            }
            foreach ($rule['conditions'] as $condition => $value) {
                // A condition is only compared with the definition's property, never run.
                if (!is_string($condition) || is_object($value)) {
                    return false;
                }
            }
        }
        return true;
    }
}
