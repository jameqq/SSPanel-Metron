#!/bin/bash
# Offline verification only. No database connection, import or service restart.
set -euo pipefail
umask 077
archive=$(realpath -- "$1")
key=$(realpath -- "$2")
test -s "$archive" && test -s "$key" || exit 2
dir=$(mktemp -d)
trap 'rm -f -- "$dir"/{SHA256SUMS,website.tar.gz,database.sql.gz,services.tar.gz,secret,linux-amd64,linux-amd64.sig,linux-arm64,linux-arm64.sig}; rmdir -- "$dir"' EXIT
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
# Restore only the signing material and signed packages into this private directory.
if [[ $(tar tzf website.tar.gz | grep -c '^SSPanel-Metron/public/manager/linux-.*\.sig$') -gt 0 ]];then
    tar --no-same-owner --no-same-permissions -xzf website.tar.gz --strip-components=3 \
        SSPanel-Metron/storage/manager/secret SSPanel-Metron/public/manager/linux-{amd64,arm64}{,.sig}
    php -r '
    $pk=sodium_crypto_sign_publickey_from_secretkey(file_get_contents("secret"));
    foreach(["linux-amd64","linux-arm64"] as $f){
        if(!sodium_crypto_sign_verify_detached(file_get_contents($f.".sig"),file_get_contents($f),$pk))exit(1);
    }'
    echo SIGNED_PACKAGES_RESTORED
fi
echo VERIFIED
