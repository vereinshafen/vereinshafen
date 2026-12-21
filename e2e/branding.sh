#!/bin/sh
# Renders the derived pictures (banners, avatar, social preview, tab icons) from assets/images/logo.svg.
set -e
cd "$(dirname "$0")/.."
[ -d e2e/node_modules ] || docker compose -f compose.tools.yaml run --rm node sh -c "cd e2e && npm ci"
docker run --rm --user "$(id -u):$(id -g)" -e HOME=/tmp -v "$PWD":/work -w /work mcr.microsoft.com/playwright:v1.66.1-noble node e2e/branding/render.mjs
