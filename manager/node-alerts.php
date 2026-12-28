<?php
if(PHP_SAPI!=='cli')exit(1);

// Called under the existing tick lock. Store only IDs, stable states and pending times.
function nodeAlertStep($nodes,$previous,$now,$templates,$send)
{
    $state=[];
    $lines=[];
    $changed=[];
    $size=0;
    foreach($nodes as $node){
        $id=(int)$node->id;
        if($node->maintenance_until>$now){
            $state[$id]=['up'=>true];
            continue;
        }
        if(!$node->node_heartbeat && !isset($previous[$id]))continue;
        $up=$node->node_heartbeat>$now-300;
        $last=$previous[$id]??['up'=>$up];
        $state[$id]=['up'=>$up];
        if(!$up && isset($last['down']))$state[$id]['down']=$last['down'];
        if($last['up']===$up || empty($templates[(int)$up]))continue;
        $state[$id]=$last;
        if(!isset($last['since']) || $now-$last['since']>180 && empty($last['retry'])){
            $state[$id]['since']=$now;
            continue;
        }
        if($now-$last['since']<45)continue;
        $line='#'.$id.' '.str_replace('%node_name%',preg_replace('/\s+/u',' ',$node->name),$templates[(int)$up]);
        $line=mb_strcut($line,0,700,'UTF-8');
        if($up && isset($last['down']))$line.=' · 离线约 '.max(1,round(($last['since']-$last['down'])/60)).' 分钟';
        if($size+strlen($line)+1>3600)continue;
        $lines[]=$line;
        $size+=strlen($line)+1;
        $changed[$id]=$up;
    }
    if($lines){
        $sent=$send(implode("\n",$lines));
        foreach($changed as $id=>$up){
            if($sent)$state[$id]=$up?['up'=>true]:['up'=>false,'down'=>$state[$id]['since']];
            else $state[$id]['retry']=true;
        }
    }
    return $state;
}

function checkNodeAlerts($m,$dir)
{
    $file=$dir.'/node-alerts.json';
    $previous=is_file($file)?json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR):[];
    $templates=[];
    foreach(['NodeOffline','NodeOnline'] as $i=>$key){
        if(\App\Services\Config::getconfig('Telegram.bool.'.$key))
            $templates[$i]=\App\Services\Config::getconfig('Telegram.string.'.$key)?:($i?'%node_name% 已恢复':'%node_name% 已掉线');
    }
    $nodes=$m->rows("SELECT n.id,n.name,n.node_heartbeat,COALESCE(o.maintenance_until,0) maintenance_until
        FROM ss_node n LEFT JOIN ops_node o ON o.node_id=n.id
        WHERE n.parent_node_id=0 AND n.sort NOT IN (1,2,5,9,999)
        AND (n.type=1 OR EXISTS (SELECT 1 FROM ss_node c WHERE c.parent_node_id=n.id AND c.type=1)) ORDER BY n.id");
    $maintenance=[];
    foreach($m->rows("SELECT i.nodes,x.maint_until FROM bm_instance i JOIN bm_host h ON h.id=i.host AND h.seen=i.seen
        JOIN ops10_host x ON x.host=i.host LEFT JOIN bm_removed r ON r.instance_id=i.id
        WHERE h.revoked=0 AND i.safe=1 AND r.instance_id IS NULL AND x.maint_until>UNIX_TIMESTAMP()") as $i){
        foreach(json_decode($i->nodes,true) as $id)$maintenance[$id]=max($maintenance[$id]??0,$i->maint_until);
    }
    foreach($nodes as $node)$node->maintenance_until=max($node->maintenance_until,$maintenance[$node->id]??0);
    $next=nodeAlertStep($nodes,$previous,time(),$templates,static function($text){
        $c=curl_init('https://api.telegram.org/bot'.$_ENV['telegram_token'].'/sendMessage');
        curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>['chat_id'=>$_ENV['telegram_chatid'],'text'=>$text,'disable_web_page_preview'=>'true'],
            CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>7]);
        $response=json_decode(curl_exec($c),true);
        if(empty($response['ok']))error_log('Node notification failed, retrying on next tick');
        return !empty($response['ok']);
    });
    if($next!==$previous || !is_file($file)){
        if(file_put_contents($file.'.tmp',json_encode($next,JSON_THROW_ON_ERROR))===false || !rename($file.'.tmp',$file))
            throw new RuntimeException('Cannot store node alert state');
    }
}