<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InternalDeploymentGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('app.internal_brand')) return $next($request);

        $path = '/'.ltrim($request->path(), '/');
        if ($request->isMethod('post') && $path === '/user/animated-storybook-video/shot-upscale') {
            return response()->json(['code' => 503, 'msg' => '视频超分服务尚未配置，请联系管理员。'], 503);
        }
        if ($request->isMethod('post') && (
            preg_match('~^/order/(pay|pay_check|notify)(/|$)~', $path)
            || preg_match('~^/payment/~', $path)
            || preg_match('~^/user/recharge/orders(?:/|$)~', $path)
            || preg_match('~^/user/(xhs-assistant|goofish-assistant)/subscription$~', $path)
            || preg_match('~^/user/shop/package/[^/]+/buy$~', $path)
            || $path === '/user/ai/workflow/recharge'
        )) abort(404);

        if (! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            $origin = $request->headers->get('Origin');
            if ($origin && rtrim(strtolower($origin), '/') !== rtrim(strtolower((string) config('app.url')), '/')) abort(403);
            if ($request->headers->get('Sec-Fetch-Site') === 'cross-site') abort(403);
        }
        return $next($request);
    }
}
