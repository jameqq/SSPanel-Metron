# Metron VPS 运维中心

Agent 1.5.1 在升级 XrayR 前检查目标实例的流量目录。存在隔离文件、目录不可读或待确认记录超过两分钟时会暂停升级，请先核查上报队列。面板会核验升级包签名，兼容仍在运行的 1.3.0。巡检和订阅说明见 [运行说明](ops130.md)。适用于已经具有父节点与流量统计扩展的面板。分支不包含生产环境参数、数据库、服务器身份、编译缓存、站点生成的订阅规则文件或签名程序包。保留现有规则文件生成流程。仓库内旧的全新安装 SQL 不等同于现役数据库，不能直接用它覆盖现有面板。

## 目录与边界

- `app/routes.php` 增加管理员页面、数据接口和单独的 Agent 接口。原节点同步与订阅接口保持独立。
- `src/Controllers/Admin/BackendController.php` 复用管理员中间件，写入操作还校验 CSRF 和管理员密码。现有管理员共享运维权限。
- `src/Controllers/AgentController.php` 与 `src/Services/BackendManager.php` 负责签名验证、任务、库存及批次。
- `resources/views/metron/admin/backend.tpl` 和 `public/assets/node457/manager.*` 实现管理界面。原节点监控表额外显示实例关联。
- `manager/schema.sql` 只创建八张 bm_ 表。节点关联按每个实例上报的 ID 集保存。绑定冲突或混用其他面板的实例禁止变更。
- `manager/agent` 是独立 Go 模块。只执行内置动作，不接收脚本、任意命令和任意本地路径。

## 面板安装

需要已配置的 Slim 3、Smarty 3、Illuminate Database 5.2、PHP 7.4 及 sodium、curl、MySQL 8。确认 Web 目录只公开 public。先做文件、数据库和服务配置备份。先在隔离副本中核对现有插件、路由和数据库列。严禁将生产配置提交到 Git。

在部署机外通过 Linux 和 Go 1.22 以上版本构建。从仓库根目录执行以下命令。若交叉构建，应在 Linux 测试环境运行测试。

```bash
set -e
mkdir -p public/manager
(
  cd manager/agent
  go test ./...
  go vet ./...
  for arch in amd64 arm64; do
    CGO_ENABLED=0 GOOS=linux GOARCH=$arch go build -mod=readonly -buildvcs=false -trimpath -ldflags '-s -w' -o "../../public/manager/linux-$arch" .
  done
)
install -m0644 manager/install.sh public/manager/install.sh
```

将程序包和变更同步到目标面板。只在面板根目录运行以下命令，按实际环境替换 Web 账户。测试脚本仅使用当前数据库连接上的临时表。迁移保留原有签名密钥，重新签署两个程序包。

```bash
set -e
php manager/test.php
install -d -m0700 -o www -g www storage/manager
php manager/console.php migrate
php manager/maintenance.php schema
runuser -u www -- php manager/maintenance.php daily
chown root:www storage/manager/secret
chmod 0640 storage/manager/secret
```

将 `storage/manager/secret` 单独做加密备份。每分钟由 Web 账户在项目根目录执行 `php manager/console.php tick`，用于定时任务、暂停失联任务、清理七天前的指标与发送告警。不要使用 root 执行定时巡检。新接口禁止 CDN 缓存和浏览器挑战。禁止代理和调试工具记录绑定码、请求正文和管理员密码。

### 1.2.2 升级检查

