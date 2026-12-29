<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/banner-dark.png">
    <img src="docs/assets/banner-light.png" alt="zen-toolkit: 20 modular WordPress tweaks for CSP, Markdown, llms.txt, and SHA-256 updates" width="100%">
  </picture>
</p>
<h1 align="center">zen-toolkit</h1>
<p align="center">
  <a href="https://github.com/websanya/zen-toolkit/actions/workflows/ci.yml"><img src="https://github.com/websanya/zen-toolkit/actions/workflows/ci.yml/badge.svg?branch=main" alt="CI"></a>
  <a href="https://github.com/websanya/zen-toolkit/actions/workflows/security.yml"><img src="https://github.com/websanya/zen-toolkit/actions/workflows/security.yml/badge.svg?branch=main" alt="Security"></a>
  <a href="https://github.com/websanya/zen-toolkit/releases/latest"><img src="https://img.shields.io/github/v/release/websanya/zen-toolkit" alt="Release"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-GPL--2.0--or--later-green" alt="License: GPL-2.0-or-later"></a>
</p>
<p align="center">English · <a href="README.ru.md">Русский</a> · <a href="https://websanya.github.io/zen-toolkit/">Landing &amp; Docs</a></p>

20 modular WordPress tweaks grown out of 9 mu-plugins. Each module toggles from its own checkbox in the admin screen, so you can isolate or disable any behavior without editing code.

## Requirements

- PHP 8.0 or newer
- WordPress 6.0 or newer
- Optional nginx and Imagick; dependent modules check availability at load time through `includes/zen-deps.php` and report missing pieces on the module card

## Installation

On an existing site, write the map of enabled modules into the `zen_modules` option before activating; otherwise every default module turns on at once, and same-named legacy mu-plugins will trigger a "cannot redeclare" fatal error.

Install the packaged release archive (excludes `tests/`, `site/`, `scripts/`, `examples/`, and Markdown documentation files such as `README.md`, `README.ru.md`, `CHANGELOG.md`, and `SECURITY.md`, so WordPress updates cleanly without `.git/` and deployed plugin directories do not expose documentation over HTTP):

```bash
wp plugin install https://github.com/websanya/zen-toolkit/releases/latest/download/zen-toolkit.zip --activate
```

## Modules

### Security

| Module | What it does |
|---|---|
| `zen-harden-rest` | Closes user enumeration through the REST API for anonymous visitors |
| `zen-admin-login-logger` | Writes admin logins and logouts to a separate audit log with date, time, and IP |
| `zen-csp` | Builds hashes of trusted inline scripts and passes the policy to nginx through a service header |
| `zen-contact-form` | Validates required fields of the `contact` form on the server, suppresses repeats, and keeps text on failure |

### Speed

| Module | What it does |
|---|---|
| `zen-frontend-diet` | Click-to-load YouTube and SoundCloud facades, strips Twitter widgets.js, trims unused head links |
| `zen-webp` | Serves a `.webp` copy next to each image based on the `Accept` header |
| `zen-nginx-cache-purge` | Purges the `fastcgi_cache` directory when posts and comments change |
| `zen-gallery-sizes` | Replaces browser-side cropping of gallery tiles with pre-cut square image sizes |

### Markup and social

| Module | What it does |
|---|---|
| `zen-schema-person` | Repairs the Yoast graph with `Person`, job title, employer, `Organization`, and podcast markup |
| `zen-og-card` | Renders a 1200x630 social card from owner profile fields |
| `zen-embed-titles` | Gives embedded players an accessible title and numbers multiple players on one page |
| `zen-tg-instantview` | Adds `title`, `og:url`, and `og:type` on Telegram Instant View pages |
| `zen-icons` | Separates the tab favicon, Windows tile, and Fediverse avatar across three image slots |

### Content and analytics

| Module | What it does |
|---|---|
| `zen-typo` | Applies non-breaking spaces and Russian line-break rules on output |
| `zen-markdown` | Serves posts and pages at the same URL with `.md` (heading, date, categories, body) |
| `zen-comment-code-tags` | Allows `pre`, `br`, lists, and `class` on `code` in comments so snippets keep formatting |
| `zen-related` | Adds a "More on this topic" block scored by shared tags, categories, and title words |
| `zen-seo-hygiene` | Caps social image sizes, aligns RSS/PowerPress channel links, serves `robots.txt` and `llms.txt` |
| `zen-404` | Suggests public posts with similar slugs on 404 and logs missed addresses |
| `zen-metrika` | Deferred Yandex Metrika loaded after the first visitor action, respecting DNT and GPC |

