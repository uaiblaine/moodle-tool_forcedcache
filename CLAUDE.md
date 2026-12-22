# Claude instructions for `tool_forcedcache`

This file is auto-loaded as context whenever Claude works in this plugin's directory tree.
**Fleet-wide standards live in `~/dev/CLAUDE.md`**; not repeated here. This file keeps what is true
for this plugin, as rules with a one-line reason each; keep it under ~250 lines.

Plugin context: an admin **tool** plugin ("Forced caching") and a **fork** of
`catalyst/moodle-tool_forcedcache`. It replaces Moodle's cache configuration (MUC) with one declared in
code: `$CFG->alternative_cache_factory_class = 'tool_forcedcache_cache_factory'` in `config.php` makes
core build its cache factory from this plugin, which reads stores, per-mode rules and definition
overrides from `$CFG->tool_forcedcache_config_array` or the JSON file at
`$CFG->tool_forcedcache_config_path`. It owns no tables, no capabilities and no settings (null privacy
provider). Supports Moodle **5.3 only** (`$plugin->requires = 2026100500`,
`$plugin->supported = [503, 503]`), hence PHP 8.3+. CI is the moodle-an-hochschulen reusable workflow,
one job per supported branch in `.github/workflows/ci.yml`: **update those jobs when `supported`
changes**. Mounted at `admin/tool/forcedcache` on m503, m503b and the mini cluster (`plugins.conf`,
`auto` from `$plugin->supported`).

**Read `FORK.md` before touching any file upstream also owns**: branch roles, the sync procedure and
the patch ledger live there, and a change to an upstream file without a ledger row is lost at the next
sync.

## Agent orchestration budget (fleet rule, repeated here on purpose)

Section 6 of `~/dev/CLAUDE.md` (`moodle-dev/CLAUDE.fleet.md`) is the authority and says why.
This short copy reaches sessions that do not load that file: cloud sessions and checkouts
outside `~/dev`. Every subagent gets the model and effort of its role from its agent
definition, and none runs on the session model.

| Role | model | effort | agent |
|---|---|---|---|
| Mechanical sweeps, greps, renames, counts, log reading | `haiku` | `medium` | `fleet-sweeper` |
| Checklists against evidence (handoff counts, spec lines against a sweep log, lang lockstep) | `haiku` | `high` | `fleet-checker` |
| Readers, measurers, graders | `sonnet` | `medium` | `fleet-reader` |
| Refuters and verifiers of a blocking finding | `sonnet` | `high` | `fleet-verifier` |
| Well-scoped implementation (established cause, settled design, written recipe) | `sonnet` | `medium` | `fleet-fixer` |
| Non-trivial implementation (open design, several files, long tasks) | `opus` | `medium`, `high` for tier 3 | `fleet-implementer` |
| Consolidators, critics, estimators, ADR and documentation drafters | `opus` | `medium` | `fleet-synthesist` |

- Launch the `Agent` tool with `subagent_type: "fleet-*"`; the definition carries the role's
  model and effort (`mdl claude-setup` installs them). Where they are not installed, pass
  `model` and `effort`. Aliases only; never `fable`; raise an implementer to `high` for a tier-3
  change (SQL, upgrade steps, privacy, web services, authentication, capabilities, file serving),
  to `xhigh` only for a long-horizon task whose prompt says why; never `xhigh`/`max` on Sonnet or
  Haiku.
- No long command inside a subagent: `mdl ci --matrix`, `mdl mutate` and Behat run from the
  main session in a background Bash command; a subagent runs the fast gate its prompt names and
  reports the command with its counts.
- Workflows only on the user's opt-in, every `agent()` with `agentType: 'fleet-*'`, under 10
  agents. Advisor off by default.
- Check once, in proportion: the tests of what you changed once, the tier's gate once on the
  final head, no benchmark or re-run of a passing test unless asked. Checks a rule requires
  (refusal tests, mutation sweep) stay, and a tier-3 change or a bug that is hard to reproduce
  gets as much checking as it needs.
- Do what was asked; list other work worth doing at the end and leave it alone. The same defect
  at a sibling is part of the fix.
- Think independently: another agent's finding or objection is a claim to check against the
  source, not an order, and only the owner authorises a commit, a push or a merge.

