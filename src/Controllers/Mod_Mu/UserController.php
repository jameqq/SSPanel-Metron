<?php

namespace App\Controllers\Mod_Mu;

use App\Controllers\BaseController;
use App\Models\{
    Ip,
    Node,
    User,
    DetectLog,
    TrafficLog,
    NodeOnlineLog
};
use App\Utils\Tools;
use App\Services\PanelOps;
use App\Metron\{Metron, MtAuth};

class UserController extends BaseController
{
    /**
     * User List
     *
     * @param \Slim\Http\Request    $request
     * @param \Slim\Http\Response   $response
     * @param array                 $args
     *
     * @return \Slim\Http\Response
     */
    public function index($request, $response, $args)
    {
        $node_id = $request->getQueryParam('node_id', '0');

        if ($node_id == '0') {
            $node = Node::where('node_ip', $_SERVER['REMOTE_ADDR'])->first();
            $node_id = $node->id;
        } else {
            $node = Node::where('id', '=', $node_id)->first();
            if ($node == null) {
                $res = [
                    'ret' => 0
                ];
                return $this->echoJson($response, $res);
            }
        }
        if ((int)$node->node_heartbeat < time()-10) {
            $node->node_heartbeat = time();
            $node->save();
        }

        // 节点流量耗尽则返回 null
        if (($node->node_bandwidth_limit != 0) && $node->node_bandwidth_limit < $node->node_bandwidth) {
            $users = null;

            $res = [
                'ret' => 1,
                'data' => $users
            ];
            return $this->echoJson($response, $res);
        }

        if (in_array($node->sort, [0, 10]) && $node->mu_only != -1) {
            $mu_port_migration = $_ENV['mu_port_migration'];
            $muPort = Tools::get_MuOutPortArray($node->server);
        } else {
            $mu_port_migration = false;
        }

        /*
         * 1. 请不要把管理员作为单端口承载用户
         * 2. 请不要把真实用户作为单端口承载用户
         */
        $sync = $request->getHeaderLine('X-XrayRP-Sync') === '2';
        $users_raw = User::where(
            static function ($query) use ($node) {
                $query->where(
                    static function ($query1) use ($node) {
                        if ($node->node_group != 0) {
                            if($node->port != 0 && $node->mu_only == 1){
                                $query1->where('class', '>=', $node->node_class)->where('node_group', '=', $node->node_group)->where('is_multi_user', '=', '0');
                            } else {
                                $query1->where('class', '>=', $node->node_class)
                                ->where('node_group', '=', $node->node_group);
                            }
                        } else {
                            if($node->port != 0 && $node->mu_only == 1){
                                $query1->where('class', '>=', $node->node_class)->where('is_multi_user', '=', '0');
                            } else {
                                $query1->where('class', '>=', $node->node_class);
                            }
                        }
                    }
                )->orwhere('is_admin', 1);
            }
        )
            ->where('enable', 1)->where('expire_in', '>', date('Y-m-d H:i:s'))
            ->toBase()->get([
                'id', 'email', 'passwd', 'uuid', 'u', 'd', 'transfer_enable', 'port',
                'method', 'node_speedlimit', 'node_connector', 'protocol', 'protocol_param',
                'obfs', 'obfs_param', 'forbidden_ip', 'forbidden_port', 'disconnect_ip', 'is_multi_user'
            ]);

        $db = $node->getConnection();
        $skip = $alive = $local = [];
        if ($sync) {
            $response = $response->withHeader('X-Traffic-Protocol', '2');
            $db->table('sspanel_uuid_refresh')->where('node_id', $node_id)->where('expires', '>', time())->delete();
            [$alive,$local] = PanelOps::online($db,$node_id);
        } elseif (in_array((int) $node->sort, [11, 14, 15], true)) {
            $pending = $db->table('sspanel_uuid_refresh')->where('node_id', $node_id)->where('expires', '>', time());
            if ($pending->exists()) {
                $skip = $db->transaction(static function () use ($pending) {
                    $ids = array_column((clone $pending)->lockForUpdate()->get(['user_id']), 'user_id');
                    if ($ids) {
                        $pending->whereIn('user_id', $ids)->delete();
                    }
                    return array_flip($ids);
                });
                $response = $response->withHeader('Cache-Control', 'private, no-store');
            }
        }
        $users = [];
        foreach ($users_raw as $user_raw) {
            if (isset($skip[$user_raw->id])) {
                continue;
            }
            if ($user_raw->transfer_enable <= $user_raw->u + $user_raw->d) {
                if ($_ENV['keep_connect'] === true) {
                    // 流量耗尽用户限速至 1Mbps
                    $user_raw->node_speedlimit = 1;
                } else {
                    continue;
                }
            }
            if ($mu_port_migration === true && $user_raw->is_multi_user != 0) {
                // 下发偏移后端口
                if ($muPort['type'] == 0) {
                    if (in_array($user_raw->port, array_keys($muPort['port']))) {
                        $user_raw->port = $muPort['port'][$user_raw->port];
                    }
                } else {
                    $user_raw->port = ($user_raw->port + $muPort['type']);
                }
            }
            // Match User::$casts without hydrating an Eloquent model for every account.
            unset($user_raw->transfer_enable);
            $user_raw->u = (float) $user_raw->u;
            $user_raw->d = (float) $user_raw->d;
            $user_raw->port = (int) $user_raw->port;
            $user_raw->is_multi_user = (int) $user_raw->is_multi_user;
            $user_raw->node_speedlimit = (float) $user_raw->node_speedlimit;
            if ($node->sort == 14) {
                $user_raw->sha224uuid = hash('sha224', $user_raw->uuid);
            }
            if ((int) $node->sort === 1){
                $user_raw->passwd = Tools::ss2022UserKey($user_raw->uuid, $node->method);
            }
            if ($sync) {
                $user_raw->node_iplimit = (int) $user_raw->node_connector;
                $user_raw->alive_ip = $user_raw->node_iplimit > 0 ? ($alive[$user_raw->id] ?? 0) : 0;
                $user_raw->local_alive_ip = $user_raw->node_iplimit > 0 ? ($local[$user_raw->id] ?? 0) : 0;
                unset($user_raw->u, $user_raw->d);
            }
            $users[] = $user_raw;
        }

        if ($users && $node->port != 0 && $node->mu_only == 1) {
            $diffPort = clone $users[count($users) - 1];
            $msg = Metron::node_Config($diffPort, $node);
            array_push($users, $msg);
        }

        $res = [
            'ret' => 1,
            'data' => $users
        ];
        if ($sync) {
            $reply = PanelOps::sync($db,$node_id,$users,$request,$response);
            if ($reply !== null) return $reply;
        }
        return $this->syncJson($request, $response, $res);
    }

