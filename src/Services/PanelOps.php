<?php
namespace App\Services;

use App\Models\User;
use App\Utils\Tools;

class PanelOps
{
    public static function window($day, $now)
    {
        $start = strtotime(date('Y-m-01', $now));
        $at = static function ($base) use ($day) {
            return strtotime('+' . (min($day, (int) date('t', $base)) - 1) . ' days', $base);
        };
        $thisMonth = $at($start);
        return $now >= $thisMonth
            ? [$thisMonth, $at(strtotime('+1 month', $start))]
            : [$at(strtotime('-1 month', $start)), $thisMonth];
    }

    // The caller holds the account lock. Traffic can arrive before the scheduled job.
    public static function roll($db, $row, $now, $planQuota = null)
    {
        $day = strtotime('today', $now);
        $fixed = (int) $row->auto_reset_day;
        $due = $fixed > 0 && strtotime($row->reg_date) < $day && self::window($fixed, $now)[0] === $day;
        $active = $row->enable && strtotime($row->expire_in) > $now
            && (!$row->class || strtotime($row->class_expire) > $now);
        $reset = $active && (int) $row->traffic_reset_at < $day
            && ($due || (!$fixed && $planQuota !== null));
        $q = $db->table('user')->where('id', $row->id);
        if ($reset) {
            $quota = $due ? (int) round($row->auto_reset_bandwidth * 1073741824) : (int) $planQuota;
            $db->table('ops_reset')->insert(['user_id'=>$row->id,'period'=>$day,'recorded'=>$now,
                'reason'=>$due?'fixed':'plan','previous_used'=>$row->u+$row->d,
                'previous_quota'=>$row->transfer_enable,'quota'=>$quota]);
            $q->update(['transfer_enable'=>$quota,'u'=>0,'d'=>0,'last_day_t'=>0,'traffic_reset_at'=>$day,'ops_day'=>$day]);
            return $day;
        }
        if ((int)$row->ops_day < $day) {
            $fields = ['ops_day'=>$day];
            if ($row->ops_day || $planQuota !== null) $fields['last_day_t'] = $row->u + $row->d;
            $q->update($fields);
        }
        return (int)$row->traffic_reset_at;
    }

    public static function rollPlan($user, $quota)
    {
        $db = $user->getConnection();
        $db->transaction(static function () use ($user, $db, $quota) {
            $row = $db->table('user')->where('id',$user->id)->lockForUpdate()->first();
            if ($row && !$row->auto_reset_day) self::roll($db,$row,time(),$quota);
        });
    }

    public static function daily()
    {
        $db = (new User())->getConnection();
        $now = time();
        $day = strtotime('today', $now);
        $last = 0;
        do {
            $last = $db->transaction(static function () use ($db,$last,$day,$now) {
                $rows = $db->table('user')->where('id','>',$last)->orderBy('id')->limit(100)->lockForUpdate()
                    ->get(explode(',',self::FIELDS));
                $end = 0;
                foreach ($rows as $row) {
                    $end = $row->id;
                    if (!$row->ops_day) $row->ops_day = 1;
                    self::roll($db,$row,$now);
                }
                return $end;
            });
        } while ($last);
    }

    const FIELDS = 'id,u,d,reg_date,enable,expire_in,class,class_expire,transfer_enable,auto_reset_day,auto_reset_bandwidth,traffic_reset_at,ops_day';

    public static function rate($db,$node,$value)
    {
        if ((float)$node->traffic_rate === (float)$value) return;
        $db->statement('INSERT IGNORE INTO ops_rate(node_id,since,rate) VALUES(?,0,?)',[$node->id,$node->traffic_rate]);
        $db->statement('INSERT INTO ops_rate (node_id,since,rate) VALUES (?,?,?) ON DUPLICATE KEY UPDATE rate=VALUES(rate)',
            [$node->id,time(),$value]);
    }

    public static function event($db,$id,$action,$fields)
    {
        $db->table('ops_event')->insert(['user_id'=>$id,'event_at'=>time(),'action'=>$action,'details'=>json_encode($fields,JSON_THROW_ON_ERROR)]);
    }

