<?php

namespace App\Controllers\Admin;

use App\Controllers\AdminController;
use App\Models\Node;
use App\Utils\{
    Tools,
    Radius,
    Telegram,
    CloudflareDriver,
    DatatablesHelper
};
use App\Services\Config;
use Slim\Http\{
    Request,
    Response
};
use Psr\Http\Message\ResponseInterface;

class NodeController extends AdminController
{
    // Only the authenticated admin routes below can use these operations.
    public function subscriptionHealth($request, $response, $args)
    {
        return $response->withHeader('Cache-Control','private, no-store')->withJson(\App\Utils\SubscriptionHealth::scan());
    }

    public function health($request, $response, $args)
    {
        $db = (new Node())->getConnection();
        $latest = static function ($table) use ($db) {
            $rows = $db->select("SELECT a.* FROM $table a JOIN
                (SELECT node_id, MAX(log_time) AS log_time FROM $table GROUP BY node_id) m
                ON m.node_id=a.node_id AND m.log_time=a.log_time ORDER BY a.id");
            return array_column($rows, null, 'node_id');
        };
        $state = array_column($db->table('ops_node')->get(),null,'node_id');
        $waiting = array_column($db->select('SELECT node_id,COUNT(*) n FROM ops_target
            WHERE confirmed=0 AND changed>? GROUP BY node_id',[time()-86400]),'n','node_id');
        $logs = $latest('ss_node_online_log');
        $loads = $latest('ss_node_info');
        $nodes = Node::all()->keyBy('id');
        $signatures = [];
        foreach ($nodes as $n) $signatures[$n->id] = $n->sort . ':' . trim($n->server);
        $counts = array_count_values($signatures);
        $rows = [];
        foreach ($nodes as $n) {
            $p = $nodes->get($n->parent_node_id) ?: $n;
            $log = $logs[$p->id] ?? null;
            $op = $state[$p->id] ?? null;
            $flag = preg_match($_ENV['flag_regex'], $n->name, $match) ? $match[0] : '其他';
            $rows[] = [
                'id' => $n->id, 'name' => $n->name, 'parent' => $n->parent_node_id,
                'sort' => $n->sort, 'rate' => $n->traffic_rate, 'level' => $n->node_class,
                'visible' => (int) $n->type, 'region' => $flag, 'beat' => (int) $p->node_heartbeat,
                'online' => $p->isNodeOnline(), 'traffic' => (int) ($op->last_report ?? 0),
                'version'=>($op->polled??0)>time()-300 ? $op->version : '未报告',
                'bytes'=>$op->queue_bytes??null,'latency'=>$op->latency_ms??null,'gap'=>$op->clock_gap??null,
                'applied'=>(int)($op->applied??0),'pending'=>(int)($op->pending??0),
                'oldest'=>(int)($op->oldest??0),'isolated'=>(int)($op->isolated??0),'failures'=>(int)($op->failures??0),
                'maintenance'=>max($op->maintenance_until??0,$state[$n->id]->maintenance_until??0),
                'waiting'=>(int)($waiting[$p->id]??0),'probe'=>($state[$n->id]->entry_checked??0)>time()-300 ? (int)$state[$n->id]->entry_ok : null,
                'users' => ($log->log_time ?? 0) > time()-300 ? (int) $log->online_user : null,
                'load' => ($loads[$p->id]->log_time ?? 0) > time()-300 ? round((float) $loads[$p->id]->load * 100) : null,
                'tcp_target'=>$this->tcpTarget($n),
                'duplicate' => $counts[$signatures[$n->id]] > 1
            ];
        }
        return $response->withHeader('Cache-Control','private, no-store')->withJson(['nodes'=>$rows]);
    }

    public function bulk($request, $response, $args)
    {
        $ids = $request->getParam('ids');
        $field = $request->getParam('field');
        $value = $request->getParam('value');
        $patterns = ['maintenance'=>'/^(0|1|4|12|24)$/D','type'=>'/^[01]$/D', 'node_class'=>'/^\d{1,6}$/D',
            'traffic_rate'=>'/^\d{1,4}(\.\d{1,4})?$/D', 'parent_node_id'=>'/^\d{1,10}$/D'];
        if ($request->getHeaderLine('X-Requested-With') !== 'XMLHttpRequest'
            || !is_array($ids) || !$ids || count($ids)>1000
            || !is_string($field) || !isset($patterns[$field]) || !is_scalar($value)
            || !preg_match($patterns[$field], (string)$value)) {
            return $response->withJson(['ret'=>0,'msg'=>'请检查所选节点和修改值']);
        }
        foreach ($ids as $id) {
            if (!is_scalar($id) || !ctype_digit((string)$id) || $id<1) {
                return $response->withJson(['ret'=>0,'msg'=>'节点 ID 无效']);
            }
        }
        $ids = array_unique(array_map('intval',$ids));
        $db = (new Node())->getConnection();
        $result = $db->transaction(function () use ($ids, $field, $value) {
            $locked = $ids;
            if ($field === 'parent_node_id' && $value>0) $locked[] = (int)$value;
            $nodes = Node::whereIn('id',$locked)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $prior=[];
            foreach($nodes as $n)$prior[$n->id]=clone $n;
            foreach ($ids as $id) {
                $node = $nodes->get($id);
                if (!$node || $node->sort === 999) return ['ret'=>0,'msg'=>'包含不存在或受保护的节点'];
                if ($field === 'parent_node_id' && ($error = $node->setParentNode($value))) {
                    return ['ret'=>0,'msg'=>'#'.$id.' '.$error];
                }
            }
            if ($field==='maintenance') {
                $until=$value ? time()+3600*$value : 0;
                foreach ($ids as $id) $nodes[$id]->getConnection()->statement(
                    'INSERT INTO ops_node(node_id,maintenance_until) VALUES(?,?) ON DUPLICATE KEY UPDATE maintenance_until=VALUES(maintenance_until)',[$id,$until]);
                return ['ret'=>1,'count'=>count($ids)];
            }
            foreach($ids as $id)\App\Services\OpsReview::recordNode($prior[$id]->getConnection(),$this->user->id,$prior[$id],[$field=>$value]);
            if ($field==='traffic_rate') {
                foreach ($ids as $id) \App\Services\PanelOps::rate($nodes[$id]->getConnection(),$nodes[$id],$value);
            }
            $count = Node::whereIn('id',$ids)->update([$field=>$value]);
            return ['ret'=>1,'count'=>$count];
        });
        return $response->withJson($result);
    }

    private function configError($node, $request)
    {
        $raw = $request->getParam('custom_config', $node->custom_config);
        if ($raw !== null && !is_string($raw)) return 'custom_config 必须是 JSON 对象';
        if ($raw && $request->getHeaderLine('X-Requested-With') !== 'XMLHttpRequest') return '请通过节点编辑页设置后端配置';
        $raw = trim((string)$raw);
        if ($raw !== '' && (strlen($raw)>60000 || !is_object(json_decode($raw,false,32)))) {
            return 'custom_config 必须是有效的 JSON 对象，最多 60000 字节';
        }
        $node->custom_config = $raw === '' ? null : $raw;
        if (!in_array($node->sort,[15,16,17,18,19,20],true)) return null;
        $parts = explode(';',$node->server);
        if (!$parts[0] || preg_match('/\s/',$parts[0])) return '请检查服务器地址';
        if ($node->sort===15 && count($parts)<3) return 'VLESS 需包含地址、端口、Alter ID';
        $opts = [];
        foreach (array_slice($parts,$node->sort===15 ? 5 : 1) as $part) {
            $opts = array_merge($opts,\App\Utils\URL::parse_args($part));
        }
        if ($error=\App\Utils\SubscriptionSpec::error((int)$node->sort,$opts)) return $error;
        if (!empty($opts['ech']) && !\App\Utils\AppURI::clashEchOptions($opts['ech'])) return 'ECH 参数无效';
        if ($node->sort===20) {
            if (count($parts)!==2 || empty($opts['sni']) || empty($opts['port'])
                || array_diff(array_keys($opts), ['sni','port','version','relayserver','outside_port'])
                || !in_array($opts['version'] ?? '3', ['2','3'], true)) return 'MASQUE 需要 port、sni，version 可选 2 或 3';
        }
        if ($node->sort===19 || $node->sort===20) {
            if ($node->sort===19 && (count($parts)>2 || array_diff(array_keys($opts), ['sni','port','relayserver','outside_port','transport']))) return '请检查 NaiveProxy 参数';
            if (!in_array($opts['transport'] ?? 'h2', ['h2','h3','dual'], true)) return '传输模式应为 h2、h3 或 dual';
            $validHost = static function($host) {
                return filter_var($host,FILTER_VALIDATE_IP) || filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME);
            };
            $sni = $opts['sni'] ?? $parts[0];
            if (!$validHost($parts[0]) || !$validHost($opts['relayserver'] ?? $parts[0]) || !$validHost($sni) || filter_var($sni,FILTER_VALIDATE_IP)) return '请填写合法的入口地址和证书域名（SNI）';
        }
        $ports = [$opts['port'] ?? '443', $opts['outside_port'] ?? '443'];
        if ($node->sort===15 && !in_array($parts[1],['0',''],true)) $ports[]=$parts[1];
        foreach ($ports as $port) {
            if (!ctype_digit($port) || $port<1 || $port>65535) return '端口范围为 1–65535';
        }
        if ($node->sort===15) {
            $v = \App\Utils\AppURI::normalizeItem(['type'=>'vless'] + Tools::v2Array($node->server));
            if ($v['security']==='reality' && !$v['publicKey']) return 'REALITY 缺少客户端公钥';
            if ($v['net']==='xhttp' && !in_array($v['mode'] ?? 'auto',['auto','packet-up','stream-up','stream-one'],true)) return 'XHTTP 模式无效';
        }
        if (($opts['obfs'] ?? '')==='salamander' && empty($opts['obfs_password'])) return '请填写混淆密码';
        if (!empty($opts['extra']) && !is_object(json_decode($opts['extra']))) return 'XHTTP extra 必须是 JSON 对象';
        if ($node->sort===17) {
            if (!in_array($opts['congestion_control'] ?? 'bbr',['bbr','cubic','new_reno'],true)) return 'TUIC 拥塞控制无效';
            if (!in_array($opts['udp_relay_mode'] ?? 'native',['native','quic'],true)) return 'TUIC 转发模式无效';
        }
        return null;
    }

    public function preview($request,$response,$args)
    {
        $n = new Node();
        $n->sort = (int)$request->getParam('sort');
        $n->server = trim((string)$request->getParam('server'));
        $n->name = '预览';
        $id=(int)$request->getParam('id',0);
        if ($id>0 && in_array($n->sort,[15,16],true)) {
            $saved=Node::find($id);
            if ($saved && (int)$saved->sort===$n->sort && $saved->server===$n->server) $n->id=$id;
        }
        $methods = [15=>'getV2RayItem',16=>'getHysteria2Item',17=>'getTuicItem',18=>'getAnyTlsItem',19=>'getNaiveItem',20=>'getMasqueItem'];
        if (!isset($methods[$n->sort])) return $response->withJson(['ret'=>0,'msg'=>'请选择支持的协议']);
        if ($error = $this->configError($n,$request)) return $response->withJson(['ret'=>0,'msg'=>$error]);
        $user = new \App\Models\User();
        $user->uuid = '00000000-0000-4000-8000-000000000000';
        $user->passwd = 'DEMO';
        $item = $n->{$methods[$n->sort]}($user);
        if (!empty($item['obfs_password'])) $item['obfs_password']='DEMO';
        if ($n->sort===20) {
            return $response->withHeader('Cache-Control','private, no-store')->withJson(['ret'=>1,'preview'=>['sing-box 1.15'=>\App\Utils\AppURI::masqueEndpoint($item)]]);
        }
        if ($n->sort===19) {
            $preview=[];
            foreach ($n->getNaiveItems($user) as $line) {
                $preview[strtoupper($line['alpn'][0])]=[
                    'NaiveProxy'=>\App\Utils\AppURI::getNaiveURI($line),
                    'Mihomo'=>\App\Utils\AppURI::getClashMetaURI($line),
                    'sing-box'=>\App\Utils\AppURI::getSingBoxURI($line)];
            }
            return $response->withHeader('Cache-Control','private, no-store')->withJson(['ret'=>1,'preview'=>$preview]);
        }
        $uri = \App\Utils\AppURI::getV2RayNURI($item);
        $meta = \App\Utils\AppURI::getClashMetaURI($item);
        $sing = \App\Utils\AppURI::getSingBoxURI($item);
        return $response->withHeader('Cache-Control','private, no-store')->withJson(['ret'=>1,
            'preview'=>['通用 / FancySS'=>$uri,
                'v2rayN 8.0.6'=>\App\Utils\AppURI::smartURI($item,'v2rayn'),
                '安卓 v2rayNG'=>\App\Utils\AppURI::smartURI($item,'v2rayng')??'过滤，此格式未支持',
                'HY2 参数'=>$n->sort===16?[
                    '跳跃'=>$item['_hop_status']?:($item['mport']?:'单端口'),
                    '有效间隔（秒）'=>$item['hop_interval']?:'客户端默认',
                    '上传 / 下载 Mbps'=>$item['up_mbps'].' / '.$item['down_mbps'],
                    '提示'=>'v2rayN 原生格式与 ClashMeta 可传递带宽和间隔。标准链接按客户端支持情况导入。']:null,
                'Shadowrocket'=>\App\Utils\AppURI::getShadowrocketURI($item),
                'Mihomo'=>$meta ?? '不支持，已过滤','sing-box'=>$sing ?? (($item['net']??'')==='xhttp'?'不支持 XHTTP，已过滤':(!empty($item['encryption'])?'不支持 VLESS Encryption，已过滤':'不支持，已过滤'))]]);
    }

    private function tcpTarget($node)
    {
        $parts=explode(';',(string)$node->server);
        switch ((int)$node->sort) {
            case 0:
                if((int)$node->mu_only!==1)return null;
                $host=$node->getServer();
                $port=$node->port;
                if(!$port){
                    $opt=\App\Utils\URL::parse_args($parts[1]??'');
                    if(!preg_match('/^\d+#(\d+)$/D',$opt['port']??'',$map))return null;
                    $port=$map[1];
                }
                break;
            case 1:
                if(count($parts)===2){
                    $opt=\App\Utils\URL::parse_args($parts[1]);
                    if(!preg_match('/^\d+#(\d+)$/D',$opt['port']??'',$map))return null;
                    $host=$opt['server']??$parts[0];
                    $port=$map[1];
                }else{
                    $host=$parts[2]??'';
                    $port=$parts[3]??0;
                }
                break;
            case 11:
            case 12:
            case 13:
            case 15:
                if(count($parts)<3)return null;
                $item=(int)$node->sort===13?Tools::ssv2Array($node->server):Tools::v2Array($node->server);
                if(in_array(strtolower($item['net']??''),['kcp','mkcp','quic','h3'],true))return null;
                $host=$item['add']??'';
                $port=$item['port']??0;
                break;
            case 14:
            case 19:
            case 18:
                $opt=\App\Utils\URL::parse_args($parts[1]??'');
                $any=in_array((int)$node->sort,[18,19],true);
                if(!$any && in_array(strtolower($opt['type']??$opt['net']??''),['kcp','mkcp','quic','h3'],true))return null;
                $host=$any&&!empty($opt['relayserver'])?$opt['relayserver']:$parts[0];
                $port=$any&&!empty($opt['outside_port'])?$opt['outside_port']:($opt['port']??443);
                // Legacy Trojan subscriptions use the first number, as in Node::getTrojanItem.
                if(!$any && preg_match('/^(\d+)#\d+$/D',$port,$map))$port=$map[1];
                break;
            default:return null;
        }
        $host=trim((string)$host,'[] ');
        if(!ctype_digit((string)$port)||$port<1||$port>65535)return null;
        if(filter_var($host,FILTER_VALIDATE_IP)){
            if(!filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))return null;
            if(preg_match('/^(?:0\.|100\.(?:6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.|198\.1[89]\.|2(?:2[4-9]|3\d)\.)/',$host))return null;
            if(strpos($host,':')!==false){
                if((ord(inet_pton($host)[0])&224)!==32)return null;
                $host='['.$host.']';
            }
        }elseif(!filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)
            ||!preg_match('/\.[a-z]{2,63}$/iD',$host)||preg_match('/\.(local|internal|localhost|lan|invalid)$/iD',$host))return null;
        return $host.':'.(int)$port;
    }

