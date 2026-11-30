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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Refusals of a configuration that would load code, share caches or break the pages.
 *
 * Each refusal enters through a door the plugin offers: get_inclusion_errors() (the status page
 * and the performance check), load() (the factory building the site's cache configuration),
 * read_config_file() (both of them, and the ruleset output) and get_ruleset_output() (the
 * status page and cache/admin.php); each sits beside the same door accepting a control.
 *
 * @package    tool_forcedcache
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(config_schema::class)]
#[CoversClass(config_display::class)]
#[CoversClass(\tool_forcedcache_cache_config::class)]
#[CoversClass(\tool_forcedcache_cache_administration_helper::class)]
#[CoversClass(\tool_forcedcache_cache_factory::class)]
final class config_schema_test extends \advanced_testcase {
    /**
     * Points the plugin at a configuration array, and at nothing else.
     *
     * @param array $config The configuration.
     * @return void
     */
    private function use_array(array $config): void {
        global $CFG;
        unset($CFG->tool_forcedcache_config_path);
        $CFG->tool_forcedcache_config_array = $config;
    }

    /**
     * A configuration with no store of its own, and the given overrides.
     *
     * @param array $overrides The definitionoverrides part.
     * @return array
     */
    private function config_with_overrides(array $overrides): array {
        return ['stores' => [], 'rules' => [], 'definitionoverrides' => $overrides];
    }

    /**
     * Properties that load code, share caches across sites or users, or keep stale data.
     *
     * @return array
     */
    public static function unsafe_overrides(): array {
        return [
            'overrideclass' => ['overrideclass', 'core\\output\\renderer'],
            'overrideclassfile' => ['overrideclassfile', 'config.php'],
            'datasource' => ['datasource', 'core_cache\\dummy_cachestore'],
            'datasourcefile' => ['datasourcefile', 'lib/setup.php'],
            'sharingoptions' => ['sharingoptions', 1],
            'selectedsharingoption' => ['selectedsharingoption', 1],
            'userinputsharingkey' => ['userinputsharingkey', 'shared'],
            'invalidationevents' => ['invalidationevents', []],
            'simplekeys' => ['simplekeys', true],
            'requirelocking' => ['requirelocking', false],
            'a string where a boolean goes' => ['canuselocalstore', 'true'],
            'a negative ttl' => ['ttl', -1],
        ];
    }

    /**
     * An override outside the allowlist is refused at the status page and by the factory.
     *
     * @param string $key The property.
     * @param mixed $value The value.
     * @return void
     */
    #[DataProvider('unsafe_overrides')]
    public function test_unsafe_override_is_refused(string $key, $value): void {
        $this->resetAfterTest();
        $this->use_array($this->config_with_overrides(['core/string' => [$key => $value]]));
        $expected = get_string('definition_override_not_allowed', 'tool_forcedcache', (object) [
            'definition' => 'core/string',
            'allowed' => implode(', ', array_keys(config_schema::OVERRIDES)),
        ]);

        // Under PHPUnit moodle_exception appends its debuginfo to the message; a site does not.
        $this->assertStringStartsWith($expected, (new \tool_forcedcache_cache_config())->get_inclusion_errors());

        // The reader the ruleset output uses refuses it before any definition is built.
        try {
            \tool_forcedcache_cache_config::read_config_file();
            $this->fail('read_config_file() accepted the override.');
        } catch (\cache_exception $e) {
            $this->assertSame('definition_override_not_allowed', $e->errorcode);
        }

        $this->expectException(\cache_exception::class);
        $this->expectExceptionMessage($expected);
        (new \tool_forcedcache_cache_config())->load();
    }

    /**
     * The control: an allowed override reaches the definition the factory builds.
     *
     * @return void
     */
    public function test_allowed_override_reaches_the_definition(): void {
        $this->resetAfterTest();
        $core = \tool_forcedcache_cache_config_writer::locate_definitions()['core/string'];
        $this->assertNotSame(600, $core['ttl'] ?? 0);
        $this->use_array($this->config_with_overrides(['core/string' => ['ttl' => 600, 'canuselocalstore' => true]]));

        $config = new \tool_forcedcache_cache_config();
        $this->assertSame('', $config->get_inclusion_errors());
        $config->load();

        $definition = $config->get_definition_by_id('core/string');
        $this->assertSame(600, $definition['ttl']);
        $this->assertTrue($definition['canuselocalstore']);
    }

