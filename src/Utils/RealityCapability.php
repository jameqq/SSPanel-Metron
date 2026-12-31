<?php

namespace App\Utils;

final class RealityCapability
{
    private const DIR = __DIR__ . '/../../storage/manager/reality';

    public static function report(int $id, $required, $profile = null, $version = null, $protocol = null, $hop = null): void
    {
        if ($id <= 0 || (!is_bool($required) && (!is_string($protocol) || !preg_match('/^[a-z0-9_-]{1,32}$/iD',$protocol)))) return;
        if (!is_bool($required)) $required=null;
        $file = self::DIR . '/' . $id;
        $data = ['required'=>$required];
        if (is_string($version) && preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D',$version)) $data['version']=$version;
        if (is_array($hop) && is_bool($hop['ready']??null) && is_int($hop['port']??null)
            && is_string($hop['ports']??null) && strlen($hop['ports'])<=384 && SubscriptionSpec::ports($hop['ports'])) {
            $data['hop']=['ready'=>$hop['ready'],'port'=>$hop['port'],'ports'=>$hop['ports']];
        }
        if (is_array($profile) && is_bool($profile['vision'] ?? null) && is_bool($profile['encrypted'] ?? null)
            && in_array($profile['transport'] ?? null, ['tcp','raw','ws','grpc','h2','http','httpupgrade','xhttp','splithttp'], true)) {
            $data['transport'] = ['raw'=>'tcp','splithttp'=>'xhttp'][$profile['transport']] ?? $profile['transport'];
            foreach (['names'=>'/^[a-z0-9._-]{1,253}$/iD','short_hashes'=>'/^[a-f0-9]{64}$/D'] as $k=>$pattern) {
                if (!is_array($profile[$k]??null) || count($profile[$k])>128) continue;
                foreach ($profile[$k] as $v) if (is_string($v) && preg_match($pattern,$v)) $data[$k][] = strtolower($v);
            }
            if (in_array($profile['target_tls']??null,['ok','failed'],true)) $data['target_tls']=$profile['target_tls'];
            if (is_int($profile['cert_expires']??null)) $data['cert_expires']=$profile['cert_expires'];
            $data['vision'] = $profile['vision'];
            $data['encrypted'] = $profile['encrypted'];
            if (in_array($profile['xhttp_mode']??null,SubscriptionSpec::XHTTP_MODES,true)) $data['mode']=$profile['xhttp_mode'];
            if (is_string($profile['public_sha256']??null) && preg_match('/^[0-9a-f]{64}$/D',$profile['public_sha256'])) $data['digest']=$profile['public_sha256'];
        }
        if (!is_dir(self::DIR) && !@mkdir(self::DIR,0700,true) && !is_dir(self::DIR)) {
            error_log('Cannot create REALITY capability directory');
            return;
        }
        $body=json_encode($data);
        if (is_file($file) && @file_get_contents($file)===$body && filemtime($file)>time()-300) return;
        $tmp=$file.'.'.getmypid();
        if (@file_put_contents($tmp,$body)!==strlen($body) || !@rename($tmp,$file)) {
            @unlink($tmp);
            error_log('Cannot save capability for node '.$id);
            return;
        }
        if (is_file($file.'.pending')) @unlink($file.'.pending');
    }

    public static function invalidate(int $id): void
    {
        if ($id>0) @unlink(self::DIR.'/'.$id);
    }

    public static function read(int $id): array
    {
        $file=self::DIR.'/'.$id;
        if ($id<=0 || !is_file($file) || @filemtime($file)<=time()-86400) return [];
        $body=@file_get_contents($file);
        if ($body==='') return ['required'=>true]; // Legacy positive marker.
        $data=json_decode((string)$body,true);
        if (isset($data['hop']) && @filemtime($file)<=time()-600) unset($data['hop']);
        return (is_bool($data['required']??null) || isset($data['version'])) ? $data : [];
    }

    public static function resolve($node, array $item): array
    {
        $own=self::read((int)$node->id);
        $parent=(int)($node->parent_node_id??0);
        if ($own || !$parent || $item['security']!=='reality' || empty($item['publicKey'])) return $own;
        $report=self::read($parent);
        if (!$report) return [];
        static $parents=[];
        if (!array_key_exists($parent,$parents)) {
            $parents[$parent]=\App\Models\Node::find($parent,['id','sort','server']);
        }
        $source=$parents[$parent];
        if (!$source || (int)$source->sort!==15) return [];
        $main=AppURI::normalizeItem(['type'=>'vless']+Tools::v2Array($source->server));
        if ($main['security']!=='reality' || $main['publicKey']!==$item['publicKey']) return [];
        // A shared REALITY key does not imply an identical transport or VLESS profile.
        return ['required'=>$report['required'],'parent'=>$parent];
    }

    public static function targetIssues(array $i,array $r): array
    {
        $issues=[];
        if (($i['security']??'')!=='reality') return [];
        if (!empty($r['names']) && !in_array(strtolower($i['sni']??''),$r['names'],true)) $issues[]='SNI';
        if (!empty($r['short_hashes']) && !in_array(hash('sha256',strtolower($i['shortId']??'')),$r['short_hashes'],true)) $issues[]='短 ID';
        if (($r['target_tls']??'')==='failed') $issues[]='首个 SNI 的目标 TLS 探测失败';
        if (isset($r['cert_expires'])) {
            foreach ([1,3,7,14,30] as $days) if ($r['cert_expires']<=time()+86400*$days) {
                $issues[]='目标证书将在 '.$days.' 天内到期';
                break;
            }
        }
        return $issues;
    }

    public static function diagnose($node): array
    {
        $item=AppURI::normalizeItem(['type'=>'vless']+Tools::v2Array($node->server));
        $r=self::resolve($node,$item);
        $result=['传输协议'=>$item['net'],'状态来源'=>isset($r['parent'])?'父节点 #'.$r['parent']:($r?'本节点上报':'未上报或已过期')];
        if ($item['security']==='reality') {
            $result['ClashMeta 混合握手']=!isset($r['required'])?'默认开启':($r['required']?'开启':'关闭');
        }
        $enc=trim((string)($item['encryption']??''));
        $result['VLESS 加密']=($enc!=='' && $enc!=='none')?'已配置':'未配置';
        $result['Vision']=($item['flow']==='xtls-rprx-vision')?'已配置':'未配置';
        if (isset($r['transport'])) {
            if (isset($r['target_tls'])) $result['目标 TLS']=$r['target_tls']==='ok'?'通过':'失败';
            if ($issues=self::targetIssues($item,$r)) $result['目标核对']=implode('、',$issues);
            $result['后端传输']=$r['transport'];
            $result['后端版本']=$r['version']??'未报告';
            if (isset($r['mode'])) $result['后端 XHTTP 模式']=$r['mode'];
            if (isset($r['digest'])) $result['公钥核对']=SubscriptionSpec::publicDigest($enc)===$r['digest']?'一致':'不匹配，请核对加密方式及公钥';
            if ($r['transport']!==$item['net']) $result['传输提示']='与面板不同，请核对中转及传输设置';
            $result['加密开关核对']=($enc!=='' && $enc!=='none')===$r['encrypted']?'一致，未比对密钥':'不一致，请核对客户端 encryption 和后端 VlessDecryption';
            $result['流控核对']=($item['flow']==='xtls-rprx-vision')===$r['vision']?'一致':($r['vision']?'后端启用，面板未配置':'后端未启用，请检查传输和加密设置');
        } else {
            $result['后端核对']='等待本节点上报传输、加密和流控';
        }
        if ($item['net']==='xhttp') $result['XHTTP 模式']=$item['mode'];
        return $result;
    }
}
