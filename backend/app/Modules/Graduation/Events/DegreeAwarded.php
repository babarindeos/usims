<?php

namespace App\Modules\Graduation\Events;

use App\Modules\Graduation\Models\DegreeAward;
use Illuminate\Foundation\Events\Dispatchable;

/** Raised after a graduating list is approved, once per award, after the transaction commits. */
class DegreeAwarded
{
    use Dispatchable;

    public function __construct(public DegreeAward $award) {}
}
