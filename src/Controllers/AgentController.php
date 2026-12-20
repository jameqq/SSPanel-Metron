<?php
namespace App\Controllers;

final class AgentController
{
    public function exchange($req,$res)
    {
        $res=$res->withHeader('Cache-Control','no-store');
        try {
            $m=\App\Services\BackendManager::open();
            return $res->withJson($m->exchange((string)$req->getBody(),$req->getHeaderLine('X-Agent-Signature')));
        }catch(\DomainException $e){
            return $res->withJson(['error'=>'denied'],403);
        }catch(\Throwable $e){
            return $res->withJson(['error'=>'unavailable'],503);
        }
    }
}
