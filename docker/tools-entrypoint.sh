#!/bin/sh
# Entrypoint of the development tool containers (compose.tools.yaml, the Playwright container of the
# end-to-end run): runs the command as the owner of the working directory, which is the mounted
# checkout. So every file a tool writes there (vendor, var, caches, reports) belongs to whoever
# checked the repository out, on any machine and without a setting, and can be deleted without
# elevated rights. Where the folder belongs to root (Docker Desktop maps the owner itself, some CI
# runners) or the container does not start as root, the command runs unchanged.
set -e

owner=$(stat -c '%u:%g' .)
uid=${owner%%:*}
gid=${owner##*:}

if [ "$(id -u)" != 0 ] || [ "$uid" = 0 ]; then
    exec "$@"
fi

# The cache volumes were created by root; the owner of the checkout has to write them.
for dir in /cache/*; do
    [ -d "$dir" ] || continue
    [ "$(stat -c '%u' "$dir")" = "$uid" ] || chown -R "$uid:$gid" "$dir"
done

# No account exists for this user id in the image: tools that want a home get a writable one.
export HOME=/tmp/home
mkdir -p "$HOME"
chown "$uid:$gid" "$HOME"

exec setpriv --reuid "$uid" --regid "$gid" --clear-groups "$@"
