<?php

namespace App\Models;

/**
 * Node Model
 *
 * @property-read   int     $id         id
 * @property        string  $name       Display name
 * @property        int     $type       If node display @todo Correct column name and type
 * @property        string  $server     Domain
 * @property        string  $method     Crypt method @deprecated
 * @property        string  $info       Infomation
 * @property        string  $status     Status description
 * @property        int     $sort       Node type @todo Correct column name to `type`
 * @property        int     $custom_method  Customs node crypt @deprecated
 * @property        float   $traffic_rate   Node traffic rate
 * @todo More property
 * @property        bool    $online     If node is online
 * @property        bool    $gfw_block  If node is blocked by GFW
 */

use App\Services\Config;
use App\Utils\{Tools, URL};

class Node extends Model
{
    protected $connection = 'default';

    protected $table = 'ss_node';
    protected $hidden = ['custom_config'];

    protected $casts = [
        'node_speedlimit' => 'float',
        'traffic_rate'    => 'float',
        'mu_only'         => 'int',
        'sort'            => 'int',
        'parent_node_id'  => 'int',
    ];

    public function setParentNode($parentId): ?string
    {
        if (!is_scalar($parentId) || !ctype_digit((string) $parentId)) {
            return '请选择有效的父节点';
        }
        $parentId = (int) $parentId;
        if ($parentId > 0) {
            if ($parentId === (int) $this->id) {
                return '不能选择自身作为父节点';
            }
            $parent = self::find($parentId);
            if ($parent === null || (int) $parent->parent_node_id !== 0) {
                return '父节点不存在或已继承其他节点，请选择主节点';
            }
            if ($this->id && self::where('parent_node_id', $this->id)->exists()) {
                return '此节点已有入口节点，请先解除入口节点的关联';
            }
        }
        $this->parent_node_id = $parentId;
        return null;
    }

    public function getStatusSourceNode(): self
    {
        $parentId = (int) $this->parent_node_id;
        if ($parentId === 0 || $parentId === (int) $this->id) {
            return $this;
        }
        static $parents = null;
        if ($parents === null) {
            $parents = self::where('parent_node_id', 0)
                ->get(['id', 'sort', 'node_heartbeat', 'parent_node_id'])->keyBy('id');
        }
        return $parents->get($parentId, $this);
    }

    public function getLastNodeInfoLog()
    {
        $id = $this->attributes['id'];
        $log = NodeInfoLog::where('node_id', $id)->orderBy('id', 'desc')->first();
        if ($log == null) {
            return null;
        }
        return $log;
    }

    public function getNodeUptime()
    {
        $log = $this->getLastNodeInfoLog();
        if ($log == null) {
            return '暂无数据';
        }
        return Tools::secondsToTime((int) $log->uptime);
    }

    public function getNodeUpRate()
    {
        $id = $this->attributes['id'];
        $log = NodeOnlineLog::where('node_id', $id)->where('log_time', '>=', time() - 86400)->count();

        return $log / 1440;
    }

    public function getNodeLoad()
    {
        $id = $this->attributes['id'];
        $log = NodeInfoLog::where('node_id', $id)->orderBy(
            'id',
            'desc'
        )->whereRaw('`log_time`%1800<60')->limit(48)->get();
        return $log;
    }

    public function getNodeAlive()
    {
        $id = $this->attributes['id'];
        $log = NodeOnlineLog::where('node_id', $id)->orderBy(
            'id',
            'desc'
        )->whereRaw('`log_time`%1800<60')->limit(48)->get();
        return $log;
    }

    public function getOnlineUserCount()
    {
        $id = $this->getStatusSourceNode()->id;
        static $counts = [];
        if (array_key_exists($id, $counts)) {
            return $counts[$id];
        }
        $log = NodeOnlineLog::where('node_id', $id)->where('log_time', '>', time() - 300)->orderBy(
            'id',
            'desc'
        )->first();
        if ($log == null) {
            return $counts[$id] = 0;
        }
        return $counts[$id] = $log->online_user;
    }

