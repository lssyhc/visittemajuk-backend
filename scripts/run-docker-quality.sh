#!/usr/bin/env bash

set -euo pipefail

lock_file="${TMPDIR:-/tmp}/visittemajuk-docker-tests.lock"
exec 9>"${lock_file}"

if ! flock -n 9; then
    echo "[quality:docker] another Docker quality run is already active; wait for it to finish." >&2
    exit 1
fi

# Compose decides on a TTY from stdout alone, but git hooks pipe stdin, so
# drop the TTY unless both ends are a terminal.
if [[ -t 0 && -t 1 ]]; then
    exec docker compose run --rm tools composer quality:docker "$@"
fi

exec docker compose run --rm -T tools composer quality:docker "$@"