    /**
     * The rule holds where the value is written too, for a caller that skipped validate().
     *
     * @return void
     */
    public function test_override_is_refused_where_it_is_applied(): void {
        $config = new \tool_forcedcache_cache_config();
        $method = new \ReflectionMethod($config, 'apply_definition_overrides');
        $definitions = ['core/string' => ['mode' => \cache_store::MODE_APPLICATION]];

        $applied = $method->invoke($config, $definitions, ['core/string' => ['ttl' => 5]]);
        $this->assertSame(5, $applied['core/string']['ttl']);

        $this->expectException(\cache_exception::class);
        $method->invoke($config, $definitions, ['core/string' => ['overrideclassfile' => 'config.php']]);
    }

    /**
     * A store name core's own form would refuse never reaches a page.
     *
     * @return void
     */
    public function test_store_with_markup_in_its_name_is_refused(): void {
        $this->resetAfterTest();
        $store = ['type' => 'file', 'config' => []];
        $this->use_array(['stores' => ['<img src=x onerror=alert(1)>' => $store], 'rules' => []]);

        $this->assertSame(
            get_string('store_bad_name', 'tool_forcedcache', 1),
            (new \tool_forcedcache_cache_config())->get_inclusion_errors()
        );

        $localfile = ['type' => 'file', 'config' => ['path' => make_request_directory()]];
        $this->use_array(['stores' => ['local file' => $localfile], 'rules' => []]);
        $this->assertSame('', (new \tool_forcedcache_cache_config())->get_inclusion_errors());
    }

    /**
     * Only an installed store plugin is loaded; a type is never a path.
     *
     * @return void
     */
    public function test_store_type_must_be_an_installed_plugin(): void {
        $this->resetAfterTest();
        $path = make_request_directory();
        foreach (['../stores/file', 'file/../file', 'nosuchstore', 'static_'] as $type) {
            $this->use_array(['stores' => ['one' => ['type' => $type, 'config' => ['path' => $path]]], 'rules' => []]);
            $this->assertSame(
                get_string('store_bad_type', 'tool_forcedcache', 'one'),
                (new \tool_forcedcache_cache_config())->get_inclusion_errors(),
                $type
            );
        }

        $this->use_array(['stores' => ['one' => ['type' => 'file', 'config' => ['path' => $path]]], 'rules' => []]);
        $this->assertSame('', (new \tool_forcedcache_cache_config())->get_inclusion_errors());
    }

    /**
     * A rule, a mode or a part of the wrong shape is refused before any of it is used.
     *
     * @return void
     */
    public function test_malformed_parts_are_refused(): void {
        $this->resetAfterTest();
        $path = make_request_directory();
        $file = ['one' => ['type' => 'file', 'config' => ['path' => $path]]];
        $cases = [
            'rules.application[0]' => ['stores' => $file, 'rules' => ['application' => [['stores' => ['undeclared']]]]],
            'rules.session[0]' => ['stores' => $file, 'rules' => ['session' => [['stores' => 'one']]]],
            'rules.request[0]' => [
                'stores' => $file,
                'rules' => ['request' => [['stores' => ['one'], 'conditions' => ['a' => new \stdClass()]]]],
            ],
            'rules' => ['stores' => $file, 'rules' => ['everything' => []]],
            'definitionoverrides' => ['stores' => $file, 'rules' => [], 'definitionoverrides' => 'core/string'],
        ];
        foreach ($cases as $where => $config) {
            $this->use_array($config);
            $this->assertSame(
                get_string('config_invalid', 'tool_forcedcache', $where),
                (new \tool_forcedcache_cache_config())->get_inclusion_errors(),
                $where
            );
        }

        $this->use_array(['stores' => $file, 'rules' => ['application' => [['stores' => ['one', 'default_application']]]]]);
        $this->assertSame('', (new \tool_forcedcache_cache_config())->get_inclusion_errors());
    }

    /**
     * What a running site may already carry and the mapping code never runs stays accepted:
     * a label on a rule, an empty store list, a numeric store name, 0 and 1 for a boolean
     * override, an array condition value and a rule list keyed by name.
     *
     * @return void
     */
    public function test_harmless_variations_are_accepted(): void {
        $this->resetAfterTest();
        $path = make_request_directory();
        $this->use_array([
            'stores' => ['1' => ['type' => 'file', 'config' => ['path' => $path]]],
            'rules' => [
                'application' => [
                    'local' => ['comment' => 'Local only', 'conditions' => ['canuselocalstore' => true], 'stores' => ['1']],
                    'rest' => ['conditions' => ['invalidationevents' => ['changesincourse']], 'stores' => []],
                ],
            ],
            'definitionoverrides' => ['core/string' => ['canuselocalstore' => 1, 'staticacceleration' => 0]],
        ]);

        $this->assertSame('', (new \tool_forcedcache_cache_config())->get_inclusion_errors());
    }