## Moving to another site

Directory paths are resolved at runtime through `includes/zen-env.php`. Owner-specific fields (name, profile URLs, counter ID) live in `zen_owner` and are marked with the `bound` key in the registry so you can see what needs changing.

Before activating on a new site, write the module map to `zen_modules`, remove same-named mu-plugins, set `ZEN_NGINX_CACHE_DIR` in `wp-config.php`, and run `wp rewrite flush` so `/llms.txt` and `.md` endpoints register properly.

When the site represents a project or organization with custom post types, add theme filters instead of editing the plugin:

```php
add_filter( 'zen_markdown_post_types', fn( $t ) => array_merge( $t, [ 'videos' ] ) );
add_filter( 'zen_404_post_types', fn( $t ) => array_merge( $t, [ 'videos' ] ) );
add_filter( 'zen_rel_weak_tags', fn( $t ) => array_merge( $t, [ 'series' ] ) );
add_filter( 'zen_llms_pages', fn() => [ 'episodes' => 'episode registry' ] );
add_filter( 'zen_llms_podcast_line', fn() => "- Podcast: https://example.org/feed/podcast/\n" );
```

Leave `zen-schema-person` off in that setup; Yoast handles the `Organization` entity and `llms.txt` falls back to the WordPress site title and tagline.

## Data boundaries and CSP

- Public Markdown and 404 suggestions exclude `password-protected`, `private`, and `draft` posts before reading any cached transient.
- `zen-contact-form` targets HTML Forms with slug `contact` and fields `NAME`, `EMAIL`, `MESSAGE`, and `CONSENT=1`. Duplicate submissions are suppressed for ten minutes with an HMAC-SHA256 key that stores no personal data. Database and mail failures return clear feedback and keep the visitor's text in the form.
- External embeds (YouTube and SoundCloud) load on click. Do Not Track and Global Privacy Control stop Metrika before the deferred loader attaches; there is no `noscript` pixel.
- `zen-csp` activates only when nginx passes `ZEN_CSP_TEMPLATE`. It emits `X-Zen-CSP` alongside the HTML response so script hashes and markup stay inside the same cache entry; nginx hides that internal header and sends the real `Content-Security-Policy`. Only scripts printed through `wp_print_inline_script_tag` or `wp_add_inline_script`, `powerpress_header`, and the exact Antispam Bee ID-swap pattern gain trust. Post content never does.

### Repo examples

The repository keeps example material outside the release archive:

- `examples/nginx/` holds `http-maps.conf`, `site-wordpress.conf`, `snippets/`, and `logrotate-csp-reports` for the nginx CSP wiring (`X-Zen-CSP`, `X-Zen-CSP-Exempt`), `fastcgi_cache` bypass (including `TelegramBot` for `zen-tg-instantview`), `$zen_webp` sidecars, and report log rotation. Locations that define their own `add_header` re-include the header snippet, and static `Cache-Control` omits `always` so 404 responses are not cached as immutable.
- `examples/csp-report.php` is a standalone report sink for `/__csp_report` outside the webroot; it drops query strings, fragments, userinfo, script samples, IP addresses, and cookies; URL paths are kept.

## Updates

The plugin declares a native `Update URI` pointing at `https://github.com/websanya/zen-toolkit`. `includes/zen-updater.php` fetches `update.json` from GitHub Releases and verifies the downloaded `zen-toolkit.zip` against its SHA-256 checksum via `hash_equals` before unpacking. Updates work in wp-admin and through `wp plugin update zen-toolkit`.

## Local checks

Run `make check` to execute `php -l`, `node --check`, standalone PHP tests, `scripts/build-site.py --check`, CSP and `innerHTML` hygiene checks, and `betterleaks`.

## Security

Report vulnerabilities privately as described in [SECURITY.md](SECURITY.md).

---

[Support development of the plugin on Boosty](https://boosty.to/websanya)

## License

GPL-2.0-or-later, matching WordPress. Full text is in [LICENSE](LICENSE).
