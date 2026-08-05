<?php

namespace App\Providers;

use Illuminate\Support\Facades\Http;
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
    public function boot(): void
    {
        $proxy = trim((string) config('ai_gateway.proxy', ''));
        if ($proxy !== '') {
            Http::globalOptions([
                'proxy' => $proxy,
                'curl' => [CURLOPT_NOPROXY => ''],
            ]);

            return;
        }

        $yunwuNoProxy = trim((string) config('ai_gateway.yunwu_no_proxy', 'yunwu.ai,.yunwu.ai'));
        if ($yunwuNoProxy !== '') {
            Http::globalOptions([
                'curl' => [
                    CURLOPT_NOPROXY => $yunwuNoProxy,
                ],
            ]);
        }
    }
}
