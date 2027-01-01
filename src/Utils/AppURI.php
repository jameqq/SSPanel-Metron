<?php

namespace App\Utils;

use App\Services\Config;

class AppURI
{
    public static function getItemUrl(array $item, int $is_ss)
    {
        $item = self::normalizeItem($item);
        if ($is_ss && strpos($item['method'], '2022-') === 0) {
            return 'ss://' . rawurlencode($item['method']) . ':' . rawurlencode($item['passwd'])
                . '@' . self::uriHost($item['address']) . ':' . $item['port'] . '#' . rawurlencode($item['remark']);
        }
        $ss_obfs_list = Config::getSupportParam('ss_obfs');
        if (!$is_ss) {
            $ssurl = $item['address'] . ':' . $item['port'] . ':' . $item['protocol'] . ':' . $item['method'] . ':' . $item['obfs'] . ':' . Tools::base64_url_encode($item['passwd'])
                . '/?obfsparam=' . Tools::base64_url_encode($item['obfs_param'])
                . '&protoparam=' . Tools::base64_url_encode($item['protocol_param'])
                . '&remarks=' . Tools::base64_url_encode($item['remark'])
                . '&group=' . Tools::base64_url_encode($item['group']);

            return 'ssr://' . Tools::base64_url_encode($ssurl);
        }

        if ($is_ss == 2) {
            $personal_info = $item['method'] . ':' . $item['passwd'] . '@' . self::uriHost($item['address']) . ':' . $item['port'];
            $ssurl = 'ss://' . Tools::base64_url_encode($personal_info);
            $ssurl .= ($_ENV['add_appName_to_ss_uri'] === true
                ? '#' . rawurlencode($_ENV['appName'] . ' - ' . $item['remark'])
                : '#' . rawurlencode($item['remark']));
        } else {
            $personal_info = $item['method'] . ':' . $item['passwd'];
            $ssurl = 'ss://' . Tools::base64_url_encode($personal_info) . '@' . self::uriHost($item['address']) . ':' . $item['port'];
            $plugin = '';
            if ($item['obfs'] == 'v2ray' || in_array($item['obfs'], $ss_obfs_list)) {
                if (strpos($item['obfs'], 'http') !== false) {
                    $plugin .= 'obfs-local;obfs=http';
                } elseif (strpos($item['obfs'], 'tls') !== false) {
                    $plugin .= 'obfs-local;obfs=tls';
                } else {
                    $plugin .= 'v2ray-plugin;mode=websocket;host=' . $item['host'] . ';path=' . $item['path']
                        . ($item['tls'] === 'tls' ? ';tls' : '');
                }
                if ($item['obfs_param'] != '' && $item['obfs'] != 'v2ray') {
                    $plugin .= ';obfs-host=' . $item['obfs_param'];
                }
                $ssurl .= '/?plugin=' . rawurlencode($plugin) . '&group=' . Tools::base64_url_encode($_ENV['appName']);
            } else {
                $ssurl .= '/?group=' . Tools::base64_url_encode($_ENV['appName']);
            }
            $ssurl .= ($_ENV['add_appName_to_ss_uri'] === true
                ? '#' . rawurlencode($_ENV['appName'] . ' - ' . $item['remark'])
                : '#' . rawurlencode($item['remark']));
        }
        return $ssurl;
    }

    public static function normalizeItem(array $item): array
    {
        $item += ['host' => '', 'path' => '', 'tls' => '', 'security' => '', 'net' => 'tcp',
            'headerType' => 'none', 'servicename' => '', 'flow' => '', 'aid' => 0,
            'verify_cert' => true, 'obfs' => 'plain', 'obfs_param' => '', 'protocol_param' => ''];
        $item['address'] = trim($item['address'] ?? $item['add'] ?? '', '[]');
        $item['add'] = $item['address'];
        if ($item['type'] === 'vmess' && ($item['vtype'] ?? '') === 'vless://') {
            $item['type'] = 'vless';
        }
        if ($item['net'] === 'splithttp') $item['net'] = 'xhttp';
        if ($item['net'] === 'xhttp') {
            $item['path'] = $item['path'] !== '' ? $item['path'] : '/';
            $item['mode'] = !empty($item['mode']) ? $item['mode'] : 'auto';
            if (isset($item['extra']) && is_array($item['extra'])) {
                $item['extra'] = json_encode($item['extra'], JSON_UNESCAPED_SLASHES);
            }
        }
        if ($item['type'] === 'hysteria2' && $item['obfs'] === 'plain') {
            $item['obfs'] = '';
        }
        if ($item['net'] === 'raw') $item['net'] = 'tcp';
        if ($item['net'] === 'tls') {
            $item['net'] = 'tcp';
            $item['tls'] = 'tls';
        }
        if ($item['security'] === 'tls') $item['tls'] = 'tls';
        if ($item['tls'] === 'reality' || $item['security'] === 'reality') {
            $item['security'] = 'reality';
            $item['tls'] = 'tls';
        }
        if (!isset($item['sni']) || $item['sni'] === '') {
            $item['sni'] = $item['host'] !== '' ? $item['host'] : $item['address'];
        }
        $item['servicename'] = $item['serviceName'] ?? $item['servicename'];
        $item['publicKey'] = $item['publicKey'] ?? $item['pbk'] ?? '';
        $item['shortId'] = $item['shortId'] ?? $item['sid'] ?? '';
        $item['fp'] = $item['fp'] ?? $item['fingerprint'] ?? 'chrome';
        if (isset($item['insecure'])) {
            $item['insecure'] = filter_var($item['insecure'], FILTER_VALIDATE_BOOLEAN);
        } else {
            $item['insecure'] = !filter_var($item['verify_cert'], FILTER_VALIDATE_BOOLEAN);
        }
        $item['verify_cert'] = !$item['insecure'];
        if (isset($item['alpn']) && !is_array($item['alpn'])) {
            $item['alpn'] = array_values(array_filter(array_map('trim', explode(',', $item['alpn']))));
        }
        $item['alpn'] = array_values(array_unique(array_filter(array_map('trim',$item['alpn'] ?? []),'strlen')));
        if ($item['type']==='vless' && !empty($item['_inactive_vision'])) $item['flow']='';
        $item['port'] = (int) $item['port'];
        return $item;
    }

    private static function uriHost(string $host): string
    {
        $host = trim($host, '[]');
        return strpos($host, ':') !== false ? '[' . $host . ']' : $host;
    }

    public static function masqueEndpoint(array $item): array
    {
        return [
            'type'=>'masque-client', 'tag'=>$item['remark'], 'server'=>$item['address'],
            'server_port'=>$item['port'], 'version'=>$item['version'], 'disable_version_fallback'=>true,
            'username'=>$item['username'], 'password'=>$item['passwd'], 'mtu'=>1280,
            'tls'=>['enabled'=>true, 'server_name'=>$item['sni']],
        ];
    }

    public static function getNaiveURI(array $item)
    {
        $url = 'naive+' . $item['protocol'] . '://' . $item['username'] . ':' . $item['passwd'] . '@'
            . self::uriHost($item['address']) . ':' . $item['port'];
        if ($item['address'] !== $item['sni']) $url .= '?sni=' . rawurlencode($item['sni']);
        return $url . '#' . rawurlencode($item['remark']);
    }

    private static function vlessSubscription(array $item): array
    {
        $item['encryption'] = trim((string)($item['encryption'] ?? ''));
        if ($item['encryption'] === '') $item['encryption'] = 'none';
        if ($item['net'] === 'xhttp') {
            if (!in_array($item['mode'], SubscriptionSpec::XHTTP_MODES, true)) $item['mode'] = 'auto';
            $extra = json_decode($item['extra'] ?? '{}');
            if (is_object($extra)) {
                if (isset($extra->noGRPCHeader) && is_bool($extra->noGRPCHeader)) {
                    $item['no_grpc_header'] = $extra->noGRPCHeader;
                } elseif (isset($item['no_grpc_header'])) {
                    $extra->noGRPCHeader = filter_var($item['no_grpc_header'], FILTER_VALIDATE_BOOLEAN);
                    $item['extra'] = json_encode($extra, JSON_UNESCAPED_SLASHES);
                }
            }
        }
        return $item;
    }

