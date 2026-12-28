<?php
// systemd passes a private Unix socket on stdin/stdout. No credentials on the wire.
if(PHP_SAPI!=='cli')exit(1);
umask(0077);
require 'app/predefine.php';require 'vendor/autoload.php';require 'config/.config.php';require 'app/envload.php';require 'config/.metron_setting.php';
App\Services\Boot::bootDb();

function xrayConfig($p)
{
    $stream=['network'=>$p['network'],'security'=>'none'];
    if($p['network']==='xhttp')$stream['xhttpSettings']=$p['xhttp-opts'];
    $tls=['serverName'=>$p['servername']??$p['server'],'fingerprint'=>$p['client-fingerprint']??'chrome'];
    if(isset($p['reality-opts'])){
        $stream['security']='reality';
        $stream['realitySettings']=$tls+['publicKey'=>$p['reality-opts']['public-key'],'shortId'=>$p['reality-opts']['short-id']];
    }elseif(!empty($p['tls'])){
        $stream['security']='tls';
        if(!empty($p['alpn']))$tls['alpn']=$p['alpn'];
        $stream['tlsSettings']=$tls;
    }
    $user=['id'=>$p['uuid'],'flow'=>$p['flow']??'','encryption'=>$p['encryption']??'none'];
    $server=['address'=>$p['server'],'port'=>(int)$p['port']]+$user;
    return ['log'=>['loglevel'=>'none'],'outbounds'=>[['protocol'=>'vless','settings'=>$server,'streamSettings'=>$stream]]];
}

function checkMeta($proxies)
{
    $dir=sys_get_temp_dir().'/metron-'.bin2hex(random_bytes(12));
    if(!mkdir($dir,0700))return false;
    $proc=null;
    try{
        $config=['proxies'=>$proxies,'rules'=>['MATCH,REJECT'],'log-level'=>'silent'];
        if(!file_put_contents($dir.'/config',json_encode($config,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)))return false;
        $proc=proc_open(['/opt/metron-probe/mihomo','-d',$dir,'-f',$dir.'/config','-ext-ctl-unix',$dir.'/s'],
            [['file','/dev/null','r'],['file','/dev/null','w'],['file','/dev/null','w']],$pipes,$dir,['HOME'=>$dir]);
        if(!$proc)return false;
        // Mihomo creates the socket before it has loaded every outbound.
        $q=curl_init('http://localhost/proxies');
        curl_setopt_array($q,[CURLOPT_UNIX_SOCKET_PATH=>$dir.'/s',CURLOPT_PROXY=>'',CURLOPT_TIMEOUT_MS=>150,CURLOPT_RETURNTRANSFER=>true]);
        $names=array_column($proxies,'name');
        $until=microtime(true)+1.3;
        do{
            if(!proc_get_status($proc)['running'])return false;
            usleep(25000);
            $ready=json_decode(curl_exec($q),true)['proxies']??[];
            $missing=array_diff($names,array_keys($ready));
        }while($missing && microtime(true)<$until);
        if($missing)return false;
        foreach(['cp.cloudflare.com','www.gstatic.com'] as $host){
            if(checkTarget($proxies,$dir,$host))return true;
        }
        return false;
    }finally{
        if($proc){proc_terminate($proc);proc_close($proc);}
        foreach(glob($dir.'/*') as $path)unlink($path);
        rmdir($dir);
    }
}

function checkTarget($proxies,$dir,$host)
{
    $pool=curl_multi_init();
    $list=[];
    foreach($proxies as $proxy){
        $c=curl_init('http://localhost/proxies/'.$proxy['name'].'/delay?timeout=2650&url=https%3A%2F%2F'.$host.'%2Fgenerate_204&expected=204');
        curl_setopt_array($c,[CURLOPT_UNIX_SOCKET_PATH=>$dir.'/s',CURLOPT_PROXY=>'',CURLOPT_TIMEOUT_MS=>2850,CURLOPT_RETURNTRANSFER=>true]);
        if(curl_multi_add_handle($pool,$c)!==CURLM_OK)return false;
        $list[]=$c;
    }
    do{
        if(curl_multi_exec($pool,$active)!==CURLM_OK)return false;
        if($active && curl_multi_select($pool,0.1)===-1)usleep(10000);
    }while($active);
    foreach($list as $c){
        $response=json_decode(curl_multi_getcontent($c),true);
        if(curl_errno($c)||curl_getinfo($c,CURLINFO_RESPONSE_CODE)!==200||empty($response['delay']))return false;
    }
    return true;
}

