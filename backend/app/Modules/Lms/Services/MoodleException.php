<?php

namespace App\Modules\Lms\Services;

use RuntimeException;

class MoodleException extends RuntimeException
{
    public function __construct(string $message, public ?string $errorCode = null, public bool $notConfigured = false)
    {
        parent::__construct($message);
    }
}
