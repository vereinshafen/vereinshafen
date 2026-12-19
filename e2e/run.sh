#!/bin/sh
# End-to-end tests against the Compose installation, once per database.
# Usage: sh e2e/run.sh [--grep <regexp>]
set -u
cd "$(dirname "$0")/.." || exit 1

ENV_FILE=.env.test.local
touch "$ENV_FILE"
if ! grep -q '^E2E_ADMIN_USER=.' "$ENV_FILE"; then
  printf 'E2E_ADMIN_USER=e2e-admin\n' >> "$ENV_FILE"
fi
if ! grep -q '^E2E_ADMIN_PASSWORD=.' "$ENV_FILE"; then
  printf 'E2E_ADMIN_PASSWORD=%s\n' "$(head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n')" >> "$ENV_FILE"
fi

# The installation needs a secret; a real one from the environment or .env wins.
: "${APP_SECRET:=e2e-only-not-a-secret-0123456789}"
export APP_SECRET

GREP=""
if [ "${1:-}" = "--grep" ]; then
  GREP="${2:-}"
fi

FAILED=0
run_project() {
  project=$1
  shift
  base="docker compose -p vereinshafen-e2e -f compose.yaml $* -f e2e/compose.e2e.yaml"
  $base down -v --remove-orphans
  if $base up -d --build --wait; then
    $base run --rm playwright sh -c \
      'npm ci --no-audit --no-fund && npx playwright test --project="$0" --pass-with-no-tests ${1:+--grep "$1"}' \
      "$project" "$GREP" || FAILED=1
  else
    echo "The installation for $project did not start." >&2
    $base logs --tail 40 app >&2
    FAILED=1
  fi
  $base down -v --remove-orphans
}

run_project postgresql
run_project mariadb -f compose.mariadb.yaml

exit "$FAILED"
