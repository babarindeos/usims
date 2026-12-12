<?php

namespace App\Modules\Results\Events;

use App\Modules\Results\Models\StudentResult;
use Illuminate\Foundation\Events\Dispatchable;

class ResultAmended
{
    use Dispatchable;

    public function __construct(public StudentResult $previous, public StudentResult $current) {}
}
