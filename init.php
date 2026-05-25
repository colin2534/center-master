<?php
///
/// 生产环境一键部署、更新
///

#---------------- 环境初始化
// 默认权限，归属root，其他只读
function defaultPms(array $list)
{
    foreach ($list as $item) {
        if (is_dir($item)) {
            echo shell_exec("chown -R -c root:root {$item}");
            echo shell_exec("find {$item}/ -type d -exec chmod 755 {} \;");
            echo shell_exec("find {$item}/ -type f -exec chmod 644 {} \;");
        } else {
            echo shell_exec("chmod 644 $item");
        }
    }
}

// 仅root读写
function onlyRoot(array $list)
{
    foreach ($list as $item) {
        if (is_dir($item)) {
            echo shell_exec("chown -R -c root:root {$item}");
            echo shell_exec("find {$item}/ -type d -exec chmod 700 {} \;");
            echo shell_exec("find {$item}/ -type f -exec chmod 600 {} \;");
        } else {
            echo shell_exec("chmod 600 $item");
        }
    }
}
// 归属www-data
function www(array $list)
{
    foreach ($list as $item) {
        if (is_dir($item)) {
            echo shell_exec("chown -R -c www-data:www-data {$item}");
            echo shell_exec("find {$item}/ -type d -exec chmod 755 {} \;");
            echo shell_exec("find {$item}/ -type f -exec chmod 644 {} \;");
        } else {
            echo shell_exec("chmod 644 $item");
        }
    }
}

defaultPms([
    'app',
    'bootstrap/app.php',
    'bootstrap/providers.php',
    'config',
    'database',
    'dev-tools',
    'public/.htaccess',
    'public/apple-touch-icon.png',
    'public/favicon.ico',
    'public/favicon.svg',
    'public/index.php',
    'public/robots.txt',
    'public/rongxuejiaoyu.png',
    'resources',
    'routes',
    'tests',
    'vendor',
    '.editorconfig',
    '.env',
    '.env.example',
    '.gitattributes',
    '.gitignore',
    '.npmrc',
    '.prettierignore',
    '.prettierrc',
    'artisan',
    'components.json',
    'composer.json',
    'composer.lock',
    'eslint.config.js',
    'package.json',
    'phpunit.xml',
    'pint.json',
    'tsconfig.json',
    'vite.config.ts',
]);

onlyRoot([
    '.aiassistant',
    '.github',
    '.git',
    'docs',
]);

www([
    'bootstrap/cache',
    'public/uploads',
    'storage',
    'yarn.lock',
]);

echo shell_exec('chown root:root bootstrap');
echo shell_exec('chmod 755 bootstrap');

if (! file_exists('node_modules')) {
    mkdir('node_modules');
}
echo shell_exec('chown -R -c builder:builder node_modules public/build init_builder.sh');
echo shell_exec("find public/build -type d -exec chmod 755 {} \;");
echo shell_exec("find public/build -type f -exec chmod 644 {} \;");
echo shell_exec("chmod +x init_builder.sh");

#---------------- 拉取、部署最新代码
shell_exec("git pull");
shell_exec("sudo -u www-data php artisan optimize");
shell_exec("sudo -u www-data php artisan horizon:terminate");
