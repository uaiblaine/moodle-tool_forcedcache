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

/**
 * Turns configuration values into text an administration page may show.
 *
 * The configuration lives in config.php or a file on the server, out of reach of the web
 * administrators who read these pages: a store's credentials stay there. Every value that
 * reaches a page goes through format() and comes out as plain text, to be escaped by s().
 *
 * @package    tool_forcedcache
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class config_display {
    /** @var string What a hidden value is shown as. */
    public const MASK = '********';

    /** @var string Keys whose value is a secret, wherever they appear in a store's configuration. */
    private const SECRET_KEY = '/pass|secret|token|auth|credential|cert|key$/i';

    /**
     * The text to show for one configuration value.
     *
     * @param mixed $key The key the value is stored under.
     * @param mixed $value The value: a scalar, null or a nested array.
     * @return string Plain text, not yet escaped.
     */
    public static function format($key, $value): string {
        $value = self::mask($key, $value);
        if (is_string($value)) {
            return $value;
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if ($value === null) {
            return 'null';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        return $json === false ? '' : $json;
    }

    /**
     * Hides secret values, nested ones included, and the credentials inside an address.
     *
     * @param mixed $key The key the value is stored under.
     * @param mixed $value The value.
     * @return mixed The value with every secret replaced by the mask.
     */
    private static function mask($key, $value) {
        if (is_string($key) && preg_match(self::SECRET_KEY, $key) && $value !== '' && $value !== null) {
            return self::MASK;
        }
        if (is_array($value)) {
            foreach ($value as $innerkey => $innervalue) {
                $value[$innerkey] = self::mask($innerkey, $innervalue);
            }
            return $value;
        }
        if (is_string($value)) {
            // Everything up to the last @ after a scheme: a password may hold / or @ itself.
            return preg_replace('~([a-z][a-z0-9+.\-]*://)\S*@~i', '$1' . self::MASK . '@', $value);
        }
        return $value;
    }
}
