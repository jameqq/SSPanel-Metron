<?php
namespace App\Services;

final class OpsReview
{
    public static function read($m,$req)
    {
        $uid=max(0,(int)$req->getQueryParam('uid'));
        $node=max(0,(int)$req->getQueryParam('node'));
        $from=time()-86400;
        $where=' WHERE hour_at>=?';
        $args=[(int)(time()/3600)*3600-23*3600];
        if($uid){$where.=' AND user_id=?';$args[]=$uid;}
        if($node){$where.=' AND node_id=?';$args[]=$node;}
        $data=[];
        if($uid){
            $data['最近 24 个整点时段 · 按采集时间核对']=$m->rows("SELECT COUNT(DISTINCT node_id) 节点数,COALESCE(SUM(raw_bytes),0) 原始,COALESCE(SUM(billed),0) 计费,COALESCE(SUM(prior_bytes),0) 未扣,COALESCE(SUM(billed-prior_bytes),0) 实扣,COALESCE(SUM(late_bytes),0) 补报 FROM ops_hour $where",$args);
        }
        $data['本小时及之前 23 个整点时段 · 用量前 30 项']=$m->rows("SELECT user_id 用户,node_id 节点,SUM(raw_bytes) 原始,SUM(billed) 计费,SUM(billed-prior_bytes) 实扣,SUM(prior_bytes) 未扣,SUM(late_bytes) 补报 FROM ops_hour $where GROUP BY user_id,node_id ORDER BY SUM(billed) DESC LIMIT 30",$args);
        if($uid||$node){
            $data['逐小时分节点 · 实扣最高的 30 项，综合倍率按计费除以原始计算']=$m->rows("SELECT hour_at 开始时间,node_id 节点,user_id 用户,SUM(raw_bytes) 原始,ROUND(SUM(billed)/NULLIF(SUM(raw_bytes),0),4) 综合倍率,SUM(billed) 计费,SUM(prior_bytes) 未扣,SUM(billed-prior_bytes) 实扣,SUM(late_bytes) 补报 FROM ops_hour $where GROUP BY hour_at,node_id,user_id ORDER BY SUM(billed-prior_bytes) DESC,hour_at DESC LIMIT 30",$args);
        }
        if($uid){
            $data['用户 #'.$uid.' · 24 小时内最近 50 笔']=$m->rows('SELECT node_id 节点,log_time 发生于,received_at 上报于,IF(sample_start>0 AND DATE(FROM_UNIXTIME(sample_start))<>DATE(FROM_UNIXTIME(log_time)),1,0) 跨日,u+d 原始,rate 倍率,bill_up+bill_down 计费,charged 实扣,HEX(batch_ref) 批次 FROM user_traffic_log WHERE user_id=? AND log_time>=? '.($node?' AND node_id=?':'').' ORDER BY log_time DESC LIMIT 50',$node?[$uid,$from,$node]:[$uid,$from]);
            $data['逐小时扣量 · 补报可能与未扣重叠']=$m->rows("SELECT hour_at 开始时间,SUM(raw_bytes) 原始,SUM(billed) 计费,SUM(prior_bytes) 重置前未扣,SUM(billed-prior_bytes) 实扣,SUM(late_bytes) 补报 FROM ops_hour $where GROUP BY hour_at ORDER BY hour_at DESC",$args);
            $data['账户重置记录 · 最近 12 次']=$m->rows("SELECT period 周期时间,recorded 执行时间,CASE reason WHEN 'fixed' THEN '固定日' WHEN 'plan' THEN '套餐周期' ELSE reason END 来源,previous_used 重置前流量,previous_quota 原套餐流量,quota 新套餐流量 FROM ops_reset WHERE user_id=? ORDER BY period DESC LIMIT 12",[$uid]);
            $data['账号与等级']=$m->rows("SELECT id 用户,UNIX_TIMESTAMP(expire_in) 账号过期时间,UNIX_TIMESTAMP(class_expire) 等级过期时间,auto_reset_day 固定日,u+d 本期流量,transfer_enable 套餐流量 FROM user WHERE id=?",[$uid]);
            $data['订阅配置同步 · 最近 24 小时']=$m->rows('SELECT node_id 节点,changed 变更时间,confirmed 确认时间 FROM ops_target WHERE user_id=? AND changed>? ORDER BY confirmed LIMIT 100',[$uid,$from]);
            $data['操作记录']=$m->rows('SELECT event_at 时间,action 操作 FROM ops_event WHERE user_id=? ORDER BY event_at DESC LIMIT 15',[$uid]);
            $data['最近登录 · 按来源分组']=$m->rows('SELECT LEFT(SHA2(ip,256),8) 来源标识,MAX(datetime) 最近时间,COUNT(*) 次数 FROM login_ip WHERE userid=? AND datetime>=? GROUP BY ip ORDER BY MAX(datetime) DESC LIMIT 10',[$uid,$from]);
        }
        $data['上报队列 · 未知积压显示 -1']=$m->rows("SELECT node_id 节点,version 版本,polled 拉取时间,applied 确认时间,last_report 上报于,pending 待上报,IF(pending>0 AND oldest>0,GREATEST(0,UNIX_TIMESTAMP()-oldest),0) 积压秒,isolated 隔离,failures 失败次数,queue_bytes 积压字节,clock_gap 时差秒,latency_ms 请求毫秒 FROM ops_node WHERE ".($node?'node_id=?':'pending>0 OR isolated>0 OR queue_bytes>0 OR ABS(clock_gap)>=120')." ORDER BY isolated DESC,pending DESC LIMIT 40",$node?[$node]:[]);
        $data['重复与冲突 · 按收到时间汇总']=$m->rows("SELECT node_id 节点,SUM(duplicates) 已去重,SUM(conflicts) 批次冲突 FROM ops8_reports WHERE hour_at>=? ".($node?'AND node_id=?':'')." GROUP BY node_id ORDER BY SUM(conflicts) DESC LIMIT 40",$node?[$args[0],$node]:[$args[0]]);
        if(!$uid&&!$node){
            $data['单小时实扣超过当前套餐 · 仅提示核查，不自动改账']=$m->rows("SELECT o.user_id 用户,o.hour_at 开始时间,SUM(o.billed-o.prior_bytes) 实扣,SUM(o.late_bytes) 补报,u.transfer_enable 套餐流量 FROM ops_hour o JOIN user u ON u.id=o.user_id WHERE o.hour_at>=? AND u.transfer_enable>0 GROUP BY o.user_id,o.hour_at,u.transfer_enable HAVING SUM(o.billed-o.prior_bytes)>u.transfer_enable ORDER BY o.hour_at DESC LIMIT 20",[$args[0]]);
            $map=[];
            foreach($m->rows('SELECT i.host,i.nodes FROM bm_instance i JOIN bm_host h ON h.id=i.host AND i.seen=h.seen WHERE h.revoked=0 AND i.safe=1') as $instance){
                foreach(json_decode($instance->nodes,true) as $id)$map[(int)$id][$instance->host]=true;
            }
            $raw=[];
            foreach($m->rows('SELECT node_id,SUM(raw_bytes) n FROM ops_hour WHERE hour_at>=? GROUP BY node_id',[$args[0]]) as $r){
                $hosts=$map[$r->node_id]??[];
                if(count($hosts)!==1)continue;
                $id=key($hosts);
                $raw[$id]=($raw[$id]??0)+$r->n;
            }
            $summary=$m->rows("SELECT host VPS,COUNT(*) 采样分钟,SUM(JSON_EXTRACT(sample,'$.rx')+JSON_EXTRACT(sample,'$.tx'))*60 网卡估算流量
                FROM bm_metric WHERE minute_at>=? GROUP BY host",[$args[0]]);
            foreach($summary as $r)$r->节点原始=$raw[$r->VPS]??null;
            $data['当前归属 · 网卡按分钟采样估算，含其他服务，重复归属节点不计入，不用于扣量']=$summary;
        }
        if($uid||$node){
            $data['近 30 天归档 · 按自然日汇总']=$m->rows('SELECT day_at 日期时间,SUM(raw_bytes) 原始,SUM(billed) 计费,SUM(charged) 实扣,SUM(late_bytes) 补报 FROM ops8_days '.str_replace('hour_at','day_at',$where).' GROUP BY day_at ORDER BY day_at DESC LIMIT 30',array_merge([strtotime('today')-30*86400],array_slice($args,1)));
        }
        return $data;
    }

    public static function recordNode($db,$actor,$node,$changes)
    {
        $old=$new=[];
        foreach(['traffic_rate','node_class','type','parent_node_id'] as $k){
            if(array_key_exists($k,$changes) && (float)$node->$k!==(float)$changes[$k]){
                $old[$k]=$node->$k;
                $new[$k]=$changes[$k];
            }
        }
        if($old)$db->table('ops8_changes')->insert(['actor'=>$actor,'node_id'=>$node->id,'stamp'=>time(),'before_json'=>json_encode($old),'after_json'=>json_encode($new)]);
    }

    public static function restore($db,$actor,$id)
    {
        $change=$db->table('ops8_changes')->where('id',$id)->lockForUpdate()->first();
        if(!$change||$change->restored)throw new \DomainException('该变更不可恢复');
        $before=json_decode($change->before_json,true);
        $ids=[$change->node_id];
        if(!empty($before['parent_node_id']))$ids[]=$before['parent_node_id'];
        $nodes=\App\Models\Node::whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $n=$nodes->get($change->node_id);
        if(!$n||$n->sort==999)throw new \DomainException('节点不存在或受保护');
        foreach(json_decode($change->after_json,true) as $k=>$v){
            if((float)$n->$k!==(float)$v)throw new \DomainException('当前配置已变更，请先核对');
        }
        if(isset($before['traffic_rate']))PanelOps::rate($db,$n,$before['traffic_rate']);
        if(array_key_exists('parent_node_id',$before) && ($err=$n->setParentNode((int)$before['parent_node_id'])))throw new \DomainException($err);
        $db->table('ss_node')->where('id',$n->id)->update($before);
        $db->table('ops8_changes')->where('id',$id)->update(['restored'=>time()]);
    }
}
