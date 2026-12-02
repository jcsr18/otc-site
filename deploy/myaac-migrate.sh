#!/bin/sh
set -eu
umask 077

if [ "$#" -ne 3 ]; then
    echo 'Usage: sh deploy/myaac-migrate.sh SOURCE PRIVATE_WORKDIR MIGRATION_CONFIG' >&2
    exit 2
fi

source_dir=$(cd "$1" && pwd -P)
work_dir=$(cd "$2" && pwd -P)
config_dir=$(cd "$(dirname "$3")" && pwd -P)
config_file="$config_dir/$(basename "$3")"
for path in "$work_dir" "$config_file"; do
    case "$path/" in
        "$source_dir/"*) echo 'Keep migration files outside the source tree.' >&2; exit 2 ;;
    esac
done
test -f "$config_file"
test -f "$source_dir/vendor/autoload.php"
stage=$(mktemp -d "$work_dir/myaac-migrate.XXXXXXXX")
trap 'rm -rf -- "$stage"' EXIT
trap 'exit 1' HUP INT TERM
git -C "$source_dir" archive --format=tar -o "$stage/source.tar" HEAD
tar -xf "$stage/source.tar" -C "$stage"
rm "$stage/source.tar"
cp -R "$source_dir/vendor" "$stage/vendor"

cat > "$stage/config.local.php" <<'PHP'
<?php
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require getenv('MYAAC_MIGRATION_CONFIG');
$config['database_overwrite'] = true;
$config['database_auto_migrate'] = false;
PHP
cd "$stage"
MYAAC_MIGRATION_CONFIG="$config_file" php aac migrate
