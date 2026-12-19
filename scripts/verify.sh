#!/bin/sh
set -eu

version=${1:-0.1.0}
work=$(mktemp -d "${TMPDIR:-/tmp}/avatcado-consumer.XXXXXXXX")
archive="$work/avatcado-$version.zip"
export COMPOSER_HOME="$work/home"
export COMPOSER_NO_INTERACTION=1
export COMPOSER_DISABLE_NETWORK=1
export COMPOSER_AUTH='{}'

# Leave the exact ZIP and consumer available for inspection.
echo "Release checks in $work"
mkdir "$work/plain"
composer --no-plugins --no-scripts archive --format=zip --dir="$work" --file="avatcado-$version"
php scripts/prepare.php "$archive" "$work/plain" "$version"
cp scripts/gateway.php "$work/plain/run.php"
cp scripts/consumer.php scripts/loopback.php "$work/plain/"
cp tests/fixtures/contract-v1.json "$work/plain/contract.json"
(
    cd "$work/plain"
    composer --no-plugins --no-scripts install --no-progress --no-dev --no-interaction
    composer --no-plugins check-platform-reqs --no-dev
    php consumer.php
    php loopback.php vendor/autoload.php
    php vendor/avatcado/avatcado/examples/demo.php > actual.txt
    printf '%s\n' simulated_positive simulated_negative format pending recorded duplicate > expected.txt
    diff -u expected.txt actual.txt
    if AVATCADO_API_KEY='' php vendor/avatcado/avatcado/examples/first_request.php > "$work/negative.log" 2>&1; then
        echo 'A missing test key must block the first request.' >&2
        exit 1
    else
        test "$?" -eq 2
    fi
    for target in '' https://api.avatcado.com http://localhost:8800 http://127.0.0.1:8800@host.invalid; do
        if AVATCADO_BASE_URL="$target" php run.php >>"$work/negative.log" 2>&1; then
            echo 'Unsafe gateway accepted.' >&2
            exit 1
        fi
    done
)

# A broken candidate and incomplete corpus must both stop verification.
mkdir "$work/broken"
php -r 'copy($argv[1], $argv[2]); $z = new ZipArchive(); $z->open($argv[2]); $z->deleteName("src/Client.php"); $z->close();' "$archive" "$work/broken.zip"
if php scripts/prepare.php "$work/broken.zip" "$work/broken" "$version" >>"$work/negative.log" 2>&1; then
    echo 'Incomplete archive passed verification.' >&2
    exit 1
fi
printf '%s\n' '{"version":1,"cases":[]}' > "$work/empty.json"
if php -r '$runner = require "scripts/gateway.php"; $runner->corpus($argv[1]);' "$work/empty.json" >>"$work/negative.log" 2>&1; then
    echo 'Incomplete contract passed verification.' >&2
    exit 1
fi

if [ "${2:-}" = '--frameworks' ]; then
    mkdir "$work/frameworks"
    php scripts/prepare.php "$archive" "$work/frameworks" "$version" --frameworks
    cp "$work/plain/run.php" "$work/plain/consumer.php" "$work/plain/contract.json" "$work/frameworks/"
    (
        cd "$work/frameworks"
        COMPOSER_DISABLE_NETWORK=0 composer --no-plugins --no-scripts install --no-progress --no-dev
        php consumer.php --frameworks
    )
fi

php -r 'echo hash_file("sha256", $argv[1]), "  ", $argv[1], PHP_EOL;' "$archive"
