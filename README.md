# EDZero License Server

Laravel service that **issues**, **verifies**, and **tracks** licenses for EDZero (and compatible apps). It exposes a JSON API, stores data in PostgreSQL, and includes a **Filament** admin panel under `/admin` (login only — no public registration; admins are seeded or created manually in the database).

For **end-to-end** workflows (keys, client package, what to send to customers), see the parent guide: [`../README.md`](../README.md).

---

## Responsibilities

| Capability | Notes |
|------------|--------|
| **Verify / activate** | `POST /api/license/verify` — called by the app (`license-client`) during `/license/activate`. |
| **Heartbeat** | `POST /api/license/heartbeat` — app sends stored **`license_token`** + **`signature`**; server verifies RSA (needs **`LICENSE_VERIFICATION_PUBLIC_KEY_PATH`**), checks DB **`status`**, and requires an existing activation for the device bucket. Called by **`php artisan license:heartbeat`** (scheduled daily when enabled on the app). |
| **Generate** | `POST /api/license/generate` — protected by `X-License-Admin-Key`; also available via Artisan on the server. |
| **Admin UI** | Filament at `/admin` — licenses, activations, policies. |
| **Crypto** | RSA-OAEP for inbound license keys; signed license tokens for the client. |

### API docs (Swagger UI)

OpenAPI 3 + **Swagger UI** (package `darkaonline/l5-swagger`, dev dependency):

| | |
|--|--|
| **URL** | **`/api/documentation`** (e.g. `https://license.edzero.test/api/documentation`) |
| **Regenerate spec** | `php artisan l5-swagger:generate` |
| **Dev convenience** | Set `L5_SWAGGER_GENERATE_ALWAYS=true` in `.env.local` (see `.env.local.example`) so you do not need to re-run generate after changing PHP attributes. |

**Manual testing:** use **Authorize** in Swagger UI and set **`X-License-Admin-Key`** to the same plaintext as `LICENSE_ADMIN_API_KEY` (or a user’s admin API key) before **Try it out** on `POST /api/license/generate`.

For **`POST /api/license/verify`**, `timestamp` harus **waktu sekarang** (± `LICENSE_CLOCK_SKEW_SECONDS`); timestamp statis dari contoh Swagger akan gagal dengan *Request expired atau timestamp tidak valid*. Untuk body lengkap yang valid: jalankan di **license-server** (host atau container):

```bash
php artisan license:build-verify-body "EDZ-PRO-2026-..." --app-url="https://edzero.test" --environment=local --pretty
```

Salin JSON ke Swagger **Try it out** atau `curl`. Perintah ini memakai **private key decrypt** server untuk menurunkan public key yang sama dengan pasangan kunci klien, menambah **nonce** segar, dan **request_signature** jika `LICENSE_REQUEST_HMAC_SECRET` di-set. **Jangan** menambahkan endpoint HTTP publik untuk “encrypt helper” di production (risiko penyalahgunaan); Artisan hanya di server operator.

Uji alur penuh tetap paling realistis lewat aktivasi di **EDZero** (`/license/activate`).

In production, keep **`L5_SWAGGER_GENERATE_ALWAYS=false`**, protect `/api/documentation` (firewall / auth) or omit dev dependencies, and run `l5-swagger:generate` only in build pipelines if you need a static export.

---

## Requirements

- PHP **8.4+** with extensions: **intl**, **pdo_pgsql**, **zip** (see `Dockerfile` for Debian packages).
- **PostgreSQL** (dedicated DB recommended).
- OpenSSL for RSA operations.
- **Node.js 20+** (only if you build frontend assets on the host). The Docker image runs `npm ci && npm run build` during `docker build`, but **local Compose bind-mounts** the repo over `/var/www/html`, so `public/build` must exist **on your machine** unless you rebuild assets after clone.

### Frontend assets (Vite)

Views under `resources/views` use `@vite(...)`. Without `public/build/manifest.json` you get `ViteManifestNotFoundException`.

**On the host** (from this directory):

```bash
npm ci
npm run build
```

**Without local Node** (one-off via Docker):

```bash
docker run --rm -v "$PWD:/app" -w /app node:22-alpine sh -c "npm ci && npm run build"
```

