#!/usr/bin/env bash
# Runs the test suite against every supported Laravel version (there is no CI; run it before a
# release): `composer test:matrix`, or `bin/test-matrix.sh 12` for one version.
#
# Each version gets a throwaway copy of the package in a temp directory, so your vendor/ and
# composer.lock stay as they are. Needs network access to Packagist.
set -euo pipefail

here="$(cd "$(dirname "$0")/.." && pwd)"
sdk="$(cd "$here/../php" && pwd)"

# Laravel major => Orchestra Testbench major (no associative arrays: macOS ships bash 3.2).
testbench_for() {
    case "$1" in
        11) echo 9 ;;
        12) echo 10 ;;
        13) echo 11 ;;
    esac
}

if (( $# > 0 )); then versions=("$@"); else versions=(11 12 13); fi
failed=()

for laravel in "${versions[@]}"; do
    bench="$(testbench_for "$laravel")"
    if [[ -z "$bench" ]]; then
        echo "Unknown Laravel version: $laravel (supported: 11 12 13)" >&2
        exit 2
    fi

    work="$(mktemp -d)"
    trap 'rm -rf "$work"' EXIT
    rsync -a --exclude vendor --exclude composer.lock --exclude .phpunit.cache "$here/" "$work/"

    # The path repository is relative to the package; point it at the SDK from the temp copy.
    php -r '$f = $argv[1]; $c = json_decode(file_get_contents($f), true); $c["repositories"][0]["url"] = $argv[2]; $c["repositories"][0]["options"]["symlink"] = false; file_put_contents($f, json_encode($c, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));' "$work/composer.json" "$sdk"

    # Laravel 11 is past its security support and every 11.x release has open advisories, which
    # Composer refuses by default. This throwaway copy only runs the tests, so allow them here.
    if [[ "$laravel" == "11" ]]; then
        (cd "$work" && composer config policy.advisories.block false)
    fi

    echo "==> Laravel $laravel (Testbench $bench)"
    if (cd "$work" \
        && composer require --dev --no-interaction --no-progress --quiet -W "laravel/framework:^$laravel.0" "orchestra/testbench:^$bench.0" \
        && vendor/bin/phpunit); then
        echo "==> Laravel $laravel: OK"
    else
        echo "==> Laravel $laravel: FAILED"
        failed+=("$laravel")
    fi

    rm -rf "$work"
    trap - EXIT
done

if (( ${#failed[@]} > 0 )); then
    echo "Failed on Laravel: ${failed[*]}" >&2
    exit 1
fi

echo "All Laravel versions passed: ${versions[*]}"
