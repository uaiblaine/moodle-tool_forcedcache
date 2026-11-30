# Changelog

All notable changes to this fork are documented in this file. Upstream's changes are in
[catalyst/moodle-tool_forcedcache](https://github.com/catalyst/moodle-tool_forcedcache).

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## Unreleased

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
