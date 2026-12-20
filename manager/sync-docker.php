<?php
if (PHP_SAPI !== 'cli') exit(1);

const BM_DOCKER_REPO = 'jamqi20/xray2023';

function bmDockerTags()
{
    $url = 'https://hub.docker.com/v2/repositories/'.BM_DOCKER_REPO.'/tags?page_size=25';
    $page = json_decode(bmReleaseGet($url,1048576),true,32,JSON_THROW_ON_ERROR);
    return $page['results'] ?? [];
}

function bmDockerManifest($tag)
{
    static $token;
    if (!$token) {
        $url = 'https://auth.docker.io/token?service=registry.docker.io&scope=repository:'.BM_DOCKER_REPO.':pull';
        $result = json_decode(bmReleaseGet($url,65536),true,8,JSON_THROW_ON_ERROR);
        $token = $result['token'] ?? '';
        if (!$token || preg_match('/\s/', $token)) throw new RuntimeException('Registry authorization failed');
    }
    $url = 'https://registry-1.docker.io/v2/'.BM_DOCKER_REPO.'/manifests/'.rawurlencode($tag);
    return bmReleaseGet($url,1048576,[
        'Authorization: Bearer '.$token,
        'Accept: application/vnd.oci.image.index.v1+json, application/vnd.docker.distribution.manifest.list.v2+json'
    ]);
}

function bmSyncDocker($manager, $tags, $since, $fetch)
{
    $fixed = [];
    foreach ($tags as $tag) {
        // Never use latest, test builds or floating version prefixes as upgrade targets.
        if (!preg_match('/^(?:20\d{6}|[vV]?\.?\d+\.\d+\.\d+)$/D',$tag['name'] ?? '')) continue;
        $pushed = strtotime($tag['tag_last_pushed'] ?? $tag['last_updated'] ?? '');
        if (!$pushed || $pushed < $since) continue;
        $tag['pushed'] = $pushed;
        $fixed[] = $tag;
    }
    if (!$fixed) throw new RuntimeException('No fixed Docker tags');
    usort($fixed,function($a,$b){return $a['pushed'] <=> $b['pushed'];});
    $latest = end($fixed);
    $since = $since ?: $latest['pushed'];
    $state = ['since'=>$since,'latest'=>$latest['name'],'added'=>0,'pending'=>0,'conflicts'=>0];
    foreach ($fixed as $tag) {
        if ($tag['pushed'] < $since) continue;
        $version = $tag['name'];
        $source = 'docker.io/'.BM_DOCKER_REPO.':'.$version;
        if (($tag['tag_status'] ?? '') !== 'active' || !preg_match('/^sha256:([a-f0-9]{64})$/D',$tag['digest'] ?? '',$match)) {
            $state['pending']++;
            continue;
        }
        $digest = $match[1];
        $platforms = [];
        foreach ($tag['images'] ?? [] as $image) {
            $arch = $image['architecture'] ?? '';
            if (($image['os'] ?? '') === 'linux' && in_array($arch,['amd64','arm64'],true)
                && preg_match('/^sha256:[a-f0-9]{64}$/D',$image['digest'] ?? '')) {
                $platforms[$arch] = $image['digest'];
            }
        }
        if (!$platforms) {
            $state['pending']++;
            continue;
        }
        $registered = $manager->rows("SELECT source,arch,digest FROM bm_release WHERE kind='docker' AND version=?",[$version]);
        foreach ($registered as $row) {
            if ($row->digest !== $digest || $row->source !== $source) {
                $state['conflicts']++;
                continue 2;
            }
            unset($platforms[$row->arch]);
        }
        if (!$platforms) continue;
        try {
            $raw = $fetch($version);
            if (hash('sha256',$raw) !== $digest) {
                $state['conflicts']++;
                continue;
            }
            $index = json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            $verified = [];
            foreach ($index['manifests'] ?? [] as $entry) {
                $arch = $entry['platform']['architecture'] ?? '';
                if (($entry['platform']['os'] ?? '') === 'linux' && isset($platforms[$arch])
                    && $platforms[$arch] === ($entry['digest'] ?? '')) $verified[$arch] = true;
            }
            if (count($verified) !== count($platforms)) {
                $state['conflicts']++;
                continue;
            }
            foreach ($platforms as $arch=>$platformDigest) {
                $manager->command(0,['op'=>'release','channel'=>'Stable','kind'=>'docker','version'=>$version,
                    'arch'=>$arch,'source'=>$source,'digest'=>$digest]);
                $state['added']++;
            }
        } catch (\Throwable $e) {
            $state['pending']++;
        }
    }
    return $state;
}
