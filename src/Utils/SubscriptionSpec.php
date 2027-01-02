<?php

namespace App\Utils;

final class SubscriptionSpec
{
    const NAIVE_CLIENTS = ['v2rayn','fancyss','passwall','shadowrocket'];
    const MIXED = ['vless', 'hysteria2', 'anytls', 'tuic'];
    const XHTTP_MODES = ['auto','packet-up','stream-up','stream-one'];
    const REUSE = ['maxConcurrency'=>'max-concurrency','maxConnections'=>'max-connections',
        'cMaxReuseTimes'=>'c-max-reuse-times','hMaxRequestTimes'=>'h-max-request-times',
        'hMaxReusableSecs'=>'h-max-reusable-secs','hKeepAlivePeriod'=>'h-keep-alive-period'];
    const RANGES = ['xPaddingBytes'=>'x-padding-bytes','scMaxEachPostBytes'=>'sc-max-each-post-bytes',
        'scMinPostsIntervalMs'=>'sc-min-posts-interval-ms'];

    public static function client($explicit, string $ua): string
    {
        $choice=is_string($explicit)?strtolower(trim($explicit)):'';
        if (in_array($choice,['generic','v2rayng','shadowrocket','v2rayn-uri','fancyss-lite','passwall'],true)) return $choice;
        if ($choice==='fancyss' || ($choice!=='v2rayn' && preg_match('~\bfancyss\b~i',$ua))) {
            return preg_match('~\bfancyss/(?:[^/ ]+/)?lite\b~i',$ua)?'fancyss-lite':'fancyss';
        }
        if ($choice!=='v2rayn') {
            if (preg_match('~\bpasswall2?\b~i',$ua)) return 'passwall';
            if (stripos($ua,'shadowrocket')!==false) return 'shadowrocket';
            if (preg_match('~\bv2rayng\b~i',$ua)) return 'v2rayng';
            if (!preg_match('~\bv2rayn\b~i',$ua)) return 'generic';
        }
        if (preg_match('~\bv2rayn[/ ]v?(\d+\.\d+\.\d+)\b~i',$ua,$m)) {
            return strpos($m[1],'8.')===0 && version_compare($m[1],'8.0.6','>=')?'v2rayn':'v2rayn-uri';
        }
        return $choice==='v2rayn'?'v2rayn':'v2rayn-uri';
    }

    public static function supports(string $type,string $client): bool
    {
        if ($type==='masque') return in_array($client,['v2rayn','v2rayng'],true);
        if ($type==='naive') return in_array($client,self::NAIVE_CLIENTS,true);
        if (!in_array($type,self::MIXED,true)) return false;
        if ($client==='fancyss-lite' && $type==='tuic') return false;
        return $client!=='v2rayng' || !in_array($type,['anytls','tuic'],true);
    }

    public static function logLabel(string $type): string
    {
        if (!preg_match('~^5/([a-z0-9-]+)/([0-9]+)$~D',$type,$m)) return $type;
        $labels=['v2rayn'=>'电脑 v2rayN 增强','v2rayn-uri'=>'电脑 v2rayN 兼容','v2rayng'=>'安卓 v2rayNG',
            'shadowrocket'=>'Shadowrocket','generic'=>'通用',
            'fancyss'=>'Fancyss Full','fancyss-lite'=>'Fancyss Lite','passwall'=>'PassWall'];
        return ($labels[$m[1]]??'通用').' · '.$m[2].' 个节点';
    }

    public static function publicDigest(string $enc): ?string
    {
        $p = explode('.',trim($enc));
        if (count($p)<4 || $p[0]!=='mlkem768x25519plus' || !in_array($p[1],['native','xorpub','random'],true)
            || !in_array($p[2],['0rtt','1rtt'],true)) return null;
        $keys = [];
        foreach (array_slice($p,3) as $key) {
            if (!$keys && strlen($key)<20 && preg_match('/^\d+(-\d+)*$/D',$key)) continue;
            if (!preg_match('/^[A-Za-z0-9_-]+$/D',$key) || !in_array(strlen($key),[43,1579],true)) return null;
            $bytes = base64_decode(strtr($key,'-_','+/'),true);
            if ($bytes===false || rtrim(strtr(base64_encode($bytes),'+/','-_'),'=')!==$key) return null;
            $keys[] = $key;
        }
        return $keys ? hash('sha256',$p[0].'.'.$p[1].'.'.implode('.',$keys)) : null;
    }

    public static function ports(string $value): array
    {
        if ($value==='') return [];
        $out=[];
        foreach (explode(',',$value) as $range) {
            if (!preg_match('/^([1-9]\d{0,4})(?:[-:]([1-9]\d{0,4}))?$/D',trim($range),$p)) return [];
            $end=$p[2]??$p[1];
            if ($p[1]>$end || $end>65535) return [];
            $out[]=[$p[1],$end];
        }
        return $out;
    }

    private static function rangeOK($v): bool
    {
        return (is_int($v)||is_string($v)) && preg_match('/^(\d{1,10})(?:-(\d{1,10}))?$/D',(string)$v,$p)
            && $p[1]<=($p[2]??$p[1]) && ($p[2]??$p[1])<=2147483647;
    }

