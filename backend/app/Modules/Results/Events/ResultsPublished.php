<?php

namespace App\Modules\Results\Events;

use App\Modules\Results\Models\ResultSheet;
use Illuminate\Foundation\Events\Dispatchable;

class ResultsPublished
{
    use Dispatchable;

    public function __construct(public ResultSheet $sheet) {}
}
