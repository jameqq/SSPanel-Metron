<?php
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/test.php';
require __DIR__.'/sync-releases.php';
$feed=json_decode(bmReleaseGet('https://api.github.com/repos/jameqq/XrayRP/releases?per_page=10',4194304),true,32,JSON_THROW_ON_ERROR);
$first=bmSyncVersions($m,$feed,0,'bmReleaseGet');
ok($first['added']===2 && !$first['conflicts'] && !$first['pending'],'published Linux digests');
$s=$first['since'];
$repeat=bmSyncVersions($m,$feed,$s,'bmReleaseGet');
ok($repeat['added']===0 && count($m->dashboard()['releases'])===2,'no duplicates');
$proof='SHA2-256= '.str_repeat('a',64)."\n";
$fake=function($version)use($proof){
    $tag='V.'.$version;
    $assets=[];
    foreach(['64','arm64-v8a'] as $cpu)foreach(['','.dgst'] as $ext){
        $name="XrayR-linux-$cpu.zip$ext";
        $assets[]=['name'=>$name,'browser_download_url'=>"https://github.com/jameqq/XrayRP/releases/download/$tag/$name",'state'=>'uploaded','digest'=>'sha256:'.($ext?hash('sha256',$proof):str_repeat('a',64))];
    }
    return ['tag_name'=>$tag,'draft'=>false,'prerelease'=>false,'published_at'=>gmdate('c',time()+3600),'assets'=>$assets];
};
$download=function()use($proof){return $proof;};
$next=$fake('10.1.1');
$incomplete=$next;
array_pop($incomplete['assets']);
$pre=['prerelease'=>true]+$fake('10.1.2');
$draft=['draft'=>true]+$fake('10.1.3');
$res=bmSyncVersions($m,[$pre,$draft,$incomplete],$s,$download);
ok($res['added']===1 && $res['pending']===1,'partial release, draft and pre-release');
$res=bmSyncVersions($m,[$next],$s,function(){return 'broken';});
ok($res['added']===0 && $res['conflicts']===1,'bad checksum rejected');
$res=bmSyncVersions($m,[$next],$s,$download);
ok($res['added']===1 && !$res['pending'],'retry missing architecture');
$next['assets'][0]['digest']='sha256:'.str_repeat('b',64);
$res=bmSyncVersions($m,[$next],$s,$download);
ok(!$res['added'] && $res['conflicts']===1 && count($m->dashboard()['releases'])===4,'version overwrite rejected');
ok(count($m->dashboard()['jobs'])===2 && !count($m->dashboard()['schedules']),'unchanged job and schedule counts');

$tags=bmDockerTags();
$docker=bmSyncDocker($m,$tags,0,'bmDockerManifest');
ok($docker['added']===2 && !$docker['pending'] && !$docker['conflicts'],'Docker Hub and registry agree for both Linux architectures');
$repeat=bmSyncDocker($m,$tags,$docker['since'],function(){throw new Exception('unexpected manifest download');});
ok(!$repeat['added'] && !$repeat['pending'] && !$repeat['conflicts'],'no duplicate images or repeated pulls');
$rows=$m->rows("SELECT source,arch,digest FROM bm_release WHERE kind='docker'");
ok(count($rows)===2 && $rows[0]->digest===$rows[1]->digest && $rows[0]->source==='docker.io/jamqi20/xray2023:'.$docker['latest'],'one fixed tag, one verified index');
$child='sha256:'.str_repeat('d',64);
$index=json_encode(['manifests'=>[['platform'=>['os'=>'linux','architecture'=>'amd64'],'digest'=>$child]]]);
$fixed=['name'=>'20990101','tag_last_pushed'=>'2099-01-01T00:00:00Z','tag_status'=>'active','digest'=>'sha256:'.hash('sha256',$index),
    'images'=>[['os'=>'linux','architecture'=>'amd64','digest'=>$child]]];
$read=function()use($index){return $index;};
$res=bmSyncDocker($m,[$fixed],0,function(){throw new Exception('offline');});
ok($res['pending']===1 && !$res['added'],'registry offline');
$res=bmSyncDocker($m,[$fixed],0,function(){return 'tampered';});
ok($res['conflicts']===1 && !$res['added'],'reject wrong index digest');
$bad=$fixed;
$bad['images'][0]['architecture']='arm64';
$res=bmSyncDocker($m,[$bad],0,$read);
ok($res['conflicts']===1 && !$res['added'],'reject wrong platform');
$res=bmSyncDocker($m,[['name'=>'latest']+$fixed,['name'=>'nightly']+$fixed,$fixed],0,$read);
ok($res['added']===1 && !$res['pending'] && !$res['conflicts'],'retry fixed tag only');
$fixed['digest']='sha256:'.str_repeat('f',64);
$res=bmSyncDocker($m,[$fixed],0,$read);
ok($res['conflicts']===1 && !$res['added'],'preserve original pin on changed tag');
ok(count($m->dashboard()['jobs'])===2 && !count($m->dashboard()['schedules']),'Docker sync creates no new jobs');
