# Security policy

## Supported versions

Security fixes apply to the latest `2.x` release of `zen-toolkit`.

## Reporting a vulnerability

Do not open a public GitHub issue for a security vulnerability.

Use GitHub Private Vulnerability Reporting in the repository Security tab (`Report a vulnerability`). If you cannot use that form, send a note through https://websanya.ru/ with the subject `zen-toolkit security report`.

Include steps to reproduce, the affected version, and relevant configuration with secrets redacted. I aim to acknowledge reports within 72 hours and publish a fix or mitigation once verified.

## Security design notes

- `includes/zen-updater.php` validates `update.json` strictly (stable SemVer, exact package URL pinned to repository and version, 64-hex SHA-256) and verifies the downloaded archive via `hash_equals` before returning the path to WordPress.
- `modules/zen-csp.php` collects hashes only for WordPress-printed inline scripts, `powerpress_header` output, and the exact Antispam Bee ID-swap pattern; arbitrary post HTML never gains script trust.
- `modules/zen-markdown.php` and `modules/zen-404.php` exclude password-protected, private, and draft posts before serving cached content.
- `modules/zen-schema-person.php` unserializes legacy enclosure metadata with `allowed_classes` set to `false` and checks `is_scalar` on `duration`.
- `modules/zen-contact-form.php` hashes duplicate-suppression keys with HMAC-SHA256 using `wp_salt( 'nonce' )` and stores only the lock expiry timestamp without personal data.
- `modules/zen-metrika.php` checks Do Not Track and Global Privacy Control in the browser before loading analytics and skips non-production or non-public sites.
