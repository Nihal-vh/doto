# DOTO

A self-hostable personal work OS built with **PHP 8.2**, **MySQL / SQLite**, a **Progressive Web App (PWA)**, an integrated **Model Context Protocol (MCP)** server, and an optional native **Android** companion app.

## Core Modules

- **Tasks & Focus**: Daily tasks, overdue tracking, priority tags, and tomorrow planning (`todos.php`, `plan-tomorrow.php`).
- **Habits & Sleep**: Daily habit streaks, missed-reason logging, bedtime & wake-up tracking (`habits.php`).
- **Projects & Goals**: Software/hardware project continuity, BOM/parts tracking, milestones, and short/long-term goals (`projects.php`, `goals.php`).
- **Learning & Readings**: Multi-phase step-by-step learning roadmaps with resources (`learning.php`) and book page tracking (`readings.php`).
- **Personal Finance & Domains**: INR ledger, accounts, budgets (`finance.php`), daily reflection journal (`journal.php`), contacts (`contacts.php`), code/SSH vault (`vault.php`), academics (`academics.php`), and asset maintenance (`maintenance.php`).
- **MCP Server**: Built-in JSON-RPC over HTTP (`/mcp.php` with OAuth 2.1 + PKCE or Bearer token) and local stdio bridge (`bin/mcp-stdio.php`).

---

## Quick Local Setup

### Prerequisites
- PHP 8.2+ (`pdo`, `pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl`, `json`)
- MySQL 8.0+ / MariaDB (or Docker, or standalone SQLite)

### Option 1: Docker Compose (PHP + MySQL)
```bash
cp .env.example .env
# Update DB_PASS, MYSQL_ROOT_PASSWORD, and JWT_SECRET in .env
docker compose up -d --build
```
`schema.sql` initializes MySQL automatically on first boot. Open `http://localhost:8080`.

### Option 2: Local PHP + Existing MySQL
1. Copy `.env.example` to `.env` (or copy `config.example.php` to `config.local.php`) and fill in your MySQL credentials.
2. Import the database schema:
   ```bash
   mysql -u root -p -e "CREATE DATABASE IF NOT EXISTS doto CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   mysql -u root -p doto < schema.sql
   ```
3. Start the PHP server:
   ```bash
   php -S 127.0.0.1:8080 index.php
   ```

### Option 3: Instant SQLite Mode (Zero MySQL Setup)
```bash
DB_DRIVER=sqlite php -S 127.0.0.1:8080 index.php
```
SQLite initializes automatically from `schema_sqlite.sql` at `database/doto.sqlite`.

---

## Connecting the MCP Server

### Remote HTTP MCP (`/mcp.php`)
1. Open **Profile & Settings** (`profile.php`) in DOTO and generate an **MCP Bearer Token** (or create an **OAuth 2.1 client** for Gemini/Claude/Cursor).
2. Point your MCP client to `https://your-domain.com/mcp.php` (or `http://localhost:8080/mcp.php`) with header:
   ```text
   Authorization: Bearer <your-mcp-token>
   ```

### Local Stdio Bridge (`bin/mcp-stdio.php`)
```json
{
  "mcpServers": {
    "doto": {
      "command": "php",
      "args": ["/absolute/path/to/doto/bin/mcp-stdio.php"],
      "env": {
        "DOTO_MCP_URL": "http://localhost:8080/mcp.php",
        "DOTO_MCP_TOKEN": "<your-mcp-token>"
      }
    }
  }
}
```

---

## Optional Android Companion App

The native Kotlin app lives under `android/`. Before building locally, set your backend URL in `android/local.properties` (git-ignored):

```properties
DOTO_DEFAULT_SERVER_URL=https://your-domain.com
```

Without it, `android/app/build.gradle.kts` defaults safely to `https://example.com`. Prebuilt release APKs should be published via **GitHub Releases** rather than committed to git.

---

## Contributing (Wecode Workflow)

1. Fork `Nihal-vh/doto` and clone your fork.
2. Create a feature branch from `main` (`git checkout -b feat/my-change`).
3. Make focused edits, run PHP lint (`find . -name "*.php" -print0 | xargs -0 -n1 php -l`), and verify database initialization.
4. Open a Pull Request against `main`—see [CONTRIBUTING.md](CONTRIBUTING.md) for guidelines.

> **Schema TODO**: The `contacts.context` ENUM currently includes `'syntista'` alongside `'freelance'`, `'college'`, and `'personal'` for backward compatibility with existing MySQL instances; a future migration should generalize it to `'company'` / `'work'`.