1. 升级前备份网站、数据库和原签名密钥。先用新版本的 `manager/ops8.sql` 执行 `php manager/maintenance.php schema`，再切换面板代码。新增的 `ops10_host` 保存主机资料和维护期限，`ops10_step` 保存新任务各阶段的首次上报。同步部署 `manager/ops-notices.php` 和 `manager/console.php`。
2. 按上文构建两个架构并由本站签名。面板安装脚本沿用已校验的版本，程序版本以本站签名包为准。已有主机先升级一台 Agent，核对 `metron-agent version`、双向心跳和资源余量，再滚动更新。无需重启 XrayR 或升级 PHP。
3. Agent 在磁盘上分阶段校验升级包，降低大文件的内存占用。Shell 升级前若系统报告可用内存不足 64 MiB，将保留原版本。处于维护期的服务器暂停新任务派发。核对时运行 `php manager/maintenance.php check`。
4. 若已将备份脚本单独安装到定时任务路径，请同步更新该副本。周、月保留点使用同盘硬链接，仍需单独保留异地备份。

### 1.2.1 部署检查

旧版掉线总检测关闭时，可在面板根目录执行 `touch storage/manager/node-alerts.enabled`，启用每分钟 `manager/console.php tick` 的节点 TG 群通知。沿用群组和上下线开关。首次静默建立基线，跟踪可见主节点及可见入口依赖的主节点，跳过维护期和不支持心跳的类型。心跳超过五分钟后再连续两轮确认，恢复也需两轮。同轮合并，发送失败在下轮重新核对后重试。移除标记即可停用。运行 `php manager/node-alerts-test.php` 可离线验证，不会访问 TG。

已有站点需先执行 `php manager/maintenance.php schema` 补充 ops9_host 表。将 manager/install.sh 同步到 public/manager/install.sh，使用本站原有签名密钥发布两个架构的 Agent 包。1.2.1 先确认双向通信再提交成功，在切换时保留回滚标记。支持 `metron-agent status` 查看本地任务状态。月度网卡收发估算不参与用户计费。


更新已有站点时，先核实原签名密钥存在且与已绑定主机匹配。密钥丢失时先从备份恢复。新版的 `manager/maintenance.php schema` 使用 `manager/ops8.sql` 创建流量汇总、重复报告计数和节点变更记录表。上线前完成迁移。XHTTP 探针和 `manager/probe/check.php` 需配套更新。

定时任务示例见 `manager/ops8.cron.example`。核对站点路径、PHP 路径和运行用户。检查 `manager/backup.sh` 的站点、服务和证书目录后，把经过审核的副本安装到 `/usr/local/sbin/sspanel-backup8`，仅 root 可写和执行。首次手动运行并确认备份校验通过，再启用定时任务。该脚本依赖 Python 3、GnuPG、OpenSSL、mysqldump 和 runuser。备份密钥与加密归档须另行安全保存。用 `php manager/maintenance.php check` 检查签名、探针、备份、归档和已绑定主机状态。

## 自动同步 GitHub 和 Docker Hub

在项目根目录以 Web 账户执行 `php manager/console.php sync-releases`。首次导入 jameqq/XrayRP 最新正式发布的 Linux amd64 和 arm64 ZIP。之后每次检查最近十条发布，跳过草稿和预发布。网络失败、校验资料未齐时保留已登记版本，下轮重试。同版本、同架构的来源或摘要有冲突时不覆盖。此操作仅向版本库写入记录，不创建部署任务。

同一任务也检查 Docker Hub 的 `jamqi20/xray2023`。首次只导入最近推送的固定版本，之后按首次同步时间查找新版本。每轮读取最近 25 个标签，接受 8 位日期和三段数字版本（可带 v 或 V. 前缀）。仅发布 latest、测试标签或其他自定义标签时不会创建可升级记录。需要更新固定版本时，请发布新的标签，避免复用同一标签。

同步程序核对 Docker Hub 提供的镜像索引 SHA-256 与 Registry 返回的原始索引，再按索引中的系统、架构和子清单摘要检查 Linux amd64 和 arm64。每个受支持的架构分别登记，同一多架构镜像使用相同的索引摘要。已登记的固定标签如改指其他摘要，面板保留旧记录并提示冲突。网络中断时保留版本库，等待下一轮重试。同步不会推送镜像、重建容器或改变原有升级计划。

在 /etc/cron.d 中配置独立任务，替换账户、路径和 PHP 解释器。更新后从「版本管理」查看最近检查时间。状态文件保存在 `storage/manager/release-sync.json`。停用同步只需要移除这条定时任务。

