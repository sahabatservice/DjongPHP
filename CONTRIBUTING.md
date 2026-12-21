# Contributing to DjongPHP

Thank you for your interest in contributing to DjongPHP.

## Core Principles

1. **Zero Composer Dependencies**: Do not add runtime packages to `composer.json`. All features must rely exclusively on PHP 8.1+ standard library functionality.
2. **Clear, Auditable Code**: Keep classes focused, strictly typed (`declare(strict_types=1);`), and documented with concise PHPDoc comments.
3. **Bilingual Documentation**: When adding or changing public APIs, update both English (`docs/*.md`) and Bahasa Indonesia (`docs/id/*.md`) documentation.
4. **Tests First**: Every new feature or bug fix must include assertions in `tests/run.php`.

## Local Development Workflow

```bash
php bin/djongphp doctor
php tests/run.php
php bin/djongphp build:docs
```

## Submitting Changes

1. Fork the repository and create a focused feature or fix branch.
2. Ensure `php tests/run.php` passes with zero failures.
3. Ensure `php bin/djongphp build:docs` succeeds cleanly.
4. Open a pull request describing the motivation, changes, and test verification.
