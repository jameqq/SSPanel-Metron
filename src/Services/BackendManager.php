<?php
namespace App\Services;

final class BackendManager
{
    private $db;
    private $key;
    private $probeUser;
    public function __construct($db, $key, $probeUser=0)
    {
        $this->db=$db;
        $this->key=$key;
        $this->probeUser=(int)$probeUser;
    }
    public static function open()
    {
        $dir=__DIR__.'/../../storage/manager/';
        $user=is_file($dir.'probe-user')?trim(file_get_contents($dir.'probe-user')):'';
        return new self((new \App\Models\Node)->getConnection(),file_get_contents($dir.'secret'),ctype_digit($user)?$user:0);
    }
    public function check($ok, $msg='请求未通过验证')
    {
        if (!$ok) throw new \DomainException($msg);
    }
    public function rows($sql,$args=[])
    {
        return $this->db->select($sql,$args);
    }
    private function one($sql,$args=[])
    {
        return $this->rows($sql,$args)[0]??null;
    }
    public function run($sql,$args=[])
    {
        return $this->db->affectingStatement($sql,$args);
    }
    private function add($table,$row)
    {
        return (int)$this->db->table('bm_'.$table)->insertGetId($row);
    }
    public function audit($actor,$action,$subject)
    {
        $this->add('audit',compact('actor','action','subject')+['stamp'=>time()]);
    }
    public function csrf($user)
    {
        return hash_hmac('sha256','admin:'.$user->id.':'.$user->pass.':'.intdiv(time(),1800),$this->key);
    }
    public function panelKey()
    {
        return bin2hex(sodium_crypto_sign_publickey_from_secretkey($this->key));
    }

    private const AGENT_VERSION='1.5.1';
    private function agentPackage($arch)
    {
        $this->check(in_array($arch,['amd64','arm64'],true));
        $path=__DIR__.'/../../public/manager/linux-'.$arch;
        $this->check(is_file($path) && is_file($path.'.sig'),'请先恢复签名安装包');
        $binary=file_get_contents($path);
        $signature=file_get_contents($path.'.sig');
        $this->check($binary!==false && strlen($signature)===SODIUM_CRYPTO_SIGN_BYTES &&
            sodium_crypto_sign_verify_detached($signature,$binary,sodium_crypto_sign_publickey_from_secretkey($this->key)),
            'Agent 安装包验签失败，请检查签名和版本');
        return ['kind'=>'agent','arch'=>$arch,'version'=>self::AGENT_VERSION,'digest'=>hash('sha256',$binary)];
    }

    public function naiveStatus()
    {
        $data=[];
        foreach($this->rows('SELECT id FROM ss_node WHERE sort=19 AND type=1 AND parent_node_id=0') as $node){
            foreach(['probe','stats'] as $kind){
                $path=__DIR__.'/../../storage/manager/naive/'.$kind.'-'.(int)$node->id.'.json';
                if(is_readable($path))$data[$node->id][$kind]=json_decode(file_get_contents($path),true);
            }
        }
        return $data;
    }

