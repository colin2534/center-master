<?php

namespace App\Exceptions;

class RunException extends \Exception
{
    public array $log = [];

    public function __construct(string $message = '', array $log = [], int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->log = $log;
    }

    /**
     * @param  string  $level  info debug notice warning error critical alert emergency
     * @return void
     */
    public function log(\Psr\Log\LoggerInterface $channel, $level, string $class)
    {
        $channel->log($level, $class.' '.$this->getMessage(), $this->log);
    }
}
