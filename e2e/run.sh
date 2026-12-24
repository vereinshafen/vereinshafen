#!/bin/sh
# End-to-end tests against the Compose installation, once per database.
# Usage: sh e2e/run.sh [--grep <regexp>]
set -u
cd "$(dirname "$0")/.." || exit 1

ENV_FILE=.env.test.local
touch "$ENV_FILE"
# The administrator logs in with an e-mail address; an older user name is replaced.
if ! grep -q '^E2E_ADMIN_USER=.*@' "$ENV_FILE"; then
  grep -v '^E2E_ADMIN_USER=' "$ENV_FILE" > "$ENV_FILE.tmp"
  printf 'E2E_ADMIN_USER=e2e-admin@example.org\n' >> "$ENV_FILE.tmp"
  mv "$ENV_FILE.tmp" "$ENV_FILE"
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

# start_installation <compose files...>: a fresh installation; sets the Compose call for the steps after it.
start_installation() {
  files=""
  for f in "$@"; do files="$files -f $f"; done
  base="docker compose -p vereinshafen-e2e$files -f e2e/compose.e2e.yaml"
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
# container. The test module brings its own stylesheet; MOD_01 looks for its rule (TEST_MODULE_STYLE in
# e2e/support/modules.ts). The source path stays relative, because
# MSYS_NO_PATHCONV keeps Git Bash on Windows from rewriting any path.
copy_test_module() {
  copy=$(mktemp -d e2e/module.XXXXXX) &&
    cp -R e2e/fixtures/modules/testnotes "$copy/testnotes" &&
    chmod -R a+rX "$copy/testnotes" &&
    MSYS_NO_PATHCONV=1 $base cp "$copy/testnotes" app:/app/var/data/modules/testnotes
  copied=$?
  [ -z "$copy" ] || rm -rf "$copy"
  [ "$copied" -eq 0 ] && return
  echo "The test module could not be copied." >&2
  FAILED=1
}

# A fresh container of the same image; the volumes and the database stay.
replace_app_container() {
  $base up -d --no-build --no-deps --force-recreate --wait --wait-timeout 120 app || not_started
}

MOD_01="postgresql modules.spec.ts MOD_01"
MOD_10="recreated recreated.spec.ts MOD_10"
OPS_06="restored restored.spec.ts OPS_06"

# A backup made by the command in the running installation and restored by the command into a fresh one
# (the volumes are removed, the image is the same). Leaves the fresh installation running in a new container.
backup_and_restore() {
  copy=$(mktemp -d e2e/backup.XXXXXX) || { FAILED=1; return 1; }
  chmod a+rx "$copy"
  if $base exec -T app bin/console vereinshafen:backup:create --output /tmp/e2e-backup.tar.gz &&
    MSYS_NO_PATHCONV=1 $base cp app:/tmp/e2e-backup.tar.gz "$copy/backup.tar.gz"; then
    $base down -v --remove-orphans
    if $base up -d --build --wait &&
      MSYS_NO_PATHCONV=1 $base cp "$copy/backup.tar.gz" app:/tmp/e2e-backup.tar.gz &&
      $base exec -T app bin/console vereinshafen:backup:restore /tmp/e2e-backup.tar.gz; then
      rm -rf "$copy"
      return
    fi
  fi
  rm -rf "$copy"
  echo "The backup or the restore by command failed." >&2
  FAILED=1
  return 1
}

if start_installation compose.yaml; then
  if selected "$MOD_01" || selected "$MOD_10" || selected "$OPS_06"; then
    copy_test_module
  fi
  # MOD_10 looks for what MOD_01 has left behind, OPS_06 for what FIN_15, MEM_08, MASS_05, EUR_07 and MOD_01
  # have left behind, so these always run before them.
  extra=""
  selected "$MOD_10" && extra="|MOD_01"
  selected "$OPS_06" && extra="|FIN_15|MEM_08|MASS_05|EUR_07|MOD_01"
  run_specs postgresql "${GREP:+$GREP$extra}"
  if selected "$MOD_10"; then
    replace_app_container && run_specs recreated "$GREP"
  fi
  if selected "$OPS_06"; then
    backup_and_restore && run_specs restored "$GREP"
  fi
fi
remove_installation

if start_installation compose.yaml compose.mariadb.yaml; then
  run_specs mariadb "$GREP"
fi
remove_installation

# The environment without a command line: HOST_10 relies on the installation of HOST_01. HOST_14 restores into
# a second, fresh installation of its own (e2e/compose.hosting-second.yaml). HOST_04 finds the member HOST_06 has
# created, so HOST_06 always runs before it; then an older version goes into installed.json and the update runs.
HOST_04="hosting_update hosting_update.spec.ts HOST_04"
if start_installation compose.hosting.yaml e2e/compose.hosting-second.yaml; then
  extra=""
  selected "$HOST_04" && extra="|HOST_06"
  run_specs hosting "${GREP:+$GREP$extra}"
  if selected "$HOST_04"; then
    if $base exec -T app sh -c 'printf "{\"version\": \"0.0.1\"}" > /var/www/html/var/data/installed.json'; then
      run_specs hosting_update "$GREP"
    else
      echo "The older version could not be written into installed.json." >&2
      FAILED=1
    fi
  fi
fi
remove_installation

# Keys work over HTTPS only: Caddy in front of the installation (e2e/compose.https.yaml), reached as
# sicher.vereinshafen.test:8443. APP_URL is exported for these starts only. The hosting installation is installed
# through the front (e2e/compose.https-hosting.yaml), so the installer writes the https address; its key goes
# through e2e/.state/ to the update run.
KEYS_URL=https://sicher.vereinshafen.test:8443
IAM_22="keys keys.spec.ts IAM_22"
IAM_23="hosting_keys hosting_keys.spec.ts IAM_23 hosting_keys_update hosting_keys_update.spec.ts"
if selected "$IAM_22" || selected "$IAM_23"; then
  if selected "$IAM_22"; then
    export APP_URL=$KEYS_URL
    start_installation compose.yaml e2e/compose.https.yaml && run_specs keys "$GREP"
    unset APP_URL
    remove_installation
  fi
  if selected "$IAM_23"; then
    if start_installation compose.hosting.yaml e2e/compose.https.yaml e2e/compose.https-hosting.yaml; then
      run_specs hosting_keys "$GREP"
      if $base exec -T app sh -c 'printf "{\"version\": \"0.0.1\"}" > /var/www/html/var/data/installed.json'; then
        run_specs hosting_keys_update "$GREP"
      else
        echo "The older version could not be written into installed.json." >&2
        FAILED=1
      fi
    fi
    remove_installation
  fi
fi
rm -rf e2e/.state

exit "$FAILED"
