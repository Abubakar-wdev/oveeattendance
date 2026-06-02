#!/usr/bin/env bash

set -euo pipefail

PHP_BIN="/usr/local/opt/php@8.4/bin/php"
COMPOSER_BIN="/usr/local/bin/composer"

if [[ ! -x "$PHP_BIN" ]]; then
  echo "Error: PHP 8.4 binary not found at $PHP_BIN"
  echo "Install with: brew install php@8.4"
  exit 1
fi

if [[ ! -f ".env" ]]; then
  echo "Error: .env file not found in backend directory."
  echo "Create it first (copy from .env.example)."
  exit 1
fi

show_usage() {
  echo "Usage: bash run_backend.sh [setup|migrate|serve|daemon|all]"
  echo ""
  echo "Commands:"
  echo "  setup   - composer install + key:generate (if missing)"
  echo "  migrate - run database migrations"
  echo "  serve    - start Laravel API only"
  echo "  listen   - automatic device punch listener (run in its own terminal)"
  echo "  daemon   - API + automatic listener + daily scheduler (recommended)"
  echo "  all      - setup + migrate + serve"
}

has_app_key() {
  local key
  key=$(grep -E '^APP_KEY=' .env | head -n1 | cut -d'=' -f2- || true)
  [[ -n "$key" ]]
}

run_setup() {
  echo "[1/2] Installing PHP dependencies..."
  "$PHP_BIN" "$COMPOSER_BIN" install

  if has_app_key; then
    echo "[2/2] APP_KEY already exists. Skipping key generation."
  else
    echo "[2/2] Generating APP_KEY..."
    "$PHP_BIN" artisan key:generate
  fi
}

run_migrate() {
  echo "Running migrations..."
  if ! "$PHP_BIN" artisan migrate; then
    echo "Migration failed. Check DB credentials in backend/.env"
    echo "Current DB_HOST/DB_PORT/DB_DATABASE/DB_USERNAME must match your MySQL setup."
    exit 1
  fi
}

run_serve() {
  echo "Starting Laravel server on http://127.0.0.1:8000"
  exec "$PHP_BIN" artisan serve
}

run_listen() {
  echo "Starting automatic attendance listener (device punches → database)..."
  echo "Logs: storage/logs/listener.log"
  exec "$PHP_BIN" artisan attendance:listen
}

run_daemon() {
  echo "Starting automatic attendance listener in background..."
  "$PHP_BIN" artisan attendance:listen >> storage/logs/listener.log 2>&1 &
  LISTENER_PID=$!
  echo "Listener PID: $LISTENER_PID (logs: storage/logs/listener.log)"

  echo "Starting scheduler (mark absent, hourly backup)..."
  "$PHP_BIN" artisan schedule:work >> storage/logs/scheduler.log 2>&1 &
  SCHEDULER_PID=$!
  echo "Scheduler PID: $SCHEDULER_PID (logs: storage/logs/scheduler.log)"

  cleanup() {
    echo "Stopping background workers..."
    kill "$LISTENER_PID" >/dev/null 2>&1 || true
    kill "$SCHEDULER_PID" >/dev/null 2>&1 || true
  }

  trap cleanup EXIT INT TERM

  echo "Starting Laravel API on http://127.0.0.1:8000"
  "$PHP_BIN" artisan serve
}

COMMAND="${1:-all}"

case "$COMMAND" in
  setup)
    run_setup
    ;;
  migrate)
    run_migrate
    ;;
  serve)
    run_serve
    ;;
  listen)
    run_listen
    ;;
  daemon)
    run_daemon
    ;;
  all)
    run_setup
    run_migrate
    run_serve
    ;;
  *)
    show_usage
    exit 1
    ;;
esac
