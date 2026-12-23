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
if [[ "$#" == 1 && "$1" == core ]]; then
    # Fresh disposable container, no host port, no restore into the source service.
    echo 'Restore test: starting isolated MySQL without networking'
    restore_db=$(docker run -d --rm --network none -e MYSQL_RANDOM_ROOT_PASSWORD=yes \
        -e MYSQL_DATABASE="$DB_DATABASE" -e MYSQL_USER="$DB_USERNAME" -e MYSQL_PASSWORD="$DB_PASSWORD" mysql:8.0.46)
    trap 'docker rm -f "$db" "$restore_db" >/dev/null' EXIT
    probe_mysql() {
        docker exec -i "$1" sh -ec 'export MYSQL_PWD="$MYSQL_PASSWORD"; exec mysql --batch --skip-column-names --user="$MYSQL_USER" "$MYSQL_DATABASE"'
    }
    probe_dump() {
        docker exec -i "$1" sh -ec 'export MYSQL_PWD="$MYSQL_PASSWORD"; exec mysqldump --no-tablespaces --set-gtid-purged=OFF --single-transaction --skip-comments --order-by-primary --skip-extended-insert --hex-blob --skip-add-drop-table --skip-add-locks --user="$MYSQL_USER" "$MYSQL_DATABASE"'
    }
    for i in {1..60}; do
        if echo 'SELECT 1' | probe_mysql "$restore_db" >/dev/null 2>&1 && docker exec "$restore_db" sh -c 'test "$(cat /proc/1/comm)" = mysqld'; then break; fi
        sleep 1
    done
    echo 'Restore test: checking empty destination'
    [[ -z "$(echo 'SHOW TABLES' | probe_mysql "$restore_db")" ]]
    echo "SELECT COUNT(*) FROM access_audit; SELECT COUNT(*) FROM authentication_events" | probe_mysql "$db" >/dev/null
    echo "CREATE TABLE ci_replay (scope_id INT PRIMARY KEY, dummy INT NOT NULL); INSERT INTO ci_replay VALUES (1,77),(2,77)" | probe_mysql "$db"
    echo 'Restore test: streaming full database into a second isolated instance'
    probe_dump "$db" | probe_mysql "$restore_db"
    # Check schema by logical metadata. AUTO_INCREMENT watermarks can include rolled back test attempts.
    shape() {
        probe_mysql "$1" <<'SQL' | LC_ALL=C sort | sha256sum
SELECT 'table',TABLE_NAME,TABLE_TYPE,ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE();
SELECT 'column',TABLE_NAME,COLUMN_NAME,ORDINAL_POSITION,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,GENERATION_EXPRESSION,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE();
SELECT 'key',TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,INDEX_TYPE,EXPRESSION FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE();
SELECT 'fk',TABLE_NAME,CONSTRAINT_NAME,REFERENCED_TABLE_NAME,UPDATE_RULE,DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE();
SELECT 'refs',TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,ORDINAL_POSITION,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE CONSTRAINT_SCHEMA=DATABASE();
SQL
    }
    rows() {
        probe_dump "$1" | grep '^INSERT INTO ' | LC_ALL=C sort | sha256sum
    }
    echo 'Restore test: tables, columns, indexes and foreign keys'
    before_shape=$(shape "$db")
    restored_shape=$(shape "$restore_db")
    [[ "$before_shape" == "$restored_shape" ]]
    echo 'Restore test: matching all serialized rows including duplicate counts'
    before_rows=$(rows "$db")
    restored_rows=$(rows "$restore_db")
    [[ "$before_rows" == "$restored_rows" ]]
    echo 'Restore test: erasing only the first synthetic scope'
    echo "DELETE FROM ci_replay WHERE scope_id=1" | probe_mysql "$restore_db"
    [[ "$(echo 'SELECT GROUP_CONCAT(scope_id ORDER BY scope_id) FROM ci_replay' | probe_mysql "$restore_db")" == 2 ]]
    [[ "$(echo 'SELECT COUNT(*) FROM ci_replay' | probe_mysql "$db")" == 2 ]]
    echo 'Verified disposable full MySQL restore, matching schema and rows, isolated erasure and unaffected second scope'
fi
