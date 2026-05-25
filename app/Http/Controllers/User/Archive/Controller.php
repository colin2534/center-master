<?php
namespace App\Http\Controllers\User\Archive;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;

class Controller extends \App\Http\Controllers\Controller
{
    protected ?Router $_route;
    public function __construct(Router $route)
    {
        $this->_route = $route;
        $this->middleware(function (Request $request, $next) {
            $user = $request->user('web');
            if (! $user->archive_service) {
                return self::JsonResponse('NOT_OPEN_ARCHIVE_SERVICE', '未开通AI心镜服务');
            }
            return $next($request);
        });

    }
}
