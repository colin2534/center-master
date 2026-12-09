<?php

namespace App\Services\TopicRadar;

use RuntimeException;

class TopicRadarBalanceException extends RuntimeException
{
    public const MESSAGE = 'TikHub 余额不足，请充值后重试。';

    public function __construct() { parent::__construct(self::MESSAGE); }
}
