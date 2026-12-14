#!/usr/bin/env bash
set -euo pipefail
umask 077

# Pin the immutable GitHub artifact, not the most recent run on a branch.
# Built by huuzart/kampilo-core at 18ff3040485fd1dbf572b850b7557945edb26291 (run 49261410938).
artifact_id=16737014411
archive_sha256=06a61e240ed57253dd7ab434288f1305a3d4fc202b01695dfe814a4c9f9ca888
runtime=${1:?Missing empty runtime prefix}
archive="$runtime/core-cli.zip"
[[ -d "$runtime" && ! -L "$runtime" && ! -e "$archive" && ! -L "$archive" ]] || exit 1

# Only a download failure can request a source build (exit code 75).
if ! timeout 90s gh api "repos/huuzart/kampilo-core/actions/artifacts/$artifact_id/zip" > "$archive"; then
    echo '::warning::Core CLI download unavailable. Rebuild from source and review the artifact pin.'
    exit 75
fi
printf '%s  %s\n' "$archive_sha256" "$archive" | sha256sum --check --status || {
    echo 'CORE_CLI_DIGEST_MISMATCH' >&2
    exit 1
}

# Write only the three required regular files. Never unpack paths from the zip.
mkdir "$runtime/lib"
unzip -p "$archive" php > "$runtime/bin/php"
unzip -p "$archive" pdo_mysql.so > "$runtime/lib/pdo_mysql.so"
unzip -p "$archive" php.ini-production > "$runtime/etc/php.ini"
chmod 700 "$runtime/bin/php"
printf '\nextension_dir="%s/lib"\n' "$runtime" >> "$runtime/etc/php.ini"
echo CORE_CLI_DIGEST_VERIFIED
