<?php
// Run as the site user under cron, independently of FPM and the database job.
if (PHP_SAPI!=='cli') exit(1);
umask(0077);
$dir=getcwd().'/storage/manager';
$lock=fopen($dir.'/watch.lock','c');
if(!flock($lock,LOCK_EX|LOCK_NB))exit;
require 'app/predefine.php'; require 'vendor/autoload.php'; require 'config/.config.php'; require 'app/envload.php'; require 'config/.metron_setting.php';
$file=$dir.'/watch.json';
$old=json_decode((string)@file_get_contents($file),true)?:[];
$now=time();
$free=disk_free_space('.');
$total=disk_total_space('.');
$used=$total>0?(int)ceil(100*(1-$free/$total)):100;
$level=0;
foreach([75,85,90,95] as $t)if($used>=$t)$level=$t;
$history=array_filter($old['history']??[],static function($v,$k)use($now){return $k>=$now-90000;},ARRAY_FILTER_USE_BOTH);
$start=array_key_first($history);
$days=null;
if($start && $now-$start>=21600 && $history[$start]-$free>104857600)
    $days=round($free*($now-$start)/86400/($history[$start]-$free),1);
if(!$history||array_key_last($history)<=$now-1800)$history[$now]=$free;
$binlog=$old['binlog']??null;
$binlogAt=$old['binlogAt']??0;
$checks=[];
$admins=$old['admins']??[];
try {
    App\Services\Boot::bootDb();
    $db=(new App\Models\Node)->getConnection();
    $waiting=$db->select("SELECT COUNT(*) AS n FROM information_schema.processlist WHERE state='waiting for handler commit' AND time>=15")[0]->n;
    $admins=array_column($db->select('SELECT DISTINCT telegram_id FROM user WHERE is_admin=1 AND telegram_id>0'),'telegram_id');
    if ($now-$binlogAt>=1800 || ($argv[1]??'')==='check') {
        $binlogAt=$now;
        try {
            $binlog=round(array_sum(array_column($db->select('SHOW BINARY LOGS'),'File_size'))/1073741824,2);
        } catch(Throwable $e) {
            $binlog=null;
            try {
                // On a local database, use file sizes without reading the logs.
                $log=$db->select('SELECT @@hostname AS server_name, @@global.log_bin_basename AS prefix_path')[0];
                if ($log->server_name===gethostname() && preg_match('~^/[\w./-]+$~D',(string)$log->prefix_path)) {
                    $sizes=[];
                    foreach (@glob($log->prefix_path.'.[0-9]*')?:[] as $path) {
                        if (!ctype_digit(substr($path,strlen($log->prefix_path)+1))) continue;
                        $sizes[]=@filesize($path);
                    }
                    if ($sizes && !in_array(false,$sizes,true)) $binlog=round(array_sum($sizes)/1073741824,2);
                }
            } catch(Throwable $ignored) {
                // The log size is optional on restricted or older servers.
            }
        }
    }
    $checks['数据库']=true;
    $checks['提交积压']=$waiting<5;
} catch(Throwable $e){$checks['数据库']=false;}
$host=parse_url($_ENV['baseUrl']??'',PHP_URL_HOST);
if($host){
    $ch=curl_init('https://'.$host.'/auth/login');
    curl_setopt_array($ch,[CURLOPT_RESOLVE=>[$host.':443:127.0.0.1'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>6]);
    curl_exec($ch);
    $checks['本机登录页']=curl_getinfo($ch,CURLINFO_HTTP_CODE)===200;
    curl_close($ch);
}
$checks['定时任务']=@filemtime($dir.'/alerts.json')>$now-300;
$checks['内存余量']=!preg_match('/MemAvailable:\s+(\d+)/',file_get_contents('/proc/meminfo'),$mem)||$mem[1]>=65536;
$checks['系统负载']=sys_getloadavg()[0]<max(4,3*preg_match_all('/^processor\s*:/m',file_get_contents('/proc/cpuinfo')));
$counts=$old['counts']??[];
foreach($checks as $name=>$ok)$counts[$name]=$ok?0:min(3,($counts[$name]??0)+1);
$issues=array_keys(array_filter($counts,static function($n){return $n>=3;}));
if($level)$issues[]='磁盘达到 '.$level.'%';
$gb=round($free/1073741824,2);
$sent=[];
foreach($admins as $id){
    $prior=$old['sent'][$id]??[];
    $sent[$id]=$prior;
    if($prior===$issues || empty($_ENV['enable_telegram']) || empty($_ENV['telegram_token']))continue;
    $text="网站巡检\n".($issues?implode('、',$issues):'已恢复正常')."\n磁盘可用 ".$gb.' GiB';
    if($days!==null)$text.="\n按近期净增长预计可用 ".$days.' 天';
    if(($argv[1]??'')!=='tick')continue;
    $ch=curl_init('https://api.telegram.org/bot'.$_ENV['telegram_token'].'/sendMessage');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>['chat_id'=>$id,'text'=>$text],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>5]);
    $result=json_decode(curl_exec($ch),true);
    curl_close($ch);
    if(!empty($result['ok']))$sent[$id]=$issues;
}
if(($argv[1]??'')==='tick'){
    $data=json_encode(['at'=>$now,'free'=>$gb]+compact('binlog','binlogAt','admins','history','sent','counts','days','issues','used'),JSON_THROW_ON_ERROR);
    if(file_put_contents($file.'.new',$data)!==strlen($data)||!rename($file.'.new',$file))exit(1);
}
echo json_encode(compact('checks','binlog','gb','used','days'),JSON_UNESCAPED_UNICODE),PHP_EOL;
