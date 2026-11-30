# Fork ledger: uaiblaine/moodle-tool_forcedcache

This repository is a fork of
[catalyst/moodle-tool_forcedcache](https://github.com/catalyst/moodle-tool_forcedcache). It supports
**Moodle 5.3 only** (PHP 8.3+). This file is the contract that lets every upstream release be merged
without losing the fork's changes: each one is listed with the files it touches, why it exists and
where it stands upstream. Read it before every sync, and update it in the same pull request as any
change to a file upstream owns.

## Branches

| Branch | Role |
|---|---|
| `main` = `MOODLE_503_STABLE` | Fork line, Moodle 5.3. When Moodle 5.4 ships, `MOODLE_504_STABLE` branches from `main`, `main` follows it, and `MOODLE_503_STABLE` stays as the 5.3 maintenance line. |
| `MOODLE_501_STABLE` | **Mirror** of `catalyst/MOODLE_501_STABLE` (upstream's line for Moodle 5.1 and later). Fast-forward only, never a fork commit: it shows the merge base of every sync on GitHub. |
| `sync/upstream-YYYY-MM-DD` | One per sync; becomes the pull request into `main`. |

## Sync procedure

```sh
git -C ~/dev/moodle-tool_forcedcache fetch upstream
git -C ~/dev/moodle-tool_forcedcache push origin upstream/MOODLE_501_STABLE:MOODLE_501_STABLE   # mirror, fast-forward
git -C ~/dev/moodle-tool_forcedcache switch -c sync/upstream-$(date +%F) main
git -C ~/dev/moodle-tool_forcedcache merge --no-ff upstream/MOODLE_501_STABLE
```

1. **Merge, never rebase or squash** upstream: the merge keeps upstream's commits as ancestors, so the
   next sync conflicts only on what is new.
2. Resolve each conflict against the patch table below. A patch upstream has superseded leaves the
   table in the same merge, naming the upstream commit that replaced it.
3. Conflicts that always resolve the same way:
   - `version.php`: keep the fork's file, set `$plugin->version` to the merge day's `YYYYMMDD00` (or
     the next counter) and `$plugin->release` to `'<upstream version merged>+uai.<N>'`. The number
     follows dates, as upstream's does, so it stays above every upstream number merged so far.
     `requires` and `supported` stay the fork's. The plugin has no `db/upgrade.php` today: if upstream
     adds one, check its savepoints against the fork's version (`tool_objectfs`'s FORK.md, P25, has the
     catch-up pattern).
   - `.github/workflows/ci.yml`: keep the fork's (MAH reusable workflow, one job per supported
     branch); upstream's calls catalyst-moodle-workflows and releases from Catalyst's account.
   - `lang/en/tool_forcedcache.php`: keep the sentence-case wording (P2), take every new key, and add
     it to `lang/pt_br` in the same merge.
4. Run the gate of the change's tier (fleet `CLAUDE.md` section 4) on the merge result; a sync that
   touches PHP is tier 3: `mdl ci moodle-tool_forcedcache --matrix`.

## Fork patches

Status: **fork** = fork only; **pending** = upstream has an open pull request covering it;
**dropped** = superseded upstream, kept here one sync for reference.

| # | Patch | Files upstream also owns | Status |
|---|---|---|---|
| P1 | Moodle 5.3 only: `requires = 2026100500`, `supported = [503, 503]`, date-based fork version and `+uai.N` release | `version.php` | fork |
| P2 | English strings in sentence case (fleet lang rule): `pluginname`, `page_rulesets`, `page_active`, `page_not_active` | `lang/en/tool_forcedcache.php` | fork |
| P3 | Fleet CI: MAH reusable workflow on 5.3, `permissions: contents: read`, `moodle-release.yml` | `.github/workflows/ci.yml` | fork |
| P4 | README: fork badge, "This fork" section (tables, capabilities, settings, dependencies, several web nodes), 5.3 row in the branch table | `README.md` | fork |
| P5 | The two to-do markers rewritten as plain comments (the leftover gate fails on the marker) | `classes/cache_config.php`, `classes/cache_factory.php` | fork |
| P6 | Test coverage metadata as `#[CoversClass]` attributes (PHPUnit 11 deprecates the docblock form; 5.3 only, so no moodle-cs 4.5 leg to warn) | `tests/cache_config_test.php`, `tests/cache_factory_test.php` | fork |
| P7 | Audit F-01: configuration values shown through `local\config_display::format()` (secrets and address credentials masked, arrays as JSON) | `classes/cache_administration_helper.php` | fork |
| P8 | Audit F-02: definition overrides limited to `local\config_schema::OVERRIDES`, checked by `require_allowed_override()` when read and when applied | `classes/cache_config.php` | fork |
| P9 | Audit F-03: store names validated (core's pattern), store heading escaped | `classes/cache_administration_helper.php` | fork |
| P10 | Audit F-04: JSON path confined with `config_schema::require_config_path()` (canonical dirroot, separator-anchored, readable file) | `classes/cache_config.php`, `lang/en` (`config_json_path_invalid` without paths) | fork |
| P11 | Audit F-05: store type from core's plugin list, class checked, requirements checked before construction; readiness through the `store_is_ready()` seam instead of a PHPUnit branch | `classes/cache_config.php`, `tests/cache_config_test.php`, `tests/fixtures/stores_data.php` | fork |
| P12 | Audit F-06: `config.json` moved to `docs/config.example.json`; README examples and claims corrected; tests use request directories | `config.json`, `README.md`, `tests/` | fork |
| P13 | Audit F-07: `get_administration_display_helper()` always returns the plugin's helper; no `$SESSION` error channel (`get_inclusion_errors()` returns the message) | `classes/cache_factory.php`, `classes/cache_config.php` | fork |
| P14 | Audit F-08: `cache_exception` built from string keys and `tool_forcedcache` as module, details in `debuginfo` | `classes/cache_config.php` | fork |
| P15 | Audit F-09: `config_schema::validate()` for both sources; `include_configuration()` always returns an array or throws; a mode whose default store failed keeps core's default; dead path argument removed | `classes/cache_config.php`, `classes/cache_administration_helper.php` | fork |
| P16 | Audit F-10: `CACHE_DISABLE_STORES` honoured (`stores_disabled_by_site()`); dead rawgit logo removed from the README | `classes/cache_factory.php`, `README.md` | fork |
| P17 | Redis TLS: `config_schema::require_verified_transport()` refuses `encryption` without a readable `cafile` and a server with a scheme; README section on TLS (upstream issues #49, #67) | `README.md`, `lang/en` | fork |

Files only the fork has (no conflict possible): `FORK.md`, `CLAUDE.md`, `CHANGELOG.md`, `LICENSE`,
`COPYING.txt`, `.gitattributes`, `.gitignore`, `.phpcsignore`, `.moodle-plugin-ci.yml`, `phpcs.xml`,
`.github/workflows/moodle-release.yml`, `lang/pt_br/`, `tests/marketplace_readiness_test.php`,
`classes/local/`, `tests/local/`, `tests/fixtures/stores_disabled_factory.php`, `docs/`, `mutations/`.