```cron
6,16,26,36,46,56 * * * * www cd /path/to/panel && /usr/bin/timeout 180 /usr/bin/php manager/console.php sync-releases >/dev/null
```

使用 `php manager/sync-test.php` 在临时表中测试真实 GitHub 元数据、重复运行、文件缺失及重试、校验冲突和任务隔离。需要服务器可访问 GitHub API、Release 文件、hub.docker.com、auth.docker.io 和 registry-1.docker.io。Docker 测试还覆盖真实索引与架构比对、断网重试、摘要冲突和浮动标签过滤。

## 首次绑定

1. 在后台「节点 → VPS 运维中心 → 新增节点 / VPS」填写名称与分组，之后可在服务器详情修改。使用与 XrayR 配置内 ApiHost 一致的 HTTPS 域名。复制安装命令，绑定码只在终端提示时输入。
2. VPS 需为 Linux amd64 或 arm64，具备 systemd、bash、curl、sha256sum 和OpenSSL 3.x 或 1.1.1（旧版需 Python 3、标准库 ctypes 和系统 libcrypto.so.1.1）。绑定凭证 15 分钟后过期。命令先校验安装脚本摘要，脚本再用绑定码携带的公钥验证程序签名。
3. Agent 只主动向面板 `/api/agent/v1/exchange` 发送签名请求。各主机使用独立 Ed25519 密钥和持久化请求序号。面板回复绑定主机 ID、请求序号和过期时间。VPS 和面板都需要校时。注册后约 30 秒一次心跳，监控详情临时缩短间隔。
4. 在「服务器」和「实例管理」核对是否出现预期的主节点。若结果为空，检查 ApiHost、PanelType、ApiConfig.NodeID 和服务配置路径。示例 curl 命令和绑定码不应保存在工单中。
5. 服务由 `systemctl status metron-agent` 检查，日志使用 `journalctl -u metron-agent`。停止并撤销后保留身份私钥，历史备份解密依赖它。

