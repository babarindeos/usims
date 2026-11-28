<?php

namespace App\Modules\Registry\Listeners;

use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\RoleGrant;
use App\Modules\Registry\Events\StudentMatriculated;

/** A matriculated candidate's existing account gains the student role, so the same sign-in reaches the student portal. */
class GrantStudentAccess
{
    public function handle(StudentMatriculated $event): void
    {
        $user = $event->student->person->user;
        $role = Role::where('code', 'student')->first();
        if (! $user || ! $role) {
            return;
        }
        $has = RoleGrant::where('user_id', $user->id)->where('role_id', $role->id)->whereNull('revoked_at')->exists();
        if (! $has) {
            RoleGrant::create([
                'user_id' => $user->id, 'role_id' => $role->id, 'scope_type' => RoleGrant::SCOPE_GLOBAL, 'starts_at' => now(),
                'reason' => "Matriculated as {$event->student->matric_no}",
            ]);
        }
    }
}
