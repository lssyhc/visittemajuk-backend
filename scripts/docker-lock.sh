# Sourced by run-docker-quality.sh and run-docker-tests.sh. Both run tests
# against the shared visittemajuk_test schema, so they take one lock on fd 9.
#
# The caller opens the lock file on fd 9 and later execs docker, which inherits
# fd 9. The lock belongs to that open file description, so it stays held after
# the locking command exits and the kernel releases it when docker exits, even
# on kill -9.
#
# docker_lock_fd9 <log prefix>
#   0: lock acquired
#   1: another run holds the lock
#   2: the lock could not be taken; a message is already on stderr

docker_lock_fd9() {
    local prefix="$1"
    local status=0

    if command -v flock >/dev/null 2>&1; then
        flock -n 9 || status=$?
        if [[ ${status} -eq 0 || ${status} -eq 1 ]]; then
            return "${status}"
        fi
        echo "${prefix} could not lock the shared test schema (flock exited ${status})." >&2
        return 2
    fi

    if command -v perl >/dev/null 2>&1; then
        # flock(2) on fd 9 itself, so the lock outlives perl and matches the
        # flock command. Only EWOULDBLOCK means another run holds it.
        perl -MFcntl=:flock -e '
            open(my $fh, ">&=", 9) or do { print STDERR "fd 9: $!\n"; exit 2 };
            exit 0 if flock($fh, LOCK_EX | LOCK_NB);
            exit 1 if $!{EWOULDBLOCK};
            print STDERR "flock: $!\n";
            exit 2;
        ' || status=$?
        if [[ ${status} -eq 0 || ${status} -eq 1 ]]; then
            return "${status}"
        fi
        echo "${prefix} could not lock the shared test schema with perl (exit ${status})." >&2
        return 2
    fi

    echo "${prefix} flock or perl is needed to lock the shared test schema, and neither is on PATH." >&2
    echo "${prefix} Install flock (macOS: brew install flock; Debian/Ubuntu: util-linux) or perl, then retry." >&2
    return 2
}