新 VPS 选择联合安装。Agent 启动后，安装器通过已固定提交和摘要的 [XrayR-release1](https://github.com/jameqq/XrayR-release1) 脚本安装后端。先编辑 `/etc/XrayR/config.yml`，再执行 `systemctl enable --now XrayR`。已有 Shell 或 Docker 部署应选择仅安装 Agent。服务器名称与节点 ID 独立。

## 从监控切换到可管理

联合安装和允许管理模式会在新策略中设置 `Writable` 为 true，只监控模式为 false。已有策略不会被覆盖。Agent 1.1 及以上在 `Probe` 为空且 `Proxies` 为空时使用面板自动验证。升级前每个关联主节点必须在最近 180 秒有 API 心跳，并有同一条记录的双向流量或通过面板主动检查。切换或回滚后，以面板签名回复的时间重新计时，在 210 秒内逐节点检查新心跳和新流量。带采样起点的记录必须完整落在窗口内。旧后端仅有接收时间，无法排除所有延迟上报。被动验证不能证明指定客户端的协议握手。缺少双向流量时，已启用的面板探针会使用专用账号检查空闲节点。无证据时切换前停止，切换后超时回滚并暂停批次。

### 面板主动验证空闲节点

只在面板机安装一次。Agent 1.1.0 及以上沿用现有签名协议。未配置时保留流量检查。缺少心跳时不会启动主动验证。排除测试用户本人的流量，防止失败请求产生的上下行字节被误当成成功。每次切换和回滚分别验证，结果不跨任务缓存。只在任务进行时通过本机 Unix 套接字传递任务和空闲节点编号。测试账号的凭证不写入仓库、日志或 Agent 回复，真实访问按原规则计费。

1. 备份面板运维服务、管理页面与原探针配置，确认当前没有升级任务。准备一个无管理员权限、可用且有额度的专用普通用户。确保其等级和分组可以访问目标节点。在站点目录 `storage/manager/probe-user` 写入该用户的十进制 ID，权限 0640，属主 root，属组与 PHP 相同。不要填写订阅地址或 UUID。
2. 在与后端匹配的 XrayRP 源码目录中编译，采用其锁定的依赖。本版验证使用 XrayRP 9.12.27 锁定的 Xray-core `cb0b20ee851d` 和 Go 1.27。将下方文件名改成面板源码的实际绝对路径。在目标服务器上将生成的 Linux 程序安装为 `/opt/metron-probe/xhttp`，root 所有，权限 0755。

```bash
CGO_ENABLED=0 GOOS=linux GOARCH=amd64 go build -trimpath -ldflags '-s -w' -o xhttp /path/to/SSPanel-Metron/manager/probe/xhttp.go
```

3. 其余线路使用 Mihomo 的单节点延迟检测。将已校验的 Linux 程序放在 `/opt/metron-probe/mihomo`，权限同上。测试使用 MetaCubeX/mihomo v1.19.35 的 linux-amd64-compatible 压缩包，SHA-256 为 `798912cbd19709af3851cfa774870c60750f6475d78dbf3379b56c68cd81ed6f`。不同架构需要分别核对官方发布摘要。
4. 复制 `manager/probe/check.php` 至站点同一位置。核对两个 systemd 模板中的网站路径、PHP CLI 路径、用户和组后，将模板以 0644 安装到 /etc/systemd/system。执行 `systemctl daemon-reload` 和 `systemctl enable --now metron-probe.socket`。只有这个按需启动的进程需要 proc_open，不要修改 PHP-FPM 的函数限制。临时客户端配置存放于每次进程独享的内存文件系统。服务无对外管理端口。
5. 先在测试机用真实线路检查，通过后再分批升级。每次最多验证 32 个空闲主节点，优先通过节点访问 `https://cp.cloudflare.com/generate_204`，失败后尝试 `https://www.gstatic.com/generate_204`，禁用直连回退。跳过证书校验的线路、无法映射的配置以及含自定义 extra 或 ECH 的 XHTTP 线路会拒绝主动检查，可使用原有本地探针。任务日志中的主动验证记录仅关联任务号。
6. 停用前等待所有任务完成。移走 `storage/manager/probe-user` 并执行 `systemctl disable --now metron-probe.socket`，恢复流量验证。需要完整回滚时再恢复备份文件并清除对应的模板编译缓存。

原有本机主动探针仍优先。只要设置其中任一字段，所有节点都必须有独立的 127.0.0.1 SOCKS5 端口并能通过对应节点访问 HTTPS 探测地址获得 2xx。禁止直连回退，探针不完整或失败时不会改用流量验证。

Agent 1.2.0 起支持独立升级。面板提供更高版本的签名包后，在服务器详情或批量升级中选择升级 Agent。同一主机只执行一次，切换失败会尝试恢复原程序。发布新版时同步更新 `manager/agent/main.go` 与 `BackendManager::AGENT_VERSION`，重新构建并签名。切勿把站点签名私钥放入仓库。

已绑定的 1.0.0 和 1.1.0 主机可在原绑定网站的服务器卡片复制更新命令。确认无执行中或将开始的计划任务，在 VPS 本机运行一次。需要 Python 3 和 OpenSSL 3.x 或 1.1.1。安装程序使用原身份中保存的公钥验签，备份到 /var/lib/metron-agent/previous.*，只重启 metron-agent。若新心跳中断，确认无任务后用备份恢复 /usr/local/bin/metron-agent 并重启 Agent。

以下为本机 `/etc/metron-agent/policy.json` 的示例。把示例 ID、端口和探测地址替换成测试环境实际值，确认可用后才将 Writable 改为 true，再执行 `systemctl restart metron-agent`。

```json
{
  "Writable": false,
  "Sources": [
    "https://github.com/jameqq/XrayRP/releases/download/",
    "docker.io/jamqi20/xray2023:"
  ],
  "Proxies": {"41": "socks5://127.0.0.1:11041"},
  "Probe": "https://probe.example.invalid/health"
}
```

面板录入 Stable、Beta、Custom、Legacy 版本时从可信渠道核对摘要。Shell 使用完整 GitHub Release ZIP URL、对应架构与 ZIP 的 SHA-256。Docker 需填写带注册表和标签的完整地址及清单摘要。自定义来源须同时在 VPS 本机允许，优先只信任自己控制的仓库。镜像摘要按目标架构核对。版本登记不会自行触发部署。

## 兼容性与更新

- Shell 支持名称含 XrayR 的 systemd 服务，ExecStart 直接执行绝对路径 XrayR，使用独立的 -c 或 --config 绝对配置路径。共享二进制、软链接或非标准包装器需先人工检查。
- Docker 支持 docker compose 和 docker-compose 单文件项目（包括 /root/XrayR-release/docker-compose.yml），要求容器标签能确定配置文件及项目目录、明确的服务和 image 字段、挂载至 /etc/XrayR 的独立配置目录、跨重建保留的流量目录。多文件、动态镜像表达式、共享服务多副本、非 Compose 容器不自动升级。不要在升级同时手动修改 Compose。重建只操作目标服务，校验环境、挂载、网络模式与重启策略。若镜像内置环境变化也可能触发保守回滚。
- 不修改协议、用户、订阅或计费逻辑。快照排除 .traffic、识别到的流量目录、日志和大型 .dat 文件。自定义流量目录请通过明确的环境变量设置，不要放在无法识别的配置路径中。
- 先对单个测试实例执行备份、指定版本升级与回滚，再使用「批量升级」。可搜索、按地区和部署筛选、选中全部可管理项。相同实例只创建一次任务。第一个实例作为测试，每次成功后等待 5 分钟再继续下一个。定时升级仅允许单次、未来 30 天内的已登记 Stable 版本，默认无计划。
- 失败、失联或节点关联变化会暂停任务。取消只停止未下发部分。已领取操作继续由本地保护。失联后禁止盲目重试，先查看本机 journal 和真实运行状态。确认批次和实际版本后再新建任务。监控数据保留七天，任务、备份、旧镜像由管理员按容量管理。

## 回滚和停用

切换前备份保存在 /var/lib/metron-agent/backup-任务编号。配置快照在本机加密，Shell 程序留存旧文件，Docker 保留本机镜像标签 metron-backup:job-编号。禁止在回滚窗口中清除旧镜像和身份文件。升级后需确认运行状态、新节点心跳与逐节点流量或主动 HTTPS 转发。自动回滚失败时暂停后续操作，人工核查服务、旧文件或镜像、本机磁盘和测试线路，不能仅凭进程存在判为成功。

手工回滚通过「备份回滚」选择与实例匹配的备份。会保留一份当前备份，再恢复旧版本和已备份配置文件。新增文件不会主动删除，流量队列不回退。失联期间未确认的任务会标记为待核实。撤销凭证只阻止后续通信，必要时登录服务器停止 Agent。

停用整个模块时先取消未下发任务，等待在途任务结束，停止各机 Agent，停用巡检，再还原受影响的面板源码、模板与静态文件，清理对应模板编译缓存。保留 bm_ 表、签名密钥和备份，不回退用户与计费数据。

## Agent 1.5.0

增加 MASQUE 和 NaiveProxy 配置节点数及关联停止实例数。状态来自实例发现，不代表用户已经通过认证或链路可用。此版本尚未加入正式签名渠道。参见 [东京隔离测试说明](masque.md)。

## Agent 1.4.1

沿用 1.4.0 的签名和更新机制。在运维中心查看 nft 工具可用性、系统累计 UDP 接收错误及其中的缓冲区错误。指标来自 Agent 所在网络命名空间，不代表容器具备防火墙管理权限。面板部署时用本站密钥签名并验证两个架构的安装包，禁止分发签名私钥。
