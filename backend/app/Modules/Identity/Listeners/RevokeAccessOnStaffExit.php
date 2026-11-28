<?php

namespace App\Modules\Identity\Listeners;

use App\Modules\Identity\Models\RoleGrant;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\AccessService;
use App\Modules\Staff\Events\StaffStatusChanged;

/** A leaver's staff roles end the day they exit; student or applicant roles they hold are kept. */
class RevokeAccessOnStaffExit
{
    public function __construct(private AccessService $access) {}

    public function handle(StaffStatusChanged $event): void
    {
        if ($event->to !== 'exited' || ! ($user = User::where('person_id', $event->staff->person_id)->first())) {
            return;
        }
        RoleGrant::where('user_id', $user->id)->whereNull('revoked_at')
            ->whereHas('role', fn ($q) => $q->whereNotIn('code', ['student', 'applicant']))
            ->update(['revoked_at' => now(), 'reason' => 'Staff exit: '.($event->staff->exit_reason ?? 'exited')]);
        $this->access->forget($user);
    }
}
