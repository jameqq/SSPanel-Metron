<?php
if(PHP_SAPI!=='cli')exit(1);

// The tick lock serializes the queue. A file belongs to one current administrator.
function opsFile($dir,$id){
    return $dir.'/notice-'.hash('sha256',(string)$id).'.json';
}
function saveOps($file,$items){
    return file_put_contents($file.'.tmp',json_encode($items,JSON_THROW_ON_ERROR))!==false && rename($file.'.tmp',$file);
}
function queueOps($dir,$admins,$text,$now){
    $ok=true;
    foreach($admins as $admin){
        $file=opsFile($dir,$admin->telegram_id);
        $items=is_file($file)?json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR):[];
        $items[]=['at'=>$now,'text'=>$text];
        if(!saveOps($file,$items))$ok=false;
    }
    return $ok;
}
function deliverOps($dir,$admins,$now,$send){
    foreach($admins as $admin){
        $file=opsFile($dir,$admin->telegram_id);
        if(!is_file($file))continue;
        $items=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
        $lines=[];
        foreach($items as $i=>$row){
            if($row['at']<$now-86400){unset($items[$i]);continue;}
            $line=date('m-d H:i',$row['at']).' '.$row['text'];
            if(strlen(implode("\n",$lines))+strlen($line)>3500)break;
            $lines[$i]=$line;
        }
        if($lines && !$send($admin->telegram_id,implode("\n",$lines)))continue;
        $left=array_diff_key($items,$lines);
        if($left)saveOps($file,array_values($left));
        else unlink($file);
    }
}