    public function addTrafficV2($request, $response, $args)
    {
        $batch = $request->getParsedBody();
        if (is_int($batch['period_end']??null) && $batch['period_end']>time()+120) {
            return $response->withHeader('X-Clock-Skew','1')->withJson(['ret'=>0],422);
        }
        if (!is_array($batch) || !is_string($batch['report_id'] ?? null)
            || !preg_match('/^[a-f0-9]{32}$/D', $batch['report_id'])
            || !is_int($batch['period_start'] ?? null) || !is_int($batch['period_end'] ?? null)
            || $batch['period_start'] <= 0 || $batch['period_start'] > $batch['period_end']
            || $batch['period_end'] > time() + 120 || !is_array($batch['data'] ?? null) || !$batch['data']) {
            return $response->withJson(['ret' => 0], 422);
        }
        foreach ($batch['data'] as $row) {
            if (!is_int($row['user_id'] ?? null) || $row['user_id'] <= 0
                || !is_int($row['u'] ?? null) || !is_int($row['d'] ?? null) || $row['u'] < 0 || $row['d'] < 0) {
                return $response->withJson(['ret' => 0], 422);
            }
        }
        return $this->recordTraffic($request, $response, $batch);
    }

    //   Update Traffic
    public function addTraffic($request, $response, $args)
    {
        return $this->recordTraffic($request, $response, null);
    }

