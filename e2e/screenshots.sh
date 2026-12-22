#!/bin/sh
# Takes the screenshots for the READMEs in a fresh installation of its own and copies them to
# .github/branding/screenshots/. Needs `gh` (logged in) for the example module.
# Usage: sh e2e/screenshots.sh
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
: "${APP_SECRET:=screenshots-only-not-a-secret-0123456789}"
export APP_SECRET

base="docker compose -p vereinshafen-screenshots -f compose.yaml -f e2e/compose.e2e.yaml -f e2e/compose.screenshots.yaml"
work=$(mktemp -d e2e/screenshots-work.XXXXXX) || exit 1
chmod a+rx "$work"
FAILED=1

finish() {
  $base down -v --remove-orphans
  rm -rf "$work"
  exit "$FAILED"
}

$base down -v --remove-orphans
gh release download --repo vereinshafen/module-example --pattern '*.zip' --dir "$work" || {
  echo "The example module could not be downloaded." >&2
  finish
}
python3 -I -c 'import glob, sys, zipfile; zipfile.ZipFile(glob.glob(sys.argv[1] + "/*.zip")[0]).extractall(sys.argv[1] + "/module")' "$work" || finish
chmod -R a+rX "$work/module"

$base up -d --build --wait || {
  echo "The installation did not start." >&2
  $base logs --tail 40 app >&2
  finish
}
MSYS_NO_PATHCONV=1 $base cp "$work/module/example" app:/app/var/data/modules/example || {
  echo "The example module could not be copied." >&2
  finish
}

rm -rf e2e/screenshots-out
$base run --rm --user "$(id -u):$(id -g)" -e HOME=/tmp playwright sh -c \
  '[ -d node_modules/@playwright/test ] || npm ci --no-audit --no-fund; npx playwright test --config screenshots.config.ts' || finish

mkdir -p .github/branding/screenshots
cp e2e/screenshots-out/*.png .github/branding/screenshots/ || finish
FAILED=0
finish
