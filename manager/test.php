<?php
// Run from the panel root. Temporary tables vanish with this connection.
if(PHP_SAPI!=='cli')exit(1);
require 'app/predefine.php';require 'vendor/autoload.php';require 'config/.config.php';require 'app/envload.php';require 'config/.metron_setting.php';
require __DIR__.'/../src/Services/BackendManager.php';
App\Services\Boot::bootDb();
$db=(new App\Models\Node)->getConnection();
$db->setReconnector(function(){throw new RuntimeException('reconnect disabled');});
foreach(explode(';',file_get_contents(__DIR__.'/schema.sql').file_get_contents(__DIR__.'/ops8.sql')) as $sql){
    if(trim($sql)!=='')$db->statement(str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql));
}
$db->statement('CREATE TEMPORARY TABLE ss_node (id int primary key,parent_node_id int,node_heartbeat int,sort int default 0,type int default 1)');
$db->statement('INSERT INTO ss_node (id,parent_node_id,node_heartbeat) VALUES (41,0,0),(42,0,0),(43,0,0)');
$db->statement('CREATE TEMPORARY TABLE user_traffic_log (node_id int,u int,d int,log_time int,received_at int,sample_start int,batch_ref binary(16),user_id int DEFAULT 1)');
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
$m->command(1,['op'=>'rename','id'=>$id,'name'=>'香港 A','region'=>'HK']);
ok($m->dashboard()['hosts'][0]->name==='香港 A','rename without new identity');
deny(function()use($reg){callTest($reg,true);},'replay');
$beat=['info'=>['arch'=>'amd64'],'writable'=>true,'instances'=>[
 ['ref'=>'shell:XrayR.service','nodes'=>[41,42],'kind'=>'shell','version'=>'1.0.0','safe'=>true,'running'=>true],
 ['ref'=>'docker:test','nodes'=>[43],'kind'=>'docker','version'=>'2.0.0','safe'=>true,'running'=>true]
]];
callTest($beat);
$i=$m->dashboard()['instances'];
ok(count($i)===2,'multi instance');
$ids=array_column($i,'id');
sort($ids);
$remove=['op'=>'remove_instance','id'=>$ids[1],'expected'=>'[43]'];
deny(function()use($m,$remove){$m->command(1,['expected'=>'[44]']+$remove);},'stale node selection');
$m->run("INSERT INTO bm_release (id,channel,kind,version,arch,source,digest,created) VALUES (1,'Stable','docker','2.0.1','amd64','test','test',0)");
$plan=['op'=>'schedule','ids'=>[$ids[1]],'id'=>1,'due'=>time()+600];
$planId=$m->command(1,$plan)['id'];
deny(function()use($m,$remove){$m->command(1,$remove);},'scheduled upgrade blocks removal');
$m->command(1,['op'=>'unschedule','id'=>$planId]);
$m->command(1,$remove);
deny(function()use($m,$plan){$m->command(1,$plan);},'removed instance cannot be scheduled');
callTest($beat);
ok(count($m->dashboard(2)['removed'])===1 && count($m->dashboard()['instances'])===1,'heartbeat keeps only selected instance removed');
deny(function()use($m,$ids){$m->command(1,['op'=>'backup','ids'=>[$ids[1]],'request'=>bin2hex(random_bytes(16))]);},'removed instance cannot receive tasks');
$m->command(1,['op'=>'restore_instance']+$remove);
callTest($beat);
ok(count($m->dashboard(2)['removed'])===0 && count($m->dashboard()['instances'])===2,'restore on heartbeat');
$op=['op'=>'backup','ids'=>array_merge($ids,$ids),'request'=>bin2hex(random_bytes(16))];
$meta=['op'=>'rename','id'=>$id,'name'=>'香港 A','region'=>'HK','provider'=>'demo','cost'=>'12.34','currency'=>'USD'];
$m->command(1,$meta+['maint_until'=>time()+3600]);
ok($m->dashboard()['hosts'][0]->provider==='demo','host metadata');
deny(function()use($m,$op){$m->command(1,$op);},'maintenance blocks new batch');
$m->command(1,$meta);
$batch=$m->command(1,$op)['id'];
ok($batch===$m->command(1,$op)['id'] && count($m->dashboard()['jobs'])===2,'batch deduplication');
deny(function()use($m,$remove){$m->command(1,$remove);},'pending job blocks removal');
$job=callTest($beat)['job'];
ok(!isset(callTest($beat)['job']),'no duplicate lease');
ok(count($m->rows("SELECT job FROM ops10_step WHERE step='issued'"))===1,'single dispatch record');
ok($m->dashboard(0,0,true)['releases']===[],'light refresh');
$probe=function($detail,$since=0)use($job){
    return callTest(['report'=>['job'=>$job['id'],'state'=>'running','detail'=>$detail,'since'=>$since,'auto'=>true]]);
};
ok(count($job['nodes'])===2,'multi-node probe fixture');
$now=time();
ok(empty($probe('preflight')['healthy']),'stale node API');
$m->run('UPDATE ss_node SET node_heartbeat=?',[$now]);
$old=$m;
$m=new App\Services\BackendManager($db,sodium_crypto_sign_secretkey($server),99);
$m->run('INSERT INTO user_traffic_log VALUES (41,1,1,?,?,NULL,NULL,99),(42,1,1,?,?,NULL,NULL,99)',[$now,$now,$now,$now]);
$passive=$probe('preflight');
ok(!$passive['connected']&&!isset($passive['_probe']),'test traffic alone cannot pass without worker');
$m->run('DELETE FROM user_traffic_log WHERE user_id=99');
$m=$old;
$m->run('INSERT INTO user_traffic_log (node_id,u,d,log_time,received_at,sample_start,batch_ref) VALUES (41,1,1,?,?,NULL,NULL),(42,1,0,?,?,NULL,NULL),(42,1,1,?,?,?,1)',[$now,$now,$now,$now,$now,$now,$now-800]);
$p=$probe('preflight');
ok($p['healthy']&&!$p['connected'],'one way and late batches rejected');
$m->run('INSERT INTO user_traffic_log (node_id,u,d,log_time,received_at,sample_start,batch_ref) VALUES (42,1,1,?,?,?,1)',[$now,$now,$now-10]);
ok($probe('preflight')['connected'],'every node has fresh traffic');
$m->run('UPDATE ss_node SET sort=19 WHERE id=41');
ok(!$probe('preflight')['connected'],'Naive requires an active probe even with recent traffic');
$m->run('UPDATE ss_node SET sort=0 WHERE id=41');
$t=$probe('probe_start')['checked'];
ok($t>=$now&&!$probe('verify',$t)['connected'],'pre-switch traffic rejected');
sleep(1);
$n=time();
$m->run('UPDATE ss_node SET node_heartbeat=?',[$n]);
$m->run('INSERT INTO user_traffic_log (node_id,u,d,log_time,received_at,sample_start,batch_ref) VALUES (41,1,1,?,?,?,1),(42,1,1,?,?,?,1)',[$n,$n,$t,$n,$n,$t-1]);
ok(!$probe('verify',$t)['connected'],'sample crossing switch rejected');
$m->run('INSERT INTO user_traffic_log (node_id,u,d,log_time,received_at,sample_start,batch_ref) VALUES (42,1,1,?,?,?,1)',[$n,$n,$t]);
ok($probe('verify',$t)['connected'],'fresh post-switch samples accepted');
ok(!$probe('verify',$probe('probe_start')['checked'])['connected'],'rollback needs new evidence');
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
$v=$beat;
$v['info']['agent']='1.2.0';
$v['panel_fp']=str_repeat('0',64);
callTest($v);
ok(json_decode($m->dashboard()['hosts'][0]->info)->link==='signature','server key mismatch');
deny(function()use($m,$ids){$m->command(1,['op'=>'backup','ids'=>$ids,'request'=>bin2hex(random_bytes(16))]);},'block jobs with bad signature');
$v['panel_fp']=hash('sha256',hex2bin($pin));
$v['confirmed']=$seq;
callTest($v);
ok(json_decode($m->dashboard()['hosts'][0]->info)->link==='ok','signed round trip');
$m->command(1,['op'=>'rename','id'=>$id,'name'=>'demo','renew_on'=>'2028-02-29','quota_gib'=>'50']);
ok($m->dashboard()['hosts'][0]->quota_gib==50,'quota and leap date');
deny(function()use($m,$id){$m->command(1,['op'=>'rename','id'=>$id,'name'=>'demo','renew_on'=>'2027-02-29']);},'invalid renewal date');
foreach([[100,200,0],[110,215,25],[0,0,25]] as $step){
    $v['info']['rx_total']=$step[0];$v['info']['tx_total']=$step[1];$v['confirmed']=$seq;
    callTest($v);
    ok(json_decode($m->dashboard()['hosts'][0]->info)->bytes===$step[2],'counter delta '.$step[0]);
}
$m->command(1,['op'=>'revoke','id'=>$id]);
deny(function()use($beat){callTest($beat);},'revocation');
$other=$m->command(1,['op'=>'bind','name'=>'demo2','region'=>'test']);
ok(explode('.',$other['code'])[1]!==$code,'independent enrollment codes');
deny(function()use($m,$id){$m->command(1,['op'=>'rename','id'=>$id,'name'=>'bad']);},'revoked identity cannot be renamed');
