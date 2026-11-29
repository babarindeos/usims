<?php

namespace App\Modules\Alumni\Listeners;

use App\Modules\Alumni\Models\Alumnus;
use App\Modules\Graduation\Events\DegreeAwarded;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\RoleGrant;
use App\Modules\Identity\Services\AccessService;
use App\Modules\Identity\Services\IdentifierService;
use App\Modules\Institution\Models\Setting;
use Illuminate\Support\Facades\DB;

/** A degree award opens the alumni relationship; the student record stays as it is (PRD 14.4). */
class CreateAlumnusOnAward
{
    public const DEFAULT_FORMAT = 'ALU/{YEAR}/{SEQ:6}';

    public function __construct(private IdentifierService $identifiers) {}

    public function handle(DegreeAwarded $event): void
    {
        $award = $event->award->loadMissing(['student.person.user', 'programme.orgUnit.parent', 'session']);
        if (Alumnus::where('student_id', $award->student_id)->exists()) {
            return;
        }
        DB::transaction(function () use ($award) {
            $person = $award->student->person;
            $format = Setting::where('key', 'alumni_number_format')->value('value') ?? self::DEFAULT_FORMAT;
            preg_match('/\{SEQ:(\d)\}/', $format, $m) || $format = self::DEFAULT_FORMAT;
            preg_match('/\{SEQ:(\d)\}/', $format, $m);
            $tokens = ['{YEAR}' => $award->session->starts_on->format('Y'), '{SESSION}' => str_replace('/', '-', $award->session->name)];
            $prefix = strtr(substr($format, 0, strpos($format, $m[0])), $tokens);
            $number = strtr(str_replace($m[0], str_pad((string) $this->identifiers->next('alumni:'.$prefix), (int) $m[1], '0', STR_PAD_LEFT), $format), $tokens);
            Alumnus::create([
                'person_id' => $person->id, 'student_id' => $award->student_id, 'alumni_no' => $number, 'graduation_session_id' => $award->academic_session_id,
                'programme_id' => $award->programme_id, 'faculty_id' => $award->programme->orgUnit?->parent_id, 'award' => $award->award, 'degree_class' => $award->degree_class,
                'email' => $person->email, 'phone' => $person->phone,
            ]);
            $this->identifiers->issue($person, 'ALUMNI', $number, 'Degree awarded');
            if ($user = $person->user) {
                $role = Role::where('code', 'alumnus')->value('id');
                if ($role && ! RoleGrant::where('user_id', $user->id)->where('role_id', $role)->whereNull('revoked_at')->exists()) {
                    RoleGrant::create(['user_id' => $user->id, 'role_id' => $role, 'scope_type' => RoleGrant::SCOPE_GLOBAL, 'starts_at' => now(), 'reason' => 'Degree awarded']);
                    app(AccessService::class)->forget();
                }
            }
        });
    }
}
