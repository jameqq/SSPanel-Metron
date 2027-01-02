<?php

namespace App\Utils;

use App\Models\Node;
use App\Models\User;

final class SubscriptionHealth
{
    // No production account, subscription token or endpoint credentials in the report.
    public static function scan(): array
    {
        $user=new User();
        $user->uuid='00000000-0000-4000-8000-000000000042';
        $user->passwd='test-only';
        $methods=[14=>'getTrojanItem',15=>'getV2RayItem',16=>'getHysteria2Item',17=>'getTuicItem',18=>'getAnyTlsItem',19=>'getNaiveItem',20=>'getMasqueItem'];
        $rows=[];
        $issues=[];
        $counts=['total'=>0,'failed'=>0,'filtered'=>0,'waiting'=>0,'mismatch'=>0];
        foreach (Node::where('type',1)->whereIn('sort',array_keys($methods))->orderBy('id')->get() as $n) {
            $last=[$counts['failed'],$counts['mismatch']];
            ++$counts['total'];
            $row=['id'=>(int)$n->id,'name'=>$n->name,'protocol'=>'—','meta'=>'—','sing'=>'—','uri'=>'—','status'=>[]];
            try {
                $items=$n->sort==19?$n->getNaiveItems($user):[$n->{$methods[$n->sort]}($user)];
                foreach ($items as $item) {
                    if ($n->sort==20) {
                        $row['protocol']='MASQUE';
                        if (!$item || !AppURI::masqueEndpoint($item)['tls']['enabled']) throw new \RuntimeException();
                        $row['sing']='1.15 专用';
                        if (!AppURI::smartURI($item,'v2rayn') || !AppURI::smartURI($item,'v2rayng')) throw new \RuntimeException();
                        $row['uri']='v2rayN 增强 / v2rayNG';
                        $row['meta']='过滤';
                        continue;
                    }
                    $i=AppURI::normalizeItem($item);
                    $row['protocol']=$i['type'].($n->sort==15?' / '.$i['net']:'');
                    $meta=AppURI::getClashMetaURI($item);
                    $sing=AppURI::getSingBoxURI($item);
                    $dedicated=$n->sort==19;
                    $uri=$dedicated?AppURI::getNaiveURI($item):AppURI::getV2RayNURI($item);
                    if (!$meta || !$uri || (!$dedicated && !AppURI::getShadowrocketURI($item))) throw new \RuntimeException();
                    $row['meta']=$dedicated?'专用':($i['type']==='trojan'?'过滤':'通过');
                    $targets=[];
                    foreach (['v2rayn'=>'电脑增强','v2rayng'=>'安卓','shadowrocket'=>'小火箭','fancyss'=>'梅林','passwall'=>'PassWall'] as $client=>$label) {
                        if (SubscriptionSpec::supports($item['type'],$client)) $targets[]=$label;
                    }
                    $row['uri']=$targets?implode(' / ',$targets):'过滤';
                    $row['sing']=$sing?($dedicated?'专用':'通过'):'过滤';
                    if (!$sing) {
                        ++$counts['filtered'];
                        $row['status'][]=$i['net']==='xhttp'?'sing-box 不支持 XHTTP':(!empty($i['encryption'])?'sing-box 不支持 VLESS Encryption':'目标格式不兼容');
                    }
                    if ($i['insecure']) $row['status'][]='未校验证书';
                    if (!empty($i['ech'])) $row['status'][]='ECH';
                    if (!empty($item['_hop_status'])) {
                        $row['status'][]=$item['_hop_status'];
                        if (strpos($item['_hop_status'],'等待')===0) ++$counts['waiting'];
                        if (strpos($item['_hop_status'],'跳跃未')===0) ++$counts['mismatch'];
                    }
                    if ($n->sort==15) {
                        $r=RealityCapability::read((int)$n->id);
                        if (!isset($r['transport'])) {
                            ++$counts['waiting'];
                            $row['status'][]='待本节点上报';
                        } else {
                            $row['status'][]=$r['version']??'已上报';
                            $enc=trim($i['encryption']??'');
                            $bad=RealityCapability::targetIssues($i,$r);
                            if ($r['transport']!==$i['net']) $bad[]='传输';
                            if (isset($r['mode']) && $r['mode']!==($i['mode']??'auto')) $bad[]='模式';
                            if ($r['encrypted']!==($enc!=='' && $enc!=='none')) $bad[]='加密';
                            if (isset($r['digest']) && SubscriptionSpec::publicDigest($enc)!==$r['digest']) $bad[]='公钥';
                            if ($r['vision']!==(($item['flow']??'')==='xtls-rprx-vision')) $bad[]='Vision';
                            if ($bad) {
                                ++$counts['mismatch'];
                                $row['status'][]=implode('、',$bad).'与后端不一致';
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                $row['status'][]='配置生成异常';
                ++$counts['failed'];
            }
            if (isset($last) && ($last!==[$counts['failed'],$counts['mismatch']])) $issues[]=$row['id'].':'.implode('/',$row['status']);
            $rows[]=$row;
        }
        $counts['issue_hash']=hash('sha256',implode(';',$issues));
        return ['counts'=>$counts,'rows'=>$rows];
    }

    public static function alert(array $now,array $prev): string
    {
        $alerts=[];
        foreach (['failed'=>'生成异常','mismatch'=>'后端不一致'] as $k=>$label) {
            if ($now[$k]!==($prev[$k]??0)) $alerts[]=$label.' '.$now[$k];
        }
        if (!$alerts && !empty($prev['issue_hash']) && isset($now['issue_hash']) && $prev['issue_hash']!==$now['issue_hash']) $alerts[]='异常节点或原因变化，请查看订阅健康检查';
        if (($prev['total']??0)>=10 && $now['total']<$prev['total']*0.8) $alerts[]='显示节点从 '.$prev['total'].' 降至 '.$now['total'];
        return $alerts?'订阅巡检 · '.implode(' · ',$alerts):'';
    }
}
