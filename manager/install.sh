#!/usr/bin/env bash
set -euo pipefail
umask 077
test "$(id -u)" = 0 || { echo '请使用 root 登录安装';exit 1; }
panel=${1%/}
[[ "$panel" =~ ^https://[a-zA-Z0-9.-]+(:[0-9]+)?$ ]] || exit 2
for cmd in curl openssl systemctl sha256sum;do command -v "$cmd" >/dev/null || { echo "需要 $cmd";exit 2; };done
case "$(uname -m)" in
 x86_64) arch=amd64 ;;
 aarch64|arm64) arch=arm64 ;;
 *) echo '当前仅支持 Linux amd64 和 arm64';exit 2;;
esac
dir=/var/lib/metron-agent
bin=/usr/local/bin/metron-agent
service=/etc/systemd/system/metron-agent.service
if [[ ${2:-} == update ]];then
    test -f "$dir/identity" && test -f "$service" && test -x "$bin" || exit 3
    systemctl is-active --quiet metron-agent
    check_idle() {
        python3 - "$panel" "$dir" <<'PY'
import base64,json,os,sys
panel,root=sys.argv[1:]
identity=json.load(open(root+'/identity'))
journal=root+'/journal'
if panel!=identity['Panel'] or identity.get('Code') or (os.path.exists(journal) and json.load(open(journal))['Task']['ID']):
    sys.exit('请核对原绑定网站并等待任务结束')
print(base64.b64decode(identity['Server'],validate=True).hex())
PY
    }
    pin=$(check_idle)
    [[ "$pin" =~ ^[a-f0-9]{64}$ ]] || exit 4
elif [[ -e "$dir/identity" || -e "$service" || -e "$bin" ]];then echo '已存在安装或绑定记录，停止以防覆盖';exit 3;fi
tmp=$(mktemp -d)
trap 'rm -f "$tmp/agent" "$tmp/signature" "$tmp/public.pem";rmdir "$tmp"' EXIT
if [[ ${2:-} != update ]];then
read -rsp '一次性绑定码（输入不回显） ' code </dev/tty
echo
[[ "$code" =~ ^[0-9]+\.[a-f0-9]{48}\.([0-9a-f]{64})$ ]] || exit 4
pin=${BASH_REMATCH[1]}
fi
{ echo '-----BEGIN PUBLIC KEY-----'; printf '%b' "$(printf '302a300506032b6570032100%s' "$pin" | sed 's/../\\x&/g')" | openssl base64;echo '-----END PUBLIC KEY-----'; } > "$tmp/public.pem"
curl --max-time 180 --retry 2 -fsS "$panel/manager/linux-$arch" -o "$tmp/agent"
curl --max-time 30 -fsS "$panel/manager/linux-$arch.sig" -o "$tmp/signature"
openssl pkeyutl -verify -pubin -inkey "$tmp/public.pem" -rawin -in "$tmp/agent" -sigfile "$tmp/signature" || { echo '请检查签名和 OpenSSL 3 支持';exit 5; }
if [[ ${2:-} == update ]];then
    if cmp -s "$tmp/agent" "$bin";then echo 'Agent 已是当前版本';exit 0;fi
    backup=$(mktemp -d "$dir/previous.XXXXXXXX")
    cp -p "$bin" "$backup/metron-agent"
    echo "原 Agent 备份在 $backup/metron-agent"
    install -m 0755 "$tmp/agent" "$bin.new"
    check_idle >/dev/null
    mv -f "$bin.new" "$bin"
    if systemctl restart metron-agent && sleep 3 && systemctl is-active --quiet metron-agent;then
        "$bin" version
        exit 0
    fi
    install -m 0755 "$backup/metron-agent" "$bin.new"
    mv -f "$bin.new" "$bin"
    systemctl restart metron-agent
    echo '新 Agent 启动失败，已恢复原程序'
    exit 6
fi
install -d -m 0700 "$dir" /etc/metron-agent
if [[ ! -e /etc/metron-agent/policy.json ]];then
cat >/etc/metron-agent/policy.json <<'POLICY'
{
  "Writable": false,
  "Sources": ["https://github.com/jameqq/XrayRP/releases/download/", "docker.io/jamqi20/xray2023:"],
  "Proxies": {},
  "Probe": ""
}
POLICY
fi
install -m 0755 "$tmp/agent" "$bin"
cat > "$service" <<'UNIT'
[Unit]
Description=Metron VPS Agent
After=network-online.target
Wants=network-online.target
[Service]
Type=simple
ExecStart=/usr/local/bin/metron-agent
Restart=on-failure
RestartSec=15
UMask=0077
PrivateTmp=yes
NoNewPrivileges=yes
ProtectKernelTunables=yes
ProtectKernelModules=yes
ProtectControlGroups=yes
[Install]
WantedBy=multi-user.target
UNIT
chmod 644 "$service"
systemctl daemon-reload
printf '%s' "$code" | "$bin" bind "$panel" || { echo '注册未确认，启动服务后将重试。';test -f "$dir/identity"; }
unset code
systemctl enable --now metron-agent
systemctl is-active --quiet metron-agent
echo 'Agent 已启动，请在运维中心确认心跳。默认仅监控。'
