#!/usr/bin/env bash
# License-server Docker helper (standalone compose in this directory).
# Usage: ./docker-helper.sh help
set -euo pipefail

APP_SERVICE="${APP_SERVICE:-license-verification}"
LOCAL_COMPOSE_FILES=(-f docker-compose.local.yml -f docker-compose.local.override.yml)
PROD_COMPOSE_FILES=(-f docker-compose.yml -f docker-compose.override.yml)

resolve_docker_stack() {
  case "${LICENSE_DOCKER_STACK:-}" in
    local | prod) echo "$LICENSE_DOCKER_STACK" ;;
    "")
      if [[ -f docker-compose.local.yml ]]; then
        echo local
      else
        echo prod
      fi
      ;;
    *)
      echo "Invalid LICENSE_DOCKER_STACK='${LICENSE_DOCKER_STACK}' (use local or prod)." >&2
      exit 1
      ;;
  esac
}

ls_compose() {
  local envf=()
  case "$(resolve_docker_stack)" in
    local)
      [[ -f .env.local ]] && envf=(--env-file .env.local)
      docker compose "${envf[@]}" "${LOCAL_COMPOSE_FILES[@]}" "$@"
      ;;
    prod)
      [[ -f .env.prod ]] || { echo "Error: .env.prod not found (copy from .env.prod.example)." >&2; exit 1; }
      docker compose --env-file .env.prod "${PROD_COMPOSE_FILES[@]}" "$@"
      ;;
  esac
}

load_env() {
  local env_file="$1"
  if [[ -f "$env_file" ]]; then
    set -o allexport
    # shellcheck disable=SC1090
    source "$env_file"
    set +o allexport
  fi
}

usage() {
  cat <<'EOF'
Usage (run from License/license-server):
  ./docker-helper.sh init [--local]     - up -d --build, wait for DB, make:db, composer, migrate:fresh --seed
                                          Default: prod stack. --local: docker-compose.local*.yml + .env.local
                                          Prod requires LICENSE_KEYS_DIR (host path with RSA private keys).
  ./docker-helper.sh shell|sh           - Bash inside license-verification
  ./docker-helper.sh make:db [NAME]     - Create DB if missing (default: DB_DATABASE)
  ./docker-helper.sh composer [args]    - composer inside license-verification
  ./docker-helper.sh php [args]         - php inside license-verification
  ./docker-helper.sh artisan [args]     - php artisan inside license-verification
  ./docker-helper.sh compose [args] [--local|--prod]
                                        - docker compose (stack from flag, else LICENSE_DOCKER_STACK / default)
  ./docker-helper.sh help|-h|--help

Env:
  LICENSE_DOCKER_STACK=local|prod       Default: local if docker-compose.local.yml exists.
  LICENSE_KEYS_DIR                      Required for prod compose (private keys mount).
EOF
}

wait_for_db() {
  local service="${DB_SERVICE:-license-pgsql}"
  local user="${DB_USERNAME:-license_user}"
  local pass="${DB_PASSWORD:-}"
  local db="${DB_DATABASE:-license_server}"
  local retries=30

  echo "Waiting for database service '$service' to be ready..."
  until ls_compose exec -T -e PGPASSWORD="$pass" "$service" pg_isready -q -U "$user" -d "$db" >/dev/null 2>&1 || [ $retries -eq 0 ]; do
    retries=$((retries - 1))
    sleep 1
  done

  if [ $retries -eq 0 ]; then
    echo "Database service '$service' did not become ready in time."
    exit 1
  fi

  echo "Database is ready."
}

run_compose_parsed() {
  local use_local=""
  local args=()
  for a in "$@"; do
    if [[ "$a" == "--local" ]]; then
      use_local=local
    elif [[ "$a" == "--prod" ]]; then
      use_local=prod
    else
      args+=("$a")
    fi
  done

  if [[ "$use_local" == "local" ]]; then
    LICENSE_DOCKER_STACK=local ls_compose "${args[@]}"
  elif [[ "$use_local" == "prod" ]]; then
    LICENSE_DOCKER_STACK=prod ls_compose "${args[@]}"
  else
    ls_compose "${args[@]}"
  fi
}

run_in_app() {
  ls_compose exec "$APP_SERVICE" "$@"
}

[[ $# -eq 0 ]] || [[ "$1" =~ ^(help|-h|--help)$ ]] && { usage; exit 0; }

cmd=$1
shift

case "$cmd" in
  init)
    use_local=0
    for arg in "$@"; do
      [[ "$arg" == "--local" ]] && use_local=1
    done

    if [[ $use_local -eq 1 ]]; then
      echo "Initializing license-server (local)..."
      export LICENSE_DOCKER_STACK=local
      run_compose_parsed up -d --build --local
      load_env .env.local
    else
      [[ -n "${LICENSE_KEYS_DIR:-}" ]] || {
        echo "Error: Set LICENSE_KEYS_DIR to the host directory containing license-decrypt-private.rsa and license-sign-private.rsa." >&2
        exit 1
      }
      echo "Initializing license-server (production compose)..."
      export LICENSE_DOCKER_STACK=prod
      run_compose_parsed up -d --build --prod
      load_env .env.prod
    fi

    wait_for_db
    "$0" make:db "${DB_DATABASE:-license_server}"
    echo "Running composer install..."
    run_in_app composer install --no-interaction
    echo "Running migrate:fresh --seed..."
    run_in_app php artisan migrate:fresh --seed --force
    echo "License-server initialized."
    ;;
  shell | sh)
    echo "Shell in $APP_SERVICE ($(resolve_docker_stack) stack)..."
    exec ls_compose exec "$APP_SERVICE" bash
    ;;
  make:db)
    if [[ "$(resolve_docker_stack)" == "local" ]]; then
      load_env .env.local
    else
      load_env .env.prod
    fi
    DB_SERVICE="${DB_SERVICE:-license-pgsql}"
    DB_DATABASE="${1:-${DB_DATABASE:-license_server}}"
    if [[ -z "${DB_DATABASE:-}" || -z "${DB_USERNAME:-}" ]]; then
      echo "Error: DB_DATABASE or DB_USERNAME not set."
      exit 1
    fi
    echo "Creating database '${DB_DATABASE}' if it doesn't exist..."
    if ! ls_compose exec -T -e PGPASSWORD="${DB_PASSWORD:-}" "$DB_SERVICE" \
      psql -U "$DB_USERNAME" -d postgres -tc "SELECT 1 FROM pg_database WHERE datname = '${DB_DATABASE}'" | grep -q 1; then
      ls_compose exec -T -e PGPASSWORD="${DB_PASSWORD:-}" "$DB_SERVICE" \
        psql -U "$DB_USERNAME" -d postgres -c "CREATE DATABASE \"${DB_DATABASE}\";"
      echo "Database '${DB_DATABASE}' created."
    else
      echo "Database '${DB_DATABASE}' already exists."
    fi
    ;;
  composer)
    run_in_app composer "$@"
    ;;
  php)
    run_in_app php "$@"
    ;;
  artisan)
    run_in_app php artisan "$@"
    ;;
  compose)
    [[ $# -eq 0 ]] && { echo "Error: missing compose arguments"; exit 1; }
    run_compose_parsed "$@"
    ;;
  *)
    echo "Unknown command: $cmd" >&2
    usage
    exit 1
    ;;
esac