After changing CSS/JS, run `npm run build` again (or `npm run dev` with the Vite dev server if you use that workflow).

---

## Configuration (aligned with EDZero: `.env.local` / `.env.prod`)

Env is split like the main EDZero app:

| File | Use |
|------|-----|
| [`.env.local.example`](./.env.local.example) | Local / Docker Compose dev → copy to **`.env.local`**. |
| [`.env.prod.example`](./.env.prod.example) | Production host → copy to **`.env.prod`**. |
| [`.env.example`](./.env.example) | Short pointer only. |

```bash
# Local
cp .env.local.example .env.local
php artisan key:generate

# Production
cp .env.prod.example .env.prod
php artisan key:generate
```

**CLI on the host (no Docker):** Laravel reads `.env` by default. After maintaining `.env.local`, either `ln -sf .env.local .env` or `cp .env.local .env`.

**Migrating from an older single `.env` file:** `cp .env .env.local` (and for production hosts, `cp .env .env.prod`), then remove the old file if you no longer need it for local CLI.

Important variables (examples above are authoritative):

| Variable | Purpose |
|----------|---------|
| `APP_URL` | Public base URL of **this** service (used in URLs and Filament). |
| `DB_*` | PostgreSQL connection. |
| `LICENSE_DECRYPT_PRIVATE_KEY_PATH` / `LICENSE_SIGN_PRIVATE_KEY_PATH` | Server-only RSA private keys (never ship with the app). |
| `LICENSE_REQUEST_HMAC_SECRET` | Shared secret with the **client app**; must match app `.env`. |
| `LICENSE_ADMIN_API_KEY` | Header value for `POST /api/license/generate`. |
| `LICENSE_ALLOWED_APP_URLS` | Comma-separated app `APP_URL` values allowed to call verify (e.g. `https://edzero.co.id`). **Empty = any URL accepted** (dev only). Production: set explicitly. |
| `LICENSE_PRODUCTION_ENVIRONMENTS` | Comma-separated client `environment` values (usually `APP_ENV`) mapped to the **prod** activation bucket; others use **nonprod**. **Must match** the EDZero app’s `LICENSE_PRODUCTION_ENVIRONMENTS`. See parent [`../README.md`](../README.md) § activation quotas. |
| `LICENSE_VERIFY_MAX_ATTEMPTS_PER_MINUTE` / `LICENSE_HEARTBEAT_MAX_ATTEMPTS_PER_MINUTE` / `LICENSE_GENERATE_MAX_ATTEMPTS_PER_MINUTE` | Per-IP throttle for verify, heartbeat, and generate. |
| `LICENSE_VERIFICATION_PUBLIC_KEY_PATH` | Path to **`license-verification-public.rsa`** (from `client-keys/` after `generate-keys.sh`). **Required** for heartbeat. |
| `FILAMENT_ADMIN_EMAIL` / `FILAMENT_ADMIN_PASSWORD` | Optional; if both set, `php artisan db:seed` creates or updates the Filament admin user. Legacy names `LICENSE_FILAMENT_ADMIN_*` still work. |

Run migrations (and seed if you use Filament admin env vars):

```bash
php artisan migrate
php artisan db:seed
```

---

## RSA keys

Generate keypairs **from this repository** (works the same in a standalone `license-server` clone or inside the EDZero `license/license-server/` tree):

```bash
./scripts/generate-keys.sh
```

- **Private** keys: `storage/keys/*.rsa` — gitignored; set `LICENSE_*_PRIVATE_KEY_PATH` in `.env` / Docker mounts.
- **Public** keys for client apps: `client-keys/*.rsa` — directory is gitignored; copy into the app as `storage/app/private/license-encryption-public.rsa` and `license-verification-public.rsa`.

Do **not** commit real `client-keys/` or `storage/keys/` outputs; regenerate per environment as needed.

---

## API

Base path: `/api`

