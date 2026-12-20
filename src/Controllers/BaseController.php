<?php

namespace App\Controllers;

use App\Models\User;
use App\Services\{
    Auth,
    View
};
use Slim\Http\Response;
use Psr\Http\Message\ResponseInterface;
use Smarty;

/**
 * BaseController
 */
class BaseController
{
    /**
     * @var Smarty
     */
    protected $view;

    /**
     * @var User
     */
    protected $user;

    /**
     * Construct page renderer
     */
    public function __construct()
    {
        $this->view = View::getSmarty();
        $this->user = Auth::getUser();
    }

    /**
     * Get smarty
     *
     * @return Smarty
     */
    public function view()
    {
        return $this->view;
    }

    // TODO: remove
    /**
     * Output JSON
     *
     * @param Response      $response
     * @param array|object  $resource
     *
     * @return ResponseInterface
     */
    public function echoJson(Response $response, $resource)
    {
        return $response->withJson($resource);
    }

    protected function syncJson($request, $response, $resource)
    {
        $json = $response->withJson($resource);
        if ($request->getHeaderLine('X-XrayRP-Sync') !== '2') {
            return $json;
        }
        $tag = 'W/"' . hash('sha256', (string) $json->getBody()) . '"';
        $response = $response->withHeader('ETag', $tag)->withHeader('Cache-Control', 'private, no-store');
        if (in_array($tag, array_map('trim', explode(',', $request->getHeaderLine('If-None-Match'))), true)) {
            return $response->withStatus(304)->withBody(new \Slim\Http\Body(fopen('php://temp', 'r+')));
        }
        return $json->withHeader('ETag', $tag)->withHeader('Cache-Control', 'private, no-store');
    }
}
