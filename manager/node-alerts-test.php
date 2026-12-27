<?php
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/node-alerts.php';
function verifyAlert($ok,$label){
    if(!$ok)throw new RuntimeException($label);
    echo "PASS $label\n";
}
$rows=[];
foreach([1,2] as $id)$rows[]=(object)['id'=>$id,'name'=>'demo'.$id,'node_heartbeat'=>1000,'maintenance_until'=>0];
$messages=[];
$success=true;
$templates=['%node_name% down','%node_name% up'];
$state=[];
$run=function($t)use(&$state,&$rows,&$messages,&$success,&$templates){
    $state=nodeAlertStep($rows,$state,$t,$templates,function($text)use(&$messages,&$success){
        $messages[]=$text;
        return $success;
    });
};
$run(1000);$run(1300);$run(1300);
verifyAlert(!$messages,'baseline and duplicate tick');
$rows[0]->node_heartbeat=1355;
$run(1360);
verifyAlert($messages===['#2 demo2 down'],'transient loss suppressed');
$run(1420);
verifyAlert(count($messages)===1,'no repeated offline');
$rows[1]->node_heartbeat=1470;
$run(1480);$success=false;$run(1540);
verifyAlert(!$state[2]['up'] && count($messages)===2,'failed delivery retained');
$success=true;$run(1600);
verifyAlert($state[2]['up'] && $messages[2]==='#2 demo2 up','recovery retry');
$run(1800);$run(1860);
verifyAlert($messages[3]==="#1 demo1 down\n#2 demo2 down",'batch changes');
$rows[0]->maintenance_until=2100;
$rows[0]->node_heartbeat=1900;
$run(1920);$run(2100);
verifyAlert(count($messages)===4 && $state[1]['up'],'maintenance rebaseline');
$templates=[];$run(2300);$run(2360);
verifyAlert(count($messages)===4 && !$state[1]['up'],'disabled switches');
