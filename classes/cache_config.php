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

/**
 * This cache_config class generates the configuration array from reading a hardcoded JSON file
 *
 * Instead of the configuration file on shared disk.
 *
 * @package     tool_forcedcache
 * @author      Peter Burnett <peterburnett@catalyst-au.net>
 * @copyright   Catalyst IT
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tool_forcedcache_cache_config extends cache_config {
    /**
     * Array to track errors thrown during store instantiation.
     *
     * @var array
     */
    private $storeerrors;

    /**
     * Builds the configuration once and says what is wrong with it, for the status page and the check.
     *
     * @return string The error message, or an empty string when the configuration builds.
     */
    public function get_inclusion_errors(): string {
        try {
            $this->generate_config_array();
            return '';
        } catch (\Throwable $e) {
            return $e->getMessage();
        }
    }

    /**
     * This is where the magic happens. Instead of loading a file,
     * this generates rulesets based on a JSON file, and binds them to definitions.
     * A configuration that cannot be built throws: core gets no half-built cache configuration.
     *
     * @return array the configuration array.
     * @throws cache_exception
     */
    protected function include_configuration() {
        return $this->generate_config_array();
    }

    /**
     * This is a glue function that grabs all of the different components of the configuration,
     * and stitches them together.
     *
     * @return array the cache configuration array.
     */
    private function generate_config_array(): array {
        global $CFG;

        $config = self::read_config_file();

        // Initialise the error store array.
        $this->storeerrors = [];

        // Generate the stores config.
        $stores = $this->generate_store_instance_config($config['stores']);

        // Generate the mode mappings.
        $modemappings = $this->generate_mode_mapping($config['rules']);

        // Get the definitions.
        $definitions = $this->apply_definition_overrides(
            tool_forcedcache_cache_config_writer::locate_definitions(),
            $config['definitionoverrides']
        );

        // Generate definition mappings from rulesets.
        $definitionmappings = $this->generate_definition_mappings_from_rules($config['rules'], $definitions);

        // We can now remove the errored stores from the store array entirely.
        foreach ($this->storeerrors as $store) {
            unset($stores[$store]);
        }

        // Generate locks.
        $locks = $this->generate_locks();

        // Throw it all into an array and return.
        $config = [
            'stores' => $stores,
            'modemappings' => $modemappings,
            'definitions' => $definitions,
            'definitionmappings' => $definitionmappings,
            'locks' => $locks,
        ];

        // Get the siteidentifier. Copies pattern from cache_config.
        // If the siteid is not yet known then we do not want it set which
        // means the caches will be disabled further down the chain.
        if (!empty($CFG->siteidentifier)) {
            $config['siteidentifier'] = md5((string) $CFG->siteidentifier);
        }

        return $config;
    }

    /**
     * This reads the JSON file at $path and parses it for use in cache generation.
     * Exceptions are thrown so that caching will fallback to core.
     *
     * @return array Associative array of configuration from JSON or config.
     * @throws cache_exception
     */
    public static function read_config_file(): array {
        global $CFG;
        $arrayexists = !empty($CFG->tool_forcedcache_config_array);
        $pathexists = !empty($CFG->tool_forcedcache_config_path);

        // If path and array are defined, explode, only one can exist.
        if ($arrayexists && $pathexists) {
            throw new cache_exception('config_path_and_array', 'tool_forcedcache');
        }
        if ($arrayexists) {
            return \tool_forcedcache\local\config_schema::validate($CFG->tool_forcedcache_config_array);
        }
        if (!$pathexists || !is_string($CFG->tool_forcedcache_config_path)) {
            throw new cache_exception('config_json_missing', 'tool_forcedcache');
        }

        $path = \tool_forcedcache\local\config_schema::require_config_path($CFG->tool_forcedcache_config_path);
        try {
            $config = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new cache_exception('config_json_parse_fail', 'tool_forcedcache', '', null, $e->getMessage());
        }
        if (!is_array($config)) {
            throw new cache_exception('config_json_parse_fail', 'tool_forcedcache');
        }
        return \tool_forcedcache\local\config_schema::validate($config);
    }

    /**
     * This instantiates any stores defined in the config,
     * and the default stores, which must always exist.
     *
     * @param array $stores the array of stores declared in the JSON file.
     * @return array a mapped configuration array of store instances.
     * @throws cache_exception
     */
    private function generate_store_instance_config(array $stores): array {
        $storesarr = [];
        // The installed store plugins, as core lists them before the cache is up.
        $plugins = \core_cache\helper::early_get_cache_plugins();
        foreach ($stores as $name => $store) {
            // First check that all the required fields are present in the store.
            if (!is_array($store) || !isset($store['type'], $store['config']) || !is_array($store['config'])) {
                throw new cache_exception('store_missing_fields', 'tool_forcedcache', '', $name);
            }

            // Only an installed store plugin, loaded from core's store directory, whose class is a store.
            $type = $store['type'];
            $file = is_string($type) && isset($plugins[$type]) ? $plugins[$type] . '/lib.php' : null;
            if ($file === null || !is_file($file)) {
                throw new cache_exception('store_bad_type', 'tool_forcedcache', '', $name);
            }
            require_once($file);
            $classname = 'cachestore_' . $type;
            if (!class_exists($classname) || !is_subclass_of($classname, \core_cache\store::class)) {
                throw new cache_exception('store_bad_type', 'tool_forcedcache', '', $name);
            }

            $storearr = [];
            $storearr['name'] = $name;
            $storearr['plugin'] = $type;
            // Assume all configuration is correct.
            $storearr['configuration'] = $store['config'];
            $storearr['class'] = $classname;
            $storearr['features'] = $classname::get_supported_features();
            $storearr['modes'] = $classname::get_supported_modes();

            // Set these to a default value.
            $storearr['default'] = false;
            $storearr['mappingsonly'] = false;
            $storearr['lock'] = 'cachelock_file_default';

            // A store whose PHP extension is missing is never constructed: some constructors fail outright.
            if ($classname::are_requirements_met() && $this->store_is_ready(new $classname($name, $store['config']))) {
                $storesarr[$name] = $storearr;
            } else {
                // Store the errored store here. Later we will check if it can be safely removed from the array,
                // If its mappings are exclusively localisable.
                $this->storeerrors[] = $name;
            }
        }

        // Now instantiate the default stores (Must always exist).
        $storesarr = array_merge($storesarr, tool_forcedcache_cache_config_writer::get_default_stores());

        return $storesarr;
    }

    /**
     * Whether a constructed store instance can be used.
     *
     * @param \core_cache\store $instance The store instance.
     * @return bool
     */
    protected function store_is_ready(\core_cache\store $instance): bool {
        return $instance->is_ready();
    }

    /**
     * This function generates the default mappings for each cache mode.
     *
     * @return array the generated default mode mappings.
     */
    public static function get_default_mode_mappings(): array {
        // Use the defaults from core.
        $modemappings = [
            [
                'mode' => cache_store::MODE_APPLICATION,
                'store' => 'default_application',
                'sort' => -1,
            ],
            [
                'mode' => cache_store::MODE_SESSION,
                'store' => 'default_session',
                'sort' => -1,
            ],
            [
                'mode' => cache_store::MODE_REQUEST,
                'store' => 'default_request',
                'sort' => -1,
            ],
        ];

        return $modemappings;
    }

    /**
     * This function generates the mappings for each cache mode after rules are applied.
     *
     * @param array $rules
     * @return array the generated mode mappings post-rules.
     */
    private function generate_mode_mapping(array $rules): array {
        $modetostr = [
            cache_store::MODE_APPLICATION => 'application',
            cache_store::MODE_SESSION => 'session',
            cache_store::MODE_REQUEST => 'request',
        ];

        // Use the defaults from core.
        $modemappings = array_map(function ($modemapping) use ($rules, $modetostr) {
            $modekey = $modetostr[$modemapping['mode']];
            $moderules = $rules[$modekey] ?? null;
            // Only override the default store with the last rule set for a particular mode - if one exists.
            if (!empty($moderules)) {
                $lastrule = end($moderules);
                // Check if the rule has any conditions, if not it will be set
                // as the default store as it is considered the broadest rule.
                // A store that failed to start leaves core's default store in place.
                $store = reset($lastrule['stores']);
                if (empty($lastrule['conditions']) && !in_array($store, $this->storeerrors ?? [], true)) {
                    $modemapping['store'] = $store;
                }
            }
            return $modemapping;
        }, self::get_default_mode_mappings());

        return $modemappings;
    }

    /**
     * This function takes the rules and definitions,
     * and creates mappings from definition->store(s)
     * based on a fallthrough pattern of the rules
     * from the JSON file.
     *
     * @param array $rules the rules array from the JSON
     * @param array $definitions a list of definitions to map.
     * @return array an array of ordered mappings for every definition to its ruleset.
     */
    private function generate_definition_mappings_from_rules(array $rules, array $definitions): array {
        $defmappings = [];
        $num = 1;
        foreach ($definitions as $defname => $definition) {
            // Find the mode of the definition to discover the mappings.
            $mode = $definition['mode'];

            // Decide on ruleset based on mode.
            switch ($mode) {
                case cache_store::MODE_APPLICATION:
                    $ruleset = $rules['application'];
                    break;

                case cache_store::MODE_SESSION:
                    $ruleset = $rules['session'];
                    break;

                case cache_store::MODE_REQUEST:
                    $ruleset = $rules['request'];
            }

            // If no rules are specified for a type,
            // Skip this definition to fall through to defaults.
            if (count($ruleset) === 0) {
                continue;
            }

            // Now decide on the ruleset that matches.
            $stores = [];
            foreach ($ruleset as $rule) {
                if (array_key_exists('conditions', $rule)) {
                    foreach ($rule['conditions'] as $condition => $value) {
                        // Precompute some checks to construct a clean bool condition.
                        $conditionmatches = array_key_exists($condition, $definition) && $value === $definition[$condition];
                        $namematches = ($condition === 'name') && ($defname === $value);

                        // Check if condition isn't present in definition or doesn't match.
                        // If nothing matches, jump out of this ruleset entirely.
                        if (!($conditionmatches || $namematches)) {
                            continue 2;
                        }
                    }
                }

                // If we get here, there are no conditions in this ruleset, or every one was a match.
                // We can safely bind stores, then break.
                $stores = $rule['stores'];
                break;
            }

            // Weirdness here. Some stuff sorts lowest as priority, Mappings sort highest as priority.
            $sort = count($stores);
            foreach ($stores as $store) {
                // Create the mapping for the definition -> store and add to the master list.
                $mappingarr = [];
                $mappingarr['store'] = $store;
                $mappingarr['definition'] = $defname;
                $mappingarr['sort'] = $sort;

                $defmappings[$num] = $mappingarr;

                // Increment the mapping counter, decrement local sorting counter for definition.
                $sort--;
                $num++;
            }
        }

        // We must now check any stores that were not ready during instantiation.
        // If *ONLY* localisable definitions are mapped, we can drop those mappings from the config.
        if (!empty($this->storeerrors)) {
            foreach ($this->storeerrors as $storename) {
                foreach ($defmappings as $key => $mapping) {
                    // Check if the mapping is to the naughty store.
                    if ($mapping['store'] !== $storename) {
                        continue;
                    }

                    // Check if this can be localised.
                    $definition = $definitions[$mapping['definition']];
                    if (empty($definition['canuselocalstore']) || !$definition['canuselocalstore']) {
                        throw new cache_exception('store_not_ready', 'tool_forcedcache', '', $storename);
                    } else {
                        // This mapping can be deleted, and the default fallthrough used.
                        // If the above exception is ever thrown, the config is hosed anyway.
                        unset($defmappings[$key]);
                    }
                }

                // Now reset the array keys for the main array, and move on.
                $defmappings = array_values($defmappings);
            }
        }

        return $defmappings;
    }

    /**
     * This is a copy of the default locking configuration used by core.
     * Whether a cluster needs a more robust lock than core's default file lock is left open upstream.
     *
     * @return array array of locks to use.
     */
    private function generate_locks(): array {
        return [
            'default_file_lock' => [
                'name' => 'cachelock_file_default',
                'type' => 'cachelock_file',
                'dir' => 'filelocks',
                'default' => true,
            ],
        ];
    }

    /**
     * Takes the definitions array, and forces that specified config into the definition.
     * Only the properties {@see \tool_forcedcache\local\config_schema::OVERRIDES} lists may be set.
     *
     * @param array $definitions the definitions to override.
     * @param array $overrides the overrides to apply
     * @return array the overridden definition values.
     */
    private function apply_definition_overrides(array $definitions, array $overrides): array {
        foreach ($overrides as $definition => $overrideitems) {
            if (array_key_exists($definition, $definitions)) {
                foreach ($overrideitems as $key => $item) {
                    \tool_forcedcache\local\config_schema::require_allowed_override($definition, $key, $item);
                    $definitions[$definition][$key] = $item;
                }
            } else {
                throw new cache_exception('definition_not_found', 'tool_forcedcache', '', $definition);
            }
        }

        return $definitions;
    }

    /**
     * Overridden config file check.
     *
     * It does not matter if a file is present, so tell Moodle it always is to prevent attempts to create one.
     * There seems to be an edge case where this can cause the readonly to initialise badly based on factory state.
     *
     * @return bool
     */
    public static function config_file_exists() {
        return true;
    }

    /**
     * Hack alert. Wrapper needed for protected function, as we cannot do multiple
     * inheritance and the writer needs to also be able to load the config.
     *
     * @return array
     */
    public function include_configuration_wrapper(): array {
        return $this->include_configuration();
    }
}
