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

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A Redis store with encryption verifies the server, and names it the way core can parse.
 *
 * Core's cachestore_redis turns certificate verification off when "encryption" is on and
 * "cafile" is empty, and splits "server" on ":" so that "tls://host:port" breaks. Each refusal
 * enters through read_config_file() (both pages and the factory read the configuration through
 * it) or get_inclusion_errors() (the status page and the check), beside an accepted control.
 *
 * @package    tool_forcedcache
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(config_schema::class)]
final class redis_tls_test extends \advanced_testcase {
    /**
     * Points the plugin at one Redis store with the given configuration.
     *
     * @param array $config The store's configuration.
     * @param string $type The store type.
     * @return void
     */
    private function use_store(array $config, string $type = 'redis'): void {
        global $CFG;
        unset($CFG->tool_forcedcache_config_path);
        $CFG->tool_forcedcache_config_array = [
            'stores' => ['valkey' => ['type' => $type, 'config' => $config]],
            'rules' => [],
        ];
    }

    /**
     * The error code read_config_file() refuses the configuration with, or null when it accepts it.
     *
     * @return string|null
     */
    private function refusal(): ?string {
        try {
            \tool_forcedcache_cache_config::read_config_file();
            return null;
        } catch (\cache_exception $e) {
            return $e->errorcode;
        }
    }

    /**
     * A CA certificate file outside the code directory.
     *
     * @return string Its path.
     */
    private function cafile(): string {
        $path = make_request_directory() . '/ca.pem';
        file_put_contents($path, "-----BEGIN CERTIFICATE-----\n-----END CERTIFICATE-----\n");
        return $path;
    }

    /**
     * Encryption without a CA file is refused; with a readable one it is accepted.
     *
     * @return void
     */
    public function test_encryption_needs_a_cafile(): void {
        $this->resetAfterTest();
        $base = ['server' => 'valkey.internal:6380', 'password' => 'secret'];

        foreach ([[], ['cafile' => ''], ['cafile' => null]] as $cafile) {
            $this->use_store($base + ['encryption' => true] + $cafile);
            $this->assertSame('store_tls_needs_cafile', $this->refusal(), json_encode($cafile));
        }
        $this->use_store($base + ['encryption' => true]);
        $this->assertStringStartsWith(
            get_string('store_tls_needs_cafile', 'tool_forcedcache', 'valkey'),
            (new \tool_forcedcache_cache_config())->get_inclusion_errors()
        );

        $this->use_store($base + ['encryption' => true, 'cafile' => $this->cafile()]);
        $this->assertNull($this->refusal());
        $this->use_store($base + ['encryption' => '1', 'cafile' => $this->cafile(), 'clustermode' => true]);
        $this->assertNull($this->refusal());
    }

    /**
     * A CA file that is missing, or a directory, is refused before any connection is tried.
     *
     * @return void
     */
    public function test_cafile_must_be_a_readable_file(): void {
        $this->resetAfterTest();
        $dir = make_request_directory();
        foreach (["$dir/missing.pem", $dir] as $cafile) {
            $this->use_store(['server' => 'valkey.internal:6380', 'encryption' => true, 'cafile' => $cafile]);
            $this->assertSame('store_tls_cafile_unreadable', $this->refusal(), $cafile);
        }
    }

    /**
     * A scheme in "server" is refused for every server line; host:port, a socket path and
     * unix:// are accepted, and so is a store without encryption.
     *
     * @return void
     */
    public function test_server_with_a_scheme_is_refused(): void {
        $this->resetAfterTest();
        $schemes = ['tls://valkey.internal:6380', 'rediss://valkey.internal:6380', "a.internal:6379\nTLS://b.internal:6380"];
        foreach ($schemes as $server) {
            $this->use_store(['server' => $server, 'encryption' => true, 'cafile' => $this->cafile()]);
            $this->assertSame('store_tls_scheme', $this->refusal(), $server);
        }

        foreach (['valkey.internal:6379', '/run/redis/redis.sock', 'unix:///run/redis/redis.sock', "a:6379\nb:6379"] as $server) {
            $this->use_store(['server' => $server]);
            $this->assertNull($this->refusal(), $server);
        }
    }

    /**
     * The rule is the Redis store's: another store type keeps its own keys.
     *
     * @return void
     */
    public function test_other_store_types_are_left_alone(): void {
        $this->resetAfterTest();
        $this->use_store(['server' => 'mongodb://db.internal:27017', 'encryption' => true], 'mongodb');
        $this->assertNull($this->refusal());
    }
}
