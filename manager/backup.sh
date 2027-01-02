#!/bin/bash
set -euo pipefail
umask 077
cd /www/wwwroot/SSPanel-Metron
root=/root/backups/metron-daily
cfg=/root/.config/sspanel-ops8
state=/var/lib/sspanel-ops8
install -d -m 700 "$root" "$cfg"
install -d -m 755 "$state"
exec 9>"$root/.lock"
flock -n 9 || exit 0
B=$(mktemp -d "$root/.snapshot.XXXXXX")
status=failed
finish(){
    echo "$status" > "$state/result.new"
    chmod 644 "$state/result.new"
    mv -f "$state/result.new" "$state/result"
    if [[ "$B" == "$root"/.snapshot.?????? ]];then rm -rf -- "$B";fi
}
trap finish EXIT
if [[ ! -s "$cfg/backup.key" ]];then
    if compgen -G "$root/*.gpg" >/dev/null;then echo 'Missing recovery key';exit 1;fi
    openssl rand -hex 32 > "$cfg/backup.key"
fi
runuser -u www -- /www/server/php/74/bin/php <<'PHP' | /usr/bin/python3 -c '
import sys, json, re
c=json.load(sys.stdin)
def quote(s):
    return json.dumps(str(s),ensure_ascii=False)
assert re.fullmatch("[A-Za-z0-9_-]+",c["database"])
open(sys.argv[1]+"/db.name","w").write(c["database"])
with open(sys.argv[1]+"/db.cnf","w") as f:
    print("[client]",file=f)
    for k,v in [("host","host"),("username","user"),("password","password"),("port","port")]:
        if c.get(k) is not None: print(v+"="+quote(c[k]), file=f)
' "$B"
<?php
require 'app/predefine.php';require 'vendor/autoload.php';require 'config/.config.php';require 'app/envload.php';require 'config/.metron_setting.php';
$c=App\Services\Config::getDbConfig();
echo json_encode(array_intersect_key($c,array_flip(['database','host','username','password','port'])));
PHP
mysqldump --defaults-extra-file="$B/db.cnf" --no-tablespaces --single-transaction --quick --routines --events --triggers --hex-blob --databases "$(cat "$B/db.name")" | gzip -1 > "$B/database.sql.gz"
rm "$B/db.cnf"
gzip -cd "$B/database.sql.gz"|awk '/CREATE TABLE .bm_job./{job=1} /CREATE TABLE .user./{u=1} END{if(!job||!u)exit 1}'
# Probe and monitoring caches change while the site archive is being read.
mkdir -p "$B/stage/SSPanel-Metron/storage"
cp -a storage/manager "$B/stage/SSPanel-Metron/storage/"
rm -f "$B/stage/SSPanel-Metron/storage/manager/probe.sock"
tar --exclude='*/storage/logs/*' --exclude='*/storage/framework/cache/*' --exclude='*/storage/framework/smarty/compile/*' --exclude='*/storage/manager/probe.sock' --exclude='*/.git' --exclude='SSPanel-Metron/storage/manager' -cf "$B/website.tar" -C /www/wwwroot SSPanel-Metron
tar rf "$B/website.tar" -C "$B/stage" SSPanel-Metron/storage/manager
tar -xOf "$B/website.tar" SSPanel-Metron/storage/manager/secret | cmp - storage/manager/secret
gzip -1 "$B/website.tar"
tar tzf "$B/website.tar.gz" > "$B/files"
for f in config/.config.php storage/manager/secret storage/manager/probe-user src/Services/BackendManager.php;do grep -Fxq "SSPanel-Metron/$f" "$B/files";done
cd /
for f in etc/cron.d etc/crontab var/spool/cron/crontabs etc/systemd/system/metron* opt/metron-probe www/server/panel/vhost/{cert,nginx} www/server/nginx/conf www/server/php/74/etc etc/letsencrypt usr/local/sbin/sspanel-*;do if test -e "$f";then echo "$f";fi;done > "$B/paths"
tar -czf "$B/services.tar.gz" -T "$B/paths"
cd "$B"
tar tzf services.tar.gz >/dev/null
sha256sum *.gz > SHA256SUMS
tar cf bundle.tar *.gz SHA256SUMS
gpg=(gpg --batch --no-tty --pinentry-mode loopback --passphrase-file "$cfg/backup.key" --no-symkey-cache)
"${gpg[@]}" --symmetric --cipher-algo AES256 --compress-algo none -o archive.gpg bundle.tar
"${gpg[@]}" --decrypt archive.gpg | cmp - bundle.tar
name=$(date +%Y%m%d-%H%M%S)
mv archive.gpg "$root/$name.gpg"
# Keep the first verified daily snapshot of each week and month on the same volume.
for period in weekly monthly;do
    if [[ $period == weekly ]];then slot=$(date +%G-W%V);keep=4;else slot=$(date +%Y-%m);keep=3;fi
    series="$root/$period"
    install -d -m 700 "$series"
    if [[ ! -e "$series/$slot.gpg" ]];then ln "$root/$name.gpg" "$series/$slot.gpg";fi
    find "$series" -maxdepth 1 -type f -regextype posix-extended -regex '.*/[0-9]{4}-W?[0-9]{2}\.gpg' -printf '%f\n' |
        LC_ALL=C sort -r | tail -n "+$((keep+1))" | while read -r old;do unlink "$series/$old";done
done
status=ok
find "$root" -maxdepth 1 -type f -name '????????-??????.gpg' -mtime +13 -delete
echo "BACKUP_VERIFIED $name"