    public function entryCheck($request,$response,$args)
    {
        $n = Node::find((int)$args['id']);
        if ($request->getHeaderLine('X-Requested-With')!=='XMLHttpRequest' || !$n || !$n->parent_node_id
            || !in_array($n->sort,[11,15,18,19],true)) return $response->withJson(['msg'=>'不支持此入口']);
        $item = $n->sort===19 ? $n->getNaiveItem($this->user) : ($n->sort===18 ? $n->getAnyTlsItem($this->user) : $n->getV2RayItem($this->user));
        $host = trim($item['address'] ?? $item['add'],'[]');
        $port = (int)$item['port'];
        if (!preg_match('/^[a-zA-Z0-9.-]+$/D',$host) || $port<1 || $port>65535) return $response->withJson(['msg'=>'仅支持公网 IPv4 入口']);
        $ip = gethostbyname($host);
        if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)
            || preg_match('/^(100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.|169\.254\.|198\.1[89]\.)/',$ip)) {
            return $response->withJson(['msg'=>'无可用公网 IPv4']);
        }
        $sock = @stream_socket_client("tcp://$ip:$port",$errno,$error,2);
        if ($sock) fclose($sock);
        $n->getConnection()->statement('INSERT INTO ops_node(node_id,entry_checked,entry_ok) VALUES(?,?,?)
            ON DUPLICATE KEY UPDATE entry_checked=VALUES(entry_checked),entry_ok=VALUES(entry_ok)',[$n->id,time(),$sock?1:0]);
        return $response->withJson(['msg'=>$sock ? 'TCP 可达' : 'TCP 未连通']);
    }

    /**
     * @param Request   $request
     * @param Response  $response
     * @param array     $args
     */
    public function index($request, $response, $args): ResponseInterface
    {
        $table_config['total_column'] = array(
            'op'                      => '操作',
            'id'                      => 'ID',
            'name'                    => '节点名称',
            'parent_node_id'          => '父节点ID（0为独立）',
            'type'                    => '显示与隐藏',
            'sort'                    => '类型',
            'server'                  => '节点地址',
            'outaddress'              => '出口地址',
            'node_ip'                 => '节点IP',
            'info'                    => '节点信息',
            'status'                  => '状态',
            'traffic_rate'            => '流量比率',
            'node_group'              => '节点群组',
            'node_class'              => '节点等级',
            'node_sort'               => '节点排序',
            'node_speedlimit'         => '节点限速/Mbps',
            'node_bandwidth'          => '已走流量/GB',
            'node_bandwidth_limit'    => '流量限制/GB',
            'bandwidthlimit_resetday' => '流量重置日',
            'node_heartbeat'          => '上一次活跃时间',
            'custom_method'           => '自定义加密',
            'custom_rss'              => '自定义协议以及混淆',
            'mu_only'                 => '只启用单端口多用户',
        );
        $table_config['default_show_column'] = array('op', 'id', 'name', 'sort', 'parent_node_id');
        $table_config['ajax_url'] = 'node/ajax';

        return $response->write(
            $this->view()
                ->assign('table_config', $table_config)
                ->display('admin/node/index.tpl')
        );
    }

    /**
     * @param Request   $request
     * @param Response  $response
     * @param array     $args
     */
    public function create($request, $response, $args): ResponseInterface
    {
        return $response->write(
            $this->view()
                ->assign('parent_nodes', Node::where('parent_node_id', 0)->orderBy('name')->get(['id', 'name']))
                ->display('admin/node/create.tpl')
        );
    }

    /**
     * @param Request   $request
     * @param Response  $response
     * @param array     $args
     */
    public function add($request, $response, $args): ResponseInterface
    {
        $node                   = new Node();
        $parentError = $node->setParentNode($request->getParam('parent_node_id', 0));
        if ($parentError !== null) {
            return $response->withJson(['ret' => 0, 'msg' => $parentError]);
        }
        $node->name             = $request->getParam('name');
        $node->server           = trim($request->getParam('server'));
        $node->method           = $request->getParam('method');
        $node->port             = $request->getParam('port');
        $node->obfs             = $request->getParam('obfs');
        $node->protocol         = $request->getParam('protocol');
        $node->passwd           = $request->getParam('passwd');
        $node->custom_method    = $request->getParam('custom_method');
        $node->custom_rss       = $request->getParam('custom_rss');
        $node->mu_only          = $request->getParam('mu_only');
        $node->traffic_rate     = $request->getParam('rate');
        $node->info             = $request->getParam('info');
        $node->type             = $request->getParam('type');
        $node->node_group       = $request->getParam('group');
        $node->node_speedlimit  = $request->getParam('node_speedlimit');
        $node->status           = $request->getParam('status');
        $node->sort             = $request->getParam('sort');
        if ($error = $this->configError($node, $request)) {
            return $response->withJson(['ret'=>0, 'msg'=>$error]);
        }

        $req_node_ip = trim($request->getParam('node_ip'));
        if ($req_node_ip == '') {
            $req_node_ip = $node->server;
        }

        $nodeSort = [2, 5, 9, 999];     // 无需更新 IP 的节点类型
        if (!in_array($node->sort, $nodeSort)) {
            $server_list = explode(';', $node->server);
            if (!Tools::is_ip($server_list[0])) {
                $node->node_ip = gethostbyname($server_list[0]);
            } else {
                $node->node_ip = $req_node_ip;
            }
            if ($node->node_ip == '') {
                return $response->withJson(
                    [
                        'ret' => 0,
                        'msg' => '获取节点IP失败，请检查您输入的节点地址是否正确！'
                    ]
                );
            }
        } else {
            $node->node_ip = '';
        }

        if ($node->sort == 1) {
            Radius::AddNas($node->node_ip, $request->getParam('server'));
        }
        $node->node_class                 = $request->getParam('class');
        $node->node_sort                  = (int)$request->getParam('node_sort');
        $node->node_bandwidth_limit       = $request->getParam('node_bandwidth_limit') * 1024 * 1024 * 1024;
        $node->bandwidthlimit_resetday    = $request->getParam('bandwidthlimit_resetday');

        $node->save();

        if ($_ENV['cloudflare_enable'] == true) {
            $domain_name = explode('.' . $_ENV['cloudflare_name'], $node->server);
            CloudflareDriver::updateRecord($domain_name[0], $node->node_ip);
        }

        if (Config::getconfig('Telegram.bool.AddNode')) {
            Telegram::Send(
                str_replace(
                    '%node_name%',
                    $request->getParam('name'),
                    Config::getconfig('Telegram.string.AddNode')
                )
            );
        }

        return $response->withJson(
            [
                'ret' => 1,
                'msg' => '节点添加成功'
            ]
        );
    }

    /**
     * @param Request   $request
     * @param Response  $response
     * @param array     $args
     */
    public function edit($request, $response, $args): ResponseInterface
    {
        $id = $args['id'];
        $node = Node::find($id);
        return $response->write(
            $this->view()
                ->assign('node', $node)
                ->assign('vless_status', (int)$node->sort === 15 ? \App\Utils\RealityCapability::diagnose($node) : [])
                ->assign('parent_nodes', Node::where('parent_node_id', 0)->where('id', '<>', $node->id)->orderBy('name')->get(['id', 'name']))
                ->display('admin/node/edit.tpl')
        );
    }

    /**
     * @param Request   $request
     * @param Response  $response
     * @param array     $args
     */
    public function update($request, $response, $args): ResponseInterface
    {
        $id                     = $args['id'];
        $node                   = Node::find($id);
        $parentError = $node->setParentNode($request->getParam('parent_node_id', (int) $node->parent_node_id));
        if ($parentError !== null) {
            return $response->withJson(['ret' => 0, 'msg' => $parentError]);
        }
        $node->name             = $request->getParam('name');
        $node->node_group       = $request->getParam('group');
        $node->server           = trim($request->getParam('server'));
        $node->method           = $request->getParam('method');
        $node->port             = $request->getParam('port')?:0;
        $node->obfs             = $request->getParam('obfs');
        $node->protocol         = $request->getParam('protocol');
        $node->passwd           = $request->getParam('passwd');
        $node->custom_method    = $request->getParam('custom_method');
        $node->custom_rss       = $request->getParam('custom_rss');
        $node->mu_only          = $request->getParam('mu_only');
        $node->traffic_rate     = $request->getParam('rate');
        $node->info             = $request->getParam('info');
        $node->node_speedlimit  = $request->getParam('node_speedlimit');
        $node->type             = $request->getParam('type');
        $node->sort             = $request->getParam('sort');
        if ($error = $this->configError($node, $request)) {
            return $response->withJson(['ret'=>0, 'msg'=>$error]);
        }

        $req_node_ip = trim($request->getParam('node_ip'));
        if ($req_node_ip == '') {
            $req_node_ip = $node->server;
        }

        $success = true;
        $nodeSort = [2, 5, 9, 999];     // 无需更新 IP 的节点类型
        if (!in_array($node->sort, $nodeSort)) {
            $server_list = explode(';', $node->server);
            if (!Tools::is_ip($server_list[0])) {
                $success = $node->changeNodeIp($server_list[0]);
            } else {
                $success = $node->changeNodeIp($req_node_ip);
            }
        } else {
            $node->node_ip = '';
        }

        if (!$success) {
            return $response->withJson(
                [
                    'ret' => 0,
                    'msg' => '更新节点IP失败，请检查您输入的节点地址是否正确！'
                ]
            );
        }

        if (in_array($node->sort, array(0, 10, 11, 12))) {
            Tools::updateRelayRuleIp($node);
        }

        if ($node->sort == 1) {
            $SS_Node = Node::where('sort', '=', 0)->where('server', '=', $request->getParam('server'))->first();
            if ($SS_Node != null) {
                if ($SS_Node->node_heartbeat == 0 || time() - $SS_Node->node_heartbeat < 300) {
                    Radius::AddNas(gethostbyname($request->getParam('server')), $request->getParam('server'));
                }
            } else {
                Radius::AddNas(gethostbyname($request->getParam('server')), $request->getParam('server'));
            }
        }

        $node->status                     = $request->getParam('status');
        $node->node_class                 = $request->getParam('class');
        $node->node_sort                  = (int)$request->getParam('node_sort');
        $node->node_bandwidth_limit       = $request->getParam('node_bandwidth_limit') * 1024 * 1024 * 1024;
        $node->bandwidthlimit_resetday    = $request->getParam('bandwidthlimit_resetday');

        $invalidate=(bool)array_intersect(['sort','server','custom_config'],array_keys($node->getDirty()));
        $db=$node->getConnection();
        $db->transaction(function () use ($db,$node) {
            $prev=Node::where('id',$node->id)->lockForUpdate()->first();
            \App\Services\OpsReview::recordNode($db,$this->user->id,$prev,$node->getDirty());
            \App\Services\PanelOps::rate($db,$prev,$node->traffic_rate);
            if (!$node->save()) throw new \RuntimeException('Node update failed');
        });

        if ($invalidate) \App\Utils\RealityCapability::invalidate((int)$node->id);
        if (Config::getconfig('Telegram.bool.UpdateNode')) {
            Telegram::Send(
                str_replace(
                    '%node_name%',
                    $request->getParam('name'),
                    Config::getconfig('Telegram.string.UpdateNode')
                )
            );
        }

        return $response->withJson(
            [
                'ret' => 1,
                'msg' => '修改成功'
            ]
        );
    }

    /**
     * @param Request   $request
     * @param Response  $response
     * @param array     $args
     */
    public function delete($request, $response, $args): ResponseInterface
    {
        $id = $request->getParam('id');
        $node = Node::find($id);
        if (Node::where('parent_node_id', $id)->exists()) {
            return $response->withJson(['ret' => 0, 'msg' => '此节点有关联的入口节点，请先解除父节点关联再删除']);
        }
        if ($node->sort == 1) {
            Radius::DelNas($node->node_ip);
        }

        if (!$node->delete()) {
            return $response->withJson(
                [
                    'ret' => 0,
                    'msg' => '删除失败'
                ]
            );
        }

        if (Config::getconfig('Telegram.bool.DeleteNode')) {
            Telegram::Send(
                str_replace(
                    '%node_name%',
                    $node->name,
                    Config::getconfig('Telegram.string.DeleteNode')
                )
            );
        }

        return $response->withJson(
            [
                'ret' => 1,
                'msg' => '删除成功'
            ]
        );
    }

    public function copy($request, $response, $args)
    {
        $id = $request->getParam('id');
        $res = Node::query()->find($id)->replicate()->save();
        if (!$res) {
            $rs['ret'] = 0;
            $rs['msg'] = "复制失败";
            return $response->getBody()->write(json_encode($rs));
        }

        $rs['ret'] = 1;
        $rs['msg'] = "复制成功";
        return $response->getBody()->write(json_encode($rs));
    }

    /**
     * @param Request   $request
     * @param Response  $response
     * @param array     $args
     */
    public function ajax($request, $response, $args): ResponseInterface
    {
        //得到排序的方式
        $order        = ($request->getParam('order')[0]['dir']??'')==='desc'?'desc':'asc';
        //得到排序字段的下标
        $order_column = (int)($request->getParam('order')[0]['column']??0);
        //根据排序字段的下标得到排序字段
        $order_field  = $request->getParam('columns')[$order_column]['data']??'id';
        $limit_start  = max(0,(int)$request->getParam('start'));
        $limit_length = (int)$request->getParam('length');
        $limit_length = $limit_length===-1?2000:max(1,min(2000,$limit_length));
        $search       = $request->getParam('search')['value']??'';

        if ($order_field == 'outaddress' || $order_field == 'op') {
            $order_field = 'server';
        }

        if(!in_array($order_field,['id','name','parent_node_id','type','sort','server','node_ip','info','status','traffic_rate','node_group','node_class','node_sort','node_speedlimit','node_bandwidth','node_bandwidth_limit','bandwidthlimit_resetday','node_heartbeat','custom_method','custom_rss','mu_only'],true))$order_field='id';
        $query = Node::query();
        if ($search!=='') {
            $v          = (int) (new DatatablesHelper())->query('select version()')[0]['version()'];
            $like_str   = ($v < 8 ? 'LIKE' : 'LIKE binary');
            $query->where('id', 'LIKE', "%$search%")
                ->orwhere('name', 'LIKE', "%$search%")
                ->orwhere('type', 'LIKE', "%$search%")
                ->orwhere('sort', 'LIKE', "%$search%")
                ->orwhere('server', 'LIKE', "%$search%")
                ->orwhere('node_ip', 'LIKE', "%$search%")
                ->orwhere('info', 'LIKE', "%$search%")
                ->orwhere('status', 'LIKE', "%$search%")
                ->orwhere('traffic_rate', 'LIKE', "%$search%")
                ->orwhere('node_group', 'LIKE', "%$search%")
                ->orwhere('node_class', 'LIKE', "%$search%")
                ->orwhere('node_speedlimit', 'LIKE', "%$search%")
                ->orwhere('node_bandwidth', 'LIKE', "%$search%")
                ->orwhere('node_bandwidth_limit', 'LIKE', "%$search%")
                ->orwhere('bandwidthlimit_resetday', 'LIKE', "%$search%")
                ->orwhere('node_heartbeat', $like_str, "%$search%")
                ->orwhere('custom_method', 'LIKE', "%$search%")
                ->orwhere('custom_rss', 'LIKE', "%$search%")
                ->orwhere('mu_only', 'LIKE', "%$search%");
        }
        $total=Node::count();
        $count_filtered=$search===''?$total:(clone $query)->count();
        $nodes = $query->orderBy($order_field,$order)
            ->skip($limit_start)->limit($limit_length)
            ->get();

        $data = [];
        foreach ($nodes as $node) {
            $tempdata = [];
            $tempdata['op']   = '<a class="btn btn-brand" ' . ($node->sort == 999 ? 'disabled' : 'href="/admin/node/' . $node->id . '/edit"') . '>编辑</a>
                <a class="btn btn-subscription" ' . ($node->sort == 999 ? 'disabled' : 'id="copy_node" value="' . $node->id . '" href="javascript:void(0);" onClick="copy_node(\'' . $node->id . '\')"') . '>复制</a>
                <a class="btn btn-brand-accent" ' . ($node->sort == 999 ? 'disabled' : 'id="delete" value="' . $node->id . '" href="javascript:void(0);" onClick="delete_modal_show(\'' . $node->id . '\')"') . '>删除</a>';
            $target=$this->tcpTarget($node);
            if($target){
                $tempdata['op'].=' <a class="btn btn-brand" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer" title="在 Ping.pe 检测 '.$target.'，仅发送入口地址与端口" href="https://tcp.ping.pe/'.$target.'">多地 TCP</a>';
            }elseif(in_array((int)$node->sort,[16,17],true)){
                $tempdata['op'].=' <small title="此协议无法通过 TCP 测试判定">仅 UDP</small>';
            }
            $tempdata['id']   = $node->id;
            $tempdata['name'] = htmlspecialchars($node->name,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
            $tempdata['type'] = ((bool) $node->type ? '显示' : '隐藏');
            switch ($node->sort) {
                case 0:
                    $sort = 'Shadowsocks';
                    break;
                case 1:
                    $sort = 'Shadowsocks 2022';
                    break;
                case 9:
                    $sort = 'Shadowsocks - 单端口多用户';
                    break;
                case 11:
                    $sort = 'V2Ray 节点';
                    break;
                case 14:
                    $sort = 'Trojan';
                    break;
                case 15:
                    $sort = 'V2ray VLESS 节点';
                    break;
                case 16:
                    $sort = 'Hysteria2';
                    break;
                case 17:
                    $sort = 'Tuic';
                    break;
                case 20:
                    $sort = 'MASQUE';
                    break;
                case 19:
                    $sort = 'NaiveProxy';
                    break;
                case 18:
                    $sort = 'AnyTLS';
                    break;
                default:
                    $sort = '系统保留';
            }
            $tempdata['sort']                       = $sort;
            $tempdata['server']                     = $node->server;
            $tempdata['outaddress']                 = $node->getOutServer();
            $tempdata['node_ip']                    = $node->node_ip;
            $tempdata['info']                       = $node->info;
            $tempdata['status']                     = $node->status;
            $tempdata['traffic_rate']               = $node->traffic_rate;
            $tempdata['node_group']                 = $node->node_group;
            $tempdata['parent_node_id']             = (int) $node->parent_node_id;
            $tempdata['node_class']                 = $node->node_class;
            $tempdata['node_sort']                  = $node->node_sort;
            $tempdata['node_speedlimit']            = $node->node_speedlimit;
            $tempdata['node_bandwidth']             = Tools::flowToGB($node->node_bandwidth);
            $tempdata['node_bandwidth_limit']       = Tools::flowToGB($node->node_bandwidth_limit);
            $tempdata['bandwidthlimit_resetday']    = $node->bandwidthlimit_resetday;
            $tempdata['node_heartbeat']             = date('Y-m-d H:i:s', $node->node_heartbeat);
            $tempdata['custom_method']              = ((bool) $node->custom_method ? '启用' : '关闭');
            $tempdata['custom_rss']                 = ((bool) $node->custom_rss ? '启用' : '关闭');
            $tempdata['mu_only']                    = ($node->mu_only == 1 ? '启用' : '关闭');

            $data[] = $tempdata;
        }
        $info = [
            'draw'            => $request->getParam('draw'), // ajax请求次数，作为标识符
            'recordsTotal'    => $total,
            'recordsFiltered' => $count_filtered,
            'data'            => $data,
        ];

        return $response->withJson($info);
    }
}
