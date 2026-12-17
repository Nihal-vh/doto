# Contributing to DOTO

Thanks for contributing to DOTO! This guide covers our **PHP + MySQL / SQLite + MCP** development workflow for community PRs.

---

## Core Principles

1. **Zero Secret Leaks**: Never commit `.env`, `config.local.php`, DB dumps (`*.sql` outside schema/migrations), personal domains, API tokens, or signing keystores.
2. **Database Safety**: Keep schema changes additive and idempotent in `schema.sql`, `schema_sqlite.sql`, and versioned files inside `migrations/` (`004_*.sql`, etc.). Never include personal rows or `INSERT` seed data in schema files.
3. **Preserve MVC Conventions**: Keep controllers in `app/Controllers/`, domain/data logic in `app/Models/` & `app/Services/`, and templates in `app/Views/`. Scope every database query strictly by `user_id`.
4. **Test Both Drivers When Possible**: Maintain compatibility with MySQL 8+ / MariaDB (`schema.sql`) and SQLite (`schema_sqlite.sql`).

---

## Local Setup

### Prerequisites
- **PHP 8.2+** with `pdo`, `pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl`, and `json` extensions
- **MySQL 8.0+ / MariaDB** (or Docker Desktop, or SQLite for quick testing)

### Steps
1. Fork `Nihal-vh/doto` and clone your fork:
   ```bash
   git clone git@github.com:<your-username>/doto.git
   cd doto
   ```
2. Create a branch from `main`:
   ```bash
   git checkout -b feat/your-feature-name
   ```
3. Configure environment (`cp .env.example .env`) and start the app (`php -S 127.0.0.1:8080` or `docker compose up -d`).

---

## Pre-PR Verification Checklist

Before opening a Pull Request against `nihalvh/doto`:

1. **Lint all PHP files**:
   ```bash
   find . -name "*.php" -not -path "./vendor/*" -print0 | xargs -0 -n1 php -l
   ```
2. **Verify SQLite schema initialization** (matches GitHub Actions CI):
   ```bash
   DB_DRIVER=sqlite DB_SQLITE_PATH=/tmp/test_doto.sqlite php -r '
   require "app/bootstrap.php";
   $db = Database::getInstance();
   var_dump($db->query("SELECT name FROM sqlite_master WHERE type=\"table\"")->fetchAll(PDO::FETCH_COLUMN));
   '
   ```
3. **Check `git diff`** to confirm no secrets, personal URLs, or binary `.apk` artifacts are staged.
4. Keep PRs focused, use clear commit messages (`feat(...)`, `fix(...)`, `docs(...)`), and describe how you verified your changes in the PR body.