    /**
     * A JSON file of the wrong shape is refused with a message, not a TypeError.
     *
     * @return void
     */
    public function test_json_of_the_wrong_shape_is_refused(): void {
        global $CFG;
        $this->resetAfterTest();
        unset($CFG->tool_forcedcache_config_array);
        $file = make_request_directory() . '/cache.json';
        $CFG->tool_forcedcache_config_path = $file;

        foreach (['"stores"', '{"stores": "x", "rules": {}}', '[1, 2]'] as $json) {
            file_put_contents($file, $json);
            $errors = (new \tool_forcedcache_cache_config())->get_inclusion_errors();
            $this->assertContains($errors, [
                get_string('config_json_parse_fail', 'tool_forcedcache'),
                get_string('config_array_parse_fail', 'tool_forcedcache'),
            ], $json);
        }

        file_put_contents($file, json_encode(['stores' => [], 'rules' => ['application' => []]]));
        $this->assertSame('', (new \tool_forcedcache_cache_config())->get_inclusion_errors());
    }

    /**
     * The JSON file is refused inside the code directory, also when $CFG->dirroot is reached
     * through a symlink, and accepted in a sibling directory whose name starts the same way.
     *
     * @return void
     */
    public function test_config_path_is_confined_outside_the_code_directory(): void {
        global $CFG;
        $this->resetAfterTest();
        // Load the component's strings before $CFG->dirroot moves.
        get_string('config_json_path_invalid', 'tool_forcedcache');

        $base = make_request_directory();
        mkdir("$base/moodle/public", 0777, true);
        mkdir("$base/moodle-config");
        file_put_contents("$base/moodle/public/cache.json", '{}');
        file_put_contents("$base/moodle-config/cache.json", '{}');
        symlink("$base/moodle/public", "$base/current");

        $realdirroot = $CFG->dirroot;
        try {
            $CFG->dirroot = "$base/current";
            $refused = null;
            try {
                config_schema::require_config_path("$base/current/cache.json");
            } catch (\cache_exception $e) {
                $refused = $e;
            }
            $accepted = config_schema::require_config_path("$base/moodle-config/cache.json");

            $CFG->dirroot = "$base/moodle/public";
            $refusedreal = null;
            try {
                config_schema::require_config_path("$base/moodle/public/cache.json");
            } catch (\cache_exception $e) {
                $refusedreal = $e;
            }
        } finally {
            $CFG->dirroot = $realdirroot;
        }

        $this->assertNotNull($refused, 'A dirroot reached through a symlink still contains the file.');
        $this->assertSame('config_json_path_invalid', $refused->errorcode);
        $this->assertSame('tool_forcedcache', $refused->module);
        // The message a site shows is the string alone; the path goes to debuginfo only.
        $this->assertNull($refused->a);
        $this->assertStringNotContainsString($base, get_string($refused->errorcode, $refused->module, $refused->a));
        $this->assertStringContainsString("$base/moodle/public/cache.json", $refused->debuginfo);
        $this->assertNotNull($refusedreal);
        $this->assertSame(realpath("$base/moodle-config/cache.json"), $accepted);
    }

    /**
     * A directory, or a path that does not exist, is not a configuration file.
     *
     * @return void
     */
    public function test_config_path_must_be_a_readable_file(): void {
        $dir = make_request_directory();
        foreach ([$dir, "$dir/missing.json"] as $path) {
            try {
                config_schema::require_config_path($path);
                $this->fail("$path was accepted.");
            } catch (\cache_exception $e) {
                $this->assertSame('config_json_missing', $e->errorcode);
            }
        }
        file_put_contents("$dir/cache.json", '{}');
        $this->assertSame(realpath("$dir/cache.json"), config_schema::require_config_path("$dir/cache.json"));
    }

