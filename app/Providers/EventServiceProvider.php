<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * 手动注册的事件监听器映射
     */
    protected $listen = [
        \App\Services\Workflow\Events\WorkflowCompletedEvent::class => [
            \App\Services\Workflow\Listeners\WorkflowCompletedListener::class,
        ],
    ];

    /**
     * 【救命开关】：强制关闭 Laravel 的自动扫描寻址，只认我们上面手动写的 $listen！
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
