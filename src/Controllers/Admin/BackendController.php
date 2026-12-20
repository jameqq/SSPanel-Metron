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
            if ($req->getQueryParam('nodes'))return $res->withJson($m->rows('SELECT h.name,h.seen,i.version,i.kind,i.nodes,i.running FROM bm_host h JOIN bm_instance i ON h.id=i.host AND h.seen=i.seen WHERE h.revoked=0'));
            return $res->withJson($m->dashboard()+['csrf'=>$m->csrf($this->user),'installer'=>hash_file('sha256',__DIR__.'/../../../public/manager/install.sh')]);
        }
        try {
            $m->check(hash_equals($m->csrf($this->user),$req->getHeaderLine('X-Manager-CSRF')),'验证已过期，请刷新页面');
            $p=$req->getParsedBody();
            $id=(int)($p['id']??0);
            if (($p['op']??'')==='monitor'){
                $m->run('UPDATE bm_host SET fast_until=? WHERE id=?',[time()+60,$id]);
                return $res->withJson($m->rows('SELECT minute_at,sample FROM bm_metric WHERE host=? ORDER BY minute_at DESC LIMIT 120',[$id]));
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