function checkNodes($ids)
{
    $uid=trim(file_get_contents('storage/manager/probe-user'));
    if(!ctype_digit($uid)||!$ids||count($ids)>32)return false;
    $user=App\Models\User::find((int)$uid);
    if(!$user||!$user->enable||$user->is_admin||$user->is_multi_user||strtotime($user->expire_in)<=time()
        ||strtotime($user->class_expire)<=time()||$user->transfer_enable<=$user->u+$user->d)return false;
    $methods=[1=>'getSS2022Item',11=>'getV2RayItem',12=>'getV2RayItem',14=>'getTrojanItem',15=>'getV2RayItem',16=>'getHysteria2Item',18=>'getAnyTlsItem',19=>'getNaiveItem'];
    $meta=$xray=$naive=[];
    foreach($ids as $id){
        $n=App\Models\Node::find($id);
        if(!$n||$n->type!=1||$n->parent_node_id||$n->node_class>$user->class||($n->node_group && $n->node_group!=$user->node_group))return false;
        $method=$methods[$n->sort]??null;
        if(!$method||!($item=$n->$method($user)))return false;
        if((int)$n->sort===19){
            foreach($n->getNaiveItems($user) as $line){
                $naive[]=['node'=>(int)$id]+App\Utils\AppURI::getClashMetaURI($line);
            }
            continue;
        }
        $p=App\Utils\AppURI::getClashMetaURI($item);
        if(!$p||!empty($p['skip-cert-verify']))return false;
        $p['name']='node-'.(int)$id;
        $net=$p['network']??'';
        if($net==='xhttp'||($net==='tcp' && isset($p['reality-opts']))){
            if($p['type']!=='vless'||!empty($item['extra'])||!empty($item['ech']))return false;
            $xray[]=xrayConfig($p);
        }else $meta[]=$p;
    }
    if(!$naive)return checkWithCore($xray,$meta);
    return checkWithCore($naive,$meta,true,$xray);
}

function checkWithCore($configs,$meta,$isNaive=false,$xray=[])
{
    if(!$configs)return checkMeta($meta);
    $json=json_encode($configs,JSON_THROW_ON_ERROR);
    $proc=proc_open([$isNaive?'/opt/metron-probe/naive':'/opt/metron-probe/xhttp'],[['pipe','r'],['file','/dev/null','w'],$isNaive?['pipe','w']:['file','/dev/null','w']],$pipes,null,[]);
    if(!$proc)return false;
    $written=fwrite($pipes[0],$json);
    fclose($pipes[0]);
    $other=$xray?checkWithCore($xray,$meta):(!$meta||checkMeta($meta));
    if(!$isNaive)return proc_close($proc)===0 && $written===strlen($json) && $other;
    $errors=trim(stream_get_contents($pipes[2],4096));
    fclose($pipes[2]);
    $status=proc_close($proc);
    if($written!==strlen($json) || ($status!==0 && ($status!==1 || !preg_match('/^\d+(?:\n\d+)*$/D',$errors))))return false;
    $failed=$errors===''?[]:array_map('intval',explode("\n",$errors));
    $results=[];
    foreach($configs as $i=>$row){
        $results[$row['node']][$row['protocol']==='quic'?'h3':'h2']=!in_array($i,$failed,true);
    }
    foreach($results as $id=>$lines){
        $path='storage/manager/naive/probe-'.$id.'.json';
        $tmp=$path.'.'.getmypid();
        if(file_put_contents($tmp,json_encode(['at'=>time(),'lines'=>$lines]))!==false)rename($tmp,$path);
    }
    return $status===0 && !$failed && $other;
}

function requestedNodes()
{
    $request=json_decode(fgets(STDIN,4096),true);
    if(!is_array($request)||count($request)!==2)return [];
    list($job,$ids)=$request;
    if(!is_int($job)||!is_array($ids)||!$ids||array_filter($ids,'is_int')!==$ids)return [];
    $db=(new App\Models\Node)->getConnection();
    $rows=$db->select("SELECT j.expected FROM bm_job j JOIN bm_batch b ON j.batch=b.id
        JOIN bm_instance i ON i.id=j.instance JOIN bm_host h ON h.id=i.host
        WHERE j.id=? AND j.state='running' AND j.detail IN ('preflight','verify') AND j.updated>=?
        AND b.action IN ('upgrade','restart','rollback') AND h.revoked=0 AND h.writable=1",[$job,time()-10]);
    if(!$rows||array_diff($ids,json_decode($rows[0]->expected,true)))return [];
    return array_unique($ids);
}

try{
    $ids=($argv[1]??'')==='--check'?array_map('intval',array_slice($argv,2)):requestedNodes();
    $ok=checkNodes($ids);
}catch(Throwable $e){$ok=false;}
echo $ok?"OK\n":"FAIL\n";
