#!/bin/bash
# Offline verification only. No database connection, import or service restart.
set -euo pipefail
umask 077
archive=$(realpath -- "$1")
key=$(realpath -- "$2")
test -s "$archive" && test -s "$key" || exit 2
dir=$(mktemp -d)
trap 'rm -f -- "$dir"/{SHA256SUMS,website.tar.gz,database.sql.gz,services.tar.gz}; rmdir -- "$dir"' EXIT
cd "$dir"
gpg --batch --no-tty --pinentry-mode loopback --passphrase-file "$key" --no-symkey-cache --decrypt "$archive" |
    tar --no-same-owner --no-same-permissions -xf - SHA256SUMS website.tar.gz database.sql.gz services.tar.gz
for name in website.tar.gz database.sql.gz services.tar.gz; do
    test -f "$name" && test ! -L "$name"
    sha256sum "$name" | grep -Fxf - SHA256SUMS
done
tar -tzf services.tar.gz >/dev/null
tar -tzf website.tar.gz | awk '/^SSPanel-Metron\/config\/\.config.php$/{cfg=1} /^SSPanel-Metron\/storage\/manager\/secret$/{sign=1} END{exit !(cfg&&sign)}'
gzip -cd database.sql.gz | awk '/^CREATE TABLE .bm_job./{job=1} /^CREATE TABLE .user./{u=1} /^CREATE TABLE .ops_hour./{usage=1} END{exit !(job&&u&&usage)}'
echo VERIFIED
