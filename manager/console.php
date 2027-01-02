<?php
if(PHP_SAPI!=='cli')exit(1);
require 'app/predefine.php';require 'vendor/autoload.php';require 'config/.config.php';require 'app/envload.php';require 'config/.metron_setting.php';
App\Services\Boot::bootDb();
$db=(new App\Models\Node)->getConnection();
$db->disableQueryLog();
$dir=getcwd().'/storage/manager';
if (($argv[1]??'')==='sync-releases'){
    require __DIR__.'/sync-releases.php';
    bmSyncRun(App\Services\BackendManager::open(),$dir);
    exit;
}
if (($argv[1]??'')==='migrate'){
    if(!extension_loaded('sodium'))throw new RuntimeException('sodium required');
    foreach(explode(';',file_get_contents(__DIR__.'/schema.sql')) as $sql)if(trim($sql)!=='')$db->statement($sql);
    if(!is_dir($dir))mkdir($dir,0700);
    if(!file_exists($dir.'/secret')){
        umask(0077);
        $file=fopen($dir.'/secret','xb');
        if(!$file||fwrite($file,sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()))!==64)exit(2);
        fclose($file);
    }
    foreach(['amd64','arm64'] as $arch){
        $file=getcwd().'/public/manager/linux-'.$arch;
        if(!is_file($file))throw new RuntimeException('Missing agent artifact');
        file_put_contents($file.'.sig',sodium_crypto_sign_detached(file_get_contents($file),file_get_contents($dir.'/secret')));
        chmod($file.'.sig',0644);
    }
    echo "MANAGER_SCHEMA_OK\n";exit;
}
if (($argv[1]??'')!=='tick')exit(1);
$lock=fopen($dir.'/tick.lock','c');
if(!flock($lock,LOCK_EX|LOCK_NB))exit;
$m=App\Services\BackendManager::open();
$m->tick();
if(empty($_ENV['enable_telegram'])||empty($_ENV['telegram_token']))exit;
// Opt in separately when legacy CheckJob mail and node checks are off.
if(empty($_ENV['enable_detect_offline']) && !empty($_ENV['telegram_chatid']) && is_file($dir.'/node-alerts.enabled')){
    require __DIR__.'/node-alerts.php';
    try { checkNodeAlerts($m,$dir); }
    catch(Throwable $e){error_log('Node alert check failed: '.get_class($e));}
}
$admins=$m->rows('SELECT DISTINCT telegram_id FROM user WHERE is_admin=1 AND telegram_id>0');
if(!$admins)exit;
require_once __DIR__.'/ops-notices.php';
function notifyOps($text){
    global $dir,$admins;
    return queueOps($dir,$admins,$text,time());
}
// Reuse the maintenance lock and existing private admin notification queue.
$checkFile=$dir.'/subscription-counts.json';
if (!is_file($checkFile) || filemtime($checkFile)<time()-900) {
    try {
        $old=is_file($checkFile)?json_decode(file_get_contents($checkFile),true):[];
        $counts=\App\Utils\SubscriptionHealth::scan()['counts'];
        $message=\App\Utils\SubscriptionHealth::alert($counts,$old?:[]);
        if ((!$message || notifyOps($message)) && file_put_contents($checkFile.'.tmp',json_encode($counts))!==false)
            rename($checkFile.'.tmp',$checkFile);
    } catch (\Throwable $e) { error_log('Subscription check failed: '.get_class($e)); }
}

$stopped=array_flip(array_column($m->rows('SELECT DISTINCT i.host FROM bm_instance i JOIN bm_host h ON i.host=h.id AND i.seen=h.seen LEFT JOIN bm_removed r ON r.instance_id=i.id WHERE i.running=0 AND i.safe=1 AND r.instance_id IS NULL'),'host'));
foreach($m->rows("SELECT h.*,s.renew_on,s.quota_gib FROM bm_host h LEFT JOIN ops9_host s ON s.host=h.id LEFT JOIN ops10_host x ON x.host=h.id WHERE h.revoked=0 AND h.seen>0 AND COALESCE(x.maint_until,0)<=UNIX_TIMESTAMP()") as $h){
    $data=json_decode($h->info,true);
    $alert=$h->seen<time()-120?'离线':(($data['disk']??0)>85?'磁盘占用过高':'');
    if($alert==='' && ($data['inode_pct']??0)>=90)$alert='文件索引占用超过或达到 90%';
    if($alert==='' && ($data['link']??'')==='signature')$alert='签名密钥不匹配';
    if($alert==='' && ($data['link']??'')==='unconfirmed'){
        $last=$m->rows("SELECT JSON_UNQUOTE(JSON_EXTRACT(sample,'$.link')) handshake FROM bm_metric WHERE host=? AND minute_at>=? ORDER BY minute_at DESC LIMIT 3",[$h->id,time()-240]);
        if(count($last)===3 && array_unique(array_column($last,'handshake'))===['unconfirmed'])$alert='连续三分钟双向通信未确认';
    }
    if($alert==='' && isset($stopped[$h->id]))$alert='实例停止';
    if($alert==='' && (($data['cpu']??0)>90||($data['mem']??0)>90)){
        $history=$m->rows('SELECT sample FROM bm_metric WHERE host=? AND minute_at>=? ORDER BY minute_at DESC LIMIT 5',[$h->id,time()-360]);
        if(count($history)===5 && count(array_filter($history,function($row){
            $x=json_decode($row->sample,true);return $x['cpu']>90||$x['mem']>90;
        }))===5)$alert='连续高负载';
    }
    if(!$alert && $h->renew_on && $h->renew_on<=date('Y-m-d',strtotime('+7 days')))
        $alert=$h->renew_on<date('Y-m-d')?'已过续费日':'七天内到期';
    if(!$alert && $h->quota_gib && ($data['month']??'')===date('Y-m') && $data['bytes']>=0.9*$h->quota_gib*1073741824)
        $alert='本月网卡估算流量达到 90%';
    if($alert!==$h->alert && notifyOps('服务器 #'.$h->id.' '.($alert?:'已恢复')))$m->run('UPDATE bm_host SET alert=? WHERE id=?',[$alert,$h->id]);
}
foreach($m->rows("SELECT id,state FROM bm_job WHERE state IN ('failed','rolled_back','rollback_failed','unknown') AND notified=0 LIMIT 10") as $j){
    if(notifyOps('任务 #'.$j->id.' '.['failed'=>'执行失败','rolled_back'=>'已自动回滚','rollback_failed'=>'回滚未通过验证，请人工检查','unknown'=>'失去联系，批次已暂停'][$j->state]))
        $m->run('UPDATE bm_job SET notified=1 WHERE id=?',[$j->id]);
}

