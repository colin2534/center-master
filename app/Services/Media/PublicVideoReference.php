<?php

namespace App\Services\Media;

use RuntimeException;

class PublicVideoReference
{
    public function resolve(string $source): string
    {
        if (str_starts_with($source, '/')) $source = url($source);
        $host = strtolower(trim((string) parse_url($source, PHP_URL_HOST), '[]'));
        $scheme = strtolower((string) parse_url($source, PHP_URL_SCHEME));
        $publicIp = !filter_var($host, FILTER_VALIDATE_IP)
            || filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        if (!in_array($scheme, ['http', 'https'], true) || $host === '' || !$publicIp
            || in_array($host, ['localhost', '0.0.0.0'], true) || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
            throw new RuntimeException('丰浪参考素材必须使用公网 HTTP(S) 地址；本机上传文件尚未发布到公网，任务未提交。请使用公网素材链接或配置公开媒体存储。');
        }
        return $source;
    }
}
