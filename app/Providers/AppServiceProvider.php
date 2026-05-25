<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * 应用程序服务提供者。
 *
 * 注册和引导应用程序的默认服务配置。
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * 注册任何应用程序服务。
     */
    public function register(): void
    {
        //
    }

    /**
     * 引导任何应用程序服务。
     */
    public function boot(): void {}
}
