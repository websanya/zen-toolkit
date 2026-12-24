# Changelog

All notable changes to this project are documented here. The format is based on Keep a Changelog.

## [Unreleased]

- Added repo-only `examples/nginx/` (`http-maps.conf`, `site-wordpress.conf`, `snippets/`, `logrotate-csp-reports`), `examples/csp-report.php`, and `tests/csp-report.php`; excluded `examples/` from the release archive and aligned the CI dry-run package check with `release.yml` ([#5](https://github.com/websanya/zen-toolkit/pull/5)).
- Fixed `nbsp_ru()` in `scripts/build-site.py`, which stripped single-letter Russian prepositions instead of keeping them before `U+00A0` on the Russian landing page ([#5](https://github.com/websanya/zen-toolkit/pull/5)).

## [2.10.2] - 2026-12-24

- Restore `ZEN_CONTACT_EVENTS_VERSION = 1` in `zen-contact-form` for compatibility with external event telemetry health checks (with unit test coverage) ([#4](https://github.com/websanya/zen-toolkit/pull/4)).
- Backport Russian typography cleanup and NBSP/entity normalization in `zen-seo-hygiene` (`llms.txt`) and `zen-markdown`, using project-appropriate phrasing when `zen-schema-person` is disabled ([#4](https://github.com/websanya/zen-toolkit/pull/4)).

## [2.10.1] - 2026-12-24

- Exclude Markdown documentation files (`README.md`, `README.ru.md`, `CHANGELOG.md`, `SECURITY.md`) from the packaged `zen-toolkit.zip` release archive, with a fail-closed check in `Verify archive layout` (WordPress update metadata still builds from `CHANGELOG.md` into `update.json`) ([#1](https://github.com/websanya/zen-toolkit/pull/1)).
- Ignore local operational Markdown files (`*.local.md`, `MEMORY.md`, `STATE.md`, `SITE.md`, `SERVER.md`, `CHRONICLE.md`) in `.gitignore`, and add `CLAUDE.md` referencing `@AGENTS.md` ([#1](https://github.com/websanya/zen-toolkit/pull/1)).

## [2.10.0] - 2026-12-24

- Empty default for the `zen_rel_weak_tags` filter.
- Removed legacy per-module `Version` headers and old `@package` labels.
- Neutralized the `zen-env` example cache path.
- Added GitHub Pages landing, `SECURITY.md`, `CHANGELOG.md`, `Makefile`, bilingual README files, and `security.yml`.

## [2.9.0] - 2026-12-23

- Native WordPress `Update URI` updater in `includes/zen-updater.php` with SHA-256 verification and strict SemVer manifest validation.
- PHP 8.0, 8.4, and 8.5 CI matrix.
- Two-job `build` and `publish` release workflow producing `zen-toolkit.zip`, `update.json`, and `SHA256SUMS.txt`.
- Dependabot configuration for GitHub Actions.

## [2.8.3] - 2026-12-23

- New `zen-csp` module emitting `X-Zen-CSP` hashes for trusted WordPress inline scripts.
- New `zen-contact-form` module for HTML Forms `contact` validation and HMAC dedup locking.
- Password-protected and private post exclusion in `zen-404` and `zen-markdown` with versioned 404 cache keys and fixed front-page Markdown URL.
- DNT/GPC privacy guard and production-only check in `zen-metrika`.
- SoundCloud click-to-load facade and `wp_print_inline_script_tag` in `zen-frontend-diet`.
- `allowed_classes => false` in `zen-schema-person` enclosure parsing.
- PowerPress feed URL alignment in `zen-seo-hygiene`.
- Legacy mu-plugin guard in `zen-admin-login-logger`.

## [2.6.1] - 2026-08-19

- `zen-icons` stops overriding the 192x192 `rel="icon"` with the cropped portrait, so Firefox tabs keep the pixel mark.

## [2.6.0] - 2026-08-16

- Portability filters `zen_markdown_post_types`, `zen_404_post_types`, `zen_llms_pages`, and `zen_llms_podcast_line`.
- CPT `.md` resolution.
- `llms.txt` fallbacks without `schema-person`.

## [2.5.1] - 2026-08-14

- Initial consolidated plugin release replacing nine mu-plugins.
