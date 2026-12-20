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
$admins=$m->rows('SELECT DISTINCT telegram_id FROM user WHERE is_admin=1 AND telegram_id>0');
if(!$admins)exit;
function notifyOps($text){
    global $admins;
    foreach($admins as $admin){
        $c=curl_init('https://api.telegram.org/bot'.$_ENV['telegram_token'].'/sendMessage');
        curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>['chat_id'=>$admin->telegram_id,'text'=>"VPS 运维中心\n".$text],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>6]);
        $body=json_decode(curl_exec($c),true);
        curl_close($c);
        if(empty($body['ok']))return false;
    }
    return true;
}
foreach($m->rows("SELECT * FROM bm_host WHERE revoked=0 AND seen>0") as $h){
    $data=json_decode($h->info,true);
    $alert=$h->seen<time()-120?'离线':(($data['disk']??0)>85?'磁盘占用过高':'');
    if($alert==='' && $m->rows('SELECT id FROM bm_instance WHERE host=? AND seen=? AND running=0',[$h->id,$h->seen]))$alert='实例停止';
    if($alert==='' && (($data['cpu']??0)>90||($data['mem']??0)>90)){
        $history=$m->rows('SELECT sample FROM bm_metric WHERE host=? AND minute_at>=? ORDER BY minute_at DESC LIMIT 5',[$h->id,time()-360]);
        if(count($history)===5 && count(array_filter($history,function($row){
            $x=json_decode($row->sample,true);return $x['cpu']>90||$x['mem']>90;
        }))===5)$alert='连续高负载';
    }
    if($alert!==$h->alert && notifyOps('服务器 #'.$h->id.' '.($alert?:'已恢复')))$m->run('UPDATE bm_host SET alert=? WHERE id=?',[$alert,$h->id]);
}
foreach($m->rows("SELECT id,state FROM bm_job WHERE state IN ('failed','rolled_back','rollback_failed','unknown') AND notified=0 LIMIT 10") as $j){
    if(notifyOps('任务 #'.$j->id.' '.['failed'=>'执行失败','rolled_back'=>'已自动回滚','rollback_failed'=>'回滚未通过验证，请人工检查','unknown'=>'失去联系，批次已暂停'][$j->state]))
        $m->run('UPDATE bm_job SET notified=1 WHERE id=?',[$j->id]);
}
