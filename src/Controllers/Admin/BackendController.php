<?php
namespace App\Controllers\Admin;

use App\Services\BackendManager;
use App\Utils\Hash;

final class BackendController extends \App\Controllers\BaseController
{
    public function page($req,$res)
    {
        if (!$this->user->isAdmin())return $res->withStatus(403);
        header('Cache-Control: private, no-store');
        return $this->view()->display('admin/backend.tpl');
    }

    public function data($req,$res)
    {
        $res=$res->withHeader('Cache-Control','private, no-store');
        if (!$this->user->isAdmin())return $res->withStatus(403);
        $m=BackendManager::open();
        if ($req->isGet()){
            if ($req->getQueryParam('nodes'))return $res->withJson($m->rows("SELECT h.name,h.seen,JSON_EXTRACT(h.info,'$.cpu') cpu,JSON_EXTRACT(h.info,'$.mem') mem,i.version,i.kind,i.nodes,i.running FROM bm_host h JOIN bm_instance i ON h.id=i.host AND h.seen=i.seen LEFT JOIN bm_removed r ON r.instance_id=i.id WHERE h.revoked=0 AND r.instance_id IS NULL"));
            $tab=(int)$req->getQueryParam('tab',0);
            if ($tab===9) return $res->withJson(['time'=>time(),'csrf'=>$m->csrf($this->user),'review'=>\App\Services\OpsReview::read($m,$req)]);
            return $res->withJson($m->dashboard($tab,(int)$req->getQueryParam('page',0),$req->getQueryParam('light')==='1')+['csrf'=>$m->csrf($this->user),'panel'=>rtrim((string)($_ENV['baseUrl']??''),'/'),'installer'=>hash_file('sha256',__DIR__.'/../../../public/manager/install.sh')]);
        }
        try {
            $m->check(hash_equals($m->csrf($this->user),$req->getHeaderLine('X-Manager-CSRF')),'验证已过期，请刷新页面');
            $p=$req->getParsedBody();
            $id=(int)($p['id']??0);
            if (($p['op']??'')==='monitor'){
                $m->run('UPDATE bm_host SET fast_until=? WHERE id=?',[time()+60,$id]);
                $hours=(int)($p['hours']??2);
                if(!in_array($hours,[2,24,168,720],true))$hours=2;
                if($hours===2)return $res->withJson($m->rows('SELECT minute_at,sample FROM bm_metric WHERE host=? AND minute_at>=? ORDER BY minute_at DESC LIMIT 120',[$id,time()-7200]));
                $step=$hours*30;
                return $res->withJson($m->rows("SELECT MIN(minute_at) minute_at,JSON_OBJECT('cpu',ROUND(AVG(JSON_EXTRACT(sample,'$.cpu'))),'mem',ROUND(AVG(JSON_EXTRACT(sample,'$.mem'))),'disk',ROUND(AVG(JSON_EXTRACT(sample,'$.disk'))),'rx',ROUND(AVG(JSON_EXTRACT(sample,'$.rx'))),'tx',ROUND(AVG(JSON_EXTRACT(sample,'$.tx')))) sample FROM bm_metric WHERE host=? AND minute_at>=? GROUP BY FLOOR(minute_at/$step) ORDER BY minute_at DESC",[$id,time()-3600*$hours]));
            }
            $failed=$m->rows("SELECT COUNT(*) n FROM bm_audit WHERE actor=? AND action='denied' AND stamp>?",[$this->user->id,time()-300]);
            $m->check($failed[0]->n<5,'请五分钟后重试');
            $pwd=(string)($p['password']??'');
            unset($p['password']);
            $valid=in_array($_ENV['pwdMethod'],['bcrypt','argon2i','argon2id'],true)
                ? Hash::checkPassword($this->user->pass,$pwd):hash_equals($this->user->pass,Hash::passwordHash($pwd));
            if (!$valid || !$pwd){
                $m->audit($this->user->id,'denied',0);
                return $res->withJson(['error'=>'管理员密码不正确'],403);
            }
            return $res->withJson($m->command($this->user->id,$p));
        }catch(\DomainException $e){
            return $res->withJson(['error'=>$e->getMessage()],422);
        }catch(\Throwable $e){
            return $res->withJson(['error'=>'操作未完成，请检查重复版本、任务和数据库状态'],409);
        }
    }
}
