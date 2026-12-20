#!/bin/sh
# Runs vereinshafen:cron at every full minute; a stop lets a running run finish.
period=60
stop=
child=
trap 'stop=1; [ -z "$child" ] || kill -TERM "$child" 2>/dev/null' TERM INT

run() {
    "$@" &
    child=$!
    wait "$child"
    status=$?
    # A signal ends `wait` early; the child is then still finishing its work.
    while kill -0 "$child" 2>/dev/null; do
        wait "$child"
        status=$?
    done
    child=
    return "$status"
}

while [ -z "$stop" ]; do
    run php /app/bin/console vereinshafen:cron || echo "vereinshafen:cron ended with code $?" >&2
    [ -n "$stop" ] || run sleep $((period - $(date +%s) % period))
done
exit 0
