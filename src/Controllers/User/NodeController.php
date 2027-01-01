<?php

namespace App\Controllers\User;

use App\Controllers\UserController;
use App\Services\MetronSetting;
use App\Models\{Node, StreamMedia, User, Relay};
use App\Utils\{
    URL,
    Tools,
    Radius,
    DatatablesHelper
};
use Slim\Http\{
    Request,
    Response
};
use Psr\Http\Message\ResponseInterface;
use App\Metron\Metron;

/**
 *  User NodeController
 */
class NodeController extends UserController
{
    /**
     * @param Request   $request
     * @param Response  $response
     * @param array     $args
     */
    public function node($request, $response, $args): ResponseInterface
    {
        $user        = $this->user;
        $nodes       = Node::where('type', 1)->orderBy('node_class')->orderBy('name')->get();
        $relay_rules = Relay::where('user_id', $this->user->id)->orwhere('user_id', 0)->orderBy('id', 'asc')->get();

        if (!Tools::is_protocol_relay($user)) {
            $relay_rules = [];
        }

        $db = new DatatablesHelper();
        $infoLogs = $db->query('SELECT l.* FROM `ss_node_info` l JOIN (SELECT node_id, MAX(id) id FROM `ss_node_info` WHERE log_time > ' . (time() - 300) . ' GROUP BY node_id) latest ON l.id = latest.id ORDER BY l.id DESC');
        $infoLogs = array_column($infoLogs, null, 'node_id');
        $onlineLogs = $db->query('SELECT l.* FROM `ss_node_online_log` l JOIN (SELECT node_id, MAX(id) id FROM `ss_node_online_log` WHERE log_time > ' . (time() - 300) . ' GROUP BY node_id) latest ON l.id = latest.id ORDER BY l.id DESC');
        $onlineLogs = array_column($onlineLogs, null, 'node_id');

        $showMedia = MetronSetting::get('show_stream_media');
        $streamMap = MetronSetting::get('streaming_media_unlock_multiplexing') ?: [];
        $media = [];
        if ($showMedia) {
            $rows = $db->query('SELECT m.node_id,m.created_at,m.result FROM stream_media m JOIN
                (SELECT MAX(id) id FROM stream_media WHERE created_at > ' . (time()-86460) . ' GROUP BY node_id) a ON a.id=m.id');
            $media = array_column($rows,null,'node_id');
        }
        $maintenance = array_column($db->query('SELECT node_id,maintenance_until FROM ops_node WHERE maintenance_until > '.time()), 'maintenance_until','node_id');
        $probes = array_column($db->query('SELECT node_id,entry_ok FROM ops_node WHERE entry_checked > '.(time()-300)), 'entry_ok','node_id');
        $array_nodes = [];
        $nodes_muport = [];

        foreach ($nodes as $node) {
            if ($user->is_admin == 0 && $node->node_group != $user->node_group && $node->node_group != 0) {
                continue;
            }

            if ($node->sort == 9) {
                $mu_user             = User::where('port', '=', $node->server)->first();
                $mu_user->obfs_param = $this->user->getMuMd5();
                $nodes_muport[]      = ['server' => $node, 'user' => $mu_user];
                continue;
            }

            $array_node               = [];
            $array_node['raw_node']   = $node;
            $array_node['id']         = $node->id;
            $array_node['class']      = $node->node_class;
            $array_node['name']       = $node->name;
            $array_node['sort']       = $node->sort;
            $array_node['info']       = $node->info;
            $array_node['mu_only']    = $node->mu_only;
            $array_node['group']      = $node->node_group;

            $array_node['unlock'] = [];
            $unlock = $media[$streamMap[$node->id] ?? $node->id] ?? $media[$node->id] ?? null;
            if ($unlock) {
                $unlock = (array) $unlock;
                $details = json_decode($unlock['result'],true);
                if (is_array($details)) {
                    $array_node['unlock'] = ['node_name'=>$node->name,'created_at'=>$unlock['created_at'],
                        'unlock_item'=>str_replace(['Originals Only','Oversea Only'],['仅限自制','仅限海外'],$details)];
                }
            }

            if ($node->sort == 13) {
                $server = Tools::ssv2Array($node->server);
                $array_node['server'] = $server['add'];
            } else {
                $array_node['server'] = $node->getServer();
            }

            $regex = $_ENV['flag_regex'];
            $matches = [];
            preg_match($regex, $node->name, $matches);
            if (isset($matches[0])) {
                $array_node['flag'] = $matches[0];
            } else {
                $array_node['flag'] = 'un';
            }

            $array_node['online_user'] = 0;
            $status_node = $node->getStatusSourceNode();
            if (isset($onlineLogs[$status_node->id])) {
                $log = $onlineLogs[$status_node->id];
                if (in_array($status_node->sort, array(0, 7, 8, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20))) {
                    $array_node['online_user'] = $log['online_user'];
                } else {
                    $array_node['online_user'] = -1;
                }
            }

            // check node status
            // 0: new node; -1: offline; 1: online
            $node_heartbeat = $status_node->node_heartbeat + 300;
            $array_node['online'] = -1;
            if (!in_array($status_node->sort, array(0, 1, 7, 8, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20)) || $node_heartbeat == 300) {
                $array_node['online'] = 0;
            } elseif ($node_heartbeat > time()) {
                $array_node['online'] = 1;
            }

            $array_node['latest_load'] = isset($infoLogs[$status_node->id])
                ? round((float) $infoLogs[$status_node->id]['load'] * 100) : -1;
            $array_node['route_label'] = $node->parent_node_id || stripos($node->server, 'relayserver=') !== false
                || preg_match('/中转|转发/u', $node->name) ? '中转' : '直连';
            if (preg_match('/tunnel|[-_ ]tun\\b|隧道/iu',$node->name)) $array_node['route_label']='Tunnel';
            elseif (stripos($node->name,'CDN')!==false) $array_node['route_label']='CDN';
            $array_node['entry_status'] = !$node->parent_node_id ? '' : (!isset($probes[$node->id]) ? '入口未测' :
                ($probes[$node->id] ? 'TCP 可达' : 'TCP 未通'));
            $until=max($maintenance[$node->id]??0,$maintenance[$node->parent_node_id]??0);
            $array_node['maintenance_at']=(int)$until;
            $array_node['maintenance']=$until ? date('m-d H:i',$until) : '';
            $array_node['inherited'] = (int)$node->parent_node_id > 0;
            $array_node['traffic_used'] = (int) Tools::flowToGB($node->node_bandwidth);
            $array_node['traffic_limit'] = (int) Tools::flowToGB($node->node_bandwidth_limit);
            if ($node->node_speedlimit == 0.0) {
                $array_node['bandwidth'] = 0;
            } elseif ($node->node_speedlimit >= 1024.00) {
                $array_node['bandwidth'] = round($node->node_speedlimit / 1024.00, 1) . 'Gbps';
            } else {
                $array_node['bandwidth'] = $node->node_speedlimit . 'Mbps';
            }

            $array_node['traffic_rate'] = $node->traffic_rate;
            $array_node['status']       = $node->status;

            $array_nodes[] = $array_node;
        }

        // 订阅节点筛选(定制)
        $filter = Metron::getNodeFilter(null, $user);

        return $response->write(
            $this->view()
                ->assign('filter', $filter)
                ->assign('nodes', $array_nodes)
                ->assign('nodes_muport', $nodes_muport)
                ->assign('relay_rules', $relay_rules)
                ->assign('tools', new Tools())
                ->assign('user', $user)
                ->registerClass('URL', URL::class)
                ->display('user/node.tpl')
        );
    }

    /**
     * @param Request   $request
     * @param Response  $response
     * @param array     $args
     */
    public function nodeAjax($request, $response, $args): ResponseInterface
    {
        $id           = $args['id'];
        $point_node   = Node::find($id);
        $prefix       = explode(' - ', $point_node->name);
        return $response->write(
            $this->view()
                ->assign('point_node', $point_node)
                ->assign('prefix', $prefix[0])
                ->assign('id', $id)
                ->display('user/nodeajax.tpl')
        );
    }

    /**
     * @param Request   $request
     * @param Response  $response
     * @param array     $args
     */
    public function nodeInfo($request, $response, $args)
    {
        $user          = $this->user;
        $id            = $args['id'];
        $mu            = $request->getQueryParams()['ismu'];
        $relay_rule_id = $request->getQueryParams()['relay_rule'];
        $node          = Node::find($id);
        if ($node == null) {
            return null;
        }

        switch ($node->sort) {
            case 0:
                if ((($user->class >= $node->node_class && ($user->node_group == $node->node_group || $node->node_group == 0)) || $user->is_admin) && ($node->node_bandwidth_limit == 0 || $node->node_bandwidth < $node->node_bandwidth_limit)) {
                    return $this->view()->assign('node', $node)->assign('user', $user)->assign('mu', $mu)->assign('relay_rule_id', $relay_rule_id)->registerClass('URL', URL::class)->display('user/nodeinfo.tpl');
                }
                break;
            case 1:
                if ($user->class >= $node->node_class && ($user->node_group == $node->node_group || $node->node_group == 0)) {
                    $email = $this->user->email;
                    $email = Radius::GetUserName($email);
                    $json_show = 'VPN 信息<br>地址：' . $node->server . '<br>' . '用户名：' . $email . '<br>密码：' . $this->user->passwd . '<br>支持方式：' . $node->method . '<br>备注：' . $node->info;

                    return $this->view()->assign('json_show', $json_show)->display('user/nodeinfovpn.tpl');
                }
                break;
            case 2:
                if ($user->class >= $node->node_class && ($user->node_group == $node->node_group || $node->node_group == 0)) {
                    $email = $this->user->email;
                    $email = Radius::GetUserName($email);
                    $json_show = 'SSH 信息<br>地址：' . $node->server . '<br>' . '用户名：' . $email . '<br>密码：' . $this->user->passwd . '<br>支持方式：' . $node->method . '<br>备注：' . $node->info;

                    return $this->view()->assign('json_show', $json_show)->display('user/nodeinfossh.tpl');
                }
                break;
            case 5:
                if ($user->class >= $node->node_class && ($user->node_group == $node->node_group || $node->node_group == 0)) {
                    $email = $this->user->email;
                    $email = Radius::GetUserName($email);

                    $json_show = 'Anyconnect 信息<br>地址：' . $node->server . '<br>' . '用户名：' . $email . '<br>密码：' . $this->user->passwd . '<br>支持方式：' . $node->method . '<br>备注：' . $node->info;

                    return $this->view()->assign('json_show', $json_show)->display('user/nodeinfoanyconnect.tpl');
                }
                break;
            case 10:
                if ((($user->class >= $node->node_class && ($user->node_group == $node->node_group || $node->node_group == 0)) || $user->is_admin) && ($node->node_bandwidth_limit == 0 || $node->node_bandwidth < $node->node_bandwidth_limit)) {
                    return $this->view()->assign('node', $node)->assign('user', $user)->assign('mu', $mu)->assign('relay_rule_id', $relay_rule_id)->registerClass('URL', URL::class)->display('user/nodeinfo.tpl');
                }
                break;
            case 13:
            case 11:
            case 12:
            case 14:
            case 15:
            case 16:
            case 17:
            case 20:
            case 19:
            case 18:
                if ((($user->class >= $node->node_class && ($user->node_group == $node->node_group || $node->node_group == 0)) || $user->is_admin) && ($node->node_bandwidth_limit == 0 || $node->node_bandwidth < $node->node_bandwidth_limit)) {
                    return $this->view()->assign('node', $node)->assign('user', $user)->assign('mu', $mu)->assign('relay_rule_id', $relay_rule_id)->registerClass('URL', URL::class)->display('user/nodeinfo.tpl');
                }
                break;
            default:
                echo '微笑';
        }
    }
}
