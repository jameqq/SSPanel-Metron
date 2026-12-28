<?php
if(PHP_SAPI!=='cli')exit(1);
require 'app/predefine.php';require 'vendor/autoload.php';require 'config/.config.php';require 'app/envload.php';require 'config/.metron_setting.php';
App\Services\Boot::bootDb();
$db=(new App\Models\Node)->getConnection();
$db->disableQueryLog();
$dir=getcwd().'/storage/manager/';
$mode=$argv[1]??'check';
if($mode==='schema'){
    foreach(explode(';',file_get_contents(__DIR__.'/ops8.sql')) as $sql)if(trim($sql)!=='')$db->statement($sql);
    exit;
}
if($mode==='daily'||$mode==='recent'){
    $lock=fopen($dir.'daily.lock','c');
    if(!flock($lock,LOCK_EX|LOCK_NB))exit;
    $today=strtotime('today');
    $db->statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
    for($i=1;$i<=($mode==='daily'?30:2);$i++){
        $day=$today-86400*$i;
        $db->statement('INSERT INTO ops8_days(day_at,node_id,user_id,raw_bytes,billed,charged,late_bytes)
            SELECT ?,node_id,user_id,SUM(raw_bytes),SUM(billed),SUM(billed-prior_bytes),SUM(late_bytes)
            FROM ops_hour WHERE hour_at>=? AND hour_at<? GROUP BY node_id,user_id
            ON DUPLICATE KEY UPDATE raw_bytes=VALUES(raw_bytes),billed=VALUES(billed),charged=VALUES(charged),late_bytes=VALUES(late_bytes)',[$day,$day,$day+86400]);
        usleep(50000);
    }
    $db->delete("DELETE FROM ops_kv WHERE name LIKE 'chart8:%' AND stamp<? LIMIT 2000",[time()-86400]);
    $db->delete('DELETE FROM ops8_days WHERE day_at<? LIMIT 5000',[$today-92*86400]);
    $db->delete('DELETE FROM ops8_reports WHERE hour_at<? LIMIT 5000',[$today-92*86400]);
    touch($dir.'daily.ok');
    echo "ARCHIVE_OK\n";
    exit;
}
if($mode!=='check')exit(2);
$m=App\Services\BackendManager::open();
$ok=true;
function verifyOps($label,$value){
    global $ok;
    echo $label,($value?" OK\n":" FAIL\n");
    if(!$value)$ok=false;
}
foreach(['amd64','arm64'] as $arch){
    $path=getcwd().'/public/manager/linux-'.$arch;
    verifyOps($arch,is_file($path)&&is_file($path.'.sig')&&filesize($path.'.sig')===64&&sodium_crypto_sign_verify_detached(file_get_contents($path.'.sig'),file_get_contents($path),hex2bin($m->panelKey())));
}
foreach(['ops8_days','ops8_changes','ops8_reports','ops9_host','ops10_host','ops10_step'] as $table)verifyOps($table,$db->getSchemaBuilder()->hasTable($table));
verifyOps('probe',$m->dashboard(0)['probe']);
verifyOps('backup',trim((string)@file_get_contents('/var/lib/sspanel-ops8/result'))==='ok' && filemtime('/var/lib/sspanel-ops8/result')>time()-93600);
verifyOps('archive',@filemtime($dir.'daily.ok')>time()-7200);
verifyOps('cron',is_readable('/etc/cron.d/sspanel-ops8')&&is_readable('/etc/cron.d/sspanel-manager'));
foreach($m->rows('SELECT id,info,seen FROM bm_host WHERE revoked=0 AND seen>0') as $h){
    $info=json_decode($h->info);
    verifyOps('host#'.$h->id.' '.($info->agent??'unknown'),$h->seen>time()-120&&($info->link??'')==='ok');
}
exit($ok?0:1);
