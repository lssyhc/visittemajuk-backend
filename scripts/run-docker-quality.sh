#!/usr/bin/env bash

set -euo pipefail

script_dir="${BASH_SOURCE[0]%/*}"
if [[ "${script_dir}" == "${BASH_SOURCE[0]}" ]]; then
    script_dir=.
fi
. "${script_dir}/docker-lock.sh"

lock_file="${TMPDIR:-/tmp}/visittemajuk-docker-tests.lock"
exec 9>"${lock_file}"

lock_status=0
docker_lock_fd9 "[quality:docker]" || lock_status=$?
if [[ ${lock_status} -eq 1 ]]; then
    echo "[quality:docker] another Docker quality run is already active; wait for it to finish." >&2
    exit 1
fi
if [[ ${lock_status} -ne 0 ]]; then
    exit "${lock_status}"
fi

# Compose decides on a TTY from stdout alone, but git hooks pipe stdin, so
# drop the TTY unless both ends are a terminal.
if [[ -t 0 && -t 1 ]]; then
    exec docker compose run --rm tools composer quality:docker "$@"
fi

exec docker compose run --rm -T tools composer quality:docker "$@"