    public function getSpeedtest()
    {
        $id = $this->attributes['id'];
        $log = Speedtest::where('nodeid', $id)->orderBy('datetime', 'desc')->first();
        if ($log == null) {
            return '暂无数据';
        }

        return '电信延迟：' . $log->telecomping . ' 下载：' . $log->telecomeupload . ' 上传：' . $log->telecomedownload . '<br>
		联通延迟：' . $log->unicomping . ' 下载：' . $log->unicomupload . ' 上传：' . $log->unicomdownload . '<br>
		移动延迟：' . $log->cmccping . ' 下载：' . $log->cmccupload . ' 上传：' . $log->cmccdownload . '<br>定时测试，仅供参考';
    }

    public function getSpeedtestResult()
    {
        $id = $this->attributes['id'];
        $log = Speedtest::where('nodeid', $id)->orderBy('id', 'desc')->limit(48)->get();
        if ($log == null) {
            return '暂无数据';
        }

        return $log;
    }

    public function getTrafficFromLogs()
    {
        $id = $this->attributes['id'];

        $traffic = TrafficLog::where('node_id', $id)->sum('u') + TrafficLog::where('node_id', $id)->sum('d');

        if ($traffic == 0) {
            return '暂无数据';
        }

        return Tools::flowAutoShow($traffic);
    }

    public function isNodeOnline()
    {
        $source = $this->getStatusSourceNode();
        if ($source !== $this) {
            return $source->isNodeOnline();
        }
        $delay = 300;
        if ($this->node_heartbeat === 0) {
            return false;
        }

        $nodeSort = [1, 2, 5, 9, 999];
        if (in_array($this->sort, $nodeSort)) {
            return null;
        }

        return ($this->node_heartbeat > time() - $delay);
    }

    public function isNodeTrafficOut()
    {
        $node_bandwidth = $this->attributes['node_bandwidth'];
        $node_bandwidth_limit = $this->attributes['node_bandwidth_limit'];

        return !($node_bandwidth_limit == 0 || $node_bandwidth < $node_bandwidth_limit);
    }

    public function isNodeAccessable()
    {
        return $this->isNodeTrafficOut() == false && $this->isNodeOnline() == true;
    }

    public function changeNodeIp($server_name)
    {
        $ip = gethostbyname($server_name);
        if ($ip == '') {
            return false;
        }
        $this->attributes['node_ip'] = $ip;
        return true;
    }

    public function getNodeIp()
    {
        $node_ip_str = $this->attributes['node_ip'];
        $node_ip_array = explode(',', $node_ip_str);
        return $node_ip_array[0];
    }

    /**
     * 获取出口地址
     */
    public function getOutServer(): string
    {
        return explode(';', $this->server)[0];
    }

    /**
     * 获取入口地址
     */
    public function getServer(): string
    {
        $out = '';
        $explode = explode(';', $this->attributes['server']);
        if (in_array($this->attributes['sort'], [0, 10])) {
            if (isset($explode[1]) && stripos($explode[1], 'server=') !== false) {
                $out = URL::parse_args($explode[1])['server'];
            }
        }
        return ($out != '' ? $out : $explode[0]);
    }

    /**
     * 获取偏移后的端口
     *
     * @param mixed $port
     */
    public function getOffsetPort($port)
    {
        return Tools::OutPort($this->attributes['server'], $this->attributes['name'], $port)['port'];
    }