| Method | Path | Auth | Description |
|--------|------|------|-------------|
| `POST` | `/license/verify` | Optional HMAC body (`LICENSE_REQUEST_HMAC_SECRET`); throttled per IP | Activate/verify a license key from the app. |
| `POST` | `/license/heartbeat` | Same HMAC rules as verify when enabled; throttled per IP (`LICENSE_HEARTBEAT_MAX_ATTEMPTS_PER_MINUTE`) | Periodic status check; revoke takes effect on next successful call. |
| `POST` | `/license/generate` | Header `X-License-Admin-Key`; throttled per IP | Create a new license record and return a key. |

**Verify quotas:** `max_activations` is enforced per **`environment_bucket`** (`nonprod` | `prod`), derived from the request `environment` field and **`LICENSE_PRODUCTION_ENVIRONMENTS`**. Same fingerprint can hold one row per bucket; latest `app_url` is stored. See [`../README.md`](../README.md).

Example (local, standalone compose on port 18080):

```bash
curl -sS -X POST "http://localhost:18080/api/license/verify" \
  -H "Content-Type: application/json" \
  -d '{"payload":"...","app_url":"https://edzero.test",...}'
```

---

## Filament admin

- URL: `{APP_URL}/admin` (e.g. `https://license.edzero.test/admin` behind EDZero local nginx).
- **No self-service registration** — only `->login()`, password reset, and a simple profile (same family of features as EDZero’s admin panel, without a second “client” panel).
- Admin user: set `FILAMENT_ADMIN_EMAIL` + `FILAMENT_ADMIN_PASSWORD` (or legacy `LICENSE_FILAMENT_ADMIN_*`) and run `php artisan db:seed`, or insert a user manually / via tinker.

---

## Running with Docker

Compose loads **`--env-file`** for variable substitution (same idea as passing a dedicated env file for the project).

### Inside full EDZero local stack (recommended for day-to-day)

From the **repository root**: ensure `license/license-server/.env.local` exists (see [`.env.local.example`](./.env.local.example)). Root [`docker-compose.local.yml`](../../docker-compose.local.yml) mounts this project and injects that file; it **overrides** `APP_URL`, `SESSION_DOMAIN`, and `DB_HOST` for `https://license.edzero.test` and the shared Docker network.

```bash
dockhelp compose up -d --local
```

Services: `license-verification` + `license-pgsql`. App reaches the API at **`https://license.edzero.test`**. Use the same `DB_*` credentials in `license/license-server/.env.local` as the fixed Postgres service in root compose (`license_server` / `license_user` / `license_password` unless you change both places).

### Only license stack (isolated, local dev)

From **`license/license-server/`**:

```bash
cp .env.local.example .env.local
docker compose --env-file .env.local -f docker-compose.local.yml up -d --build
```

Or from the EDZero repository root:

```bash
docker compose --env-file license/license-server/.env.local -f license/license-server/docker-compose.local.yml up -d --build
```

Default API: `http://localhost:18080` (override with `LICENSE_SERVER_HOST_PORT` in `.env.local`).

### PostgreSQL / pgAdmin (`license_server` database)

| Scenario | How to reach pgAdmin | Pre-registered server in UI |
|----------|----------------------|-----------------------------|
| **EDZero full local stack** | `http://localhost:${FORWARD_PGADMIN_PORT:-5050}` (profile **`tools`**) | [`docker/pgadmin/servers.json`](../../docker/pgadmin/servers.json) defines **EDZero (pgsql)** and **License server (license-pgsql)**. Needs profile **`license`** so `license-pgsql` runs. |
| **License stack only (local)** | `http://localhost:${FORWARD_LICENSE_PGADMIN_PORT:-5051}` | Merge **[`docker-compose.local.override.yml`](./docker-compose.local.override.yml)** and enable profile **`tools`**: `docker compose --env-file .env.local -f docker-compose.local.yml -f docker-compose.local.override.yml --profile tools up -d`. Server: [`docker/pgadmin/servers.json`](./docker/pgadmin/servers.json). |
| **License stack only (prod)** | `http://localhost:${LICENSE_PGADMIN_PORT:-5051}` (only if you expose the port) | **[`docker-compose.override.yml`](./docker-compose.override.yml)** merges with [`docker-compose.yml`](./docker-compose.yml). Start pgAdmin: `docker compose --env-file .env.prod --profile tools up -d`. |