    /**
     * The ruleset output shows no store secret, survives an array value and escapes what it shows.
     *
     * @return void
     */
    public function test_ruleset_output_masks_secrets_and_escapes(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->use_array([
            'stores' => [
                'redis1' => [
                    'type' => '<i>redis</i>',
                    'config' => [
                        'server' => 'tls://user:hunter2@redis.example:6380',
                        'backup' => 'redis://u:hun/ter2@backup.example:6379',
                        'other' => 'redis://u:hunter2@x@other.example:6379',
                        'password' => 'hunter2',
                        'tls' => ['passphrase' => 'hunter2', 'cafile' => '/etc/ssl/ca.pem'],
                        'servers' => ['10.0.0.1:11211', '10.0.0.2:11211'],
                        'prefix' => '<script>mdl_</script>',
                        'compressor' => false,
                    ],
                ],
            ],
            'rules' => [],
        ]);

        $html = (new \tool_forcedcache_cache_administration_helper())->get_ruleset_output();

        $this->assertStringNotContainsString('hunter2', $html);
        $this->assertStringContainsString(config_display::MASK, $html);
        $this->assertStringContainsString('tls://' . config_display::MASK . '@redis.example:6380', $html);
        $this->assertStringContainsString('redis://' . config_display::MASK . '@backup.example:6379', $html);
        $this->assertStringContainsString('redis://' . config_display::MASK . '@other.example:6379', $html);
        $this->assertStringNotContainsString('ter2', $html);
        $this->assertStringContainsString(s('["10.0.0.1:11211","10.0.0.2:11211"]'), $html);
        $this->assertStringContainsString('&lt;script&gt;mdl_&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<i>redis</i>', $html);
        $this->assertStringContainsString('false', $html);
    }

    /**
     * A broken configuration throws to the factory instead of handing core nothing.
     *
     * @return void
     */
    public function test_broken_configuration_throws_to_the_factory(): void {
        $this->resetAfterTest();
        $this->use_array(['stores' => 'x', 'rules' => []]);
        $this->expectException(\cache_exception::class);
        $this->expectExceptionMessage(get_string('config_array_parse_fail', 'tool_forcedcache'));
        (new \tool_forcedcache_cache_config())->include_configuration_wrapper();
    }

    /**
     * A mode's default store that failed to start leaves core's default store in place.
     *
     * @return void
     */
    public function test_mode_default_store_that_failed_keeps_cores_default(): void {
        $config = new \tool_forcedcache_cache_config();
        $method = new \ReflectionMethod($config, 'generate_mode_mapping');
        $errors = new \ReflectionProperty($config, 'storeerrors');
        $rules = ['application' => [['stores' => ['redis1']]], 'session' => [], 'request' => []];

        $errors->setValue($config, []);
        $this->assertSame('redis1', $method->invoke($config, $rules)[0]['store']);

        $errors->setValue($config, ['redis1']);
        $this->assertSame('default_application', $method->invoke($config, $rules)[0]['store']);
    }

    /**
     * cache/admin.php gets the plugin's read-only helper even after an earlier error was noted,
     * where it used to construct core's abstract helper.
     *
     * @return void
     */
    public function test_admin_page_helper_is_always_the_plugins(): void {
        global $SESSION;
        $this->resetAfterTest();
        $helper = new \ReflectionProperty(\cache_factory::class, 'displayhelper');
        $previous = $helper->getValue();
        $SESSION->tool_forcedcache_caching_exception = 'An earlier error';
        try {
            $helper->setValue(null, null);
            $this->assertInstanceOf(
                \tool_forcedcache_cache_administration_helper::class,
                \tool_forcedcache_cache_factory::get_administration_display_helper()
            );
        } finally {
            $helper->setValue(null, $previous);
        }
    }

    /**
     * CACHE_DISABLE_STORES keeps the stores disabled once the site identifier is known.
     *
     * @return void
     */
    public function test_cache_disable_stores_is_honoured(): void {
        global $CFG;
        $this->resetAfterTest();
        require_once(__DIR__ . '/../fixtures/stores_disabled_factory.php');
        $CFG->siteidentifier = 'realsiteidentifier';
        $realconfig = \cache_factory::instance()->create_config_instance();
        $configs = new \ReflectionProperty(\cache_factory::class, 'configs');
        $state = new \ReflectionProperty(\cache_factory::class, 'state');

        $cases = [
            \tool_forcedcache_cache_factory::class => false,
            \tool_forcedcache_stores_disabled_factory::class => true,
        ];
        foreach ($cases as $class => $disabled) {
            $factory = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            $configs->setValue($factory, ['cache_config_testing' => $realconfig]);
            $state->setValue($factory, \cache_factory::STATE_READY);
            $factory->create_config_instance();
            $this->assertSame($disabled, $factory->stores_disabled(), $class);
        }
    }
}
