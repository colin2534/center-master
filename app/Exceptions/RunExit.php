<?php

namespace App\Exceptions;

class RunExit extends \Exception
{
    public $response;

    public function __construct($response)
    {
        parent::__construct('');
        $this->response = $response;
    }
}