    public static function smartURI(array $item,string $client): ?string
    {
        if ($item['type']==='masque') {
            if ($client==='v2rayng') {
                // URI userinfo activates WARP in v2rayNG. Use its JSON headers field for Basic auth.
                $auth='Basic '.base64_encode($item['username'].':'.$item['passwd']);
                $query=http_build_query([
                    'sni'=>$item['sni'], 'alpn'=>$item['version']===2?'h2':'h3',
                    'headers'=>json_encode(['Authorization'=>$auth],JSON_UNESCAPED_SLASHES)
                ],'','&',PHP_QUERY_RFC3986);
                return 'masque://'.self::uriHost($item['address']).':'.$item['port'].'?'.$query.'#'.rawurlencode($item['remark']);
            }
            // Shadowrocket's key-based MASQUE profile cannot carry these Basic credentials.
            if ($client!=='v2rayn') return null;
            $record=['ConfigVersion'=>4,'ConfigType'=>14,'Remarks'=>$item['remark'],'Address'=>$item['address'],
                'Port'=>(int)$item['port'],'Username'=>$item['username'],'Password'=>$item['passwd'],
                'StreamSecurity'=>'tls','Sni'=>$item['sni'],'AllowInsecure'=>'false',
                'Alpn'=>$item['version']===2?'h2':'h3'];
            $json=json_encode($record,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
            return $json===false?null:'v2rayn://masque/'.rtrim(strtr(base64_encode($json),'+/','-_'),'=');
        }
        if ($item['type']==='naive') {
            if ($client==='shadowrocket') return self::getShadowrocketURI($item);
            return in_array($client,SubscriptionSpec::NAIVE_CLIENTS,true)?self::getNaiveURI($item):null;
        }
        if (!in_array($item['type'],SubscriptionSpec::MIXED,true)) return null;
        if ($client==='fancyss-lite' && $item['type']==='tuic') return null;
        if ($item['type']==='hysteria2' && in_array($client,['fancyss','fancyss-lite','passwall'],true)) {
            return self::getV2RayNURI($item,true);
        }
        if ($client==='v2rayng' && in_array($item['type'],['anytls','tuic'],true)) return null;
        if ($client==='shadowrocket') return self::getShadowrocketURI($item);
        if ($client!=='v2rayn' || $item['type']!=='hysteria2') return self::getV2RayNURI($item);

        // v2rayN 8.0.6 accepts native records alongside standard URIs. Only export HY2 fields.
        $i=self::normalizeItem($item);
        if (!in_array($i['obfs']??'',['','salamander'],true)) return self::getV2RayNURI($i);
        $extra=['UpMbps'=>(int)$i['up_mbps'],'DownMbps'=>(int)$i['down_mbps']];
        if (!empty($i['mport'])) {
            $extra['Ports']=str_replace([':', ' '],['-',''],$i['mport']);
            if (!empty($i['hop_interval'])) $extra['HopInterval']=(string)$i['hop_interval'];
        }
        if (!empty($i['obfs'])) $extra['SalamanderPass']=$i['obfs_password'];
        $record=['ConfigVersion'=>4,'ConfigType'=>7,'Remarks'=>$i['remark'],'Address'=>$i['address'],
            'Port'=>(int)$i['port'],'Password'=>$i['passwd'],'StreamSecurity'=>'tls','Sni'=>$i['sni'],
            'AllowInsecure'=>$i['insecure']?'true':'false','Alpn'=>implode(',',$i['alpn']??[]),
            'EchConfigList'=>$i['ech']??'','ProtoExtraObj'=>$extra];
        $json=json_encode($record,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        return $json===false?self::getV2RayNURI($item):'v2rayn://hysteria2/'.rtrim(strtr(base64_encode($json),'+/','-_'),'=');
    }

    public static function getV2RayNURI(array $item, bool $router=false)
    {
        $item = self::normalizeItem($item);
        $type = $item['type'];
        if ($type === 'vmess') {
            $node = ['v' => '2', 'ps' => $item['remark'], 'add' => $item['add'],
                'port' => (string) $item['port'], 'id' => $item['id'], 'aid' => (string) $item['aid'],
                'scy' => $item['cipher'] ?? 'auto', 'net' => $item['net'],
                'type' => $item['headerType'], 'host' => $item['host'],
                'path' => $item['net'] === 'grpc' ? $item['servicename'] : $item['path'],
                'tls' => $item['tls'], 'sni' => $item['sni']];
            if (!empty($item['alpn'])) $node['alpn'] = implode(',', $item['alpn']);
            if ($item['tls'] === 'tls') {
                $node['fp'] = $item['fp'];
                $node['allowInsecure'] = $item['insecure'];
            }
            return 'vmess://' . base64_encode(json_encode($node, 320));
        }
        $query = [];
        if (in_array($type, ['vless', 'trojan'], true)) {
            $credential = $type === 'vless' ? $item['id'] : $item['passwd'];
            if ($type === 'vless') {
                $item = self::vlessSubscription($item);
                $query['encryption'] = $item['encryption'];
            }
            $query['type'] = $item['net'];
            $query['security'] = $item['security'] === 'reality' ? 'reality' : ($item['tls'] ?: 'none');
            if ($query['security'] !== 'none') {
                $query['sni'] = $item['sni'];
                $query['fp'] = $item['fp'];
                $query['allowInsecure'] = $item['insecure'] ? 1 : 0;
                if (!empty($item['alpn'])) $query['alpn'] = implode(',', $item['alpn']);
            }
            if ($item['flow'] !== '') $query['flow'] = $item['flow'];
            if ($query['security'] === 'reality') {
                $query['pbk'] = $item['publicKey'];
                $query['sid'] = $item['shortId'];
                if (isset($item['spx'])) $query['spx'] = $item['spx'];
            }
            if ($item['host'] !== '') $query['host'] = $item['host'];
            if ($item['path'] !== '') $query['path'] = $item['path'];
            if ($item['net'] === 'grpc') {
                $query['serviceName'] = $item['servicename'];
                $query['mode'] = $item['mode'] ?? 'gun';
            } elseif ($item['net'] === 'xhttp') {
                $query['mode'] = $item['mode'] ?? 'auto';
                if (!empty($item['extra'])) $query['extra'] = $item['extra'];
            } else {
                $query['headerType'] = $item['headerType'];
            }
        } elseif ($type === 'hysteria2') {
            $credential = $item['passwd'];
            $query = ['sni' => $item['sni'], 'insecure' => $item['insecure'] ? 1 : 0];
            foreach (['up_mbps' => 'upmbps', 'down_mbps' => 'downmbps', 'obfs' => 'obfs',
                'obfs_password' => 'obfs-password', 'mport' => 'mport'] as $key => $name) {
                if (isset($item[$key]) && $item[$key] !== '') $query[$name] = $item[$key];
            }
            if ($router && !empty($query['mport']) && !empty($item['hop_interval'])) {
                $query['hop-interval'] = (int)$item['hop_interval'];
            }
        } elseif ($type === 'tuic') {
            $credential = $item['id'];
            $query = ['sni' => $item['sni'], 'congestion_control' => $item['congestion_control'],
                'udp_relay_mode' => $item['udp_relay_mode'], 'allow_insecure' => $item['insecure'] ? 1 : 0,
                'zero_rtt_handshake' => !empty($item['zero_rtt_handshake']) ? 1 : 0];
        } elseif ($type === 'anytls') {
            $credential = $item['passwd'];
            $query = ['sni' => $item['sni'], 'insecure' => $item['insecure'] ? 1 : 0];
        } else {
            return null;
        }
        if (!empty($item['alpn'])) $query['alpn'] = implode(',', $item['alpn']);
        if (!empty($item['ech'])) $query['ech'] = $item['ech'];
        $auth = rawurlencode($credential);
        if ($type === 'tuic') $auth .= ':' . rawurlencode($item['passwd']);
        return $type . '://' . $auth . '@' . self::uriHost($item['address']) . ':' . $item['port']
            . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) . '#' . rawurlencode($item['remark']);
    }


    public static function getSurgeURI(array $item, int $version)
    {
        $item = self::normalizeItem($item);
        if ($item['type'] === 'trojan' && $item['net'] !== 'tcp') return null;
        if ($item['type'] === 'vmess' && !in_array($item['net'], ['tcp', 'ws', 'http'], true)) return null;
        if ($item['security'] === 'reality' || $item['tls'] === 'xtls') return null;

        $return = null;
        switch ($version) {
            case 2:
                if ($item['obfs'] == 'v2ray') {
                    break;
                }
                if ($item['type'] == 'ss') {
                    $return = ($item['remark'] . ' = custom, ' . $item['address'] . ', ' . $item['port'] . ', ' . $item['method'] . ', ' . $item['passwd'] . ', https://raw.githubusercontent.com/lhie1/Rules/master/SSEncrypt.module' . URL::getSurgeObfs($item));
                }
                break;
            default:
                switch ($item['type']) {
                    case 'ss':
                        if ($item['obfs'] == 'v2ray') {
                            break;
                        }
                        $return = ($item['remark'] . ' = ss, ' . $item['address'] . ', ' . $item['port'] . ', encrypt-method=' . $item['method'] . ', password=' . $item['passwd'] . URL::getSurgeObfs($item) . ', udp-relay=true');
                        break;
                    case 'vmess':
                        $tls = '';
                        $sni = '';
                        if ($item['tls'] == 'tls') {
                            $tls = ', tls=true';
                            $sni = $item['sni'] ? ', sni=' . $item['sni'] : '';
                        }
                        $ws = ($item['net'] == 'ws'
                            ? ', ws=true, ws-path=' . $item['path'] . ', ws-headers=host:' . $item['host']
                            : '');
                        $return = $item['remark'] . ' = vmess, ' . $item['add'] . ', ' . $item['port'] . ', username = ' . $item['id'] . $ws . $tls . $sni;
                        break;
                    case 'trojan':
                        $return = ($item['remark'] . ' = trojan, ' . $item['address'] . ', ' . $item['port'] . ', password=' . $item['passwd']) . ", sni=" . $item['sni'];
                        break;
                }
                break;
        }
        return $return;
    }

    public static function getQuantumultURI(array $item, bool $base64_encode = false)
    {
        $item = self::normalizeItem($item);
        if ($item['type'] === 'trojan' && $item['net'] !== 'tcp') return null;
        if ($item['type'] === 'vmess' && !in_array($item['net'], ['tcp', 'ws', 'http'], true)) return null;
        if ($item['security'] === 'reality' || $item['tls'] === 'xtls') return null;

        $return = null;
        switch ($item['type']) {
            case 'ss':
                if ($item['obfs'] == 'v2ray') {
                    break;
                }
                $return = ($item['remark'] . ' = shadowsocks, ' . $item['address'] . ', ' . $item['port'] . ', ' . $item['method'] . ', "' . $item['passwd'] . '", upstream-proxy=false, upstream-proxy-auth=false' . URL::getSurgeObfs($item) . ', group=' . $_ENV['appName'] . '_ss');
                break;
            case 'ssr':
                $return = ($item['remark'] . ' = shadowsocksr, ' . $item['address'] . ', ' . $item['port'] . ', ' . $item['method'] . ', "' . $item['passwd'] . '", protocol=' . $item['protocol'] . ', protocol_param=' . $item['protocol_param'] . ', obfs=' . $item['obfs'] . ', obfs_param="' . $item['obfs_param'] . '", group=' . $_ENV['appName']);
                break;
            case 'vmess':
                if (!in_array($item['net'], ['ws', 'tcp', 'http'])) {
                    break;
                }
                $tls = ', over-tls=false, certificate=1';
                if ($item['tls'] == 'tls') {
                    $tls = ', over-tls=true, tls-host=' . $item['host'];
                    if ($item['verify_cert']) {
                        $tls .= ', certificate=1';
                    } else {
                        $tls .= ', certificate=0';
                    }
                }
                $obfs = '';
                if (in_array($item['net'], ['ws', 'http'])) {
                    $obfs = ', obfs=' . $item['net'] . ', obfs-path="' . $item['path'] . '", obfs-header="Host: ' . $item['host'] . '[Rr][Nn]User-Agent: Mozilla/5.0 (iPhone; CPU iPhone OS 18_0_0 like Mac OS X) AppleWebKit/888.8.88 (KHTML, like Gecko) Mobile/6666666"';
                }
                $return = ($item['remark'] . ' = vmess, ' . $item['add'] . ', ' . $item['port'] . ', chacha20-ietf-poly1305, "' . $item['id'] . '", group=' . $_ENV['appName'] . '_VMess' . $tls . $obfs);
                if ($base64_encode === true) {
                    $return = 'vmess://' . base64_encode($return);
                }
                break;
        }
        return $return;
    }

    public static function getQuantumultXURI(array $item)
    {
        $item = self::normalizeItem($item);
        if ($item['type'] === 'trojan' && $item['net'] !== 'tcp') return null;
        if ($item['type'] === 'vmess' && !in_array($item['net'], ['tcp', 'ws', 'http'], true)) return null;
        if ($item['security'] === 'reality' || $item['tls'] === 'xtls') return null;

        $return = null;
        switch ($item['type']) {
            case 'ss':
                // ;shadowsocks=example.com:80, method=chacha20, password=pwd, obfs=http, obfs-host=bing.com, obfs-uri=/resource/file, fast-open=false, udp-relay=false, server_check_url=http://www.apple.com/generate_204, tag=ss-01
                // ;shadowsocks=example.com:80, method=chacha20, password=pwd, obfs=http, obfs-host=bing.com, obfs-uri=/resource/file, fast-open=false, udp-relay=false, tag=ss-02
                // ;shadowsocks=example.com:443, method=chacha20, password=pwd, obfs=tls, obfs-host=bing.com, fast-open=false, udp-relay=false, tag=ss-03
                // ;shadowsocks=example.com:80, method=aes-128-gcm, password=pwd, obfs=ws, fast-open=false, udp-relay=false, tag=ss-ws-01
                // ;shadowsocks=example.com:80, method=aes-128-gcm, password=pwd, obfs=ws, obfs-uri=/ws, fast-open=false, udp-relay=false, tag=ss-ws-02
                // ;shadowsocks=example.com:443, method=aes-128-gcm, password=pwd, obfs=wss, obfs-uri=/ws, fast-open=false, udp-relay=false, tag=ss-ws-tls
                $return = ('shadowsocks=' . $item['address'] . ':' . $item['port'] . ', method=' . $item['method'] . ', password=' . $item['passwd']);
                switch ($item['obfs']) {
                    case 'simple_obfs_http':
                        $return .= ', obfs=http';
                        $return .= ($item['obfs_param'] != '' ? ', obfs-host=' . $item['obfs_param'] : ', obfs-host=wns.windows.com');
                        $return .= ', obfs-uri=/';
                        break;
                    case 'simple_obfs_tls':
                        $return .= ', obfs=tls';
                        $return .= ($item['obfs_param'] != '' ? ', obfs-host=' . $item['obfs_param'] : ', obfs-host=wns.windows.com');
                        $return .= ', obfs-uri=/';
                        break;
                    case 'v2ray';
                        $return .= ($item['tls'] == 'tls' ? ', obfs=wss' : ', obfs=ws');
                        $return .= ', obfs-uri=' . $item['path'] . ', obfs-host=' . $item['host'];
                        break;
                }
                $return .= (', tag=' . $item['remark']);
                break;
            case 'ssr':
                // ;shadowsocks=example.com:443, method=chacha20, password=pwd, ssr-protocol=auth_chain_b, ssr-protocol-param=def, obfs=tls1.2_ticket_fastauth, obfs-host=bing.com, tag=ssr
                $return = ('shadowsocks=' . $item['address'] . ':' . $item['port'] . ', method=' . $item['method'] . ', password=' . $item['passwd']);
                $return .= (', ssr-protocol=' . $item['protocol']);
                $return .= (', ssr-protocol-param=' . $item['protocol_param']);
                $return .= (', obfs=' . $item['obfs']);
                $return .= (', obfs-host="' . $item['obfs_param'] . '"');
                $return .= (', tag=' . $item['remark']);
                break;
            case 'vmess':
                // ;vmess=example.com:80, method=none, password=23ad6b10-8d1a-40f7-8ad0-e3e35cd32291, fast-open=false, udp-relay=false, tag=vmess-01
                // ;vmess=example.com:80, method=aes-128-gcm, password=23ad6b10-8d1a-40f7-8ad0-e3e35cd32291, fast-open=false, udp-relay=false, tag=vmess-02
                // ;vmess=example.com:443, method=none, password=23ad6b10-8d1a-40f7-8ad0-e3e35cd32291, obfs=over-tls, fast-open=false, udp-relay=false, tag=vmess-tls
                // ;vmess=example.com:80, method=chacha20-poly1305, password=23ad6b10-8d1a-40f7-8ad0-e3e35cd32291, obfs=ws, obfs-uri=/ws, fast-open=false, udp-relay=false, tag=vmess-ws
                // ;vmess=example.com:443, method=chacha20-poly1305, password=23ad6b10-8d1a-40f7-8ad0-e3e35cd32291, obfs=wss, obfs-uri=/ws, fast-open=false, udp-relay=false, tag=vmess-ws-tls
                if (!in_array($item['net'], ['ws', 'tcp'])) {
                    break;
                }
                $return = ('vmess=' . $item['add'] . ':' . $item['port'] . ', method=chacha20-poly1305' . ', password=' . $item['id']);
                switch ($item['net']) {
                    case 'ws':
                        $return .= ($item['tls'] == 'tls' ? ', obfs=wss' : ', obfs=ws');
                        $return .= ', obfs-uri=' . $item['path'] . ', obfs-host=' . $item['host'];
                        break;
                    case 'tcp':
                        $return .= ($item['tls'] == 'tls' ? ', obfs=over-tls' : '');
                        break;
                }
                $return .= (', tag=' . $item['remark']);
                break;
            case 'trojan':
                // ;trojan=example.com:443, password=pwd, over-tls=true, tls-verification=true, fast-open=false, udp-relay=false, tag=trojan-tls-01
                $return = ('trojan=' . $item['address'] . ':' . $item['port'] . ', password=' . $item['passwd'] . ', tls-host=' . $item['sni']);
                $return .= ', over-tls=true, tls-verification=' . ($item['insecure'] ? 'false' : 'true');
                $return .= (', tag=' . $item['remark']);
                break;
        }
        return $return;
    }

    public static function getSurfboardURI(array $item)
    {
        $item = self::normalizeItem($item);
        if ($item['type'] === 'trojan' && $item['net'] !== 'tcp') return null;
        if ($item['type'] === 'vmess' && !in_array($item['net'], ['tcp', 'ws', 'http'], true)) return null;
        if ($item['security'] === 'reality' || $item['tls'] === 'xtls') return null;

        $return = null;
        switch ($item['type']) {
            case 'ss':
                if ($item['obfs'] == 'v2ray') {
                    break;
                }
                $return = ($item['remark'] . ' = custom, ' . $item['address'] . ', ' . $item['port'] . ', ' . $item['method'] . ', ' . $item['passwd'] . ', https://raw.githubusercontent.com/lhie1/Rules/master/SSEncrypt.module' . URL::getSurgeObfs($item));
                break;
            case 'vmess':
                if (!in_array($item['net'], ['ws', 'tcp'])) {
                    break;
                }
                $return = $item['remark'] . ' = vmess, '
                    . $item['add'] . ', '
                    . $item['port']
                    . ', username = ' . $item['id']
                    . ', vmess-aead = true, tfo = true, udp-relay = true';

                if ($item['tls'] == 'tls') {
                    $return .= ', tls=true';
                    if ($item['verify_cert'] == false) {
                        $return .= ', skip-cert-verify=true';
                    }
                    if (isset($item['sni']) && $item['sni']) {
                        $return .= ', sni=' . $item['sni'];
                    }
                }
                if ($item['net'] == 'ws'){
                    $return .= ', ws=true' ;
                    if (isset($item['path']) && $item['path']){
                        $return .= ', ws-path=' . $item['path'];
                    }
                    if (isset($item['host']) && $item['host']){
                        $return .= ', ws-headers=host:' . $item['host'];
                    }
                }
                break;
            case 'trojan':
                $return = $item['remark'] . ' = trojan,' . $item['address'] . ', ' . $item['port'] . ', password=' . $item['passwd'] . ',sni=' . $item['sni'];
                break;
        }
        return $return;
    }

    public static function getClashURI(array $item)
    {
        $item = self::normalizeItem($item);
        if (in_array($item['type'], ['vless', 'hysteria2', 'tuic', 'anytls'], true)) return null;
        if ($item['type'] === 'ssr' && (strpos($item['method'], '2022-') === 0 || strpos($item['method'], '-gcm') !== false || strpos($item['method'], 'poly1305') !== false)) return null;
        $return = null;
        switch ($item['type']) {
            case 'ss':
                $method = ['rc4-md5-6', 'camellia-128-cfb', 'camellia-192-cfb', 'camellia-256-cfb', 'bf-cfb', 'cast5-cfb', 'des-cfb', 'des-ede3-cfb', 'idea-cfb', 'rc2-cfb', 'seed-cfb', 'salsa20', 'chacha20', 'xsalsa20', 'none'];
                if (in_array($item['method'], $method)) {
                    // 涓嶆敮鎸佺殑
                    break;
                }
                $return = [
                    'name' => $item['remark'],
                    'type' => 'ss',
                    'server' => $item['address'],
                    'port' => $item['port'],
                    'cipher' => $item['method'],
                    'password' => $item['passwd'],
                    'udp' => true
                ];

                if ($item['obfs'] != 'plain') {
                    switch ($item['obfs']) {
                        case 'simple_obfs_http':
                            $return['plugin'] = 'obfs';
                            $return['plugin-opts']['mode'] = 'http';
                            break;
                        case 'simple_obfs_tls':
                            $return['plugin'] = 'obfs';
                            $return['plugin-opts']['mode'] = 'tls';
                            break;
                        case 'v2ray':
                            $return['plugin'] = 'v2ray-plugin';
                            $return['plugin-opts']['mode'] = 'websocket';
                            if ($item['tls'] == 'tls') {
                                $return['plugin-opts']['tls'] = true;
                                if ($item['verify_cert'] == false) {
                                    $return['plugin-opts']['skip-cert-verify'] = true;
                                }
                            }
                            $return['plugin-opts']['host'] = $item['host'];
                            $return['plugin-opts']['path'] = $item['path'];
                            break;
                    }
                    if ($item['obfs'] != 'v2ray') {
                        if ($item['obfs_param'] != '') {
                            $return['plugin-opts']['host'] = $item['obfs_param'];
                        } else {
                            $return['plugin-opts']['host'] = 'windowsupdate.windows.com';
                        }
                    }
                }
                break;
            case 'ssr':
                if (
                    in_array($item['method'], ['chacha20', 'camellia-128-cfb', 'camellia-192-cfb', 'camellia-256-cfb', 'rc4-md5-6', 'bf-cfb', 'cast5-cfb', 'des-cfb', 'des-ede3-cfb', 'idea-cfb', 'rc2-cfb', 'seed-cfb', 'salsa20', 'xsalsa20', 'none'])
                    ||
                    in_array($item['protocol'], ['auth_chain_c', 'auth_chain_d', 'auth_chain_e', 'auth_chain_f', 'verify_deflate'])
                ) {
                    // 涓嶆敮鎸佺殑
                    break;
                }
                $return = [
                    'name' => $item['remark'],
                    'type' => 'ssr',
                    'server' => "{$item['address']}",
                    'port' => $item['port'],
                    'cipher' => $item['method'],
                    'password' => $item['passwd'],
                    'protocol' => $item['protocol'],
                    'protocol-param' => $item['protocol_param'],
                    'obfs' => $item['obfs'],
                    'obfs-param' => $item['obfs_param']
                ];
                break;
            case 'vmess':
                if (!in_array($item['net'], array('ws', 'tcp', 'grpc', 'http', 'h2'))) {
                    break;
                }
                $return = [
                    'name' => $item['remark'],
                    'type' => 'vmess',
                    'server' => $item['add'],
                    'port' => $item['port'],
                    'uuid' => $item['id'],
                    'alterId' => $item['aid'],
                    'cipher' => 'auto',
                    'udp' => true
                ];
                if ($item['sni']) {
                    $return['servername'] = $item['sni'];
                }
                if ($item['net'] == 'ws') {
                    $return['network'] = 'ws';
                    $return['ws-path'] = $item['path'];
                    $return['ws-headers']['Host'] = ($item['host'] != '' ? $item['host'] : $item['add']);
                    $return['ws-opts']['path'] = $item['path'];
                    $return['ws-opts']['headers']['Host'] = ($item['host'] != '' ? $item['host'] : $item['add']);
                }
                if ($item['tls'] == 'tls') {
                    $return['tls'] = true;
                    if ($item['verify_cert'] == false) {
                        $return['skip-cert-verify'] = true;
                    }
                }
                if ($item['net'] == 'grpc') {
                    $return['network'] = 'grpc';
                    $return['servername'] = ($item['host'] != '' ? $item['host'] : $item['add']);
                    $return['grpc-opts']['grpc-service-name'] = ($item['servicename'] != '' ? $item['servicename'] : "");
                }
                break;
            case 'trojan':
                $return = [
                    'name' => $item['remark'],
                    'type' => 'trojan',
                    'server' => $item['address'],
                    'port' => $item['port'],
                    'password' => $item['passwd'],
                    'sni' => $item['host']
                ];
                if ($item['net'] == 'grpc') {
                    $return['network'] = 'grpc';
                    $return['grpc-opts']['grpc-service-name'] = ($item['servicename'] != '' ? $item['servicename'] : "");
                }
                break;
            case 'hysteria2':
                $return = [
                    'name' => $item['remark'],
                    'type' => 'hysteria2',
                    'server' => $item['address'],
                    'port' => $item['port'],
                    'password' => $item['passwd'],
                    'sni' => $item['sni'],
                    'alpn' => $item['alpn'],
                    'up' => $item['up_mbps'],
                    'down' => $item['down_mbps'],
                    'skip-cert-verify' => $item['insecure']
                ];
                if (!empty($item['obfs'])) {
                    $return['obfs'] = $item['obfs'];
                    $return['obfs-password'] = $item['obfs_password'];
                }
                break;
            case 'tuic':
                $return = [
                    'name' => $item['remark'],
                    'type' => 'tuic',
                    'server' => $item['address'],
                    'port' => $item['port'],
                    'uuid' => $item['id'],
                    'password' => $item['passwd'],
                    'sni' => $item['sni'],
                    'alpn' => $item['alpn'],
                    'udp' => true,
                    'skip-cert-verify' => $item['insecure'],
                    'congestion-controller' => $item['congestion_control']
                ];
                break;
            case 'anytls':
                $return = [
                    'name' => $item['remark'],
                    'type' => 'anytls',
                    'server' => $item['address'],
                    'port' => $item['port'],
                    'password' => $item['passwd'],
                    'sni' => $item['sni'],
                    'alpn' => $item['alpn'],
                    'skip-cert-verify' => $item['insecure']
                ];
                break;
        }
        return self::finishClash($item, $return, false);
    }

    public static function getClashMetaURI(array $item)
    {
        if (($item['type'] ?? '') === 'naive') {
            return ['name'=>$item['remark'], 'type'=>'naive', 'server'=>$item['address'],
                'port'=>$item['port'], 'protocol'=>$item['protocol'], 'sni'=>$item['sni'],
                'username'=>$item['username'], 'password'=>$item['passwd']];
        }
        $item = self::normalizeItem($item);
        
        if ($item['type'] === 'ssr' && (strpos($item['method'], '2022-') === 0 || strpos($item['method'], '-gcm') !== false || strpos($item['method'], 'poly1305') !== false)) return null;
        $return = null;
        switch ($item['type']) {
            case 'ss':
                $method = ['rc4-md5-6', 'camellia-128-cfb', 'camellia-192-cfb', 'camellia-256-cfb', 'bf-cfb', 'cast5-cfb', 'des-cfb', 'des-ede3-cfb', 'idea-cfb', 'rc2-cfb', 'seed-cfb', 'salsa20', 'chacha20', 'xsalsa20', 'none'];
                if (in_array($item['method'], $method)) {
                    // 涓嶆敮鎸佺殑
                    break;
                }
                $return = [
                    'name' => $item['remark'],
                    'type' => 'ss',
                    'server' => $item['address'],
                    'port' => $item['port'],
                    'cipher' => $item['method'],
                    'password' => $item['passwd'],
                    'udp' => true
                ];
                if ($item['obfs'] != 'plain') {
                    switch ($item['obfs']) {
                        case 'simple_obfs_http':
                            $return['plugin'] = 'obfs';
                            $return['plugin-opts']['mode'] = 'http';
                            break;
                        case 'simple_obfs_tls':
                            $return['plugin'] = 'obfs';
                            $return['plugin-opts']['mode'] = 'tls';
                            break;
                        case 'v2ray':
                            $return['plugin'] = 'v2ray-plugin';
                            $return['plugin-opts']['mode'] = 'websocket';
                            if ($item['tls'] == 'tls') {
                                $return['plugin-opts']['tls'] = true;
                                if ($item['verify_cert'] == false) {
                                    $return['plugin-opts']['skip-cert-verify'] = true;
                                }
                            }
                            $return['plugin-opts']['host'] = $item['host'];
                            $return['plugin-opts']['path'] = $item['path'];
                            break;
                    }
                    if ($item['obfs'] != 'v2ray') {
                        if ($item['obfs_param'] != '') {
                            $return['plugin-opts']['host'] = $item['obfs_param'];
                        } else {
                            $return['plugin-opts']['host'] = 'windowsupdate.windows.com';
                        }
                    }
                }
                break;
            case 'ssr':
                if (
                    in_array($item['method'], ['chacha20', 'camellia-128-cfb', 'camellia-192-cfb', 'camellia-256-cfb', 'rc4-md5-6', 'bf-cfb', 'cast5-cfb', 'des-cfb', 'des-ede3-cfb', 'idea-cfb', 'rc2-cfb', 'seed-cfb', 'salsa20', 'xsalsa20', 'none'])
                    ||
                    in_array($item['protocol'], ['auth_chain_c', 'auth_chain_d', 'auth_chain_e', 'auth_chain_f', 'verify_deflate'])
                ) {
                    // 涓嶆敮鎸佺殑
                    break;
                }
                $return = [
                    'name' => $item['remark'],
                    'type' => 'ssr',
                    'server' => "{$item['address']}",
                    'port' => $item['port'],
                    'cipher' => $item['method'],
                    'password' => $item['passwd'],
                    'protocol' => $item['protocol'],
                    'protocol-param' => $item['protocol_param'],
                    'obfs' => $item['obfs'],
                    'obfs-param' => $item['obfs_param']
                ];
                break;
            case 'vmess':
                if (!in_array($item['net'], array('ws', 'tcp', 'grpc', 'http', 'h2', 'xhttp', 'httpupgrade'))) {
                    break;
                }
                $return = [
                    'name' => $item['remark'],
                    'type' => 'vmess',
                    'server' => $item['add'],
                    'port' => $item['port'],
                    'uuid' => $item['id'],
                    'alterId' => $item['aid'],
                    'cipher' => 'auto',
                    'udp' => true
                ];
                if ($item['sni']) {
                    $return['servername'] = $item['sni'];
                }
                if ($item['net'] == 'ws') {
                    $return['network'] = 'ws';
                    $return['ws-path'] = $item['path'];
                    $return['ws-headers']['Host'] = ($item['host'] != '' ? $item['host'] : $item['add']);
                    $return['ws-opts']['path'] = $item['path'];
                    $return['ws-opts']['headers']['Host'] = ($item['host'] != '' ? $item['host'] : $item['add']);
                }
                if ($item['tls'] == 'tls') {
                    $return['tls'] = true;
                    if ($item['verify_cert'] == false) {
                        $return['skip-cert-verify'] = true;
                    }
                }
                if ($item['net'] == 'grpc') {
                    $return['network'] = 'grpc';
                    $return['servername'] = ($item['host'] != '' ? $item['host'] : $item['add']);
                    $return['grpc-opts']['grpc-service-name'] = ($item['servicename'] != '' ? $item['servicename'] : "");
                }
                break;
            case 'vless':
                if (!in_array($item['net'], array('ws', 'tcp', 'grpc', 'http', 'h2', 'xhttp', 'httpupgrade'))) {
                    break;
                }
                $return = [
                    'name' => $item['remark'],
                    'type' => 'vless',
                    'server' => $item['add'],
                    'port' => $item['port'],
                    'uuid' => $item['id'],
                    'client-fingerprint' => $item['fp'],
                    'udp' => true
                ];

                $item = self::vlessSubscription($item);
                if ($item['flow'] !== '') $return['flow'] = $item['flow'];
                if ($item['encryption'] !== 'none') {
                    $return['encryption'] = $item['encryption'];
                }

                if ($item['tls'] == 'tls') {
                    $return['tls'] = true;
                    $return['servername'] = isset($item['sni']) ? $item['sni'] : $item['host'];
                    if(isset($item['security']) && $item['security'] == "reality") {
                        $return['reality-opts'] = [];
                        $return['reality-opts']['public-key'] = isset($item['publicKey']) ? $item['publicKey'] : "";
                        $return['reality-opts']['short-id'] = isset($item['shortId']) ? $item['shortId'] : "";
                        if (($item['_reality_hybrid'] ?? true) !== false) {
                            $return['reality-opts']['support-x25519mlkem768'] = true;
                        }
                    }
                }
                if (isset($item['ech']) && $item['ech'] !== '') {
                    $return['ech'] = $item['ech'];
                }
                if ($item['net'] == 'tcp') {
                    $return['network'] = 'tcp';
                }
                if ($item['net'] == 'ws') {
                    $return['network'] = 'ws';
                    $return['ws-path'] = $item['path'];
                    $return['ws-headers']['Host'] = ($item['host'] != '' ? $item['host'] : $item['add']);
                    $return['ws-opts']['path'] = $item['path'];
                    $return['ws-opts']['headers']['Host'] = ($item['host'] != '' ? $item['host'] : $item['add']);
                }
                if ($item['net'] == 'grpc') {
                    $return['network'] = 'grpc';
                    $return['servername'] = ($item['host'] != '' ? $item['host'] : $item['add']);
                    $return['grpc-opts']['grpc-service-name'] = ($item['servicename'] != '' ? $item['servicename'] : "");
                }
                if ($item['net'] == 'xhttp') {
                    $return['network'] = 'xhttp';
                    $return['xhttp-opts']['path'] = ($item['path'] != '' ? $item['path'] : '/');
                    $return['xhttp-opts']['host'] = ($item['host'] != '' ? $item['host'] : $item['add']);
                    $return['xhttp-opts']['mode'] = $item['mode'];
                    $return['xhttp-opts'] += SubscriptionSpec::metaExtra($item);
                    if (isset($item['no_grpc_header'])) {
                        $return['xhttp-opts']['no-grpc-header'] = filter_var($item['no_grpc_header'], FILTER_VALIDATE_BOOLEAN);
                    }
                }
                break;
            case 'trojan':
                $return = [
                    'name' => $item['remark'],
                    'type' => 'trojan',
                    'server' => $item['address'],
                    'port' => $item['port'],
                    'password' => $item['passwd'],
                    'sni' => $item['host']
                ];
                if ($item['net'] == 'grpc') {
                    $return['network'] = 'grpc';
                    $return['grpc-opts']['grpc-service-name'] = ($item['servicename'] != '' ? $item['servicename'] : "");
                }
                break;
            case 'hysteria2':
                $return = [
                    'name' => $item['remark'],
                    'type' => 'hysteria2',
                    'server' => $item['address'],
                    'port' => $item['port'],
                    'password' => $item['passwd'],
                    'sni' => $item['sni'],
                    'alpn' => $item['alpn'],
                    'up' => $item['up_mbps'],
                    'down' => $item['down_mbps'],
                    'skip-cert-verify' => $item['insecure']
                ];
                if (!empty($item['obfs'])) {
                    $return['obfs'] = $item['obfs'];
                    $return['obfs-password'] = $item['obfs_password'];
                }
                if (isset($item['ech']) && $item['ech'] !== '') {
                    $return['ech'] = $item['ech'];
                }
                break;
            case 'tuic':
                $return = [
                    'name' => $item['remark'],
                    'type' => 'tuic',
                    'server' => $item['address'],
                    'port' => $item['port'],
                    'uuid' => $item['id'],
                    'password' => $item['passwd'],
                    'sni' => $item['sni'],
                    'alpn' => $item['alpn'],
                    'udp' => true,
                    'skip-cert-verify' => $item['insecure'],
                    'congestion-controller' => $item['congestion_control']
                ];
                if (isset($item['ech']) && $item['ech'] !== '') {
                    $return['ech'] = $item['ech'];
                }
                break;
            case 'anytls':
                $return = [
                    'name' => $item['remark'],
                    'type' => 'anytls',
                    'server' => $item['address'],
                    'port' => $item['port'],
                    'password' => $item['passwd'],
                    'sni' => $item['sni'],
                    'alpn' => $item['alpn'],
                    'skip-cert-verify' => $item['insecure']
                ];
                if (isset($item['ech']) && $item['ech'] !== '') {
                    $return['ech'] = $item['ech'];
                }
                break;
        }
        return self::finishClash($item, $return, true);
    }

    public static function getShadowrocketURI(array $item)
    {
        if (($item['type'] ?? '') === 'naive') {
            $h3 = $item['protocol'] === 'quic';
            $auth = $item['username'] . ':' . $item['passwd'] . '@' . self::uriHost($item['address']) . ':' . $item['port'];
            return ($h3 ? 'http3://' : 'http2://') . base64_encode($auth)
                . '?peer=' . rawurlencode($item['sni']) . '&alpn=' . ($h3 ? 'h3' : 'h2,http/1.1')
                . '&padding=1#' . rawurlencode($item['remark']);
        }
        $item = self::normalizeItem($item);
        if (in_array($item['type'], ['vless', 'trojan', 'hysteria2', 'tuic', 'anytls'], true)) {
            return self::getV2RayNURI($item);
        }
        $return = null;
        switch ($item['type']) {
            case 'ss':
                if (in_array($item['obfs'], Config::getSupportParam('ss_obfs'))) {
                    $return = (self::getItemUrl($item, 1));
                } else {
                    if ($item['obfs'] == 'v2ray') {
                        $v2rayplugin = [
                            'address' => $item['address'],
                            'port' => (string)$item['port'],
                            'path' => $item['path'],
                            'host' => $item['host'],
                            'mode' => 'websocket',
                        ];
                        $v2rayplugin['tls'] = $item['tls'] == 'tls' ? true : false;
                        $return = ('ss://' . Tools::base64_url_encode($item['method'] . ':' . $item['passwd'] . '@' . self::uriHost($item['address']) . ':' . $item['port']) . '?v2ray-plugin=' . base64_encode(json_encode($v2rayplugin)) . '#' . rawurlencode($item['remark']));
                    }
                    if ($item['obfs'] == 'plain') {
                        $return = (self::getItemUrl($item, 2));
                    }
                }
                break;
            case 'ssr':
                $return = (self::getItemUrl($item, 0));
                break;
            case 'vmess':
                if (!in_array($item['net'], ['tcp', 'ws', 'http', 'h2', 'grpc'])) {
                    break;
                }
                $obfs = '';
                switch ($item['net']) {
                    case 'ws':
                        $obfs .= ($item['host'] != ''
                            ? ('&obfsParam=' . $item['host'] . '&path=' . $item['path'] . '&obfs=websocket')
                            : ('&obfsParam=' . $item['add'] . '&path=' . $item['path'] . '&obfs=websocket'));
                        break;
                    case 'kcp':
                        $obfs .= 'obfsParam={"header":' . '"' . ($item['headerType'] == '' || $item['headerType'] == 'noop' ? 'none' : $item['headerType']) . '"' . '}&obfs=mkcp';
                        break;
                    case 'mkcp':
                        $obfs .= 'obfsParam={"header":' . '"' . ($item['headerType'] == '' || $item['headerType'] == 'noop' ? 'none' : $item['headerType']) . '"' . '}&obfs=mkcp';
                        break;
                    case 'grpc':
                        $obfs .= ($item['host'] != ''
                            ? ('&obfsParam=' . '&path=' . $item['servicename'] . '&obfs=grpc')
                            : ('&obfsParam=' . $item['add'] . '&path=' . $item['servicename'] . '&obfs=grpc'));
                        break;
                    case 'h2':
                        $obfs .= ($item['host'] != ''
                            ? ('&obfsParam=' . $item['host'] . '&path=' . $item['path'] . '&obfs=h2')
                            : ('&obfsParam=' . $item['add'] . '&path=' . $item['path'] . '&obfs=h2'));
                        break;
                    default:
                        $obfs .= '&obfs=none';
                        break;
                }
                $tls = '';
                if ($item['tls'] == 'tls') {
                    $tls = '&tls=1';
                    if ($item['verify_cert'] == false) {
                        $tls .= '&allowInsecure=1';
                    }
                    $tls .= ($item['sni']
                        ? ('&peer=' . $item['sni'])
                        : ('&peer=' . $item['host']));
                }
                $return = ('vmess://' . Tools::base64_url_encode('chacha20-poly1305:' . $item['id'] . '@' . $item['add'] . ':' . $item['port']) . '?remarks=' . rawurlencode($item['remark']) . $obfs . $tls . '&alterId=' . $item['aid']);
		break;

            case 'vless':
                $node = 'vless://' . $item['id'] . '@' . $item['add'] . ':' . $item['port']
                    . '?encryption=' . rawurlencode(!empty($item['encryption']) ? $item['encryption'] : 'none') . '&type=' . $item['net'] . '&headerType=none';
                if (isset($item['host']) && $item['host']) {
                    $node .= '&host=' . $item['host'];
                    $node .= '&sni=' . $item['host'];
                }
                if (isset($item['path']) && $item['path']) {
                    $node .= '&path=' . $item['path'];
                }
                if (isset($item['tls']) && $item['tls'] == "tls") {
                    if (isset($item['flow'])) $node .= '&flow=' . $item['flow'];
                    if (isset($item['security']) && $item['security'] == "reality") {
                        $node .= "&security=" . $item['security'];
                        if (isset($item['publicKey'])) $node .="&pbk=" . $item['publicKey'];
                        if (isset($item['shortId'])) $node .="&sid=" . $item['shortId'];
                    } else {
                        $node .= "&security=" . $item['tls'];
                    }
                    $node .= "&fp=safari";
                }

                if ($item['net'] == "grpc") {
                    $node .= "&mode=multi&serviceName=" . $item['servicename'];
                } else {
                    if ($item['headerType'] != "") $node .= "&headerType=" . $item['headerType'];
                }

                $return = $node . '#' . $item['remark'];
                break;

	    case 'trojan':
                $return = ('trojan://' . $item['passwd'] . '@' . self::uriHost($item['address']) . ':' . $item['port']);
                $return .= ('?peer=' . $item['host'] . '#' . rawurlencode($item['remark']));
                break;
        }
        return $return;
    }

    public static function getKitsunebiURI(array $item)
    {
        $return = null;
        switch ($item['type']) {
            case 'ss':
                if (in_array($item['obfs'], ['v2ray', 'simple_obfs_http', 'simple_obfs_tls'])) {
                    break;
                }
                $return = (self::getItemUrl($item, 2));
                break;
            case 'vmess':
                $network = ($item['net'] == 'tls'
                    ? '&network=tcp'
                    : ('&network=' . $item['net']));
                $protocol = '';
                switch ($item['net']) {
                    case 'kcp':
                        $protocol .= ('&kcpheader=' . $item['headerType']);
                        break;
                    case 'ws':
                        $protocol .= ('&wspath=' . $item['path'] . '&wsHost=' . $item['host']);
                        break;
                    case 'h2':
                        $protocol .= ('&h2Path=' . $item['path'] . '&h2Host=' . $item['host']);
                        break;
                }
                $tls = '';
                if ($item['tls'] == 'tls') {
                    $tls = '&tls=1';
                    if ($item['verify_cert'] == false) {
                        $tls .= '&allowInsecure=1';
                    }
                }
                $return .= ('vmess://' . base64_encode('auto:' . $item['id'] . '@' . $item['add'] . ':' . $item['port']) . '?remark=' . rawurlencode($item['remark']) . $network . $protocol . '&aid=' . $item['aid'] . $tls);
                break;
        }
        return $return;
    }

    public static function getSSDURI(array $item)
    {
        $return = null;
        switch ($item['type']) {
            case 'ss':
                # 666
                $return['remarks'] = $item['remark'];
                $return['server'] = $item['address'];
                $return['port'] = $item['port'];
                $return['encryption'] = $item['method'];
                $return['password'] = $item['passwd'];
                $plugin_options = '';
                if ($item['obfs'] != 'plain') {
                    switch ($item['obfs']) {
                        case 'simple_obfs_http':
                            $return['plugin'] = 'simple-obfs';
                            $plugin_options .= 'obfs=http;obfs-host=' . $item['obfs_param'];
                            break;
                        case 'simple_obfs_tls':
                            $return['plugin'] = 'simple-obfs';
                            $plugin_options .= 'obfs=tls;obfs-host=' . $item['obfs_param'];
                            break;
                        case 'v2ray':
                            $return['plugin'] = 'v2ray';
                            if ($item['net'] == 'ws') {
                                $plugin_options .= 'mode=ws';
                            }
                            if ($item['tls'] == 'tls') {
                                $plugin_options .= ';security=tls';
                            } else {
                                $plugin_options .= ';security=none';
                            }
                            $plugin_options .= ';path=' . $item['path'];
                            if ($item['host'] != '') {
                                $plugin_options .= ';host=' . $item['host'];
                            } else {
                                $plugin_options .= ';host=' . $item['address'];
                            }
                            break;
                    }
                }
                $return['plugin_options'] = $plugin_options;
                $return['ratio'] = $item['ratio'];
                break;
        }
        return $return;
    }

    public static function getSSJSON(array $item)
    {
        $item = self::normalizeItem($item);
        if ($item['type'] !== 'ss') return null;
        $out = ['remarks' => $item['remark'], 'server' => $item['address'],
            'server_port' => $item['port'], 'method' => $item['method'], 'password' => $item['passwd']];
        $proxy = self::getSingBoxURI($item);
        if (isset($proxy['plugin'])) {
            $out['plugin'] = $proxy['plugin'];
            $out['plugin_opts'] = $proxy['plugin_opts'];
        }
        return $out;
    }


    public static function getTrojanURI(array $item)
    {
        return $item['type'] === 'trojan' ? self::getV2RayNURI($item) : null;
    }


    public static function getAnXrayURI(array $item)
    {
        $item = self::normalizeItem($item);
        if (in_array($item['type'], ['vless', 'trojan', 'hysteria2', 'tuic', 'anytls'], true)) {
            return self::getV2RayNURI($item);
        }
        $return = null;
        switch ($item['type']) {
            case 'ss':
                $personal_info = $item['method'] . ':' . $item['passwd'] . '@' . self::uriHost($item['address']) . ':' . $item['port'];
                $return = 'ss://' . Tools::base64_url_encode($personal_info);
                $return .= '#' . rawurlencode($item['remark']);
                break;
            case 'ssr':
                $return = $item['address'] . ':' . $item['port'] . ':' . $item['protocol'] . ':' . $item['method'] . ':' . $item['obfs'] . ':' . Tools::base64_url_encode($item['passwd'])
                    . '/?obfsparam=' . Tools::base64_url_encode($item['obfs_param'])
                    . '&protoparam=' . Tools::base64_url_encode($item['protocol_param'])
                    . '&remarks=' . Tools::base64_url_encode($item['remark'])
                    . '&group=' . Tools::base64_url_encode($item['group']);
                return 'ssr://' . Tools::base64_url_encode($return);
                break;
            case 'vmess':
                if ($item['vtype'] === 'vless://') {
                    $item['type'] = 'vless';
                    return self::getV2RayNURI($item);
                }
                $return = $item['vtype'] . $item['id'] . "@" . $item['add'] . ":" . $item['port'] . "?encryption=none";
                $return .= "&type=" . $item['net'];
                $return .= "&security=" . $item['tls'];
                if ($item['tls'] == "xtls") {
                    $return .= "&flow=" . $item['flow'];
                }
                if ($item['host'] != "") $return = $return . "&host=" . rawurlencode($item['host']);
                if ($item['host'] != "") $return = $return . "&sni=" . $item['host'];
                if ($item['path'] != "") $return = $return . "&path=" . rawurlencode($item['path']);
                if ($item['net'] == "grpc") {
                    $return = $return . "&mode=multi&serviceName=" . $item['servicename'];
                } else {
                    if ($item['headerType'] != "") $return = $return . "&headerType=" . $item['headerType'];
                }
                if ($item['remark'] != "") $return = $return . "#" . rawurlencode($item['remark']);
                break;
            case 'trojan':
                $return = ('trojan://' . $item['passwd'] . '@' . self::uriHost($item['address']) . ':' . $item['port']);
                $return .= ('?peer=' . $item['host'] . '&sni=' . $item['host']);
                if ($item['tls'] == "xtls") {
                    $return .= ("&security=" . $item['tls'] . "&flow=" . $item['flow']);
                }
                $return .= ('#' . rawurlencode($item['remark']));
                break;
        }
        return $return;
    }

    public static function getSingBoxURI(array $item)
    {
        if (($item['type'] ?? '') === 'naive') {
            return ['tag'=>$item['remark'], 'type'=>'naive', 'server'=>$item['address'],
                'quic'=>$item['protocol']==='quic',
                'server_port'=>$item['port'], 'username'=>$item['username'], 'password'=>$item['passwd'],
                'tls'=>['enabled'=>true,'server_name'=>$item['sni']]];
        }
        $item = self::normalizeItem($item);
        $type = $item['type'];
        if (!in_array($type, ['ss', 'vmess', 'vless', 'trojan', 'hysteria2', 'tuic', 'anytls'], true)) return null;
        if (in_array($type, ['vmess', 'vless', 'trojan'], true)) {
            // sing-box has no XHTTP or VLESS Encryption implementation.
            if (!in_array($item['net'], ['tcp', 'ws', 'grpc', 'http', 'h2', 'httpupgrade', 'quic'], true)) return null;
            if ($type === 'vless' && !empty($item['encryption']) && $item['encryption'] !== 'none') return null;
            if ($item['tls'] === 'xtls') return null;
            if ($item['net'] === 'tcp' && !in_array($item['headerType'], ['', 'none', 'http'], true)) return null;
        }
        $out = ['tag' => $item['remark'], 'type' => $type === 'ss' ? 'shadowsocks' : $type,
            'server' => $item['address'], 'server_port' => $item['port']];
        if ($type === 'ss') {
            $out['method'] = $item['method'];
            $out['password'] = $item['passwd'];
            if (in_array($item['obfs'], ['simple_obfs_http', 'simple_obfs_tls'], true)) {
                $out['plugin'] = 'obfs-local';
                $out['plugin_opts'] = 'obfs=' . ($item['obfs'] === 'simple_obfs_http' ? 'http' : 'tls')
                    . ';obfs-host=' . ($item['obfs_param'] ?: 'windowsupdate.windows.com');
            } elseif ($item['obfs'] === 'v2ray') {
                $out['plugin'] = 'v2ray-plugin';
                $out['plugin_opts'] = 'mode=websocket;host=' . $item['host'] . ';path=' . $item['path']
                    . ($item['tls'] === 'tls' ? ';tls' : '');
            }
            return $out;
        }
        if (in_array($type, ['vmess', 'vless', 'tuic'], true)) $out['uuid'] = $item['id'];
        if (in_array($type, ['trojan', 'hysteria2', 'tuic', 'anytls'], true)) $out['password'] = $item['passwd'];
        if ($type === 'vmess') {
            $out['security'] = $item['cipher'] ?? 'auto';
            $out['alter_id'] = (int) $item['aid'];
        }
        if ($type === 'vless' && $item['flow'] !== '') $out['flow'] = $item['flow'];
        if ($type === 'hysteria2') {
            foreach (['up_mbps', 'down_mbps'] as $key) {
                if (!empty($item[$key])) $out[$key] = (int) $item[$key];
            }
            if ($ranges=SubscriptionSpec::ports($item['mport']??'')) {
                unset($out['server_port']);
                $out['server_ports']=array_map(static function($p){ return implode(':',$p); },$ranges);
                if (!empty($item['hop_interval'])) $out['hop_interval']=$item['hop_interval'].'s';
            }
            if (!empty($item['obfs'])) $out['obfs'] = ['type' => $item['obfs'], 'password' => $item['obfs_password']];
        }
        if ($type === 'tuic') {
            $out['congestion_control'] = $item['congestion_control'];
            $out['udp_relay_mode'] = $item['udp_relay_mode'];
            $out['zero_rtt_handshake'] = (bool) $item['zero_rtt_handshake'];
        }
        if ($item['tls'] === 'tls' || in_array($type, ['trojan', 'hysteria2', 'tuic', 'anytls'], true)) {
            $out['tls'] = ['enabled' => true, 'server_name' => $item['sni'], 'insecure' => $item['insecure']];
            if (!empty($item['alpn'])) $out['tls']['alpn'] = $item['alpn'];
            if (in_array($type, ['vmess', 'vless', 'trojan'], true)) {
                $out['tls']['utls'] = ['enabled' => true, 'fingerprint' => $item['fp']];
            }
            if ($item['security'] === 'reality') {
                $out['tls']['reality'] = ['enabled' => true, 'public_key' => $item['publicKey'], 'short_id' => $item['shortId']];
            }
            if (!empty($item['ech'])) {
                $options = self::clashEchOptions($item['ech']);
                if (!$options) return null;
                $out['tls']['ech'] = ['enabled' => true];
                if (isset($options['query-server-name'])) $out['tls']['ech']['query_server_name']=$options['query-server-name'];
                if (isset($options['config'])) {
                    $pem = "-----BEGIN ECH CONFIGS-----\n" . chunk_split($options['config'], 64, "\n")
                        . "-----END ECH CONFIGS-----\n";
                    $out['tls']['ech']['config'] = [$pem];
                }
            }
        }
        if (in_array($type, ['vmess', 'vless', 'trojan'], true)) {
            if ($item['net'] === 'ws') {
                $out['transport'] = ['type' => 'ws', 'path' => $item['path'] ?: '/',
                    'headers' => ['Host' => $item['host'] ?: $item['address']]];
            } elseif ($item['net'] === 'grpc') {
                $out['transport'] = ['type' => 'grpc', 'service_name' => $item['servicename']];
            } elseif (in_array($item['net'], ['http', 'h2'], true)
                || ($item['net'] === 'tcp' && $item['headerType'] === 'http')) {
                $out['transport'] = ['type' => 'http', 'host' => [$item['host'] ?: $item['address']], 'path' => $item['path'] ?: '/'];
            } elseif ($item['net'] === 'httpupgrade') {
                $out['transport'] = ['type' => 'httpupgrade', 'host' => $item['host'] ?: $item['address'], 'path' => $item['path'] ?: '/'];
            } elseif ($item['net'] === 'quic') {
                $out['transport'] = ['type' => 'quic'];
            }
        }
        return $out;
    }



    private static function finishClash(array $item, $out, bool $meta)
    {
        if ($out === null) return null;
        $type = $item['type'];
        if ($type === 'ss') $out['password'] = $item['passwd'];
        if (in_array($type, ['vmess', 'vless', 'trojan'], true)) {
            if ($item['tls'] === 'xtls') return null;
            $networks = $type === 'vless' && $meta ? ['tcp', 'ws', 'grpc', 'http', 'h2', 'xhttp', 'httpupgrade'] : ['tcp', 'ws', 'grpc', 'http', 'h2'];
            if (!in_array($item['net'], $networks, true)) return null;
            if ($item['tls'] === 'tls' || $type === 'trojan') {
                if ($type !== 'trojan') $out['tls'] = true;
                $out[$type === 'trojan' ? 'sni' : 'servername'] = $item['sni'];
                $out['skip-cert-verify'] = $item['insecure'];
                if (!empty($item['alpn'])) $out['alpn'] = $item['alpn'];
                if ($meta) $out['client-fingerprint'] = $item['fp'];
            }
            if ($item['net'] === 'ws' || $item['net'] === 'httpupgrade') {
                $out['network'] = 'ws';
                $out['ws-opts'] = ['path' => $item['path'] ?: '/', 'headers' => ['Host' => $item['host'] ?: $item['address']]];
                if ($item['net'] === 'httpupgrade') $out['ws-opts']['v2ray-http-upgrade'] = true;
            } elseif ($item['net'] === 'grpc') {
                $out['network'] = 'grpc';
                $out['grpc-opts'] = ['grpc-service-name' => $item['servicename']];
            } elseif (in_array($item['net'], ['http', 'h2'], true)) {
                $out['network'] = 'h2';
                $out['h2-opts'] = ['path' => $item['path'] ?: '/', 'host' => [$item['host'] ?: $item['address']]];
            } elseif ($item['net'] === 'tcp' && $item['headerType'] === 'http') {
                $out['network'] = 'http';
                $out['http-opts'] = ['path' => [$item['path'] ?: '/'], 'headers' => ['Host' => [$item['host'] ?: $item['address']]]];
            }
        }
        if ($meta && $type==='hysteria2' && ($ranges=SubscriptionSpec::ports($item['mport']??''))) {
            $out['ports']=implode(',',array_map(static function($p){return $p[0]===$p[1]?$p[0]:implode('-',$p);},$ranges));
            if (!empty($item['hop_interval'])) $out['hop-interval']=(int)$item['hop_interval'];
        }
        if ($type === 'tuic') {
            $out['udp-relay-mode'] = $item['udp_relay_mode'];
            $out['reduce-rtt'] = (bool) $item['zero_rtt_handshake'];
        }
        unset($out['ech']);
        if ($meta && !empty($item['ech'])) {
            $ech = self::clashEchOptions($item['ech']);
            if ($ech === null) {
                error_log('SSPanel subscription: omitted node with invalid ECH configuration; check its ech parameter.');
                return null;
            }
            $out['ech-opts'] = $ech;
        }
        return $out;
    }

    public static function clashEchOptions(string $value): ?array
    {
        $value = trim($value);
        // Xray DNS lookup syntax is a resolver instruction, not a Base64 config.
        if (preg_match('~^(?:([^+\s]+)\+)?(?:https?|h2c|udp|tcp|tls|quic)://[^\s]+$~i', $value, $match)) {
            $out = ['enable' => true];
            if (!empty($match[1])) {
                if (filter_var($match[1], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) return null;
                $out['query-server-name'] = $match[1];
            }
            // Mihomo resolves HTTPS records using its own DNS configuration.
            return $out;
        }
        if (strpos($value, '-----BEGIN ECH CONFIGS-----') === 0) {
            $value = str_replace(['-----BEGIN ECH CONFIGS-----', '-----END ECH CONFIGS-----'], '', $value);
        }
        $value = preg_replace('/\s+/', '', $value);
        $value = strtr($value, '-_', '+/');
        if (!preg_match('~^[A-Za-z0-9+/]+={0,2}$~D', $value) || strlen(rtrim($value, '=')) % 4 === 1) return null;
        $raw = base64_decode($value, true);
        if ($raw === false || strlen($raw) < 6) return null;
        $length = unpack('n', substr($raw, 0, 2))[1];
        if ($length !== strlen($raw) - 2) return null;
        $offset = 2;
        while ($offset < strlen($raw)) {
            if ($offset + 4 > strlen($raw)) return null;
            $size = unpack('n', substr($raw, $offset + 2, 2))[1];
            if ($size === 0 || $offset + 4 + $size > strlen($raw)) return null;
            $offset += 4 + $size;
        }
        return ['enable' => true, 'config' => base64_encode($raw)];
    }

}
