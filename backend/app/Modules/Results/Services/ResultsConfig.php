<?php

namespace App\Modules\Results\Services;

use App\Modules\Results\Models\ResultPolicy;
use Illuminate\Validation\ValidationException;

class ResultsConfig
{
    /** The programme's active policy, else the default (no programme). */
    public function policyFor(?int $programmeId): ResultPolicy
    {
        return ResultPolicy::with(['scale.bands', 'scheme.components'])->where('active', true)
            ->where(fn ($q) => $q->whereNull('programme_id')->when($programmeId, fn ($w) => $w->orWhere('programme_id', $programmeId)))
            ->orderByRaw('programme_id is null')->first()
            ?? throw ValidationException::withMessages(['policy' => 'No result policy is configured. Set a grading scale and assessment scheme under Results configuration.']);
    }
}
