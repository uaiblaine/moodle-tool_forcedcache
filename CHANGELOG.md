# Changelog

All notable changes to this fork are documented in this file. Upstream's changes are in
[catalyst/moodle-tool_forcedcache](https://github.com/catalyst/moodle-tool_forcedcache).

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## Unreleased

### Changed

- Merged upstream 2025122404 (catalyst, "support 503"): phpcs directives in place of the old
  `@codingStandardsIgnore` comments. Its 5.1-5.3 range, CI options and version are not taken: this
  fork stays 5.3 only. Version 2026121000, release `2025122404+uai.1`.

- Release zips and GitHub downloads now carry `lang/pt_br`, with every other language in the
  repository: many sites install straight from GitHub. The package for the Moodle plugins
  directory stays English-only and is built apart.

## 2026113002 (2025122403+uai.3)

### Security

- A Redis store with `encryption` on must name its certificate authority in `cafile`, a readable
  file: without it, core's Redis store turns certificate verification off. A server written with a
  scheme (`tls://host:port`), which core's store cannot parse, is refused with a message saying to
  use `encryption` instead (FORK.md P17).

### Added

- README section "Redis or Valkey with TLS" (upstream issues #49 and #67): TLS works through core's
  `encryption` and `cafile` keys, which the plugin passes on unchanged; core has no client
  certificates.

**Before upgrading a site that runs the plugin**: a Redis store with `encryption` and no `cafile`
now stops the site at bootstrap. Add `cafile`, or check the status page with the plugin inactive
first.

## 2026113001 (2025122403+uai.2)

Fixes from the external security audit of 2026-11-30 (FORK.md P7-P16).

**Before upgrading a site that runs the plugin**: the configuration is now checked whole, and a
configuration that fails the checks stops the site at bootstrap. Store names must match
`[a-zA-Z0-9-_ ]` and not be core's default names; definition overrides may set only the properties
listed below, booleans as `true`/`false` (or 0/1) and integers as numbers; every rule needs a
`stores` list naming declared stores (or core's default ones); the JSON file must be outside
`$CFG->dirroot`. Check the new version's status page with `$CFG->alternative_cache_factory_class`
removed (the plugin inactive) before turning it back on.

### Security

- The status page and `cache/admin.php` no longer show store secrets: values under keys that name a
  password, secret, token, key, credential or certificate are masked, and so are the credentials in an
  address (`tls://user:secret@host`). Array values are shown as JSON instead of failing the page.
- `definitionoverrides` accepts only `canuselocalstore`, `mappingsonly`, `maxsize`, `simpledata`,
  `staticacceleration`, `staticaccelerationsize` and `ttl`, each with its type. Any other property
  (among them `overrideclassfile`, `datasourcefile`, the sharing options and `invalidationevents`)
  refuses the whole configuration.
- Store names follow core's pattern and the store heading is escaped.
- The JSON file is refused anywhere inside `$CFG->dirroot`, also through a symlink, and accepted in a
  sibling directory whose name starts the same way; it must be a readable file.
- A store's type must be an installed cache store plugin whose class is a store; a store whose
  requirements are not met is never constructed.
- Error messages carry no filesystem path (the path goes to the debugging information).

### Fixed

- `cache/admin.php` no longer fails with "Cannot instantiate abstract class" after an earlier
  configuration error in the same session.
- `CACHE_DISABLE_STORES` is honoured.
- The configuration is validated whole, from the array and from JSON alike, with a message naming
  the part that is wrong instead of a TypeError; a mode whose default store failed to start keeps
  core's default store.

### Changed

- `config.json` moved to `docs/config.example.json` (outside the release package), with no `/tmp`
  path and no session cache on a local file; the README examples use TLS and a password for Redis.

## 2026113000 (2025122403+uai.1)

### Changed

- Moodle 5.3 only: `$plugin->requires` is 5.3 and `$plugin->supported` is `[503, 503]`; the 5.3 line
  is built on upstream `MOODLE_501_STABLE` at 2025122403.
- CI runs the moodle-an-hochschulen reusable workflow on Moodle 5.3 (fleet `ci.yml`), and releases
  go through `moodle-release.yml`.
- English strings in sentence case ("Forced caching", "Caching rules", "is active", "is not active").
- Tests declare their coverage with `#[CoversClass]` attributes; two to-do markers became plain comments.

### Added

- Brazilian Portuguese strings (`lang/pt_br`, kept out of the release package).
- `LICENSE`, `COPYING.txt`, `.gitattributes` (release hygiene), `phpcs.xml`, `.moodle-plugin-ci.yml`,
  `tests/marketplace_readiness_test.php`.
- `FORK.md` (branch model, sync procedure, patch ledger) and a "This fork" section in the README.