    /**
     * 获取 SS/SSR 节点
     *
     * @param User $user
     * @param int  $mu_port
     * @param int  $relay_rule_id
     * @param int  $is_ss
     * @param bool $emoji
     */
    public function getItem(User $user, int $mu_port = 0, int $relay_rule_id = 0, int $is_ss = 0, bool $emoji = false):? array
    {
        $relay_rule = Relay::where('id', $relay_rule_id)
            ->where(
                static function ($query) use ($user) {
                    $query->Where('user_id', '=', $user->id)
                        ->orWhere('user_id', '=', 0);
                }
            )
            ->orderBy('priority', 'DESC')
            ->orderBy('id')
            ->first();
        $node_name = $this->name;
        if ($relay_rule != null) {
            $node_name .= ' - ' . $relay_rule->dist_node()->name;
        }
        if ($mu_port != 0) {
            $mu_user = User::where('port', '=', $mu_port)->where('is_multi_user', '<>', 0)->first();
            if ($mu_user == null) {
                return null;
            }
            // 如果混淆和协议均为SS原生且为单端口的，即判断为AEAD单端口类型，密码配置为用户自身密码
            if ($mu_user->obfs == "plain" && $mu_user->protocol == "origin"){
                $mu_user->passwd = $user->passwd;
                $mu_user->obfs_param     = "";
                $mu_user->protocol_param = "";
            }else{
                $mu_user->obfs_param = $user->getMuMd5();
                $mu_user->protocol_param = $user->id . ':' . $user->passwd;
            }
            $user = $mu_user;
            $node_name .= ($_ENV['disable_sub_mu_port'] ? '' : ' - ' . $mu_port . ' 单端口');
        }
        if ($is_ss) {
            if (!URL::SSCanConnect($user)) {
                return null;
            }
            $user = URL::getSSConnectInfo($user);
            $return_array['type'] = 'ss';
        } else {
            if (!URL::SSRCanConnect($user)) {
                return null;
            }
            $user = URL::getSSRConnectInfo($user);
            $return_array['type'] = 'ssr';
        }
        if ($this->port != 0 && $this->mu_only == 1) {
            $return_array['address'] = $this->getServer();
            $return_array['port'] = $this->port;
            $return_array['protocol'] = $this->protocol;
            $return_array['protocol_param'] = $user->protocol_param;
            $return_array['obfs'] = $this->obfs;
            $return_array['obfs_param'] = $user->obfs_param;
            $return_array['passwd'] = $this->passwd;
            $return_array['method'] = $this->method;
            $return_array['remark'] = $node_name;
            $return_array['class']  = $this->node_class;
            $return_array['group']  = $_ENV['appName'];
            $return_array['ratio']  = ($relay_rule != null ? $this->traffic_rate + $relay_rule->dist_node()->traffic_rate : $this->traffic_rate);
        } else {
            $return_array['address']        = $this->getServer();
            $return_array['port']           = $user->port;
            $return_array['protocol']       = $user->protocol;
            $return_array['protocol_param'] = $user->protocol_param;
            $return_array['obfs']           = $user->obfs;
            $return_array['obfs_param']     = $user->obfs_param;
            if ($mu_port != 0 && strpos($this->server, ';') !== false) {
                $node_tmp             = Tools::OutPort($this->server, $this->name, $mu_port);
                $return_array['port'] = $node_tmp['port'];
                $node_name            = $node_tmp['name'];
            }
            $return_array['passwd'] = $user->passwd;
            $return_array['method'] = $user->method;
            $return_array['remark'] = ($emoji ? Tools::addEmoji($node_name) : $node_name);
            $return_array['class']  = $this->node_class;
            $return_array['group']  = $_ENV['appName'];
            $return_array['ratio']  = ($relay_rule != null ? $this->traffic_rate + $relay_rule->dist_node()->traffic_rate : $this->traffic_rate);
        }
        return $return_array;
    }

    /**
     * 获取 V2Ray 节点
     *
     * @param User $user
     * @param int  $mu_port
     * @param int  $relay_rule_id
     * @param int  $is_ss
     * @param bool $emoji
     */
    public function getV2RayItem(User $user, int $mu_port = 0, int $relay_rule_id = 0, int $is_ss = 0, bool $emoji = false): array
    {
        $item           = Tools::v2Array($this->server);
        $item['type']   = $this->sort == 15 ? 'vless' : 'vmess';
        $item['remark'] = ($emoji ? Tools::addEmoji($this->name) : $this->name);
        $item['id']     = $user->getUuid();
        $item['class']  = $this->node_class;
        if ($item['type'] === 'vless') {
            $v = \App\Utils\AppURI::normalizeItem($item);
            $report = \App\Utils\RealityCapability::resolve($this, $v);
            $item['_reality_hybrid'] = $report['required'] ?? true;
            if (($report['transport'] ?? null) === $v['net'] && !$report['vision'] && $v['flow'] === 'xtls-rprx-vision') {
                $item['_inactive_vision'] = true;
            }
        }

        return $item;
    }

