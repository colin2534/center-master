<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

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
