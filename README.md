# JobTrack

A full-stack web app for tracking job and internship applications: a **REST API in plain PHP 8** and a **Vue 3** single-page front end.

Each user signs up, adds the applications they are working on (company, position, status, dates, link, notes), moves them through a pipeline (Wishlist → Applied → Assessment → Interview → Offer / Rejected), and sees a dashboard with counts per stage and the next deadlines.

## Features

- Register, log in and log out with bearer tokens (only a SHA-256 hash of each token is stored; tokens expire after 7 days).
- Create, view, edit (PATCH) and delete applications, scoped to the owner: one user can never read or change another user's data.
- Search by company or position, filter by status, sort (newest, oldest, nearest deadline, company A–Z) and paginate.
- Status history: every status change is logged in its own table, inside a database transaction.
- Dashboard: count per status and the five nearest upcoming deadlines.
- Server-side validation with clear per-field errors (HTTP 422), shown next to each form field in the UI.

## Tech stack

| Layer | Technology |
|---|---|
| Back end | PHP 8.1+, no framework: own router, middleware, validator; PDO with prepared statements; Composer PSR-4 autoloading |
| Database | SQLite (default, zero setup) or MySQL (schema included) |
| Front end | Vue 3 (Composition API, `<script setup>`), Vue Router, Vite, plain CSS (responsive) |
| Tests | 34 automated tests (unit + API-level) with a small dependency-free runner |

## Project structure

```
backend/
  public/index.php            Front controller (single entry point)
  src/App.php                 Routes, error handling, CORS
  src/Core/                   Router, Request, Response, Validator, Database, HttpException
  src/Auth/                   AuthController, AuthMiddleware, TokenService, UserRepository
  src/Applications/           ApplicationController, ApplicationRepository, Status enum
  database/                   schema.sqlite.sql, schema.mysql.sql, migrate.php, seed.php
  tests/                      run.php, TestCase.php, AuthTest, ApplicationTest, CoreTest
frontend/
  src/api/client.js           fetch wrapper: token header, JSON, error handling
  src/auth.js                 Shared login state
  src/router.js               Routes + navigation guard
  src/views/                  Login, Dashboard, Applications list, Application form
  src/components/StatusBadge.vue
```

## API

All responses are JSON. Routes marked 🔒 need `Authorization: Bearer <token>`.

| Method | Path | Description |
|---|---|---|
| GET | `/api/health` | Health check |
| POST | `/api/auth/register` | Create an account → `{ user, token }` |
| POST | `/api/auth/login` | Log in → `{ user, token }` |
| GET | `/api/auth/me` 🔒 | Current user |
| POST | `/api/auth/logout` 🔒 | Revoke the current token |
| GET | `/api/applications` 🔒 | List. Query: `status`, `q`, `sort` (`newest`/`oldest`/`deadline`/`company`), `page`, `per_page` (max 50) |
| POST | `/api/applications` 🔒 | Create |
| GET | `/api/applications/{id}` 🔒 | Show one |
| PATCH | `/api/applications/{id}` 🔒 | Update only the fields sent |
| DELETE | `/api/applications/{id}` 🔒 | Delete |
| GET | `/api/applications/{id}/history` 🔒 | Status change history |
| GET | `/api/applications/stats` 🔒 | Counts per status + upcoming deadlines |

Error format: `{ "message": "...", "errors": { "field": "..." } }` with status 400, 401, 404, 405, 409, 422 or 500.

## Running locally

Requirements: PHP 8.1+ with `pdo_sqlite` (or `pdo_mysql`), Composer, Node.js 18+.

```bash
# 1. Back end (http://localhost:8000)
cd backend
composer install          # only generates the autoloader; there are no runtime dependencies
composer seed             # creates the SQLite database + demo account
composer serve

# 2. Front end (http://localhost:5173), in a second terminal
cd frontend
npm install
npm run dev
```

Demo account: `demo@jobtrack.test` / `password123`.

Vite forwards `/api` to `localhost:8000`, so no extra setup is needed in development.

### Using MySQL instead of SQLite

```bash
export DB_DSN="mysql:host=127.0.0.1;dbname=jobtrack;charset=utf8mb4"
export DB_USER=root DB_PASSWORD=secret
composer migrate
```

Other settings: `CORS_ORIGIN` (default `http://localhost:5173`), `APP_DEBUG=1` to show error details.

## Tests

```bash
cd backend
composer test             # or: php tests/run.php [filter]
```

Each test runs against a fresh in-memory SQLite database. The tests cover registration and login, password and token hashing, token expiry and logout, validation, ownership checks between two users, partial updates, status history, cascade delete, search (including `%` treated literally), filters, sorting, pagination limits, the dashboard numbers, routing (404/405) and CORS.

## Design notes

- **Security:** prepared statements everywhere; `ORDER BY` comes from a whitelist, never from user input; passwords use `password_hash`; the same error is returned for "unknown email" and "wrong password"; tokens are stored hashed.
- **Layering:** controllers handle HTTP and validation; repositories hold all SQL; the router and middleware are small and testable without a web server.
- **Portability:** the same code runs on SQLite and MySQL (portable `LIKE ... ESCAPE`, separate schema files).