    public function getSS2022Item(User $user)
    {
        // Multi-user identity headers are only defined for the AES variants.
        if ($this->method === '2022-blake3-chacha20-poly1305') return null;
        $server = explode(';', $this->server);
        $item = [
            'id' => $this->id,
            'remark' => $this->name,
            'type' => 'ss',
            'address' => $server[2],
            'port' => (int) $server[3],
            'passwd' => base64_encode(substr(md5($this->id), 0, $this->method === '2022-blake3-aes-128-gcm' ? 16 : 32))
                . ':' . Tools::ss2022UserKey($user->getUuid(), $this->method),
            'method' => $this->method
        ];

        return $item;
    }

    /**
     * 获取 V2RayPlugin | obfs 节点
     *
     * @param User $user 用户
     * @param int  $mu_port
     * @param int  $relay_rule_id
     * @param int  $is_ss
     * @param bool $emoji
     *
     * @return array|null
     */
    public function getV2RayPluginItem(User $user, int $mu_port = 0, int $relay_rule_id = 0, int $is_ss = 0, bool $emoji = false)
    {
        $return_array = Tools::ssv2Array($this->server);
        // 非 AEAD 加密无法使用
        if ($return_array['net'] != 'obfs' && !in_array($user->method, Config::getSupportParam('ss_aead_method'))) {
            return null;
        }
        $return_array['remark']         = ($emoji ? Tools::addEmoji($this->name) : $this->name);
        $return_array['address']        = $return_array['add'];
        $return_array['method']         = $user->method;
        $return_array['passwd']         = $user->passwd;
        $return_array['protocol']       = 'origin';
        $return_array['protocol_param'] = '';
        if ($return_array['net'] == 'obfs') {
            $return_array['obfs_param'] = $user->getMuMd5();
        } else {
            $return_array['obfs'] = 'v2ray';
            if ($return_array['tls'] == 'tls' && $return_array['net'] == 'ws') {
                $return_array['obfs_param'] = ('mode=ws;security=tls;path=' . $return_array['path'] .
                    ';host=' . $return_array['host']);
            } else {
                $return_array['obfs_param'] = ('mode=ws;security=none;path=' . $return_array['path'] .
                    ';host=' . $return_array['host']);
            }
            $return_array['path'] = ($return_array['path'] . '?redirect=' . $user->getMuMd5());
        }
        $return_array['class'] = $this->node_class;
        $return_array['group'] = $_ENV['appName'];
        $return_array['type'] = 'ss';
        $return_array['ratio'] = $this->traffic_rate;

        return $return_array;
    }

