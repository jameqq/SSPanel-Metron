<?php
namespace App\Models;
class Model { public static $parent; public static function find($id,$fields){return self::$parent;} }
class User { public function getUuid(){return 'fixture';} }
class NodeInfoLog { public function save(){return true;} }
namespace App\Controllers;
class BaseController { public function echoJson($response,$res){return $res;} }
namespace Tests;
use Exception;
use App\Utils\AppURI;
use App\Models\Node;
use App\Models\User;
use App\Controllers\Mod_Mu\NodeController;
$base = sys_get_temp_dir().'/reality-test-'.bin2hex(random_bytes(6));
mkdir($base.'/src/Utils',0700,true);
copy(__DIR__.'/../src/Utils/RealityCapability.php',$base.'/src/Utils/RealityCapability.php');
require $base.'/src/Utils/RealityCapability.php';
foreach (['Utils/SubscriptionSpec','Models/Node','Utils/Tools','Utils/URL','Utils/AppURI','Controllers/Mod_Mu/NodeController'] as $name) require __DIR__.'/../src/'.$name.'.php';
function report($value,$profile=null,$version=null) {
    $req = new class {
        public $body;
        public function getParam($k){return '1';}
        public function getParsedBody(){return $this->body;}
    };
    $req->body=$value===null?[]:['reality_requires_x25519mlkem768'=>$value];
    if ($profile!==null) $req->body['vless_profile']=$profile;
    if ($version!==null) $req->body['backend_version']=$version;
    (new NodeController)->info($req,null,['id'=>42]);
}
function check($expected,$id=42,$tls='reality',$host='sample.invalid'){
    $n=new Node;
    $n->id=$id; $n->name='sample'; $n->node_class=1; $n->sort=15;
    $n->server="$host;443;0;tcp;tls;security=$tls|host=test.invalid|enable_vless=1";
    $r=AppURI::getClashMetaURI($n->getV2RayItem(new User));
    if (($r['reality-opts']['support-x25519mlkem768']??null)!==$expected) throw new Exception("unexpected output for $id $tls");
    return $n->server;
}
$path=$base.'/storage/manager/reality/42';
report(null);check(true);check(null,42,'tls');
report('false');check(true);
report(false);check(null);
report(null);check(null);
touch($path,time()-86410);clearstatcache();check(true);
report(true);check(true);
function expect($ok,$name){if(!$ok)throw new Exception($name);}
$n=new Node;
$n->id=42;$n->sort=15;$n->name='东京 / A';$n->node_class=1;
$n->server='test.invalid;443;0;xhttp;tls;security=reality|host=cdn.invalid|sni=sni.invalid|publicKey=demo|shortId=ab|path=/route?a=x&b=1|mode=packet-up|flow=xtls-rprx-vision|encryption=demo+value=|no_grpc_header=true|outside_port=9443|relayserver=relay.invalid';
foreach ([true,false] as $active) {
    report(true,['vision'=>$active,'encrypted'=>true,'transport'=>'splithttp','private'=>'never-store']);
    expect(strpos(file_get_contents($path),'never-store')===false,'profile fields');
    $i=$n->getV2RayItem(new User);
    $m=AppURI::getClashMetaURI($i);
    $uri=AppURI::getV2RayNURI($i);
    expect($uri===AppURI::getShadowrocketURI($i),'Shadowrocket');
    parse_str(parse_url($uri,PHP_URL_QUERY),$q);
    expect($m['server']==='relay.invalid' && parse_url($uri,PHP_URL_PORT)===9443,'relay');
    expect($q['encryption']==='demo+value=' && $m['encryption']===$q['encryption'],'encryption');
    expect($m['servername']==='sni.invalid' && $q['host']==='cdn.invalid' && $q['sni']===$m['servername'],'SNI');
    expect($m['xhttp-opts']['path']===$q['path'] && $q['mode']==='packet-up','path');
    expect(json_decode($q['extra'])->noGRPCHeader===true && $m['xhttp-opts']['no-grpc-header']===true,'extra');
    expect(isset($q['flow'])===$active && isset($m['flow'])===$active,'effective flow');
    expect(!isset($q['support-x25519mlkem768']) && $m['reality-opts']['support-x25519mlkem768'],'separate protocols');
    expect(\App\Utils\RealityCapability::diagnose($n)['后端传输']==='xhttp','diagnostics');
}
Node::$parent=$n;
$child=new Node;
$child->parent_node_id=42;$child->sort=15;$child->id=43;$child->name='Child';$child->node_class=1;
$child->server=$n->server;
report(false);
expect(!$child->getV2RayItem(new User)['_reality_hybrid'],'same backend');
$child->server=str_replace('publicKey=demo','publicKey=other',$n->server);
expect($child->getV2RayItem(new User)['_reality_hybrid'],'different key');
$i=$n->getV2RayItem(new User);
$i['extra']='{"noGRPCHeader":false,"xPaddingBytes":"100-200"}';
expect(AppURI::getClashMetaURI($i)['xhttp-opts']['no-grpc-header']===false,'extra override');
$profile=['vision'=>true,'encrypted'=>true,'transport'=>'splithttp','xhttp_mode'=>'packet-up','public_sha256'=>str_repeat('a',64)];
report(true,$profile,'9.12.32');
$r=\App\Utils\RealityCapability::read(42);
expect($r['transport']==='xhttp' && $r['mode']==='packet-up' && $r['version']==='9.12.32' && $r['digest']===$profile['public_sha256'],'capability fields');
report(true,['xhttp_mode'=>'other','public_sha256'=>'invalid']+$profile,'invalid');
$r=\App\Utils\RealityCapability::read(42);
expect(!isset($r['mode']) && !isset($r['version']) && !isset($r['digest']),'reject malformed metadata');
\App\Utils\RealityCapability::invalidate(42);
$h=new Node;
$h->id=42;$h->name='test';
$h->server='host.invalid;port=443|port_hop_enable=1|mport=25000-25010|hop_interval=15';
$u=new User;$u->passwd='test';
foreach ([null,false,true] as $ready) {
    if ($ready!==null) \App\Utils\RealityCapability::report(42,null,null,'9.12.33','Hysteria2',['ready'=>$ready,'port'=>443,'ports'=>'25000-25010']);
    $hy=$h->getHysteria2Item($u);
    expect($hy['mport']===($ready?'25000-25010':'') && $hy['hop_interval']===($ready?15:0),'managed fallback');
    foreach (['getShadowrocketURI','getV2RayNURI'] as $fn) expect((strpos(AppURI::$fn($hy),'mport=')!==false)===(bool)$ready,'URI gate');
    expect(isset(AppURI::getClashMetaURI($hy)['ports'])===(bool)$ready && isset(AppURI::getSingBoxURI($hy)['server_ports'])===(bool)$ready,'client gate');
}
$h->server=str_replace('25010','25011',$h->server);
expect(!$h->getHysteria2Item($u)['mport'],'changed range');
\App\Utils\RealityCapability::invalidate(42);
expect(\App\Utils\RealityCapability::read(42)===[],'expire on edit');
unlink($base.'/src/Utils/RealityCapability.php');
foreach (['src/Utils','src','storage/manager/reality','storage/manager','storage',''] as $d) rmdir($base.'/'.$d);
echo "REALITY, relay, Vision, VLESS, Shadowrocket and ClashMeta OK\n";
