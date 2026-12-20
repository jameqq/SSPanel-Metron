<?php
// Run from the panel root. Temporary tables vanish with this connection.
if(PHP_SAPI!=='cli')exit(1);
require 'app/predefine.php';require 'vendor/autoload.php';require 'config/.config.php';require 'app/envload.php';require 'config/.metron_setting.php';
require __DIR__.'/../src/Services/BackendManager.php';
App\Services\Boot::bootDb();
$db=(new App\Models\Node)->getConnection();
$db->setReconnector(function(){throw new RuntimeException('reconnect disabled');});
foreach(explode(';',file_get_contents(__DIR__.'/schema.sql')) as $sql){
    if(trim($sql)!=='')$db->statement(str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql));
}
$db->statement('CREATE TEMPORARY TABLE ss_node (id int primary key,parent_node_id int,node_heartbeat int)');
$db->statement('INSERT INTO ss_node VALUES (41,0,0),(42,0,0),(43,0,0)');
$server=sodium_crypto_sign_keypair();
$m=new App\Services\BackendManager($db,sodium_crypto_sign_secretkey($server));
function ok($v,$msg){if(!$v)throw new Exception($msg);echo 'PASS '.$msg.PHP_EOL;}
function deny($fn,$name){try{$fn();}catch(DomainException $e){ok(true,$name);return;}throw new Exception($name);}
$key=sodium_crypto_sign_keypair();
$bind=$m->command(1,['op'=>'bind','name'=>'demo','region'=>'test']);
list($id,$code,$pin)=explode('.',$bind['code']);
$seq=0;
function callTest($p,$repeat=false){
    global $m,$id,$key,$seq,$pin;
    if(!$repeat)$seq++;
    $raw=json_encode($p+['id'=>(int)$id,'time'=>time(),'seq'=>$seq]);
    $r=$m->exchange($raw,bin2hex(sodium_crypto_sign_detached("bm1\n".$raw,sodium_crypto_sign_secretkey($key))));
    $data=base64_decode($r['data']);
    if (!sodium_crypto_sign_verify_detached(hex2bin($r['sig']),"reply1\n".$data,hex2bin($pin)))throw new Exception('signature');
    return json_decode($data,true);
}
$reg=['code'=>$code,'pub'=>bin2hex(sodium_crypto_sign_publickey($key))];
deny(function()use($reg){callTest(['code'=>'bad']+$reg);},'wrong enrollment');
ok(callTest($reg)['id']==$id,'bind and signed reply');
deny(function()use($reg){callTest($reg,true);},'replay');
$beat=['info'=>['arch'=>'amd64'],'writable'=>true,'instances'=>[
 ['ref'=>'shell:XrayR.service','nodes'=>[41,42],'kind'=>'shell','version'=>'1.0.0','safe'=>true,'running'=>true],
 ['ref'=>'docker:test','nodes'=>[43],'kind'=>'docker','version'=>'2.0.0','safe'=>true,'running'=>true]
]];
callTest($beat);
$i=$m->dashboard()['instances'];
ok(count($i)===2,'multi instance');
$ids=array_column($i,'id');
$op=['op'=>'backup','ids'=>array_merge($ids,$ids),'request'=>bin2hex(random_bytes(16))];
$batch=$m->command(1,$op)['id'];
ok($batch===$m->command(1,$op)['id'] && count($m->dashboard()['jobs'])===2,'batch deduplication');
$job=callTest($beat)['job'];
ok(!isset(callTest($beat)['job']),'no duplicate lease');
callTest(['report'=>['job'=>$job['id'],'state'=>'ok','detail'=>'saved','backup'=>true]]);
ok(!isset(callTest($beat)['job']),'observation window');
$m->run('UPDATE bm_batch SET ready=0');
$next=callTest($beat)['job'];
ok($job['id']!==$next['id'],'rolling upgrade');
$m->run("UPDATE bm_job SET updated=0 WHERE state='running'");
$m->tick();
ok($m->dashboard()['jobs'][0]->batch_state==='paused','offline pause');
callTest(['report'=>['job'=>$next['id'],'state'=>'rollback_failed','detail'=>'rollback']]);
ok($m->dashboard()['jobs'][0]->state==='rollback_failed','late report');
$m->command(1,['op'=>'revoke','id'=>$id]);
deny(function()use($beat){callTest($beat);},'revocation');