    /**
     * Trojan 节点
     *
     * @param User $user 用户
     * @param int  $mu_port
     * @param int  $relay_rule_id
     * @param int  $is_ss
     * @param bool $emoji
     */
    public function getTrojanItem(User $user, int $mu_port = 0, int $relay_rule_id = 0, int $is_ss = 0, bool $emoji = false): array
    {
        $server = explode(';', $this->server);
        $opt    = [];
        if (isset($server[1])) {
            $opt = URL::parse_args($server[1]);
        }
        $item['remark']   = ($emoji ? Tools::addEmoji($this->name) : $this->name);
        $item['type']     = 'trojan';
        $item['address']  = $server[0];
        $item['port']     = (isset($opt['port']) ? (int) $opt['port'] : 443);
        $item['passwd']   = $user->getUuid();
        $item['host']     = $item['address'];
        if (!empty($opt['relayserver'])) $item['address']=$opt['relayserver'];
        if (!empty($opt['outside_port'])) $item['port']=(int)$opt['outside_port'];
        $item['ech']=$opt['ech']??'';
        $item['sni'] = $opt['sni'] ?? $opt['host'] ?? $server[0];
        $item['insecure'] = filter_var($opt['insecure'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $item['alpn'] = isset($opt['alpn']) ? explode(',', $opt['alpn']) : [];
        $item['path'] = $opt['path'] ?? '';
        $item['fp'] = $opt['fp'] ?? $opt['fingerprint'] ?? 'chrome';
        $item['net']	  = (isset($opt['grpc']) ? 'grpc' : ($opt['type'] ?? $opt['net'] ?? 'tcp'));
        $item['servicename'] = (isset($opt['servicename']) ? $opt['servicename'] :'');
        $item['flow']	  = (isset($opt['flow']) ? $opt['flow'] :'');
        $xtls			= (isset($opt['enable_xtls']) ? $opt['enable_xtls'] :'');
        if($xtls == 'true'){
            $item['tls'] =  'xtls';
        }else {
            $item['tls'] =  'tls';
        }
        if (isset($opt['host'])) {
            $item['host'] = $opt['host'];
        }
        return $item;
    }

    public function getHysteria2Item(User $user, bool $emoji = false): array
    {
        $server = explode(';', $this->server);
        $opt = isset($server[1]) ? URL::parse_args($server[1]) : [];
        $ports=$opt['mport']??$opt['ports']??'';
        $status='';
        if (isset($opt['port_hop_enable'])) {
            $ports=str_replace([':', ' '],['-',''],$ports);
            if ($opt['port_hop_enable']!=='1') {
                $ports='';
            } else {
                $hop=\App\Utils\RealityCapability::read((int)$this->id)['hop']??[];
                if (empty($hop['ready']) || $hop['ports']!==$ports || $hop['port']!==(int)($opt['port']??443)
                    || !empty($opt['relayserver']) || !empty($opt['outside_port'])) {
                    $status=isset($hop['ready'])?'跳跃未生效，使用单端口':'等待跳跃上报，使用单端口';
                    $ports='';
                } else {
                    $status='跳跃已生效';
                }
            }
        }
        return [
            'remark' => ($emoji ? Tools::addEmoji($this->name) : $this->name),
            'type' => 'hysteria2',
            'address' => !empty($opt['relayserver']) ? $opt['relayserver'] : $server[0],
            'port' => (int) (!empty($opt['outside_port']) ? $opt['outside_port'] : ($opt['port'] ?? 443)),
            'passwd' => $user->getUuid(),
            'sni' => isset($opt['sni']) ? $opt['sni'] : $server[0],
            'alpn' => isset($opt['alpn']) ? explode(',', $opt['alpn']) : ['h3'],
            'insecure' => filter_var($opt['insecure'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'obfs' => isset($opt['obfs']) ? $opt['obfs'] : '',
            'obfs_password' => isset($opt['obfs_password']) ? $opt['obfs_password'] : '',
            'mport' => $ports,
            '_hop_status' => $status,
            'hop_interval' => $ports!=='' ? (int) ($opt['hop_interval'] ?? 0) : 0,
            'up_mbps' => isset($opt['upmbps']) ? (int) $opt['upmbps'] : 50,
            'down_mbps' => isset($opt['downmbps']) ? (int) $opt['downmbps'] : 200,
            'ech' => isset($opt['ech']) ? $opt['ech'] : '',
        ];
    }

    public function getTuicItem(User $user, bool $emoji = false): array
    {
        $server = explode(';', $this->server);
        $opt = isset($server[1]) ? URL::parse_args($server[1]) : [];
        return [
            'remark' => ($emoji ? Tools::addEmoji($this->name) : $this->name),
            'type' => 'tuic',
            'address' => !empty($opt['relayserver']) ? $opt['relayserver'] : $server[0],
            'port' => (int) (!empty($opt['outside_port']) ? $opt['outside_port'] : ($opt['port'] ?? 443)),
            'id' => $user->getUuid(),
            'passwd' => $user->passwd,
            'sni' => isset($opt['sni']) ? $opt['sni'] : $server[0],
            'alpn' => isset($opt['alpn']) ? explode(',', $opt['alpn']) : ['h3'],
            'insecure' => filter_var($opt['insecure'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'congestion_control' => isset($opt['congestion_control']) ? $opt['congestion_control'] : 'bbr',
            'udp_relay_mode' => isset($opt['udp_relay_mode']) ? $opt['udp_relay_mode'] : 'native',
            'zero_rtt_handshake' => filter_var($opt['zero_rtt_handshake'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'ech' => isset($opt['ech']) ? $opt['ech'] : '',
        ];
    }

    public function getMasqueItem(User $user, bool $emoji = false): array
    {
        $parts = explode(';', $this->server, 2);
        $opts = URL::parse_args($parts[1] ?? '');
        $uuid = $user->getUuid();
        if (!$uuid || empty($opts['port']) || empty($opts['sni']) || !in_array($opts['version'] ?? '3', ['2','3'], true)) return [];
        return [
            'type'=>'masque', 'remark'=>$emoji ? Tools::addEmoji($this->name) : $this->name,
            'address'=>$opts['relayserver'] ?? $parts[0], 'port'=>(int)($opts['outside_port'] ?? $opts['port']),
            'sni'=>$opts['sni'], 'version'=>(int)($opts['version'] ?? 3),
            'username'=>substr(hash_hmac('sha256','metron/masque/name',$uuid),0,24),
            'passwd'=>hash_hmac('sha256','metron/masque/password',$uuid),
        ];
    }

    public function getNaiveItem(User $user, bool $emoji = false): array
    {
        return $this->getNaiveItems($user, $emoji)[0];
    }

    public function getNaiveItems(User $user, bool $emoji = false): array
    {
        $parts = explode(';', $this->server, 2);
        $opt = URL::parse_args($parts[1] ?? '');
        $uuid = $user->getUuid();
        $mode = $opt['transport'] ?? 'h2';
        $item = [
            'type' => 'naive',
            'remark' => ($emoji ? Tools::addEmoji($this->name) : $this->name),
            'address' => $opt['relayserver'] ?? $parts[0],
            'port' => (int) ($opt['outside_port'] ?? $opt['port'] ?? 443),
            'sni' => $opt['sni'] ?? $parts[0],
            'username' => substr(hash_hmac('sha256', 'metron/naive/name', $uuid), 0, 24),
            'passwd' => hash_hmac('sha256', 'metron/naive/password', $uuid),
            'tls' => 'tls', 'insecure' => false,
        ];
        $items = [];
        foreach ($mode === 'dual' ? ['h2', 'h3'] : [$mode] as $transport) {
            $line = $item;
            if ($mode === 'dual') $line['remark'] .= '-' . strtoupper($transport);
            $line['alpn'] = [$transport];
            $line['protocol'] = $transport === 'h3' ? 'quic' : 'https';
            $items[] = $line;
        }
        return $items;
    }

    public function getAnyTlsItem(User $user, bool $emoji = false): array
    {
        $server = explode(';', $this->server);
        $opt = isset($server[1]) ? URL::parse_args($server[1]) : [];
        return [
            'remark' => ($emoji ? Tools::addEmoji($this->name) : $this->name),
            'type' => 'anytls',
            'address' => !empty($opt['relayserver']) ? $opt['relayserver'] : $server[0],
            'port' => (int) (!empty($opt['outside_port']) ? $opt['outside_port'] : ($opt['port'] ?? 443)),
            'passwd' => $user->getUuid(),
            'sni' => isset($opt['sni']) ? $opt['sni'] : $server[0],
            'alpn' => isset($opt['alpn']) ? explode(',', $opt['alpn']) : ['h2', 'http/1.1'],
            'insecure' => filter_var($opt['insecure'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'ech' => isset($opt['ech']) ? $opt['ech'] : '',
        ];
    }
}