    public function dashboard($tab=7,$page=0,$light=false)
    {
        return [
            'time'=>time(),
            'naive'=>$tab===2?$this->naiveStatus():[],
            'hosts'=>$this->rows('SELECT h.id,h.name,h.region,h.expires,h.seen,h.revoked,h.info,h.writable,s.renew_on,s.quota_gib,x.provider,x.labels,x.memo,x.cost,x.currency,x.maint_until FROM bm_host h LEFT JOIN ops9_host s ON s.host=h.id LEFT JOIN ops10_host x ON x.host=h.id ORDER BY h.id DESC'),
            'removed'=>$tab===2?$this->rows('SELECT i.id,i.host,i.ref,i.nodes,r.removed_at FROM bm_removed r JOIN bm_instance i ON i.id=r.instance_id JOIN bm_host h ON h.id=i.host WHERE h.revoked=0 ORDER BY r.removed_at DESC'):[],
            'instances'=>$this->rows('SELECT i.* FROM bm_instance i JOIN bm_host h ON h.id=i.host AND h.seen=i.seen LEFT JOIN bm_removed r ON r.instance_id=i.id WHERE h.revoked=0 AND r.instance_id IS NULL'),
            'releases'=>!$light && in_array($tab,[0,1,2,3,4,7,8],true)?$this->rows('SELECT '.($tab===3?'*':'id,kind,arch,version,channel,digest').' FROM bm_release ORDER BY id DESC'):[],
            'changes'=>$tab===7?$this->rows('SELECT * FROM ops8_changes ORDER BY id DESC LIMIT 40'):[],
            'running'=>(int)$this->one("SELECT COUNT(*) n FROM bm_job WHERE state='running'")->n,
            'probe'=>is_file(__DIR__.'/../../storage/manager/probe-user') && $this->probeUser>0 && file_exists(__DIR__.'/../../storage/manager/probe.sock'),
            'key'=>$this->panelKey(),'agent'=>self::AGENT_VERSION,
            'releaseSync'=>is_readable($path=__DIR__.'/../../storage/manager/release-sync.json') ? json_decode(file_get_contents($path)) : null,
            'jobs'=>in_array($tab,[0,5,7],true)?$this->rows('SELECT j.*,b.state batch_state,b.action,b.target,b.ready,h.name,i.ref,i.version,(SELECT JSON_OBJECTAGG(e.step,JSON_ARRAY(e.stamp,e.version)) FROM ops10_step e WHERE e.job=j.id) steps FROM bm_job j JOIN bm_batch b ON b.id=j.batch JOIN bm_instance i ON i.id=j.instance JOIN bm_host h ON h.id=i.host '.($tab===5?'WHERE j.snapshot_id>0 ':'').'ORDER BY j.id DESC LIMIT '.($tab===0?'5':'51 OFFSET '.(max(0,(int)$page)*50))):[],
            'audit'=>$tab===7?$this->rows('SELECT * FROM bm_audit ORDER BY id DESC LIMIT 60'):[],
            'schedules'=>$tab===8?$this->rows('SELECT * FROM bm_schedule ORDER BY id DESC LIMIT 100'):[]
        ];
    }
    public function command($actor,$p)
    {
        return $this->db->transaction(function()use($actor,$p){
            $op=$p['op']??'';
            $id=(int)($p['id']??0);
            $out=[];
            switch($op){
                case 'bind':case 'rename':
                    $name=trim($p['name']??'');
                    $region=trim($p['region']??'');
                    $this->check($name!=='' && strlen($name)<=80 && strlen($region)<=48);
                    if($op==='rename'){
                        $this->check($this->one('SELECT id FROM bm_host WHERE id=? AND revoked=0 FOR UPDATE',[$id]),'服务器已撤销或不存在');
                        $this->run('UPDATE bm_host SET name=?,region=? WHERE id=?',[$name,$region,$id]);
                    }else{
                        $code=bin2hex(random_bytes(24));
                        $id=$this->add('host',compact('name','region')+['token'=>hash('sha256',$code),'expires'=>time()+900]);
                        $out['code']=$id.'.'.$code.'.'.bin2hex(sodium_crypto_sign_publickey_from_secretkey($this->key));
                    }
                    if(array_key_exists('provider',$p)){
                        $values=[];
                        foreach(['provider'=>80,'labels'=>120,'memo'=>255] as $key=>$max){
                            $v=trim((string)($p[$key]??''));
                            $this->check(mb_strlen($v)<=$max,'供应商、标签或备注过长');
                            $values[]=$v;
                        }
                        $cost=trim((string)($p['cost']??''));
                        $currency=$p['currency']??'CNY';
                        $until=(int)($p['maint_until']??0);
                        $this->check(($cost===''||preg_match('/^[0-9]{1,9}(?:\.[0-9]{1,2})?$/D',$cost)) && in_array($currency,['CNY','USD','HKD','JPY','EUR'],true),'请核对月费用和币种');
                        $this->check($until>=0 && $until<=time()+2592000,'每次维护最长 30 天');
                        $this->run('INSERT INTO ops10_host(host,provider,labels,memo,cost,currency,maint_until) VALUES(?,?,?,?,?,?,?)
                            ON DUPLICATE KEY UPDATE provider=VALUES(provider),labels=VALUES(labels),memo=VALUES(memo),cost=VALUES(cost),currency=VALUES(currency),maint_until=VALUES(maint_until)',
                            array_merge([$id],$values,[$cost===''?null:$cost,$currency,$until]));
                    }
                    if(array_key_exists('renew_on',$p)||array_key_exists('quota_gib',$p)){
                        $renew=trim($p['renew_on']??'');
                        $quota=trim($p['quota_gib']??'');
                        $this->check($renew===''||(preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/D',$renew,$parts)&&checkdate($parts[2],$parts[3],$parts[1])),'续费日期无效');
                        $this->check($quota===''||preg_match('/^[0-9]{1,8}$/D',$quota),'请填写整数 GiB');
                        $this->run('INSERT INTO ops9_host(host,renew_on,quota_gib) VALUES(?,?,?) ON DUPLICATE KEY UPDATE renew_on=VALUES(renew_on),quota_gib=VALUES(quota_gib)',[$id,$renew?:null,(int)$quota]);
                    }
                    break;
                case 'remove_instance':case 'restore_instance':
                    $i=$this->one('SELECT i.id,i.nodes,i.seen,h.seen host_seen,r.removed_at FROM bm_instance i JOIN bm_host h ON i.host=h.id LEFT JOIN bm_removed r ON r.instance_id=i.id WHERE i.id=? AND h.revoked=0 FOR UPDATE',[$id]);
                    $this->check($i && $i->nodes===($p['expected']??null),'节点归属已变，请刷新后重试');
                    if($op==='restore_instance'){
                        $this->check($this->run('DELETE FROM bm_removed WHERE instance_id=?',[$id]),'该实例已经恢复');
                        break;
                    }
                    $this->check(!$i->removed_at && $i->seen>0 && $i->seen==$i->host_seen,'实例清单已变，请刷新');
                    $this->check(!$this->one("SELECT id FROM bm_job WHERE instance=? AND state IN ('running','pending','unknown') LIMIT 1 FOR UPDATE",[$id]),'请先处理该实例未完成的任务');
                    $this->check(!$this->one("SELECT id FROM bm_schedule WHERE state='pending' AND JSON_CONTAINS(ids,?) LIMIT 1 FOR UPDATE",[(string)$id]),'请先取消该实例的定时升级');
                    $this->run('INSERT INTO bm_removed(instance_id,removed_at) VALUES(?,?)',[$id,time()]);
                    break;
                case 'revoke':
                    $this->check($this->run('UPDATE bm_host SET revoked=1,token=NULL WHERE id=? AND revoked=0',[$id]));
                    $this->run("UPDATE bm_batch b JOIN bm_job j ON j.batch=b.id JOIN bm_instance i ON i.id=j.instance SET b.state='paused' WHERE i.host=? AND b.state='active'",[$id]);
                    break;
                case 'restore_node':
                    OpsReview::restore($this->db,$actor,$id);
                    break;
                case 'resolve':
                    $j=$this->one("SELECT j.*,h.info,h.seen FROM bm_job j JOIN bm_instance i ON i.id=j.instance JOIN bm_host h ON h.id=i.host WHERE j.id=? AND h.revoked=0 FOR UPDATE",[$id]);
                    $info=json_decode($j->info??'{}');
                    $this->check($j && $j->state==='unknown' && $j->detail==='' && !$j->snapshot_id && $j->seen>max(time()-90,$j->issued) && ($info->link??'')==='ok' && ($info->completed??PHP_INT_MAX)<$id && ($info->idle_at??0)>$j->issued,'尚无已恢复通信且未接单的证据，禁止解除');
                    $this->run("UPDATE bm_job SET state='failed',detail='not_accepted',updated=? WHERE id=?",[time(),$id]);
                    break;
                case 'release':
                    $row=[];
                    foreach(['version','arch','channel','kind','source','digest'] as $k)$row[$k]=trim($p[$k]??'');
                    $this->check(in_array($row['channel'],['Stable','Beta','Custom','Legacy'],true)
                        && in_array($row['arch'],['amd64','arm64'],true)
                        && preg_match('/^[a-zA-Z0-9_.+-]{1,64}$/D',$row['version'])
                        && preg_match('/^[a-f0-9]{64}$/D',$row['digest']) && strlen($row['source'])<=500);
                    $shell=$row['kind']==='shell' && preg_match('~^https://github\.com/[\w.-]+/[\w.-]+/releases/download/[\w.+-]+/[\w.+-]+\.zip$~D',$row['source']);
                    $docker=$row['kind']==='docker' && preg_match('~^[a-z0-9.-]+(?:\:[0-9]+)?/[\w./-]+:[\w.-]+$~D',$row['source']);
                    $this->check($shell || $docker,'需要固定标签的完整镜像地址或 GitHub Release ZIP 地址');
                    $id=$this->add('release',$row+['created'=>time()]);
                    break;
                case 'agent_update':case 'restart':case 'upgrade':case 'backup':case 'rollback':
                    $id=$this->queue($actor,$op,$p);
                    break;
                case 'schedule':
                    $scheduled=array_values(array_unique(array_map('intval',$p['ids'])));
                    $ids=json_encode($scheduled);
                    $due=(int)$p['due'];
                    $this->check($ids!=='[]' && $due>time()+30 && $due<time()+2592000 && $this->one("SELECT id FROM bm_release WHERE id=? AND channel='Stable'",[$id]),'定时升级仅允许未来30天内的稳定版');
                    $this->check(count($scheduled)<=1000);
                    $marks=implode(',',array_fill(0,count($scheduled),'?'));
                    $valid=$this->rows("SELECT i.id FROM bm_instance i JOIN bm_host h ON i.host=h.id LEFT JOIN bm_removed r ON r.instance_id=i.id
                        WHERE h.revoked=0 AND i.seen=h.seen AND r.instance_id IS NULL AND i.id IN ($marks) FOR UPDATE",$scheduled);
                    $this->check(count($valid)===count($scheduled),'计划包含已移除或已失效的实例');
                    $id=$this->add('schedule',compact('ids','due')+['owner'=>$actor,'state'=>'pending','target'=>$id]);
                    break;
                case 'unschedule':
                    $this->check($this->run("UPDATE bm_schedule SET state='cancelled' WHERE id=? AND state='pending'",[$id]));
                    break;
                case 'cancel':
                    $this->check($this->run("UPDATE bm_batch SET state='cancelled' WHERE id=? AND state IN ('paused','active')",[$id]));
                    $this->run("UPDATE bm_job SET state='cancelled' WHERE batch=? AND state='pending'",[$id]);
                    break;
                default:throw new \DomainException('未知操作');
            }
            $this->audit($actor,$op,$id);
            return $out+['id'=>$id];
        });
    }
    private function queue($owner,$action,$p)
    {
        $request_id=$p['request']??'';
        $this->check(preg_match('/^[0-9a-f]{32}$/D',$request_id));
        $existing=$this->one('SELECT id FROM bm_batch WHERE request_id=?',[$request_id]);
        if ($existing)return $existing->id;
        $ids=array_unique(array_map('intval',$p['ids']??[]));
        $this->check(count($ids)>0 && count($ids)<=1000 && ($action!=='rollback'||count($ids)===1));
        $target=$action==='upgrade'?(int)$p['id']:0;
        $release=$this->one('SELECT * FROM bm_release WHERE id=?',[$target]);
        $now=time();
        $batch=$this->add('batch',compact('owner','action','target','request_id')+['created'=>$now,'ready'=>$now,'state'=>'active']);
        $hosts=[];
        foreach($ids as $instance){
            $i=$this->one('SELECT i.*,h.writable,h.info FROM bm_instance i JOIN bm_host h ON h.id=i.host AND h.revoked=0 AND i.seen=h.seen LEFT JOIN bm_removed r ON r.instance_id=i.id WHERE i.id=? AND h.seen>? AND r.instance_id IS NULL FOR UPDATE',[$instance,$now-90]);
            $this->check(!$this->one('SELECT host FROM ops10_host WHERE host=? AND maint_until>? FOR UPDATE',[$i->host??0,$now]),'该服务器处于维护期');
            $this->check($i && $i->writable && $i->safe,'实例离线、已变更或仅监控');
            $info=json_decode($i->info);
            $this->check(in_array($info->link??'legacy',['ok','legacy'],true),'请先检查 Agent 签名和双向通信');
            if($action==='agent_update'){
                if(isset($hosts[$i->host]))continue;
                $hosts[$i->host]=true;
                $pkg=$this->agentPackage($info->arch);
                $this->check(($info->link??'')==='ok' && version_compare($info->agent,$pkg['version'],'<'),'该 Agent 已是当前版本或需要先在本机更新');
            }
            $this->check(!$this->one("SELECT j.id FROM bm_job j JOIN bm_instance i ON i.id=j.instance WHERE i.host=? AND j.state IN ('running','pending','unknown') AND j.batch<>? FOR UPDATE",[$i->host,$batch]),'该 VPS 已有未完成的任务');
            $this->check($action!=='upgrade'||($release && $release->kind===$i->kind && $release->arch===json_decode($i->info)->arch),'版本与实例架构或部署方式不符');
            $restore_id=$action==='rollback'?(int)$p['id']:0;
            if ($action==='rollback')$this->check($this->one('SELECT id FROM bm_job WHERE instance=? AND snapshot_id=? AND snapshot_id>0',[$instance,$restore_id]));
            $this->check(!$this->conflict($i),'节点归属重复或未确认');
            $this->add('job',compact('batch','instance','restore_id')+['expected'=>$i->nodes,'state'=>'pending','updated'=>$now]);
        }
        return $batch;
    }
    private function conflict($i)
    {
        $ids=json_decode($i->nodes,true);
        if (!$ids)return true;
        $count=$this->one('SELECT COUNT(*) n FROM ss_node WHERE id IN ('.implode(',',array_map('intval',$ids)).') AND COALESCE(parent_node_id,0)=0');
        if ((int)$count->n!==count($ids))return true;
        foreach($this->rows('SELECT i.nodes FROM bm_instance i JOIN bm_host h ON h.id=i.host AND i.seen=h.seen WHERE i.id<>? AND h.revoked=0',[$i->id]) as $other)
            if(array_intersect($ids,json_decode($other->nodes,true)))return true;
        return false;
    }

    public function exchange($body,$sig)
    {
        $p=json_decode($body,true,20);
        $this->check(strlen($body)<262144 && is_array($p) && abs(time()-(int)($p['time']??0))<=120 &&
            preg_match('/^[a-f0-9]{128}$/D',$sig));
        $id=(int)($p['id']??0);
        $seq=(int)($p['seq']??0);
        $h=$this->one('SELECT * FROM bm_host WHERE id=? AND revoked=0',[$id]);
        $this->check($h && $seq>$h->seq);
        $pub=$h->pub??($p['pub']??'');
        $this->check(preg_match('/^[a-f0-9]{64}$/D',$pub) &&
            sodium_crypto_sign_verify_detached(hex2bin($sig),"bm1\n".$body,hex2bin($pub)));
        $out=$this->db->transaction(function()use($h,$p,$id,$seq,$pub){
            $now=time();
            if (!$h->pub){
                $this->check($h->expires>=$now && hash_equals($h->token,hash('sha256',$p['code']??'')));
                $this->check($this->run('UPDATE bm_host SET pub=?,token=NULL WHERE id=? AND pub IS NULL AND revoked=0',[$pub,$id]));
                $this->audit(0,'registered',$id);
            }
            $this->check($this->run('UPDATE bm_host SET seq=? WHERE id=? AND pub=? AND seq<? AND revoked=0',[$seq,$id,$pub,$seq]));
            $out=['id'=>$id,'seq'=>$seq,'expires'=>$now+90,'fast'=>$h->fast_until>$now];
            if(isset($p['code']))return $out;
            if(isset($p['report'])){
                $r=$p['report'];
                $job=$this->one('SELECT j.*,i.host FROM bm_job j JOIN bm_instance i ON i.id=j.instance WHERE j.id=? AND i.host=? FOR UPDATE',[(int)$r['job'],$id]);
                $this->check($job);
                if(in_array($job->state,['running','unknown'],true)){
                    $state=$r['state'];
                    $this->check(in_array($state,['running','ok','failed','rolled_back','rollback_failed'],true));
                    $note=$r['detail']??'';
                    $this->check(preg_match('/^[a-z_]{1,40}$/D',$note));
                    $this->run('UPDATE bm_job SET state=?,detail=?,updated=?,snapshot_id=IF(?,id,snapshot_id) WHERE id=?',
                        [$state,$note,$now,(int)!empty($r['backup']),$job->id]);
                    if($note!==$job->detail)$this->run("INSERT IGNORE INTO ops10_step(job,step,stamp,version) VALUES(?,?,?,'')",[$job->id,$note,$now]);
                    if ($state!=='running'){
                        $remaining=$this->one("SELECT id FROM bm_job WHERE batch=? AND state='pending' LIMIT 1",[$job->batch]);
                        $next=$state!=='ok'?'paused':($remaining?'active':'complete');
                        $this->run("UPDATE bm_batch SET state=?,ready=? WHERE id=? AND state='active'",[$next,$now+300,$job->batch]);
                        $this->audit(0,$state,$job->id);
                    }
                    if($note==='accepted')$this->audit(0,'accepted',$job->id);
                    if($note==='probe_start')$out['checked']=$now;
                    if($note==='verify' || $note==='preflight'){
                        $nodes=array_map('intval',json_decode($job->expected,true));
                        $this->check(count($nodes)>0);
                        $ids=implode(',',$nodes);
                        $since=$note==='preflight'?$now-180:max((int)$job->issued,(int)($r['since']??0));
                        $beat=$this->one("SELECT COUNT(*) n FROM ss_node WHERE id IN ($ids) AND node_heartbeat>? AND node_heartbeat<=?",[$since,$now]);
                        $out['healthy']=(int)$beat->n===count($nodes);
                        if(!empty($r['auto'])){
                            $out['connected']=false;
                            if($out['healthy']){
                                $flow=$this->rows("SELECT DISTINCT node_id FROM user_traffic_log
                                    WHERE log_time>? AND log_time<=? AND received_at>? AND received_at<=?
                                    AND node_id IN ($ids) AND u>0 AND d>0 AND user_id<>?
                                    AND ((sample_start IS NULL AND batch_ref IS NULL AND received_at=log_time)
                                        OR (sample_start>=? AND sample_start<log_time))",[$since,$now,$since,$now,$this->probeUser,$since]);
                                // Aggregate traffic cannot prove that each Naive transport works.
                                $naive=$this->rows("SELECT id FROM ss_node WHERE id IN ($ids) AND sort=19");
                                $idle=array_values(array_unique(array_merge(array_diff($nodes,array_column($flow,'node_id')),array_column($naive,'id')),SORT_NUMERIC));
                                $idle=array_map('intval',$idle);
                                $out['connected']=!$idle;
                                if($idle && $this->probeUser && $state==='running'){
                                    $out['_probe']=[(int)$job->id,$idle];
                                }
                            }
                        }
                    }
                }
                $this->run('UPDATE bm_host SET seen=? WHERE id=?',[$now,$id]);
                $this->run('UPDATE bm_instance SET seen=? WHERE host=? AND seen=?',[$now,$id,$h->seen]);
                return $out;
            }
            $a=$p['info'];
            $info=[];
            foreach(['cpu','mem','disk','rx','tx','uptime'] as $field)$info[$field]=max(0,(int)($a[$field]??0));
            foreach(['available_mb','total_mb','swap_mb','free_mb','inode_pct','load1_x100','load5_x100','load15_x100','tcp_sockets','udp_sockets','cores','nft_available','udp_in_errors','udp_rcvbuf_errors','masque_nodes','naive_nodes','tunnel_stopped'] as $key)if(isset($a[$key]))$info[$key]=max(0,(int)$a[$key]);
            foreach(['arch','agent','os'] as $field)$info[$field]=substr(preg_replace('/[^a-zA-Z0-9 ._+-]/','',$a[$field]??''),0,48);
            if(isset($a['rx_total'],$a['tx_total'])){
                $old=json_decode($h->info??'',true)?:[];
                $info['month']=date('Y-m',$now);
                $same=($old['month']??'')===$info['month'];
                $info['since']=$same?$old['since']:$now;
                $info['bytes']=$same?$old['bytes']:0;
                foreach(['rx_total','tx_total'] as $key){
                    $info[$key]=max(0,(int)$a[$key]);
                    if($same && $info['uptime']>=$old['uptime']){
                        $info['bytes']+=max(0,$info[$key]-$old[$key]);
                    }
                }
            }
            $info['link']='legacy';
            if(isset($p['panel_fp']) || version_compare($info['agent'],'1.2.0','>=')){
                $fp=hash('sha256',hex2bin($this->panelKey()));
                $info['link']=!hash_equals($fp,(string)($p['panel_fp']??''))?'signature':
                    ((int)($p['confirmed']??0)===(int)$h->seq && $h->seq>0?'ok':'unconfirmed');
                $info['completed']=max(0,(int)($p['completed']??0));
                $info['issue']=substr(preg_replace('/[^a-z0-9_]/','',$p['issue']??''),0,32);
                if($info['link']==='ok')$info['idle_at']=$now;
            }
            $blocked=!in_array($info['link'],['ok','legacy'],true);
            $arch=$info['arch'];
            $info=json_encode($info);
            $write=(int)!empty($p['writable']);
            $this->run('UPDATE bm_host SET info=?,seen=?,writable=? WHERE id=?',[$info,$now,$write,$id]);
            $this->run('INSERT IGNORE INTO bm_metric(host,minute_at,sample) VALUES (?,?,?)',[$id,$now-$now%60,$info]);
            $this->check(is_array($p['instances']) && count($p['instances'])<=128);
            $this->run('UPDATE bm_instance SET seen=0 WHERE host=? AND seen=?',[$id,$now]);
            foreach($p['instances'] as $i){
                $this->check(preg_match('/^[a-zA-Z0-9_.@:-]{1,128}$/D',$i['ref']) && in_array($i['kind'],['shell','docker'],true));
                $nodes=array_unique(array_filter(array_map('intval',$i['nodes']??[]),function($n){return $n>0;}));
                sort($nodes);
                $this->check(count($nodes)<=512);
                $version=substr(preg_replace('/[^a-zA-Z0-9.+_-]/','',$i['version']),0,96);
                $this->run('INSERT INTO bm_instance(host,ref,kind,version,safe,running,nodes,seen) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE safe=VALUES(safe),version=VALUES(version),running=VALUES(running),nodes=VALUES(nodes),seen=VALUES(seen)',
                    [$id,$i['ref'],$i['kind'],$version,(int)!empty($i['safe']),(int)!empty($i['running']),json_encode($nodes),$now]);
            }
            if(!$write||$blocked)return $out;
            $job=$this->one("SELECT j.*,b.action,b.target FROM bm_job j JOIN bm_batch b ON b.id=j.batch JOIN bm_instance i ON i.id=j.instance
                WHERE i.host=? AND b.state='active' AND b.ready<=? AND j.state='pending'
                ORDER BY j.id LIMIT 1 FOR UPDATE",[$id,$now]);
            if(!$job || $this->one('SELECT host FROM ops10_host WHERE host=? AND maint_until>?',[$id,$now]))return $out;
            if($this->one("SELECT id FROM bm_job WHERE batch=? AND id<? AND state<>'ok' LIMIT 1",[$job->batch,$job->id]))return $out;
            if($this->one("SELECT j.id FROM bm_job j JOIN bm_instance i ON i.id=j.instance WHERE i.host=? AND j.state IN ('running','unknown') LIMIT 1",[$id]))return $out;
            $i=$this->one('SELECT * FROM bm_instance WHERE id=?',[$job->instance]);
            if(!$i->safe || (int)$i->seen!==$now || $job->expected!==$i->nodes || $this->conflict($i)){
                $this->run("UPDATE bm_batch SET state='paused' WHERE id=?",[$job->batch]);
                $this->audit(0,'inventory_changed',$job->id);
                return $out;
            }
            $this->run("UPDATE bm_job SET state='running',issued=?,updated=? WHERE id=?",[$now,$now,$job->id]);
            $this->run("INSERT INTO ops10_step(job,step,stamp,version) VALUES(?,'issued',?,?)",[$job->id,$now,$i->version]);
            $out['job']=['id'=>(int)$job->id,'action'=>$job->action,'ref'=>$i->ref,'nodes'=>json_decode($i->nodes),'restore'=>(int)$job->restore_id,
                'release'=>$job->action==='agent_update'?$this->agentPackage($arch):$this->one('SELECT kind,arch,source,digest,version FROM bm_release WHERE id=?',[$job->target])];
            return $out;
        });
        // Never wait for an external connection while holding host and job locks.
        if(isset($out['_probe'])){
            list($jobId,$idle)=$out['_probe'];
            unset($out['_probe']);
            $socket=@stream_socket_client('unix://'.__DIR__.'/../../storage/manager/probe.sock',$errno,$error,0.4);
            if($socket){
                stream_set_timeout($socket,8);
                fwrite($socket,json_encode([$jobId,$idle])."\n");
                $out['connected']=fgets($socket,8)==="OK\n";
                fclose($socket);
            }
            $this->audit(0,$out['connected']?'probe_ok':'probe_failed',$jobId);
        }
        $data=json_encode($out,JSON_UNESCAPED_SLASHES);
        return ['data'=>base64_encode($data),'sig'=>bin2hex(sodium_crypto_sign_detached("reply1\n".$data,$this->key))];
    }
    public function tick()
    {
        $now=time();
        foreach($this->rows("SELECT * FROM bm_schedule WHERE state='pending' AND due<=?",[$now]) as $s){
            $state='failed';
            try{
                $this->check($now-$s->due<600 && $this->one('SELECT id FROM user WHERE id=? AND is_admin=1',[$s->owner]));
                $this->command($s->owner,['op'=>'upgrade','request'=>md5('schedule'.$s->id),'ids'=>json_decode($s->ids,true),'id'=>$s->target]);
                $state='submitted';
            }catch(\Throwable $e){ $this->audit(0,'schedule_failed',$s->id); }
            $this->run('UPDATE bm_schedule SET state=? WHERE id=?',[$state,$s->id]);
        }
        $this->run("UPDATE bm_job j JOIN bm_batch b ON b.id=j.batch SET j.state='unknown',b.state='paused' WHERE j.state='running' AND j.updated<?",[$now-240]);
        $this->run("UPDATE bm_batch b JOIN bm_job j ON b.id=j.batch JOIN bm_instance i ON j.instance=i.id JOIN bm_host h ON i.host=h.id SET b.state='paused' WHERE b.state='active' AND j.state='pending' AND (h.seen<? OR b.created<?)",[$now-120,$now-86400]);
        $this->run('DELETE FROM bm_metric WHERE minute_at<? LIMIT 5000',[$now-2678400]);
    }
}
