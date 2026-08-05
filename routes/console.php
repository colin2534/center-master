<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('wechatpay:download-certificates') // 每天同步一次微信证书
    ->daily()
    ->runInBackground()
    ->withoutOverlapping();
Schedule::command('app:order-auto-close') // 自动关闭订单
    ->everyMinute()
    ->runInBackground()
    ->withoutOverlapping();
Schedule::command('workflow:cleanup-attachments') // 每小时执行一次附件清理任务
    ->hourly()
    ->runInBackground()
    ->withoutOverlapping();
Schedule::command('content-trends:sync') // 定时沉淀排名变化、持续时间和跨平台热点
    ->everyThirtyMinutes()
    ->runInBackground()
    ->withoutOverlapping();
Schedule::command('topic-radar:scan')
    ->dailyAt('07:15')
    ->runInBackground()
    ->withoutOverlapping();

// 开发环境的任务
if (config('app.env') == 'local')
{
    Schedule::command('app:workflow-v2-sync') // 工作流v2同步
        ->everyFiveSeconds()
        ->runInBackground()
        ->withoutOverlapping();

    Schedule::command('app:sync-workflow') // 工作流同步
    ->everyFiveSeconds()
        ->runInBackground()
        ->withoutOverlapping();
}
