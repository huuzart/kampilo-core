#!/usr/bin/env bash
set -euo pipefail
[[ "$GITHUB_ACTIONS" == true && "$RUNNER_ENVIRONMENT" == github-hosted && "$CI" == true ]]
[[ $# -ge 1 ]]
for spec in "$@"; do
    [[ "$spec" == core || "$spec" =~ ^[a-z][a-z0-9-]*:[a-z][a-z0-9-]*(,[a-z][a-z0-9-]*)*$ ]] || exit 2
done
export KAMPILO_ORGANISATION_MANAGEMENT=local APP_ENV=testing APP_URL=http://localhost BCRYPT_ROUNDS=4 CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync MAIL_MAILER=array
export DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=kampilo_ci_core DB_USERNAME=kampilo_ci
APP_KEY="base64:$(openssl rand -base64 32)"
DB_PASSWORD=$(openssl rand -hex 24)
echo "::add-mask::$DB_PASSWORD"
echo "::add-mask::$APP_KEY"
export APP_KEY DB_PASSWORD
printf '\nmemory_limit=1G\ndate.timezone=UTC\nzend.assertions=1\ncurl.cainfo="/etc/ssl/certs/ca-certificates.crt"\nopenssl.cafile="/etc/ssl/certs/ca-certificates.crt"\n' >> "$PHPRC"
php -r 'exit(PHP_VERSION === "8.4.28" && phpversion("mysqlnd") === "mysqlnd 8.4.28" ? 0 : 1);'
db=$(docker run -d --rm -p 127.0.0.1:3306:3306 -e MYSQL_RANDOM_ROOT_PASSWORD=yes \
    -e MYSQL_DATABASE="$DB_DATABASE" -e MYSQL_USER="$DB_USERNAME" -e MYSQL_PASSWORD="$DB_PASSWORD" mysql:8.0.46)
trap 'docker rm -f "$db" >/dev/null' EXIT
node tools/runtime-init.mjs apps/core
cd apps/core
cp "$(command -v composer)" "$RUNNER_TEMP/composer.phar"
composer_cli() { php "$RUNNER_TEMP/composer.phar" --no-interaction "$@"; }
composer_cli validate --no-check-publish
composer_cli install --prefer-dist --no-progress
composer_cli check-platform-reqs
find app config database routes bootstrap tests ../../packages -name '*.php' -type f -print0 | xargs -0 -n 50 php -l > "$RUNNER_TEMP/lint.log" || { tail "$RUNNER_TEMP/lint.log"; exit 1; }
php -r '
for ($attempt = 0; $attempt < 60; ++$attempt) {
    try {
        $pdo = new PDO("mysql:host=127.0.0.1;port=3306;dbname=kampilo_ci_core", "kampilo_ci", getenv("DB_PASSWORD"));
        $version = $pdo->query("SELECT VERSION()")->fetchColumn();
        if ($version !== "8.0.46") throw new RuntimeException("Unexpected MySQL version");
        echo "MySQL $version", PHP_EOL;
        exit(0);
    } catch (PDOException $error) { sleep(2); }
}
exit(1);'
php artisan route:list --except-vendor > "$RUNNER_TEMP/routes.txt"
if [[ "$1" == core ]]; then
    (
        unset PHPRC PHP_INI_SCAN_DIR
        if [[ -n "${PATCH_INI:-}" ]]; then export PHPRC="$PATCH_INI" PHP_INI_SCAN_DIR=; fi
        "${PATCH_PHP:?}" -v
        "$PATCH_PHP" -r 'exit(PHP_VERSION_ID >= 80429 ? 0 : 1);'
        "$PATCH_PHP" vendor/bin/phpunit -c phpunit.xml tests/Unit/CombellTlsPatchTest.php --fail-on-skipped
    )
fi
for spec in "$@"; do
    suite=phpunit.xml
    if [[ "$spec" != core ]]; then
        package=$(cut -d : -f1 <<< "$spec")
        composition=$(cut -d : -f2 <<< "$spec")
        [[ ",$composition," == *",$package,"* ]] || exit 2
        node ../../tools/composition/compose.mjs --appset "$composition"
        suite="../../packages/$package/phpunit.xml"
    fi
    echo "$suite"
    php vendor/bin/phpunit --configuration "$suite" --fail-on-empty-test-suite --no-progress
done
