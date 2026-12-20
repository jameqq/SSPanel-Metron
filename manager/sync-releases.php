<?php
if (PHP_SAPI !== 'cli') exit(1);

// Only the public release feed and the two fixed checksum paths are requested.
function bmGithubGet($url, $limit)
{
    $curl = curl_init($url);
    $data = '';
    curl_setopt_array($curl, [
        CURLOPT_USERAGENT => 'Metron-Release-Sync/1.0',
        CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 20,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
        CURLOPT_WRITEFUNCTION => function ($handle, $part) use (&$data, $limit) {
            if (strlen($data) + strlen($part) > $limit) return 0;
            $data .= $part;
            return strlen($part);
        }
    ]);
    $ok = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $host = parse_url(curl_getinfo($curl, CURLINFO_EFFECTIVE_URL), PHP_URL_HOST);
    curl_close($curl);
    if (!$ok || $status !== 200 || !preg_match('/^(?:api\.github\.com|github\.com|[a-z0-9.-]+\.githubusercontent\.com)$/D', (string)$host)) {
        throw new RuntimeException('GitHub request failed');
    }
    return $data;
}

function bmSyncVersions($manager, $feed, $since, $download)
{
    $releases = [];
    foreach ($feed as $r) {
        if (($r['draft'] ?? true) || ($r['prerelease'] ?? true)) continue;
        if (!preg_match('/^[vV]?\.?(\d+\.\d+\.\d+)$/D', $r['tag_name'] ?? '', $v)) continue;
        $published = strtotime($r['published_at'] ?? '');
        if (!$published || $published < $since) continue;
        $r['number'] = $v[1];
        $r['published'] = $published;
        $releases[] = $r;
    }
    if (!$releases) throw new RuntimeException('No stable releases');
    usort($releases, function ($a,$b) {return $a['published'] <=> $b['published'];});
    $latest = end($releases);
    // First run imports the newest release only. Later polls catch up missed releases.
    $since = $since ?: $latest['published'];
    $state = ['since'=>$since, 'latest'=>$latest['number'], 'added'=>0, 'pending'=>0, 'conflicts'=>0];
    foreach ($releases as $r) {
        if ($r['published'] < $since) continue;
        $assets = array_column($r['assets'] ?? [], null, 'name');
        foreach (['amd64'=>'64', 'arm64'=>'arm64-v8a'] as $arch=>$suffix) {
            $file = 'XrayR-linux-'.$suffix.'.zip';
            $url = 'https://github.com/jameqq/XrayRP/releases/download/'.$r['tag_name'].'/'.$file;
            $zip = $assets[$file] ?? [];
            $sum = $assets[$file.'.dgst'] ?? [];
            if (($zip['state'] ?? '') !== 'uploaded' || ($sum['state'] ?? '') !== 'uploaded' ||
                ($zip['browser_download_url'] ?? '') !== $url || ($sum['browser_download_url'] ?? '') !== $url.'.dgst' ||
                !preg_match('/^sha256:([a-f0-9]{64})$/D', $zip['digest'] ?? '', $digest)) {
                $state['pending']++;
                continue;
            }
            $found = $manager->rows("SELECT source,digest FROM bm_release WHERE kind='shell' AND arch=? AND version=?", [$arch,$r['number']]);
            if ($found) {
                if (count($found)!==1 || $found[0]->source!==$url || $found[0]->digest!==$digest[1]) $state['conflicts']++;
                continue;
            }
            try {
                $proof = $download($url.'.dgst', 8192);
                if (($sum['digest'] ?? '') !== 'sha256:'.hash('sha256',$proof) ||
                    !preg_match('/^SHA2?-256=\s*([a-f0-9]{64})\s*$/mi', $proof, $match) ||
                    strtolower($match[1]) !== $digest[1]) {
                    $state['conflicts']++;
                    continue;
                }
                $manager->command(0, ['op'=>'release','channel'=>'Stable','kind'=>'shell','version'=>$r['number'],
                    'arch'=>$arch,'source'=>$url,'digest'=>$digest[1]]);
                $state['added']++;
            } catch (\Throwable $e) {
                $state['pending']++;
            }
        }
    }
    return $state;
}

function bmSyncRun($manager, $dir)
{
    $lock = fopen($dir.'/release-sync.lock','c');
    if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) return;
    $path = $dir.'/release-sync.json';
    $old = is_file($path) ? json_decode(file_get_contents($path),true) : [];
    try {
        $feed = json_decode(bmGithubGet('https://api.github.com/repos/jameqq/XrayRP/releases?per_page=10', 4194304),true,32,JSON_THROW_ON_ERROR);
        $state = bmSyncVersions($manager,$feed,(int)($old['since']??0),'bmGithubGet');
        $state['ok'] = !$state['pending'] && !$state['conflicts'];
    } catch (\Throwable $e) {
        $state = ['since'=>$old['since']??0,'latest'=>$old['latest']??'','ok'=>false,'error'=>'feed'];
    }
    $state['checked'] = time();
    $data = json_encode($state,JSON_THROW_ON_ERROR);
    if (file_put_contents($path.'.tmp',$data)!==strlen($data) || !rename($path.'.tmp',$path)) throw new RuntimeException('Cannot save release status');
    echo $data.PHP_EOL;
    if (!$state['ok']) exit(2);
}
