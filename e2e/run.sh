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

# Whether --grep selects the test with this title (Playwright ignores the case as well).
selected() {
  [ -z "$GREP" ] || printf '%s\n' "$1" | grep -Eiq -e "$GREP"
}

FAILED=0

# start_installation [-f <compose file>]: a fresh installation; sets the Compose call for the steps after it.
start_installation() {
  base="docker compose -p vereinshafen-e2e -f compose.yaml $* -f e2e/compose.e2e.yaml"
  $base down -v --remove-orphans
  $base up -d --build --wait || not_started
}

not_started() {
  echo "The installation did not start." >&2
  $base logs --tail 40 app >&2
  FAILED=1
  return 1
}

remove_installation() {
  $base down -v --remove-orphans
}

# run_specs <Playwright project> <regexp or empty>
run_specs() {
  $base run --rm playwright sh -c \
    'npm ci --no-audit --no-fund && npx playwright test --project="$0" --pass-with-no-tests ${1:+--grep "$1"}' \
    "$1" "$2" || FAILED=1
}

# The way an operator adds a module: its folder is copied into the modules directory of the running
# container. The copy gets a stylesheet, which the example module does not bring; MOD_01 looks for its
# rule (EXAMPLE_STYLE in e2e/support/modules.ts). The source path stays relative, because
# MSYS_NO_PATHCONV keeps Git Bash on Windows from rewriting any path.
copy_example_module() {
  copy=$(mktemp -d e2e/module.XXXXXX) &&
    cp -R modules/example "$copy/example" &&
    mkdir -p "$copy/example/assets" &&
    printf 'body { scroll-margin-top: 7px; }\n' > "$copy/example/assets/styles.css" &&
    chmod -R a+rX "$copy/example" &&
    MSYS_NO_PATHCONV=1 $base cp "$copy/example" app:/app/var/data/modules/example
  copied=$?
  [ -z "$copy" ] || rm -rf "$copy"
  [ "$copied" -eq 0 ] && return
  echo "The example module could not be copied." >&2
  FAILED=1
}

# A fresh container of the same image; the volumes and the database stay.
replace_app_container() {
  $base up -d --no-build --no-deps --force-recreate --wait --wait-timeout 120 app || not_started
}

MOD_01="postgresql modules.spec.ts MOD_01"
MOD_10="recreated recreated.spec.ts MOD_10"

if start_installation; then
  if selected "$MOD_01" || selected "$MOD_10"; then
    copy_example_module
  fi
  if selected "$MOD_10"; then
    # MOD_10 looks for what MOD_01 has left behind, so MOD_01 always runs before it.
    run_specs postgresql "${GREP:+$GREP|MOD_01}"
    replace_app_container && run_specs recreated "$GREP"
  else
    run_specs postgresql "$GREP"
  fi
fi
remove_installation

if start_installation -f compose.mariadb.yaml; then
  run_specs mariadb "$GREP"
fi
remove_installation

exit "$FAILED"
