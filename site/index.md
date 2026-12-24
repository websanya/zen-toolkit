# zen-toolkit

Modular WordPress plugin with 20 toggleable tweaks for nginx CSP script hashing, Markdown and llms.txt endpoints, DNT/GPC analytics, and SHA-256 updates.

- Landing page · https://websanya.github.io/zen-toolkit/
- Repository · https://github.com/websanya/zen-toolkit
- Releases and SHA256 · https://github.com/websanya/zen-toolkit/releases
- Version · 2.10.2
- License · GPL-2.0-or-later

## Quick start

```bash
# On an existing site, write the zen_modules map first
cd wp-content/plugins
git clone https://github.com/websanya/zen-toolkit.git zen-toolkit
wp plugin activate zen-toolkit
```

## Modules

| Module | What it does |
| --- | --- |
| `zen-harden-rest` | Closes user enumeration through the REST API for anonymous visitors |
| `zen-admin-login-logger` | Writes admin logins and logouts to a separate audit log with date, time, and IP |
| `zen-csp` | Builds hashes of trusted inline scripts and passes the policy to nginx through a service header |
| `zen-contact-form` | Validates required fields of the contact form, suppresses repeats, and keeps text on failure |
| `zen-frontend-diet` | Click-to-load YouTube and SoundCloud facades, strips Twitter widgets.js, trims unused head links |
| `zen-webp` | Serves a .webp copy next to each image based on the Accept header |
| `zen-nginx-cache-purge` | Purges the fastcgi_cache directory when posts and comments change |
| `zen-gallery-sizes` | Replaces browser-side cropping of gallery tiles with pre-cut square image sizes |
| `zen-schema-person` | Repairs the Yoast graph with Person, job title, employer, Organization, and podcast markup |
| `zen-og-card` | Renders a 1200x630 social card from owner profile fields |
| `zen-embed-titles` | Gives embedded players an accessible title and numbers multiple players on one page |
| `zen-tg-instantview` | Adds title, og:url, and og:type on Telegram Instant View pages |
| `zen-icons` | Separates the tab favicon, Windows tile, and Fediverse avatar across three image slots |
| `zen-typo` | Applies non-breaking spaces and Russian line-break rules on output |
| `zen-markdown` | Serves posts and pages at the same URL with .md |
| `zen-comment-code-tags` | Allows pre, br, lists, and class on code in comments so snippets keep formatting |
| `zen-related` | Adds a More on this topic block scored by shared tags, categories, and title words |
| `zen-seo-hygiene` | Caps social image sizes, aligns RSS and PowerPress channel links, serves robots.txt and llms.txt |
| `zen-404` | Suggests public posts with similar slugs on 404 and logs missed addresses |
| `zen-metrika` | Deferred Yandex Metrika loaded after the first visitor action, respecting DNT and GPC |

## Limits and non-goals

- nginx is required for X-Zen-CSP hashes and fastcgi_cache purge; the other modules run without it.
- zen-contact-form expects an HTML Forms plugin with slug contact and fields NAME, EMAIL, MESSAGE, and CONSENT.
- No external telemetry and no wordpress.org auto-sync; updates arrive only from GitHub Releases.
- zen-schema-person stays off on organization sites; Yoast handles the Organization entity there.

## Links

- [Project hub](https://websanya.github.io/)
- [Author](https://websanya.ru/)
