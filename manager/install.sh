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
mode=${2:-monitor}
case "$mode" in
    monitor|managed|update) ;;
    full)
        for path in /etc/XrayR /usr/local/XrayR /usr/bin/XrayR /usr/bin/xrayr /etc/metron-agent/policy.json /etc/systemd/system/XrayR.service; do
            if [[ -e "$path" || -L "$path" ]]; then echo "发现 $path，请选择仅安装 Agent，保留原配置";exit 3;fi
        done
        units=$(systemctl list-unit-files --type=service --no-legend --no-pager)
        if grep -qi '^xrayr.*\.service' <<< "$units"; then echo '已安装 XrayR';exit 3;fi
        if command -v docker >/dev/null; then
            containers=$(docker ps -a --format '{{.Image}} {{.Names}}')
            if grep -Eqi 'xrayr|xray2023' <<< "$containers";then echo '发现 Docker 后端，请选择仅安装 Agent';exit 3;fi
        fi
        ;;
    *) exit 2;;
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
trap 'rm -f "$tmp/upstream" "$tmp/install-backend" "$tmp/agent" "$tmp/signature" "$tmp/public.pem";rmdir "$tmp"' EXIT
if [[ ${2:-} != update ]];then
read -rsp '一次性绑定码（输入不回显） ' code </dev/tty
echo
[[ "$code" =~ ^[0-9]+\.[a-f0-9]{48}\.([0-9a-f]{64})$ ]] || exit 4
pin=${BASH_REMATCH[1]}
fi
verify_agent() {
    [[ -s "$tmp/agent" && $(wc -c < "$tmp/signature") -eq 64 ]] || return 1
    case "$(openssl version)" in
        'OpenSSL 3.'*)
            { echo '-----BEGIN PUBLIC KEY-----'; printf '%b' "$(printf '302a300506032b6570032100%s' "$pin" | sed 's/../\\x&/g')" | openssl base64;echo '-----END PUBLIC KEY-----'; } > "$tmp/public.pem" || return 1
            openssl pkeyutl -verify -pubin -inkey "$tmp/public.pem" -rawin -in "$tmp/agent" -sigfile "$tmp/signature"
            ;;
        'OpenSSL 1.1.1'*)
            # The 1.1.1 CLI lacks -rawin. Use the system Ed25519 one-shot EVP API.
            python3 -I -S - "$pin" "$tmp/agent" "$tmp/signature" <<'PY'
import ctypes as c
import sys
from pathlib import Path

lib = c.CDLL('libcrypto.so.1.1')
ptr, size = c.c_void_p, c.c_size_t

def api(name, result, *args):
    fn = getattr(lib, name)
    fn.restype, fn.argtypes = result, args
    return fn

nid = api('OBJ_txt2nid', c.c_int, c.c_char_p)(b'1.3.101.112')
pub = bytes.fromhex(sys.argv[1])
data = Path(sys.argv[2]).read_bytes()
sig = Path(sys.argv[3]).read_bytes()
if not nid or len(pub) != 32 or len(sig) != 64 or not data:
    sys.exit(1)
key = api('EVP_PKEY_new_raw_public_key', ptr, c.c_int, ptr, ptr, size)(nid, None, pub, len(pub))
ctx = api('EVP_MD_CTX_new', ptr)()
try:
    init = api('EVP_DigestVerifyInit', c.c_int, ptr, ptr, ptr, ptr, ptr)
    verify = api('EVP_DigestVerify', c.c_int, ptr, ptr, size, ptr, size)
    if not ctx or not key or init(ctx, None, None, None, key) != 1:
        sys.exit(1)
    if verify(ctx, sig, len(sig), data, len(data)) != 1:
        sys.exit(1)
finally:
    api('EVP_MD_CTX_free', None, ptr)(ctx)
    api('EVP_PKEY_free', None, ptr)(key)
PY
            ;;
        *) echo '需要 OpenSSL 3.x 或 1.1.1' >&2; return 1 ;;
    esac
}
curl --max-time 180 --retry 2 -fsS "$panel/manager/linux-$arch" -o "$tmp/agent"
curl --max-time 30 -fsS "$panel/manager/linux-$arch.sig" -o "$tmp/signature"
verify_agent || { echo 'Agent 验签失败，已停止安装。请核对签名和绑定网站，OpenSSL 1.1.1 还需 Python 3、ctypes 和 libcrypto.so.1.1。' >&2;exit 5; }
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
if [[ "$mode" == full ]];then
    ref=82a5620fffb0c43bceafff9ed1b80fc4cdcb1cbe
    curl --max-time 60 --retry 2 -fsS "https://raw.githubusercontent.com/jameqq/XrayR-release1/$ref/install.sh" -o "$tmp/upstream"
    echo "7de15d6fd9a1acd41ca870bf472fce05599b669f1a62099baecde94545298dba  $tmp/upstream" | sha256sum -c -
    # The pinned installer already leaves a new service stopped for manual configuration.
    sed -e "s|/master\"$|/$ref\"|" "$tmp/upstream" > "$tmp/install-backend"
    bash -n "$tmp/install-backend"
fi
install -d -m 0700 "$dir" /etc/metron-agent
if [[ ! -e /etc/metron-agent/policy.json ]];then
writable=false
if [[ "$mode" == full || "$mode" == managed ]];then writable=true;fi
cat >/etc/metron-agent/policy.json <<POLICY
{
  "Writable": $writable,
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
echo 'Agent 已启动，请在运维中心确认心跳。已有本机策略保持不变。'
if [[ "$mode" == full ]];then
    if ! DEBIAN_FRONTEND=noninteractive bash "$tmp/install-backend";then
        echo 'Agent 已安装，XrayR 安装未完成。请检查上面的错误，保留现有绑定。';exit 7
    fi
    chmod 0755 /usr/bin/XrayR
    echo "编辑 /etc/XrayR/config.yml，ApiHost 使用 $panel，填写真实 NodeID 和 ApiKey。"
    echo '配置完成后执行 systemctl enable --now XrayR，随后到运维中心查看实例。'
fi
