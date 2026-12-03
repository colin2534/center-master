<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AccountController extends AdminBaseController
{
    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate(['current_password' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'max:255', 'confirmed']]);
        $admin = Auth::guard('admin')->user();
        if (! Hash::check($data['current_password'], $admin->password)) return $this->Error('当前密码不正确');
        $admin->password = $data['password'];
        $admin->save();
        $request->session()->regenerate();
        return $this->Success(null, '密码已更新');
    }
    /**
     * Admin login.
     */
    public function login(Request $request): JsonResponse
    {
        $request->merge([
            'account' => trim((string) $request->input('account', $request->input('phone', ''))),
        ]);

        $validated = $request->validate([
            'account' => ['required', 'string', 'min:3', 'max:64', 'regex:/^[A-Za-z0-9_.@-]+$/'],
            'password' => ['required', 'string', 'max:255'],
        ], [
            'account.required' => '请输入账号',
            'account.regex' => '账号只能包含字母、数字、下划线、横线、点和 @',
            'account.min' => '账号长度不能少于 3 位',
            'account.max' => '账号长度不能超过 64 位',
            'password.required' => '请输入密码',
            'password.min' => '密码长度不能少于 6 位',
        ]);

        $account = $validated['account'];
        $password = $validated['password'];

        // The historical column name is phone; admin accounts now store the login account in it.
        $admin = AdminUser::where('phone', $account)->first();

        if (! $admin || ! Hash::check($password, $admin->password)) {
            return $this->Error('账号或密码错误');
        }

        if (! $admin->isEnabled()) {
            return $this->Error('账号已被禁用，请联系管理员');
        }

        $admin->last_login_at = now();
        $admin->last_login_ip = $request->ip();
        $admin->save();

        Auth::guard('admin')->login($admin, true);
        $request->session()->regenerate();

        return $this->Success([
            'user_id' => $admin->id,
            'account' => $admin->phone,
            'phone' => $admin->phone,
            'name' => $admin->name,
            'avatar' => $admin->avatar,
        ], '登录成功');
    }

    /**
     * Admin logout.
     */
    public function logout(Request $request): JsonResponse
    {
        Auth::guard('admin')->logout();
        $request->session()->invalidate();

        return $this->Success(null, '登出成功');
    }

    /**
     * Current admin info.
     */
    public function info(Request $request): JsonResponse
    {
        $admin = Auth::guard('admin')->user();

        if (! $admin) {
            return $this->NeedLogin();
        }

        return $this->Success([
            'user_id' => $admin->id,
            'account' => $admin->phone,
            'phone' => $admin->phone,
            'name' => $admin->name,
            'avatar' => $admin->avatar,
            'created_at' => $admin->created_at->format(DATE_W3C),
        ]);
    }
}
