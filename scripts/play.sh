#!/usr/bin/env bash
set -euo pipefail

if [[ ${1:-} != --container ]]; then
    cd -- "$(dirname -- "$0")/.."
    state_directory=${CARDGAMES_STATE_DIR-$PWD/.state}
    while [[ $state_directory == */ && $state_directory != / ]]; do
        state_directory=${state_directory%/}
    done
    if [[ $state_directory != /* || $state_directory == / || -L $state_directory ]]; then
        echo 'CARDGAMES_STATE_DIR must be an absolute path to a dedicated directory, not a symlink.' >&2
        exit 2
    fi
    if [[ ! -e $state_directory ]]; then
        if ! mkdir -m 700 -- "$state_directory" 2>/dev/null && [[ ! -d $state_directory ]]; then
            echo 'Cannot create the dedicated state directory.' >&2
            exit 1
        fi
    fi
    if [[ ! -d $state_directory || -L $state_directory ]]; then
        echo 'The state path must be a directory, not a file or symlink.' >&2
        exit 2
    fi
    CUID=${CUID:-$(id -u)}
    CGID=${CGID:-$(id -g)}
    export CUID CGID
    exec docker compose -f docker-compose.yml run --rm --no-deps -T \
        -e CARDGAMES_STATE_DIR=/state -v "$state_directory:/state:rw" php \
        /bin/bash /source/scripts/play.sh --container "$@"
fi

shift
: "${PUID:?Missing container UID}" "${PGID:?Missing container GID}"
if [[ $(id -u) != "$PUID" || $(id -g) != "$PGID" || $EUID == 0 ]]; then
    echo 'Expected a non-root container user matching CUID and CGID.' >&2
    exit 1
fi

work=$(mktemp -d)
cd "$work"
tar -C /source -cf - composer.json composer.lock LICENSE src bin examples games config | tar -xf -
composer install --quiet --no-dev --no-interaction --prefer-dist --no-progress
exec php bin/cardgames.php "$@"
