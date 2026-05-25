<?php

use Swoole\Coroutine\System;
use Swoole\Timer;

\Swoole\Coroutine::set(['hook_flags' => SWOOLE_HOOK_ALL]);

///
/// 容器服务，不要动
///

global $_C_LOCK;

/**
 * @var array<string, array{
 *     0: int, // 定时器id
 *     1: bool, // 是否执行中
 * }> $_C_LOCK
 */
$_C_LOCK = [];

// 定时任务
$tick = [
    ['schedule', 60 * 1000, 'cd /data/wwwroot/www.shulanmofang.com && sudo -u www-data php artisan schedule:run'],
    ['app:workflow-v2-sync', 5 * 1000, 'cd /data/wwwroot/www.shulanmofang.com && sudo -u www-data php artisan app:workflow-v2-sync'],
    ['app:sync-workflow', 5 * 1000, 'cd /data/wwwroot/www.shulanmofang.com && sudo -u www-data php artisan app:sync-workflow'],
];

function echoLog($msg)
{
    echo '[',date('Y-m-d H:i:s'),'][定时器] ',$msg,"\r\n";
}

// 注册定时任务
foreach ($tick as $item) {
    global $_C_LOCK;
    $_C_LOCK[$item[0]] = [0, false];
    $_C_LOCK[$item[0]][0] = Timer::tick($item[1], function () use ($item) {
        global $_C_LOCK;
        if (! $_C_LOCK[$item[0]][1]) {
            $_C_LOCK[$item[0]][1] = true;

            $out = System::exec($item[2]);
            if ($out === false) {
                echoLog($item[0].' 执行失败');
            } else {
                echoLog($item[0]);
            }

            $_C_LOCK[$item[0]][1] = false;
        }
    });
}

// 循环，保持容易正常运行
\Swoole\Coroutine\run(function () {
    global $_C_LOCK;
    while (true) {
        // 检测到退出锁或重启锁
        if (file_exists('/tmp/srv_stop.lock') || file_exists('/tmp/srv_restart.lock')) {
            // 清除定时器
            foreach ($_C_LOCK as $item) {
                Timer::clear($item[0]);
            }
            // 等待执行结束
            $lock_run = false;
            while ($lock_run) {
                $lock_run = false;
                foreach ($_C_LOCK as $item) {
                    if ($item[1]) {
                        $lock_run = true;
                    }
                }
            }

            // 清理完成，退出
            return;
        }

        System::sleep(10);
    }
});
