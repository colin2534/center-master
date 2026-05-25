<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        // 非公开文件存储位置
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        // 公开文件存储
        'public' => [
            'driver' => 'local',
            'root' => public_path('uploads/files'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/uploads/files',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        // 公开图片存储
        'image' => [
            'driver' => 'local',
            'root' => public_path('uploads/images'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/uploads/images',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        // 公开临时存储
        'tmp' => [
            'driver' => 'local',
            'root' => public_path('uploads/tmp'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/uploads/tmp',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        // 公开视频文件
        'video' => [
            'driver' => 'local',
            'root' => public_path('uploads/videos'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/uploads/videos',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        // 公开音频文件
        'audio' => [
            'driver' => 'local',
            'root' => public_path('uploads/audios'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/uploads/audios',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        //        's3' => [
        //            'driver' => 's3',
        //            'key' => env('AWS_ACCESS_KEY_ID'),
        //            'secret' => env('AWS_SECRET_ACCESS_KEY'),
        //            'region' => env('AWS_DEFAULT_REGION'),
        //            'bucket' => env('AWS_BUCKET'),
        //            'url' => env('AWS_URL'),
        //            'endpoint' => env('AWS_ENDPOINT'),
        //            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
        //            'throw' => false,
        //            'report' => false,
        //        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