    private function recordTraffic($request, $response, $batch)
    {
        $params = $request->getQueryParams();

        $data = $batch['data'] ?? $request->getParam('data');
        $node_id = $params['node_id'];
        if ($node_id == '0') {
            $node = Node::where('node_ip', $_SERVER['REMOTE_ADDR'])->first();
            $node_id = $node->id;
        }
        $node = Node::find($node_id);

        if ($node == null) {
            $res = [
                'ret' => 0
            ];
            return $this->echoJson($response, $res);
        }

        $db = $node->getConnection();
        $repeat=false;
        $ok = $db->transaction(static function () use ($db, $data, $node, $node_id, $batch, &$repeat) {
            $repeat=false;
            $now = time();
            $end = $batch['period_end'] ?? $now;
            if ($batch !== null) {
                $digest = hash('sha256', json_encode($batch));
                $inserted = $db->affectingStatement('INSERT IGNORE INTO sspanel_traffic_batches
                    (node_id, report_id, digest, period_start, period_end, received_at)
                    VALUES (?, ?, ?, ?, ?, ?)', [$node_id, $batch['report_id'], $digest, $batch['period_start'], $end, $now]);
                if (!$inserted) {
                    $repeat=true;
                    $prior = $db->table('sspanel_traffic_batches')->where('node_id', $node_id)
                        ->where('report_id', $batch['report_id'])->lockForUpdate()->first();
                    return $prior && hash_equals($prior->digest, $digest);
                }
            }
            $resets = [];
            $total = 0;
            $rows = [];
            // Lock accounts in primary-key order even when nodes report them in different orders.
            $charges = [];
            $rate = $node->traffic_rate;
            if ($batch !== null && $end < $now) {
                $rate = $db->table('ops_rate')->where('node_id',$node_id)->where('since','<=',$end)
                    ->orderBy('since','desc')->value('rate') ?? $rate;
            }
            $raw = $rawUp = $expected = [];
            if ($data) {
                $ids = array_unique(array_column($data, 'user_id'));
                $users = $db->table('user')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(explode(',', PanelOps::FIELDS));
                foreach ($users as $user) {
                    $charges[$user->id] = [0, 0];
                    $resets[$user->id] = PanelOps::roll($db,$user,$now);
                    $raw[$user->id] = $rawUp[$user->id] = 0;
                    $expected[$user->id] = $resets[$user->id] > (int)$user->traffic_reset_at ? 0 : $user->u+$user->d;
                }
            }
            foreach ($data as $log) {
                $id = (int) $log['user_id'];
                if (!isset($charges[$id])) {
                    continue;
                }
                $u = $log['u'];
                $d = $log['d'];
                // Keep per-record BIGINT rounding, including half-rate nodes.
                $up = (int) round($u * $rate);
                $down = (int) round($d * $rate);
                $charges[$id][0] += $up;
                $charges[$id][1] += $down;
                $raw[$id] += $u + $d;
                $rawUp[$id] += $u;
                $total += $u + $d;
                $debit = $batch !== null && $end < $resets[$id] ? 0 : $up+$down;
                $expected[$id] += $debit;
                $rows[] = [
                    'user_id' => $id, 'node_id' => $node_id, 'u' => $u, 'd' => $d,
                    'rate' => $rate, 'traffic' => Tools::flowAutoShow($up + $down),
                    'log_time' => $end, 'received_at' => $now,
                    'bill_up'=>$up,'bill_down'=>$down,'charged'=>$debit,
                    'sample_start'=>$batch['period_start']??null,
                    'batch_ref'=>$batch===null?null:hex2bin($batch['report_id'])
                ];
            }
            foreach ($charges as $id => [$up, $down]) {
                // A sample spanning the boundary has no per-second detail. Use its end time.
                if ($batch !== null && $end < $resets[$id]) {
                    continue;
                }
                $priorDay = $end < strtotime('today', $now) ? $up + $down : 0;
                $db->update('UPDATE `user` SET t = GREATEST(t, ?), u = u + ?, d = d + ?, last_day_t = last_day_t + ? WHERE id = ?', [
                    min($end, $now), $up, $down, $priorDay, $id
                ]);
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                TrafficLog::insert($chunk);
            }
            if ($expected) {
                foreach ($db->table('user')->whereIn('id',array_keys($expected))->get(['id','u','d']) as $after) {
                    $diff = ($after->u+$after->d)-$expected[$after->id];
                    if ($diff) PanelOps::event($db,$after->id,'debit_diff',['node'=>$node_id,'difference'=>$diff]);
                }
            }
            PanelOps::usage($db,$node_id,$charges,$raw,$resets,$end,$now,$rawUp);
            if ($total) {
                $db->table('ss_node')->where('id', $node_id)->increment('node_bandwidth', $total);
            }
            if ($batch === null && !$db->table('ss_node_online_log')->where('node_id', $node_id)
                ->where('log_time', '>=', $now - 90)->where('from_alive', 1)->exists()) {
                NodeOnlineLog::insert([
                    'node_id' => $node_id, 'online_user' => count($charges), 'log_time' => $now
                ]);
            }
            return true;
        },3);
        if ($repeat) {
            // A monitoring failure must not change the idempotent acknowledgement.
            try{
                $db->statement('INSERT INTO ops8_reports(node_id,hour_at,duplicates,conflicts) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE duplicates=duplicates+VALUES(duplicates),conflicts=conflicts+VALUES(conflicts)',[$node_id,intdiv(time(),3600)*3600,(int)$ok,(int)!$ok]);
            }catch(\Throwable $e){error_log('ops8 repeat metric unavailable');}
        }
        if (!$ok) {
            return $response->withJson(['ret' => 0], 409);
        }
        if ($batch !== null) {
            $response = $response->withHeader('X-Traffic-Ack', $batch['report_id']);
        }

        $res = [
            'ret' => 1,
            'data' => 'ok',
        ];
        return $this->echoJson($response, $res);
    }

    public function addAliveIp($request, $response, $args)
    {
        $params = $request->getQueryParams();

        $data = $request->getParam('data');
        $node_id = $params['node_id'];
        if ($node_id == '0') {
            $node = Node::where('node_ip', $_SERVER['REMOTE_ADDR'])->first();
            $node_id = $node->id;
        }
        $node = Node::find($node_id);

        if ($node == null) {
            $res = [
                'ret' => 0
            ];
            return $this->echoJson($response, $res);
        }
        $now = time();
        $online = [];
        foreach (array_chunk($data ?? [], 500) as $chunk) {
            $rows = [];
            foreach ($chunk as $log) {
                $online[(int) $log['user_id']] = true;
                $rows[] = [
                    'userid' => $log['user_id'], 'nodeid' => $node_id,
                    'ip' => $log['ip'], 'datetime' => $now
                ];
            }
            Ip::insert($rows);
        }
        NodeOnlineLog::insert([
            'node_id' => $node_id, 'online_user' => count($online), 'log_time' => $now, 'from_alive' => 1
        ]);

        $res = [
            'ret' => 1,
            'data' => 'ok',
        ];
        return $this->echoJson($response, $res);
    }

    public function addDetectLog($request, $response, $args)
    {
        $params = $request->getQueryParams();

        $data = $request->getParam('data');
        $node_id = $params['node_id'];
        if ($node_id == '0') {
            $node = Node::where('node_ip', $_SERVER['REMOTE_ADDR'])->first();
            $node_id = $node->id;
        }
        $node = Node::find($node_id);

        if ($node == null) {
            $res = [
                'ret' => 0
            ];
            return $this->echoJson($response, $res);
        }

        if (count($data) > 0) {
            foreach ($data as $log) {
                $list_id = $log['list_id'];
                $user_id = $log['user_id'];

                // log
                $detect_log = new DetectLog();
                $detect_log->user_id = $user_id;
                $detect_log->list_id = $list_id;
                $detect_log->node_id = $node_id;
                $detect_log->datetime = time();
                $detect_log->save();
            }
        }

        $res = [
            'ret' => 1,
            'data' => 'ok',
        ];
        return $this->echoJson($response, $res);
    }
}