    public static function usage($db,$node,$charges,$raw,$resets,$end,$now,$rawUp=[])
    {
        ksort($charges);
        $values = [];
        foreach ($charges as $id=>[$up,$down]) {
            $bytes = $up + $down;
            $values[] = [$id,$node,$end-$end%3600,$raw[$id],$bytes,$end<$resets[$id]?$bytes:0,$now-$end>120?$bytes:0,$rawUp[$id]??0,$up,isset($rawUp[$id])?$raw[$id]:0];
        }
        foreach (array_chunk($values,250) as $chunk) {
            $db->statement('INSERT INTO ops_hour (user_id,node_id,hour_at,raw_bytes,billed,prior_bytes,late_bytes,raw_up,charged_up,split_raw) VALUES ' .
                implode(',',array_fill(0,count($chunk),'(?,?,?,?,?,?,?,?,?,?)')) .
                ' ON DUPLICATE KEY UPDATE raw_bytes=raw_bytes+VALUES(raw_bytes), billed=billed+VALUES(billed),
                prior_bytes=prior_bytes+VALUES(prior_bytes), late_bytes=late_bytes+VALUES(late_bytes),
                raw_up=raw_up+VALUES(raw_up),charged_up=charged_up+VALUES(charged_up),split_raw=split_raw+VALUES(split_raw)',array_merge(...$chunk));
        }
        $db->statement('INSERT INTO ops_node(node_id,last_report) VALUES(?,?) ON DUPLICATE KEY UPDATE last_report=GREATEST(last_report,VALUES(last_report))',[$node,$now]);
    }

    public static function trafficChart($user,$hours=72)
    {
        $db=$user->getConnection();
        $cut=time()-(in_array($hours,[24,72,168,720],true)?$hours:72)*3600;
        $hour=$cut-$cut%3600+3600;
        $ready=$db->table('ops_kv')->where('name','backfill')->exists();
        if (!$ready) $hour=time()+121;
        return $db->select('SELECT node_id,SUM(amount) AS billed FROM (
            SELECT node_id,SUM(COALESCE(bill_up+bill_down,ROUND(u*CAST(rate AS DECIMAL(18,8)))+ROUND(d*CAST(rate AS DECIMAL(18,8))))) amount
            FROM user_traffic_log WHERE user_id=? AND log_time>? AND log_time<? GROUP BY node_id
            UNION ALL SELECT node_id,SUM(billed) amount FROM ops_hour WHERE user_id=? AND hour_at>=? GROUP BY node_id
            ) a GROUP BY node_id ORDER BY billed DESC',[$user->id,$cut,$hour,$user->id,$hour]);
    }

    public static function cache($db,$key,$ttl,$build)
    {
        if (defined('OPS_TEST')) return $build();
        $row=$db->table('ops_kv')->where('name',$key)->first();
        if ($row && $row->stamp>time()-$ttl) return json_decode($row->payload,true);
        $lock='panel-count-'.substr(sha1($key),0,20);
        $held=(int)$db->select('SELECT GET_LOCK(?,0) held',[$lock])[0]->held;
        if (!$held && $row && $row->stamp>=time()-$ttl-2) return json_decode($row->payload,true);
        try {
        $data=$build();
        $db->statement('INSERT INTO ops_kv(name,stamp,payload) VALUES(?,?,?) ON DUPLICATE KEY UPDATE stamp=VALUES(stamp),payload=VALUES(payload)',
            [$key,time(),json_encode($data,JSON_THROW_ON_ERROR)]);
        return $data;
        } finally {
            if ($held) $db->select('SELECT RELEASE_LOCK(?)',[$lock]);
        }
    }

    public static function online($db,$node)
    {
        $counts=self::cache($db,'alive',5,static function () use ($db) {
            $servers=array_flip(array_column($db->table('ss_node')->get(['node_ip']),'node_ip'));
            $recent=$db->table('alive_ip')->where('datetime','>=',time()-90)->distinct()->get(['userid','ip','nodeid']);
            $ids=[];
            foreach ($recent as $r) {
                $ip=Tools::getRealIp($r->ip);
                if (!isset($servers[$ip])) {
                    $ids[0][$r->userid][$ip]=true;
                    $ids[$r->nodeid][$r->userid][$ip]=true;
                }
            }
            foreach ($ids as $n=>$users) $ids[$n]=array_map('count',$users);
            return $ids;
        });
        return [$counts[0]??[],$counts[$node]??[]];
    }

    public static function sync($db,$id,$users,$request,$response)
    {
        $now=time();
        $version=$request->getHeaderLine('X-Backend-Version');
        if (!preg_match('/^[0-9.]{1,20}$/D',$version)) $version='v2';
        $ack=$request->getHeaderLine('X-List-Applied');
        if (!preg_match('/^[a-f0-9]{64}$/D',$ack)) $ack='';
        $stats=$request->getHeaderLine('X-Traffic-Queue');
        $values=preg_match('/^\d{1,10}(,\d{1,10}){3}$/D',$stats)?explode(',',$stats):[0,0,0,0];
        $values=array_map(static function($n){return min(2147483647,(int)$n);},$values);
        $metric=static function($key,$max) use ($request){
            $v=$request->getHeaderLine($key);
            return ctype_digit($v) && strlen($v)<=18 && (int)$v<=$max ? (int)$v : null;
        };
        $stamp=$metric('X-Node-Time',4294967295);
        $lag=$stamp ? max(-2147483647,min(2147483647,$now-$stamp)) : null;
        $prior=$db->table('ops_node')->where('node_id',$id)->first(['revision']);
        $delta=$request->getHeaderLine('X-List-Sync')==='1';
        $snapshot=[];
        $map=[];
        if ($delta) {
            foreach ($users as $u) {
                if (!isset($u->id) || $u->id<1 || isset($map[$u->id])) {
                    $delta=false;
                    break;
                }
                $snapshot[$u->id]=hash('sha256',json_encode($u,JSON_THROW_ON_ERROR));
                $map[$u->id]=$u;
            }
        }
        $rev=$delta?hash('sha256',json_encode($snapshot)):'';
        $valid=$ack!=='' && $ack===($prior->revision??'');
        $db->statement('INSERT INTO ops_node(node_id,version,polled,pending,oldest,isolated,failures,applied,queue_bytes,latency_ms,clock_gap)
              VALUES (?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE version=VALUES(version),polled=VALUES(polled),
              pending=VALUES(pending),oldest=VALUES(oldest),isolated=VALUES(isolated),failures=VALUES(failures),
              queue_bytes=VALUES(queue_bytes),latency_ms=VALUES(latency_ms),clock_gap=VALUES(clock_gap),
              applied=GREATEST(applied,VALUES(applied))',array_merge([$id,$version,$now],$values,[$valid?$now:0,$request->getHeaderLine('X-Queue-Bytes')==='-1' ? -1 : $metric('X-Queue-Bytes',PHP_INT_MAX),$metric('X-Panel-Ms',2147483647),$lag]));
        if (!$delta) return null;
        // The revision is durable. A missing or stale local delta base triggers a full response.
        $path=dirname(__DIR__,2).'/storage/manager/list-'.(int)$id.'.json';
        $base=$request->getHeaderLine('X-List-Base');
        $prev=null;
        if ($base!=='' && $base===($prior->revision??'') && $base!==$rev) {
            $prev=json_decode((string)@file_get_contents($path),true);
        }
        if ($rev!==($prior->revision??'') || !is_file($path)) {
            $tmp=@tempnam(dirname($path),'list-tmp-');
            if ($tmp!==false) {
                $body=json_encode($snapshot);
                if (@file_put_contents($tmp,$body)!==strlen($body) || !@rename($tmp,$path)) @unlink($tmp);
            }
            if ($rev!==($prior->revision??'')) {
                $db->table('ops_node')->where('node_id',$id)->update(['revision'=>$rev]);
            }
        }
        $targets=$db->table('ops_target')->where('node_id',$id)->where('confirmed',0)->where('changed','>',$now-86400)->get();
        foreach ($targets as $target) {
            $uid=$target->user_id;
            if (!isset($map[$uid])) continue;
            $q=$db->table('ops_target')->where('node_id',$id)->where('user_id',$uid)->where('changed',$target->changed);
            if ($ack!=='' && $ack===$target->sent) {
                $q->where('sent',$ack)->update(['confirmed'=>$now]);
            } elseif ($target->sent!==$rev) {
                $q->whereRaw('EXISTS (SELECT 1 FROM user WHERE id=? AND uuid=?)',[$uid,$map[$uid]->uuid])->update(['sent'=>$rev]);
            }
        }
        $tag='W/"'.$rev.'"';
        $response=$response->withHeader('ETag',$tag)->withHeader('X-List-Revision',$rev)
            ->withHeader('X-Billing-Boundary',(string)strtotime('tomorrow'))->withHeader('Cache-Control','private, no-store');
        if ($base===$rev && $request->getHeaderLine('If-None-Match')===$tag) return $response->withStatus(304);
        if ($base!=='' && $base===($prior->revision??'')) {
            if (is_array($prev) && hash('sha256',json_encode($prev))===$base) {
                $changed=array_values(array_intersect_key($map,array_diff_assoc($snapshot,$prev)));
                $removed=array_map('intval',array_keys(array_diff_key($prev,$snapshot)));
                return $response->withHeader('X-List-Delta','1')->withJson(['ret'=>1,'data'=>compact('base','changed','removed')]);
            }
        }
        return $response->withJson(['ret'=>1,'data'=>$users]);
    }

    public static function trend($user)
    {
        $db=$user->getConnection();
        $today=strtotime('today');
        $series=$raw=$up=$billUp=array_fill(0,30,null);
        $period=null;
        if ((int)$user->auto_reset_day>0) {
            [$start,$next]=self::window((int)$user->auto_reset_day,time());
            $period=['start'=>max($start,(int)strtotime($user->reg_date)),'next'=>$next,
                'expiresFirst'=>strtotime($user->expire_in)<=$next || ($user->class && strtotime($user->class_expire)<=$next),
                'used'=>(int)($user->u+$user->d),'quota'=>(int)$user->transfer_enable];
        }
        $late_bytes=0;
        $first=$today-29*86400;
        $since=$db->table('ops_kv')->where('name','backfill')->value('stamp');
        if ($since) {
            for ($i=0;$i<30;$i++) if ($first+86400*$i>=$since) $series[$i]=$raw[$i]=$up[$i]=$billUp[$i]=0;
        }
        $stats=$db->select('SELECT FLOOR((hour_at-?)/86400) d,SUM(billed) amount,SUM(late_bytes) late,SUM(raw_bytes) raw,SUM(raw_up) up,SUM(charged_up) bup,SUM(split_raw) split_total FROM ops_hour
            WHERE user_id=? AND hour_at>=? AND hour_at<? GROUP BY d',[$first,$user->id,$first,$today+86400]);
        foreach ($stats as $row) {
            $i=(int)$row->d;
            $series[$i]=(int)$row->amount;
            $raw[$i]=(int)$row->raw;
            $up[$i]=$row->raw==$row->split_total ? (int)$row->up : null;
            $billUp[$i]=$row->raw==$row->split_total ? (int)$row->bup : null;
            $late_bytes+=(int)$row->late;
        }
        $last=$db->table('ops_reset')->where('user_id',$user->id)->orderBy('period','desc')->first();
        $month=array_sum(array_slice($series,-(int)date('j')));
        if(date('j')==='31'){
            $month+=(int)$db->table('ops_hour')->where('user_id',$user->id)->where('hour_at','>=',$first-86400)->where('hour_at','<',$first)->sum('billed');
        }
        $sync=$db->select('SELECT COUNT(*) total, SUM(confirmed>0) done, MAX(changed) changed, SUM(o.revision<>\'\' AND o.polled>UNIX_TIMESTAMP()-300) capable FROM ops_target t LEFT JOIN ops_node o ON t.node_id=o.node_id WHERE t.user_id=? AND changed>?',[$user->id,time()-86400])[0];
        return ['expires'=>(int)strtotime($user->class && $user->class_expire<$user->expire_in?$user->class_expire:$user->expire_in),'raw'=>$raw,'up'=>$up,'billUp'=>$billUp,'period'=>$period,'asOf'=>time(),'used'=>(int)($user->u+$user->d),'quota'=>(int)$user->transfer_enable,'today'=>(int)($user->u+$user->d-$user->last_day_t),'series'=>$series,'first'=>$first,'late'=>$late_bytes,'month'=>$month,
            'since'=>$since,'last'=>$last,'sync'=>$sync];
    }
}