$result='/var/lib/sspanel-ops8/result';
$sync=json_decode((string)@file_get_contents($dir.'/release-sync.json'),true);
$watch=json_decode((string)@file_get_contents($dir.'/watch.json'),true);
$checks=[
    '独立巡检'=>!is_file($dir.'/watch.enabled') || ($watch['at']??0)>time()-240,
    '网站备份'=>trim((string)@file_get_contents($result))==='ok' && filemtime($result)>time()-93600,
    '流量归档'=>@filemtime($dir.'/daily.ok')>time()-7200,
    '主动探针'=>is_file($dir.'/probe-user') && file_exists($dir.'/probe.sock'),
    '版本同步'=>($sync['checked']??0)>time()-2700 && ($sync['docker']['checked']??0)>time()-2700 && !empty($sync['ok']) && !empty($sync['docker']['ok']),
];
$queueIssues=$m->rows("SELECT node_id FROM ops_node WHERE polled>=? AND
    (isolated>0 OR (pending>0 AND oldest>0 AND oldest<=?) OR ABS(clock_gap)>=120)
    ORDER BY isolated DESC,pending DESC,node_id LIMIT 10",[time()-300,time()-300]);
$checks['节点积压、隔离或时钟异常']=!$queueIssues;
$hour=(int)(time()/3600)*3600;
$checks['流量上报批次冲突']=!$m->rows('SELECT node_id FROM ops8_reports WHERE hour_at>=? AND conflicts>0 LIMIT 1',[$hour-3600]);
$checks['管理员验证连续失败']=!$m->rows("SELECT actor FROM (SELECT actor,action,stamp FROM bm_audit ORDER BY id DESC LIMIT 500) recent WHERE action='denied' AND stamp>? GROUP BY actor HAVING COUNT(*)>=5 LIMIT 1",[time()-300]);
$spikes=$m->rows('SELECT o.user_id FROM ops_hour o JOIN user u ON u.id=o.user_id WHERE o.hour_at>=? AND u.transfer_enable>0 GROUP BY o.user_id,o.hour_at,u.transfer_enable HAVING SUM(o.billed-o.prior_bytes)>u.transfer_enable ORDER BY o.hour_at DESC,o.user_id LIMIT 5',[$hour-3600]);
$checks['单小时实扣超过当前套餐']=!$spikes;
foreach($m->naiveStatus() as $id=>$row){
    $p=$row['probe']??null;
    if(!$p)continue;
    foreach($p['lines'] as $proto=>$ok){
        $label='Naive #'.$id.' '.strtoupper($proto);
        $file=$dir.'/naive-alert-'.$id.'-'.$proto;
        $was=is_file($file);
        if(!$ok && !$was && $p['at']>time()-900 && notifyOps($label.' 代理验证失败'))touch($file);
        if($ok && $was && $p['at']>=filemtime($file) && notifyOps($label.' 已通过复测'))unlink($file);
    }
}
$state=json_decode((string)@file_get_contents($dir.'/alerts.json'),true)?:[];
foreach($checks as $label=>$healthy){
    $was=$state[$label]??0;
    $next=$healthy?0:min(3,$was+1);
    $detail=($label==='单小时实扣超过当前套餐' && $spikes)?' · 用户 #'.implode(' #',array_unique(array_column($spikes,'user_id'))):'';
    if($label==='节点积压、隔离或时钟异常' && $queueIssues)
        $detail=' · 节点 #'.implode(' #',array_column($queueIssues,'node_id')).' · 详见运维中心流量核查';
    if(($was===3)!==($next===3) && !notifyOps($label.($healthy?'已恢复':'异常，请核查').$detail))continue;
    $state[$label]=$next;
}
foreach(['XrayR'=>$sync,'Docker'=>$sync['docker']??[]] as $label=>$channel){
    $tag=$channel['latest']??'';
    if(empty($channel['ok'])||!preg_match('/^[a-zA-Z0-9_.+-]{1,64}$/D',$tag))continue;
    if(isset($state[$label]) && $state[$label]!==$tag && !notifyOps($label.' 版本库已更新至 '.$tag.'，请在运维中心核对。'))continue;
    $state[$label]=$tag;
}
file_put_contents($dir.'/alerts.new',json_encode($state));
rename($dir.'/alerts.new',$dir.'/alerts.json');

deliverOps($dir,$admins,time(),static function($id,$text){
    $c=curl_init('https://api.telegram.org/bot'.$_ENV['telegram_token'].'/sendMessage');
    curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>['chat_id'=>$id,'text'=>"VPS 运维中心\n".$text],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>6]);
    $body=json_decode(curl_exec($c),true);
    curl_close($c);
    return !empty($body['ok']);
});
