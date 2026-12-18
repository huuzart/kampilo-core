#!/usr/bin/env bash
set -euo pipefail

# Match the version used by Core, including the optional MySQL PDO driver.
version=8.4.28
source_sha256=0c8ec360e5dd8154f270b2fd50cd44ecc824e6ee39c85f911312b80d4daecd72
stage="${RUNNER_TEMP:?}/core-cli"
if [[ "${1:-}" == patch-test ]]; then
    # Verified upstream release for runners still shipping the baseline.
    version=8.4.29
    source_sha256=f9b561a9990affaf48d0bec376a6b8c15c3324db0eac178b2a90a31bd285db47
    stage="$RUNNER_TEMP/patch-cli"
elif [[ $# != 0 ]]; then
    exit 2
fi
mkdir -m 700 "$stage"
cd "$(mktemp -d "$RUNNER_TEMP/core-build.XXXXXXXX")"
curl --fail --location --proto '=https' --tlsv1.2 --retry 3 --max-time 180 \
    --output source.tar.xz "https://www.php.net/distributions/php-$version.tar.xz"
printf '%s  source.tar.xz\n' "$source_sha256" | sha256sum --check -
tar --extract --xz --file source.tar.xz --no-same-owner
cd "php-$version"

sudo apt-get update
sudo apt-get install -y --no-install-recommends build-essential pkg-config autoconf bison re2c \
    libargon2-dev libcurl4-openssl-dev libicu-dev libonig-dev libsqlite3-dev libsodium-dev libssl-dev libxml2-dev libzip-dev zlib1g-dev

export CFLAGS="-O2 -g0" CXXFLAGS="-O2 -g0"
./configure --prefix=/opt/core-cli \
    --disable-cgi --disable-phpdbg --without-pear --enable-bcmath --enable-intl --enable-mbstring --enable-pcntl --enable-sockets \
    --with-curl --with-mysqli=mysqlnd --with-pdo-mysql=shared,mysqlnd --with-pdo-sqlite --with-sqlite3 \
    --with-openssl --with-password-argon2 --with-sodium --with-zip --with-zlib \
    > configure.log 2>&1 || { tail -n 80 configure.log; exit 1; }
make -j"$(nproc)" > build.log 2>&1 || { tail -n 80 build.log; exit 1; }

# Only ship CLI, the shared driver, the stock ini template and upstream notices.
install -m 755 sapi/cli/php "$stage/php"
install -m 644 modules/pdo_mysql.so php.ini-production LICENSE "$stage/"
mkdir "$stage/licenses"
find Zend ext main sapi/cli -type f \( -iname 'license*' -o -iname 'copying*' -o -iname 'notice*' \) \
    -exec cp --parents -t "$stage/licenses" -- {} +
printf '%s\n' 'This product includes PHP software, freely available from <http://www.php.net/software/>.' \
    'This product includes the Zend Engine, freely available at http://www.zend.com.' \
    "Source: https://www.php.net/distributions/php-$version.tar.xz" > "$stage/NOTICE"
ini="$RUNNER_TEMP/core.ini"
if [[ "${1:-}" == patch-test ]]; then ini="$RUNNER_TEMP/patch.ini"; fi
cp php.ini-production "$ini"
printf '\nextension_dir="%s"\nextension=pdo_mysql.so\n' "$stage" >> "$ini"
export PHPRC="$ini" PHP_INI_SCAN_DIR=
EXPECTED_PHP="$version" "$stage/php" -r '
    if (PHP_VERSION !== getenv("EXPECTED_PHP") || phpversion("mysqlnd") !== "mysqlnd ".PHP_VERSION
        || !in_array("mysql", PDO::getAvailableDrivers(), true)
        || !in_array("sqlite", PDO::getAvailableDrivers(), true)) {
        exit(1);
    }
'
"$stage/php" -n -r 'exit(extension_loaded("pdo_mysql") ? 1 : 0);'
if [[ "${1:-}" == patch-test ]]; then
    printf 'PATCH_PHP=%s\nPATCH_INI=%s\n' "$stage/php" "$ini" >> "$GITHUB_ENV"
    exit 0
fi
printf '%s\n' "$stage" >> "$GITHUB_PATH"
printf 'PHPRC=%s\nPHP_INI_SCAN_DIR=\n' "$ini" >> "$GITHUB_ENV"