## Commands

```sh
mdl ci moodle-tool_forcedcache --branch MOODLE_503_STABLE   # one full leg
mdl ci moodle-tool_forcedcache --matrix                     # tier-3 gate; at home one leg per host
mdl phpunit m503 tool_forcedcache                           # the checkout is mounted on m503 and m503b
```

In a Claude Code cloud session none of `mdl`, the stacks or `~/dev/CLAUDE.md` exist. The cloud
environment's setup script (`moodle-dev/cloud/setup.sh`) installs `moodle-plugin-ci` and the `mpci`
runner instead: `mpci` runs every gate on the highest branch in `ci.yml`, `mpci --branch <branch>`
another one, `mpci --reuse --only phpunit --filter <test>` iterates. It cannot run Behat, PHP 8.4 or
MariaDB, so the owner runs the gate the change's tier asks (fleet `CLAUDE.md` section 4; the
matrix, `mdl ci moodle-tool_forcedcache --matrix --behat`, for a tier-3 change) before merging: push a branch,
open the pull request, leave the merge to them. If `which mpci` prints nothing, the session was resumed on
a container that skipped the setup script: attach `moodle-dev` and run `bash cloud/setup.sh` from it.
See `moodle-dev/cloud/README.md`.

## Code layout

```
classes/cache_factory.php             tool_forcedcache_cache_factory: core's factory with the config classes swapped
classes/cache_config.php              reads the array or JSON, validates it, maps stores/modes/definitions
classes/cache_config_writer.php       config_save() is a no-op (admin edits never persist); wraps two core helpers
classes/cache_administration_helper.php  cache/admin.php output while the plugin is active
classes/check/enabled.php             performance check: active and valid, or why not
index.php                             status page (admin_externalpage, moodle/site:config)
classes/local/config_schema.php       the one shape check for both sources; override allowlist; JSON path confinement
classes/local/config_display.php      every configuration value a page shows (secrets masked)
docs/config.example.json              example JSON configuration (not in the release package)
mutations/gates.conf                  mutation gates of the audit fixes (mdl mutate ... --fast)
FORK.md                               branch model, sync procedure, patch ledger
```

## Architecture gotchas

- **No stack sets `alternative_cache_factory_class`**: the plugin is installed on m503, m503b and the
  mini cluster but inert there, so caching stays core's. Turning it on changes the MUC of a whole
  shared site; do it on a stack only with the owner's word and the peers told, and test the plugin's
  behaviour through PHPUnit (the tests build the config classes directly).
- **The classes are legacy global names** (`tool_forcedcache_cache_factory` extends `cache_factory`,
  and so on): core maps `cache_factory`, `cache_config` and `cache_config_writer` to `core_cache\*` in
  `lib/db/legacyclasses.php`. When core drops those entries the plugin breaks at the first cache use;
  check that file on every new Moodle branch. `$CFG->alternative_cache_factory_class` names the global
  class, so renaming it into a namespace is a breaking change for every site's `config.php`.
- **Cluster-first** (fleet rule): the configuration is code, so every node builds the same MUC without
  sharing `muc/config.php`. Application and session modes need a shared store (Redis) in production;
  APCu and a file store on a local path are node-local and suit only definitions with
  `canuselocalstore`. Example paths are never under `/tmp`.
- **The configuration is data, never code** (audit 2026-11-30): definition overrides are limited to
  `config_schema::OVERRIDES` (performance and routing). Adding a property there is a security decision:
  core loads files from `overrideclassfile`/`datasourcefile` and keeps sites apart through the sharing
  options. Every value a page shows goes through `config_display::format()`.
- **Errors travel as return values, not `$SESSION`**: `get_inclusion_errors()` returns the message;
  `include_configuration()` returns an array or throws. Under PHPUnit `moodle_exception` appends its
  `debuginfo` to the message, a site does not: assert on the error code or `assertStringStartsWith`.
- **`cache_config.php` reads `$CFG->siteidentifier`** to scope stores; it can be empty during install
  (upstream's "chicken and egg" fix, 2025122403): keep that guard on every sync.

## When in doubt

Follow the patterns in existing files and keep upstream's files as upstream wrote them unless a
ledger row in `FORK.md` says otherwise.
