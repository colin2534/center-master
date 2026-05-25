<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AccountController extends AdminBaseController
{
    /**
     * 管理员登录接口
     */
    public function login(Request $request): JsonResponse
    {
        // 验证请求参数
        $validated = $request->validate([
            'phone' => 'required|regex:/^1[3-9]\d{9}$/',
            'password' => 'required|min:6',
        ], [
            'phone.required' => '请输入手机号',
            'phone.regex' => '手机号格式不正确',
            'password.required' => '请输入密码',
            'password.min' => '密码长度不能少于 6 位',
        ]);

        $phone = $validated['phone'];
        $password = $validated['password'];

        // 查找管理员
        $admin = AdminUser::where('phone', $phone)->first();

        if (! $admin) {
            return $this->Error('手机号或密码错误');
        }

        // 检查账号状态
        if (! $admin->isEnabled()) {
            return $this->Error('账号已被禁用，请联系管理员');
        }

        // 验证密码
        if (! password_verify($password, $admin->password)) {
            return $this->Error('手机号或密码错误');
        }

        // 更新登录信息
        $admin->last_login_at = now();
        $admin->last_login_ip = $request->ip();
        $admin->save();

        // 登录管理员
        Auth::guard('admin')->login($admin, true);
        $request->session()->regenerate();

        return $this->Success([
            'user_id' => $admin->id,
            'phone' => $admin->phone,
            'name' => $admin->name,
            'avatar' => $admin->avatar,
        ], '登录成功');
    }

    /**
     * 管理员登出接口
     */
    public function logout(Request $request): JsonResponse
    {
        Auth::guard('admin')->logout();
        $request->session()->invalidate();

        return $this->Success(null, '登出成功');
    }

    /**
     * 获取当前登录管理员信息
     */
    public function info(Request $request): JsonResponse
    {
        $admin = Auth::guard('admin')->user();

        if (! $admin) {
            return $this->NeedLogin();
        }

        return $this->Success([
            'user_id' => $admin->id,
            'phone' => $admin->phone,
            'name' => $admin->name,
            'avatar' => $admin->avatar,
            'created_at' => $admin->created_at->format(DATE_W3C),
        ]);
    }
}
