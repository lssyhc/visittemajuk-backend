# Docker Toolchain

How to use the `Dockerfile` and `docker-compose.yml` at the root for local development. Docker is optional and is not used as a CI, staging, or production environment.

## References

- Docker Engine: <https://docs.docker.com/engine/>
- Docker Compose: <https://docs.docker.com/compose/>
- Dockerfile reference: <https://docs.docker.com/reference/dockerfile/>
- Base images:
    - [php](https://hub.docker.com/_/php)
    - [composer](https://hub.docker.com/_/composer)
    - [node](https://hub.docker.com/_/node)
    - [mysql](https://hub.docker.com/_/mysql)
- Dockerfile best practices: <https://docs.docker.com/build/building/best-practices/>
- Healthcheck: <https://docs.docker.com/reference/compose-file/services/#healthcheck>

The Dockerfile and Compose runtime images are pinned to reviewed `linux/amd64` digests. Refresh them deliberately with `docker buildx imagetools inspect` when updating the local toolchain; do not replace the digest with a mutable tag alone.

## Prerequisites

- Docker Engine 24+
- Docker Compose v2 (`docker compose`, no dash)
- Ports 3307 (MySQL) and 8000 (Laravel) free on the host. Change the mappings in `docker-compose.yml` if they collide.
- `flock` (util-linux) or `perl` on the host, for `composer quality:docker:locked` and `composer test:docker`. Stock macOS has no `flock`, so the scripts lock through its bundled `perl`. If neither is installed, the scripts stop before calling Docker; install `flock` (`brew install flock` on macOS) and retry.

## Services

`docker-compose.yml` defines five services:

| Service | What it does                                                                                                                                         | Base image                                                         |
| ------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------ |
| `app`   | Runs `php artisan serve` on port 8000 and exposes an app TCP healthcheck.                                                                            | Pinned PHP 8.3 CLI image with pinned Composer 2 and Node 24 layers |
| `queue` | Runs `php artisan queue:listen` after `db` and healthy `app`; it stays idle until the app dispatches jobs.                                           | Same image as `app`                                                |
| `tools` | Ad-hoc runner for PHP quality checks, `composer test:docker`, and Prettier. On start it migrates the testing database, then drops into a bash shell. | Same image as `app`                                                |
| `node`  | Standalone Node container for assets and scripts. On start it runs `npm install`, then drops into a bash shell.                                      | Pinned Node 24 Bookworm slim image                                 |
| `db`    | MySQL 8.4 with `visittemajuk` and `visittemajuk_test` databases.                                                                                     | Pinned MySQL 8.4 image                                             |

Port mappings, environment variables, and volumes are in [`docker-compose.yml`](../docker-compose.yml).

`app`, `queue`, and `tools` share one build definition (the `x-app-image` anchor) and the local tag `visittemajuk/app:local` with `pull_policy: never`. Compose never pulls that tag from a registry. `docker compose up` or `docker compose run` builds it from the `Dockerfile` when the tag is missing and reuses it as-is when it exists, so an outdated image is only replaced by an explicit `docker compose build`.

All three services bind-mount the repo at `/workspace` and put an anonymous volume on `/workspace/vendor`, so they load the Composer dependencies installed in the image, not a host `vendor/` directory. A checkout without `composer install` on the host still runs. `tools` also keeps `node_modules` from the image the same way.

## First build

```bash
docker compose build
```

Builds the `visittemajuk/app:local` image from the `Dockerfile`. This step is optional on a fresh checkout: the first `docker compose up` or `composer quality:docker:locked` builds the missing image on its own. Composer and Node are pulled in as separate base images via `COPY --from=`, so the final image stays small.

The `composer-cache` and `npm-cache` named volumes attach at runtime, not at build time. They speed up package installs across container restarts and `docker compose up` cycles, but every `docker compose build` re-downloads dependencies. Layer cache still helps when only source files change: the lockfiles (`composer.json`, `composer.lock`, `package.json`, `package-lock.json`) are copied in their own layer before `COPY . .`, so a no-lockfile change keeps the install layer cached.

Local environment files are excluded from the build context. `.env.testing` must remain a local-only file and must never be whitelisted in `.dockerignore`; only `.env.example` and `.env.testing.example` are templates. Verify the built image does not contain the local testing environment file:

```bash
docker build --progress=plain --no-cache -t visittemajuk/app:local .
docker run --rm --entrypoint sh visittemajuk/app:local -lc 'test ! -e /workspace/.env.testing'
```

## Running the stack

```bash
# Start everything in the background
docker compose up -d

# Tail logs
docker compose logs -f app

# Stop everything
docker compose down

# Stop and wipe volumes (resets the database)
docker compose down -v
```

Wait for `db` to pass its healthcheck before `app` and `tools` are ready. The `queue` service additionally waits for the app HTTP healthcheck. Check readiness with `docker compose ps`; `app` should show `healthy` before starting `queue`.

```bash
docker compose ps
docker compose logs -f app
```

The app healthcheck opens a TCP connection to `127.0.0.1:8000` from inside the container and fails when Laravel is not accepting connections yet.

## Getting into a container

```bash
# Interactive shell in app
docker compose exec app bash

# Run artisan from the host
docker compose exec app php artisan migrate

# Run the Docker-local quality gate (includes serialized tests and Prettier)
composer quality:docker:locked
```

The entrypoint (`docker/entrypoint.sh`) takes care of:

1. Waiting for `db` with `mysqladmin ping` for up to 30 attempts.
2. Copying `.env.example` to `.env` if it's missing.
3. Running `key:generate` if `APP_KEY` is empty; required setup failures stop the container.
4. Creating the `public/storage` symlink via `storage:link`; required setup failures stop the container.

`composer test:docker` is the supported local Docker test command. It serializes access to the shared `visittemajuk_test` schema so Laravel's `RefreshDatabase` hooks cannot race each other. It shares one lock with `composer quality:docker:locked`, taken with `flock` when available and with `perl` otherwise, on `${TMPDIR:-/tmp}/visittemajuk-docker-tests.lock`. A second run started while one holds the lock exits with "another ... run is already active". The running `docker compose run` process holds the lock and the kernel releases it when that run ends, even if it is killed, so there is no lock file to delete by hand. It does not remove the persistent `db-data` volume. Run `docker compose down -v` only when you intentionally want to reset local database state. CI intentionally runs the native MySQL path instead; Docker Compose is local-only.

## Running the quality gate inside the container

```bash
# All PHP and Docker-local checks from the host (serialized)
composer quality:docker:locked

# The same gate on a host without PHP or Composer
bash scripts/run-docker-quality.sh

# Inside an already-running tools container
# composer quality:docker

# Individual checks, when needed
docker compose exec tools composer format:check
docker compose exec tools composer analyse
composer test:docker
docker compose exec tools npm run format:check
```

`tools` reads `DB_HOST=db`, so PHPUnit/Pest connect to the same MySQL container as the app. They use a separate `visittemajuk_test` database (matching `phpunit.xml`), which is created and migrated automatically when `tools` starts (see the Services table).

## Development without Docker

If you'd rather run PHP, Composer, and Node directly on the host, follow the [README](../README.md) from the _Setup_ section. Docker is optional; the GitHub Actions CI uses `ubuntu-latest` directly.

## Docker vs non-Docker: what actually changes

The only difference is the initial project setup. After the stack is running, the day-to-day flow is identical regardless of whether commands are typed on the host or inside a container.

| Step                    | Docker path                                      | Non-Docker path                         |
| ----------------------- | ------------------------------------------------ | --------------------------------------- |
| Bring up the stack      | `docker compose up -d`                           | Start MySQL and run `composer install`  |
| Run the app             | `docker compose up -d app` (port 8000)           | `composer dev` (or `php artisan serve`) |
| Run quality tools       | `composer quality:docker:locked`                 | `composer quality` on the host          |
| Format Markdown/JSON/JS | `docker compose exec tools npm run format:check` | `npm run format:check` on the host      |
| Apply migrations        | `docker compose exec app php artisan migrate`    | `php artisan migrate`                   |

Once the stack is up, you edit files on the host either way. The `app` and `node` containers read through the bind mount `./:/workspace`, so code changes are picked up without rebuilding. Changes to the host `.env` file require `docker compose restart app`, because `app` runs `php artisan serve --no-reload` to preserve container environment variables.

## Daily workflow with Docker

1. `git pull --rebase` on the host.
2. `docker compose build` when `Dockerfile`, `composer.json`, `composer.lock`, `package.json`, or `package-lock.json` changed. Compose does not rebuild an existing image by itself, and the bind mount only covers source files. `package.json` changes also need a `docker compose restart node` (or rerun `npm install` inside it) for the `node` container to pick up the new deps, since `npm install` only runs once at container start.
3. `docker compose up -d` to start the stack. Right after a rebuild, use `docker compose up -d -V` (`--renew-anon-volumes`) instead: plain `up` keeps the anonymous `vendor` volume from the old container, so `app` and `queue` would keep the old dependencies. One-off `docker compose run` containers, including the quality gate, always start with fresh anonymous volumes.
4. Edit files on the host. The `app` and `node` containers read through the bind mount `./:/workspace`.
5. Run `composer quality:docker:locked` for the full Docker-local quality gate from the host. The first time `tools` starts on a fresh database, it runs `php artisan migrate --env=testing --force` automatically.
6. `docker compose down` when you're done.

## Cleaning up

```bash
# Stop and remove containers
docker compose down

# Remove the local image
docker image rm visittemajuk/app:local

# Clear build cache
docker builder prune

# Remove the MySQL volume (wipes the database)
docker volume rm visittemajuk-backend_db-data
```

## Troubleshooting

- **Port 3307 collides with another host service.** The MySQL port is mapped to `3307` on the host by default to avoid conflicts with a local MySQL on `3306`. If `3307` is also taken, change `ports: - "3307:3306"` to a different host port in `docker-compose.yml` (the container port stays `3306`).
- **`APP_KEY` is empty in the container.** The entrypoint will run `key:generate` automatically. To force a regeneration, delete `APP_KEY` from `.env` and restart: `docker compose restart app`.
- **Storage permissions.** The Dockerfile runs `chown -R www-data:www-data storage bootstrap/cache` at build time, so a freshly built image has the right ownership baked in. If you delete and recreate only the container (without rebuilding), those directories keep their in-image permissions and writes still work. To run as your host UID instead, override the user at compose time: `docker compose run --user "$(id -u):$(id -g)" app bash`.
- **Composer cache not shared across image rebuilds.** The `composer-cache` volume mounts at `/tmp/composer` at container start, so within a long-lived container (or across `docker compose up` cycles of the same image) packages aren't re-downloaded. But every `docker compose build` re-runs `composer install` and downloads fresh, because named volumes don't attach during image build. To speed up rebuilds, keep lockfiles (`composer.lock`, `package-lock.json`) committed so the install is deterministic.
- **Can't pull images because of a proxy.** Set `HTTP_PROXY`/`HTTPS_PROXY` on each service in `docker-compose.yml`, or in `~/.docker/config.json`.

## Caveats

- This image and Compose stack are for local development only. CI runs the native PHP/MySQL toolchain; this Docker stack is not a staging or production artifact.
- The whole repo (including `storage/` and `bootstrap/cache/`) is bind-mounted from the host into `/workspace`, so file edits show up immediately. For a pure image build with no bind mount, the Dockerfile would need an extra `COPY` step for `storage/` (currently the bind mount covers it).
- **Dev-only credentials.** `docker-compose.yml` hardcodes `MYSQL_ROOT_PASSWORD: root`, `MYSQL_USER/PASSWORD: visittemajuk`, and passes `-proot` to the healthcheck. These are local-only and must never be reused in any deployed or shared environment. Generate real secrets before going anywhere near production.
