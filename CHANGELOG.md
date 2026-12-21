# Changelog

All notable changes to DjongPHP are documented in this file.

## [0.2.0] - 2026-12-18

### Added
- Full backend batteries parity with DjongJS: `Cache`, `Jobs`, `I18n`, `Events`, `Rbac`, `Totp`, `Env`, `Cors`, `Logger`, `Plugins` (`useDefaults`), `FileRouter` (`loadRoutes`), and `StaticFiles` (`static`).
- Lazy `App` accessors: `cache()`, `queue()`, `i18n()`, `events()`, `rbac()`, `useDefaults()`, `loadRoutes()`, `static()`, and `pluginList()`.
- `Auth::middleware()` for Bearer token extraction and `Security::toNdjson()` for NDJSON export.
- CLI `routes` inspector (`DJONG_CLI_INSPECT`), `start` production mode (`DJONG_ENV=production`), and expanded `doctor` / `info` diagnostics.
- Complete 10-chapter bilingual documentation (`docs/*.md` and `docs/id/*.md`) and upgraded static site builder (`scripts/build-pages.php`) with sidebar navigation, language switcher, prev/next pager, and code copy buttons.
- Example applications (`examples/todo_sqlite.php`, `examples/auth_rbac.php`, `examples/i18n_jobs.php`) and governance files (`CONTRIBUTING.md`, `SECURITY.md`, `CODE_OF_CONDUCT.md`).

## [0.1.0] - 2026-12-17

### Added
- Initial zero-dependency PHP 8.1+ core: `Autoload`, `App`, `Context`, `Router`, `Schema`, `SQLite`, `Auth`, `Security`, plugin lifecycle, Zero-API RPC, MCP server, CLI, and test runner.