    public static function error(int $sort,array $o): ?string
    {
        foreach (['insecure','verify_cert','zero_rtt_handshake','no_grpc_header'] as $k) {
            if (isset($o[$k]) && filter_var($o[$k],FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE)===null) return "$k 需要布尔值";
        }
        if (isset($o['sni']) && preg_match('/[\s\/?#@]/',$o['sni'])) return 'SNI 只填写服务器名称';
        if (!empty($o['alpn']) && preg_match('/(^|,)\s*(,|$)|[\r\n]/',$o['alpn'])) return 'ALPN 列表无效';
        $fp=$o['fp']??$o['fingerprint']??'';
        if ($fp!=='' && !preg_match('/^[a-z0-9_-]{1,64}$/iD',$fp)) return '指纹格式无效';
        if ($sort===16) {
            $ports=$o['mport']??$o['ports']??'';
            if ($ports!=='' && !self::ports($ports)) return '端口跳跃请填写 1–65535 范围，例如 443,10000-10100';
            if (isset($o['port_hop_enable']) && !in_array($o['port_hop_enable'],['0','1'],true)) return '自动跳跃仅接受 0 或 1';
            if (($o['port_hop_enable']??'')==='1') {
                if (!empty($o['relayserver']) || !empty($o['outside_port'])) return '自动跳跃仅支持直连端口';
                $ranges=[];
                foreach (self::ports($ports) as [$a,$b]) {
                    if ($a==$b && $a==($o['port']??443)) continue;
                    if ($a<1024) return '自动跳跃端口须大于 1023';
                    foreach ($ranges as [$x,$y]) if ($x<=$b && $y>=$a) return '跳跃端口重复';
                    $ranges[]=[$a,$b];
                }
                if (!$ranges || count($ranges)>32 || strlen($ports)>384) return '自动跳跃需要 1–32 段端口';
            }
            if (isset($o['hop_interval']) && (!$ports || !ctype_digit($o['hop_interval']) || $o['hop_interval']<5 || $o['hop_interval']>86400)) return '请先设置跳跃端口，间隔为 5–86400 秒';
            if (!in_array($o['obfs']??'',['','plain','salamander'],true)) return '当前后端仅支持 salamander 混淆或关闭混淆';
            foreach (['upmbps','downmbps'] as $k) if (isset($o[$k]) && !ctype_digit($o[$k])) return '带宽应为非负整数 Mbps';
        }
        if ($sort!==15) return null;
        $enc=trim($o['encryption']??'');
        if ($enc!=='' && $enc!=='none' && !self::publicDigest($enc)) return 'VLESS Encryption 格式或公钥长度错误，请使用客户端参数';
        $sid=$o['shortId']??$o['sid']??'';
        if (!preg_match('/^(?:[a-f0-9]{2}){0,8}$/iD',$sid)) return 'REALITY shortId 需为偶数位十六进制，最多 16 位';
        if (empty($o['extra'])) return null;
        $e=json_decode($o['extra'],true,32);
        if (!is_array($e)) return 'XHTTP extra 需要 JSON 对象';
        if (preg_match('/"(?:privateKey|private-key|decryption|password)"\s*:/i',$o['extra'])) return '客户端 extra 禁止包含服务端凭证';
        foreach (['noGRPCHeader','noSSEHeader'] as $k) if (isset($e[$k]) && !is_bool($e[$k])) return "$k 必须是布尔值";
        foreach (self::RANGES as $k=>$name) if (isset($e[$k]) && !self::rangeOK($e[$k])) return "$k 数值或范围无效";
        foreach (['xmux','downloadSettings'] as $k) if (isset($e[$k]) && !is_array($e[$k])) return "$k 应为对象";
        $x=$e['xmux']??[];
        foreach (self::REUSE as $k=>$name) if (isset($x[$k]) && !self::rangeOK($x[$k])) return "$k 数值或范围无效";
        if (!empty($x['maxConcurrency']) && !empty($x['maxConnections'])) return 'XMUX 并发数与连接数不能同时启用';
        if (isset($e['downloadSettings'])) {
            $d=$e['downloadSettings'];
            if (isset($d['port']) && (!is_int($d['port']) || $d['port']<1 || $d['port']>65535)) return '下载端口无效';
            if (isset($d['network']) && !in_array($d['network'],['xhttp','splithttp'],true)) return '下载通道需要 XHTTP';
            if (!in_array($d['security']??'',['','none','tls'],true)) return '下载通道暂只支持 TLS 或无 TLS';
            if (isset($d['tlsSettings']) && !is_array($d['tlsSettings'])) return '下载 TLS 需要对象';
            if (isset($d['xhttpSettings']) && !is_array($d['xhttpSettings'])) return '下载 XHTTP 需要对象';
        }
        if (isset($e['downloadSettings']) && ($o['mode']??'auto')==='stream-one') return 'stream-one 不支持上下行分离';
        return null;
    }

    public static function metaExtra(array $i): array
    {
        $e=json_decode($i['extra']??'{}',true,32);
        if (!is_array($e)) return [];
        $out=[];
        foreach (self::RANGES as $k=>$name) if (isset($e[$k]) && self::rangeOK($e[$k])) $out[$name]=(string)$e[$k];
        foreach (self::REUSE as $k=>$name) if (isset($e['xmux'][$k]) && self::rangeOK($e['xmux'][$k])) {
            $out['reuse-settings'][$name]=$k==='hKeepAlivePeriod'?(int)$e['xmux'][$k]:(string)$e['xmux'][$k];
        }
        $d=$e['downloadSettings']??null;
        if (is_array($d)) {
            $sub=[];
            foreach (['address'=>'server','port'=>'port'] as $k=>$name) if (!empty($d[$k])) $sub[$name]=$d[$k];
            foreach (['path','host','headers'] as $k) if (isset($d['xhttpSettings'][$k])) $sub[$k]=$d['xhttpSettings'][$k];
            if (($d['security']??'')==='tls') {
                $sub['tls']=true;
                foreach (['serverName'=>'servername','alpn'=>'alpn','fingerprint'=>'client-fingerprint'] as $k=>$name)
                    if (isset($d['tlsSettings'][$k])) $sub[$name]=$d['tlsSettings'][$k];
            }
            if ($sub) $out['download-settings']=$sub;
        }
        return $out;
    }
}
