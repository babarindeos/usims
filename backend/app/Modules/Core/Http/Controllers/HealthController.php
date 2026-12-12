<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\SystemHealth;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class HealthController extends Controller
{
    public function __construct(private SystemHealth $health) {}

    /** For load balancers and uptime monitors: no detail, no sign-in. */
    public function ping(): JsonResponse
    {
        $up = $this->health->databaseUp();

        return response()->json(['status' => $up ? 'ok' : 'fail'], $up ? 200 : 503);
    }

    /** For ICT: every operational check with what to do about it. */
    public function report(): JsonResponse
    {
        Gate::any(['settings.manage', 'integrations.view']) || abort(403);

        return response()->json(['data' => $this->health->report()]);
    }
}
