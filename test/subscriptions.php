<?php
require __DIR__.'/reality.php';
require __DIR__.'/../src/Utils/SubscriptionHealth.php';
use App\Utils\SubscriptionSpec as S;
use App\Utils\SubscriptionHealth as H;
use App\Utils\AppURI as A;
use App\Models\Node;
use App\Models\User;
use function Tests\expect;
$key=rtrim(strtr(base64_encode(str_repeat('a',32)),'+/','-_'),'=');
$enc='mlkem768x25519plus.native.0rtt.'.$key;
expect(S::publicDigest($enc)===hash('sha256','mlkem768x25519plus.native.'.$key),'digest');
expect(S::error(15,['encryption'=>'bad']) && !S::error(15,['encryption'=>$enc]),'encryption validation');
expect(S::error(15,['extra'=>'{"xPaddingBytes":"100-1"}']) && S::error(16,['ports'=>'1,65536']),'range');
foreach (['1023','1024-2000,2000-3000','','443'] as $ports) expect(S::error(16,['port_hop_enable'=>'1','mport'=>$ports])!==null,'managed invalid');
expect(!S::error(16,['port_hop_enable'=>'1','mport'=>'443,20000-20100']),'managed range');
expect(count(\App\Utils\RealityCapability::targetIssues(['security'=>'reality','sni'=>'other','shortId'=>'00'],['names'=>['example.org'],'short_hashes'=>[hash('sha256','11')],'target_tls'=>'failed']))===3,'target diagnostics');
$n=new Node;
$n->name='Test';$n->node_class=1;$n->id=0;
$u=new User;$u->passwd='test';
$n->server='example.org;port=18443|sni=example.org|version=3';
$masque=A::masqueEndpoint($n->getMasqueItem($u));
expect($masque['type']==='masque-client' && $masque['version']===3 && $masque['server_port']===18443 && $masque['tls']===['enabled'=>true,'server_name'=>'example.org'],'MASQUE TLS');
expect($masque['password']===hash_hmac('sha256','metron/masque/password',$u->getUuid()) && strlen($masque['username'])===24,'MASQUE credentials');
$n->server='example.org;port=18443|version=1|sni=example.org';
expect($n->getMasqueItem($u)===[],'MASQUE reject invalid version');
foreach ([2,3] as $v) {
    $n->server='example.org;port=18443|sni=example.org|version='.$v;
    $m=$n->getMasqueItem($u);
    $ng=parse_url(A::smartURI($m,'v2rayng'));
    expect(($ng['scheme']??'')==='masque' && !isset($ng['user']) && $ng['port']===18443,'MASQUE Android URI');
    parse_str($ng['query'],$params);
    expect($params['alpn']==='h'.$v && $params['sni']==='example.org' && !isset($params['publickey']),'MASQUE Android TLS');
    expect(json_decode($params['headers'],true)===['Authorization'=>'Basic '.base64_encode($m['username'].':'.$m['passwd'])],'MASQUE Android auth');
    $uri=A::smartURI($m,'v2rayn');
    $record=json_decode(base64_decode(strtr(substr($uri,strlen('v2rayn://masque/')),'-_','+/')),true);
    expect($record['ConfigType']===14 && $record['Alpn']==='h'.$v && $record['Username']===$m['username'] && $record['Password']===$m['passwd'],'MASQUE v2rayN');
    expect(A::smartURI($m,'generic')===null && A::smartURI($m,'passwall')===null && A::smartURI($m,'shadowrocket')===null,'MASQUE client guard');
}
$n->server='origin.invalid;port=443|obfs=salamander|obfs_password=demo|mport=440-460,500|hop_interval=15|sni=test.invalid';
$i=$n->getHysteria2Item($u);
$m=A::getClashMetaURI($i);$s=A::getSingBoxURI($i);
expect($m['ports']==='440-460,500' && $m['hop-interval']===15 && $s['server_ports']===['440:460','500:500'] && $s['hop_interval']==='15s' && !isset($s['server_port']),'hopping');
expect(strpos(A::getV2RayNURI($i),'mport=440-460%2C500')!==false,'mport');
foreach (['v2rayN/8.0.6'=>'v2rayn','v2rayNG/2.3'=>'v2rayng','v2rayN/7.25.6'=>'v2rayn-uri','Shadowrocket/3445'=>'shadowrocket','Mozilla/5.0'=>'generic',''=>'generic'] as $ua=>$client) {
    expect(S::client(null,$ua)===$client && S::client('generic',$ua)==='generic','user agent');
}
expect(S::client('v2rayng','v2rayN/8.0.6')==='v2rayng' && S::client([], 'Chrome')==='generic','override');
expect(A::smartURI(['type'=>'tuic'],'v2rayng')===null && A::smartURI(['type'=>'naive'],'generic')===null,'filter');
foreach (['AsusWRT-Merlin/vendor/fancyss/hndv8/full/3.3.9'=>'fancyss','AsusWRT/fancyss/mtk/lite/3.3.9'=>'fancyss-lite','OpenWrt-PassWall/25'=>'passwall'] as $ua=>$client) {
    expect(S::client(null,$ua)===$client && strpos(A::smartURI($i,$client),'hop-interval=15')!==false,'router '.$client);
}
expect(S::client('fancyss','fancyss/mtk/lite/3')==='fancyss-lite' && A::smartURI(['type'=>'tuic'],'fancyss-lite')===null,'lite');
$nitem=['type'=>'naive','address'=>'example.invalid','port'=>443,'sni'=>'example.invalid','username'=>'user','passwd'=>'demo','remark'=>'Test'];
foreach (['https','quic'] as $protocol) {
    $nitem['protocol']=$protocol;
    $scheme=$protocol==='quic'?'http3':'http2';
    $link=A::smartURI($nitem,'shadowrocket');
    expect($link===A::getShadowrocketURI($nitem) && strpos($link,$scheme.'://'.base64_encode('user:demo@example.invalid:443').'?')===0,'Shadowrocket list '.$protocol);
    parse_str(parse_url($link,PHP_URL_QUERY),$params);
    expect($params['peer']==='example.invalid' && $params['padding']==='1' && $params['alpn']===($protocol==='quic'?'h3':'h2,http/1.1'),'Shadowrocket Naive parameters');
    foreach (['v2rayn','fancyss','passwall'] as $client) expect(A::smartURI($nitem,$client)==='naive+'.$protocol.'://user:demo@example.invalid:443#Test','naive '.$client);
    foreach (['v2rayng','generic','v2rayn-uri','fancyss-lite'] as $client) expect(A::smartURI($nitem,$client)===null,'excluded '.$client);
}
$native=A::smartURI($i,'v2rayn');
$extra=json_decode(base64_decode(strtr(ltrim(parse_url($native,PHP_URL_PATH),"/"),'-_','+/')),true);
expect($extra['ProtoExtraObj']['HopInterval']==='15' && $extra['ProtoExtraObj']['Ports']==='440-460,500','desktop interval');
expect(A::smartURI($i,'v2rayng')===A::getV2RayNURI($i),'android standard');
$n->server='origin.invalid;port=443|sni=server.invalid|alpn=h3|zero_rtt_handshake=0';
$t=$n->getTuicItem($u);
expect(A::getClashMetaURI($t)['reduce-rtt']===false && A::getSingBoxURI($t)['congestion_control']==='bbr','tuic');
$n->sort=15;
$n->server='edge.invalid;443;0;xhttp;tls;sni=test.invalid|fp=firefox|extra={"noGRPCHeader":true,"scMaxEachPostBytes":1000000,"xPaddingBytes":"100-900","xmux":{"maxConcurrency":"4-8"},"downloadSettings":{"address":"down.invalid","port":443,"security":"tls","tlsSettings":{"serverName":"down.invalid"},"xhttpSettings":{"path":"/d"}}}';
$x=$n->getV2RayItem($u);$m=A::getClashMetaURI($x);
expect($m['client-fingerprint']==='firefox' && $m['xhttp-opts']['download-settings']['path']==='/d' && $m['xhttp-opts']['reuse-settings']['max-concurrency']==='4-8' && $m['xhttp-opts']['no-grpc-header'],'xhttp');
expect(A::getSingBoxURI($x)===null,'sing filter');
$x['net']='ws';unset($x['extra']);$x['ech']='query.invalid+https://dns.invalid/query';
expect(A::getSingBoxURI($x)['tls']['ech']['query_server_name']==='query.invalid','ech');
$x['flow']='xtls-rprx-vision';$x['_inactive_vision']=true;
expect(!isset(A::getSingBoxURI($x)['flow']),'inactive vision');
$n->server='origin.invalid;port=443|outside_port=8443|relayserver=relay.invalid|sni=sni.invalid';
$j=$n->getTrojanItem($u);
expect(!in_array('trojan',S::MIXED,true),'no trojan in mixed subscriptions');
foreach (['generic','v2rayn','v2rayng','shadowrocket','passwall','fancyss','fancyss-lite'] as $client) {
    expect(A::smartURI($j,$client)===null,'exclude trojan from sub=5 '.$client);
}
expect(A::getClashMetaURI($j)['server']==='relay.invalid' && A::getClashMetaURI($j)['port']===8443 && A::getClashMetaURI($j)['sni']==='sni.invalid','trojan');
$c=['total'=>20,'failed'=>1,'mismatch'=>0];
expect(H::alert($c,[])!=='' && H::alert($c,$c)==='' && H::alert(array_merge($c,['total'=>10]),$c)!=='','alert');
if (isset($argv[1]) && $argv[1]==='fixtures') {
    $meta=[];$sb=[];
    $vm=['type'=>'vmess','address'=>'vm.invalid','port'=>443,'tls'=>'tls','net'=>'ws','path'=>'/ws'];
    $ss=['type'=>'ss','address'=>'ss.invalid','port'=>8443,'method'=>'2022-blake3-aes-128-gcm','passwd'=>base64_encode(str_repeat('a',16))];
    foreach ([$vm,$ss,$i,$t,$j,$x,array_merge($x,['type'=>'anytls','passwd'=>'demo','address'=>'test.invalid','alpn'=>['h3']])] as $k=>$a) {
        $a['id']='00000000-0000-4000-8000-000000000042';$a['remark']='sample'.$k;
        $meta[]=A::getClashMetaURI($a);$sb[]=A::getSingBoxURI($a);
    }
    $m['uuid']=$a['id'];$meta[]=$m;
    echo 'META '.json_encode(['proxies'=>$meta],JSON_UNESCAPED_SLASHES).PHP_EOL;
    echo 'SING '.json_encode(['outbounds'=>$sb]).PHP_EOL;
}
foreach (['v2rayn','v2rayng','shadowrocket','generic','v2rayn-uri','fancyss','passwall','fancyss-lite'] as $client) {
    expect(S::supports('masque',$client)===in_array($client,['v2rayn','v2rayng'],true),'MASQUE matrix '.$client);
    expect(!S::supports('trojan',$client) && S::supports('vless',$client),'smart protocol guard '.$client);
    expect(S::supports('naive',$client)===in_array($client,['v2rayn','shadowrocket','fancyss','passwall'],true),'Naive matrix '.$client);
}
echo "Contract tests passed\n";
