<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Controller;

/**
 * 判断用户是否已登录，未登录则终止请求
 */
class UserLoginRequire extends \Illuminate\Auth\Middleware\Authenticate
{
    /**
     * {@inheritDoc}
     *
     * @var \Illuminate\Http\Request
     */
    public function handle($request, \Closure $next, ...$guards)
    {
        if (empty($guards)) {
            $guards = [null];
        }
        $login = false;
        foreach ($guards as $guard) {
            if ($this->auth->guard($guard)->check()) {
                $this->auth->shouldUse($guard);
                $login = true;
                break;
            }
        }
        if ($login) {
            return $next($request);
        } else {
            if ($request->is('user/goofish-assistant/authorize') && ! $request->expectsJson()) {
                return redirect('/user#/marketing/goofish-assistant?connect=1&code='.rawurlencode((string) $request->query('code')));
            }
            return Controller::JsonResponse(Controller::ResponseStatus_NEEDLOGIN, 'Please login to your account');
        }
    }
}