Use the same **`DB_USERNAME`** / **`DB_PASSWORD`** / **`DB_DATABASE`** as in `.env.local` or `.env.prod` when pgAdmin prompts (defaults in compose: `license_user` / `license_password` / `license_server`). If you change `DB_*`, update the JSON under `docker/pgadmin/` or add the server manually in pgAdmin.

For **production**, avoid publishing pgAdmin to the public internet; use SSH tunnel, VPN, or remove the port mapping.

For **production** on a standalone host, use [`docker-compose.yml`](./docker-compose.yml) with **`.env.prod`** — not the local override file.

The container **entrypoint** runs migrations, then `php artisan serve`. When `APP_ENV=production`, it also runs `config:cache`, `route:cache`, `view:cache` (and `event:cache` when available). Set `APP_KEY` in `.env.prod` (or injected env) before first start — it is **not** regenerated on each restart.

---

## Production (independent deployment)

You only need the **`license-server/`** tree on the license host (plus secrets). The main EDZero app and repo are not required.

### Option A: `docker-compose.yml` (recommended)

[`docker-compose.yml`](./docker-compose.yml) runs Postgres + the app image **without** bind-mounting source code: production `composer install` (`--no-dev`), private keys mounted read-only from the host, `restart: unless-stopped`, and Docker **healthchecks** (`php artisan health:check`).

1. Copy this directory to the server (or deploy from CI as build context `.`).
2. `cp .env.prod.example .env.prod` — set `APP_KEY`, `APP_URL` (public `https://…` as seen by clients), `DB_*`, and all `LICENSE_*`, plus `FILAMENT_ADMIN_*` if you seed an admin.
3. Place `license-decrypt-private.rsa` and `license-sign-private.rsa` in a host directory **not** committed to git.
4. Start:

```bash
export LICENSE_KEYS_DIR=/absolute/secure/path/to/keys
docker compose --env-file .env.prod up -d --build
```

5. Terminate TLS on a reverse proxy (nginx, Caddy, cloud load balancer) in front of host port **8080** (change with `LICENSE_SERVER_PORT` in `.env.prod`). The app container still uses `php artisan serve` internally; for very high traffic you can later switch to php-fpm + nginx using the same image layers.

The [`.dockerignore`](./.dockerignore) excludes `vendor/` from the build context and **`storage/keys/*.rsa`** so private keys are never baked into the image.

### Option B: Bare metal / VM

PHP 8.4+, Postgres, extensions as in the `Dockerfile`. Run `composer install --no-dev --optimize-autoloader`, `php artisan migrate`, point the web server to `public/`, and keep the same **`.env.prod`** semantics (or `.env` on the server with equivalent values).

### Checklist

1. Deploy on infrastructure **separate** from the EDZero app.
2. `APP_URL` = public HTTPS origin of this API (matches proxy / certificates).
3. `LICENSE_ALLOWED_APP_URLS` lists every client **`APP_URL`** that may activate (prod + staging if needed).
4. Strong unique values for `LICENSE_REQUEST_HMAC_SECRET`, `LICENSE_ADMIN_API_KEY`, and `DB_PASSWORD`; never commit `.env.local` / `.env.prod`.
5. Lock down Filament (`/admin`): strong passwords, VPN, or IP allowlists.
6. On **EDZero**, set `LICENSE_VERIFY_URL` to `https://<license-host>/api/license/verify`, `LICENSE_ALLOWED_HOSTS` to that hostname, `LICENSE_REQUIRE_HTTPS=true`, `LICENSE_ENFORCEMENT_ENABLED=true`, and the same `LICENSE_PRODUCTION_ENVIRONMENTS` as this server.

---

## Related documentation

| Document | Content |
|----------|---------|
| [`../README.md`](../README.md) | Keys, client config, plans, policies, what to send to customers. |
| [`../license-client/README.md`](../license-client/README.md) | App-side `LICENSE_*` variables and middleware. |
| [EDZero root `README.md`](../../README.md) | Local domains, Docker local vs prod, app activation flow. |
| [`.env.local.example`](./.env.local.example) / [`.env.prod.example`](./.env.prod.example) | Full variable lists and comments. |
