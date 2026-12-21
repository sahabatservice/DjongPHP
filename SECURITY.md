# Security Policy

## Supported Versions

| Version | Supported |
| --- | --- |
| `0.2.x` | Yes |
| `< 0.2.0` | Upgrade to latest `0.2.x` |

## Reporting a Vulnerability

If you discover a security vulnerability in DjongPHP, please report it responsibly rather than opening a public issue:

1. Contact the maintainers via GitHub Security Advisories on the repository.
2. Include a clear description of the issue, reproduction steps, and affected versions.
3. Allow reasonable time for a patch to be verified and released before public disclosure.

## Built-In Security Controls

- Automatic security headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Cross-Origin-Opener-Policy`).
- Request payload size cap (`$maxBodyBytes`) enforced prior to JSON decoding.
- CSRF origin validation (`Security::csrfProtection()`).
- Fixed-window rate limiting (`Security::rateLimit()`).
- Constant-time HMAC token and TOTP verification (`hash_equals`).
- Path traversal, dotfile, and symlink guards in `StaticFiles`.
- XSS escaping (`Security::escapeHtml()`) and CSV formula neutralization (`Security::toCsv()`).
