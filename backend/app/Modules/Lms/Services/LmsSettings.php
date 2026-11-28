<?php

namespace App\Modules\Lms\Services;

use App\Modules\Institution\Models\Setting;

/** Institution policy for the Moodle integration, kept in settings and edited on the Moodle screen. */
class LmsSettings
{
    public const DEFAULTS = [
        // Student statuses that give LMS access (PRD 12.3); students in any other status are suspended in Moodle.
        'lms_provision_statuses' => ['active'],
        // What a dropped course does to the Moodle enrolment: suspend keeps learning history (PRD 12.9).
        'lms_drop_action' => 'suspend',
        // USIMS teaching role to Moodle role shortname (PRD 12.7).
        'lms_role_map' => ['lecturer' => 'editingteacher', 'coordinator' => 'editingteacher', 'practical_instructor' => 'teacher',
            'teaching_assistant' => 'teacher', 'examiner' => 'teacher', 'moderator' => 'teacher'],
        // Moodle role ids by shortname; check Site administration > Users > Define roles.
        'lms_role_ids' => ['student' => 5, 'teacher' => 4, 'editingteacher' => 3],
        'lms_course_category_id' => 1,
        // Moodle authentication method for created users: oauth2 when Moodle signs in through the same identity provider.
        'lms_auth' => 'oauth2',
        'lms_max_attempts' => 8,
    ];

    public function get(string $key): mixed
    {
        $value = Setting::where('key', $key)->value('value');

        return $value ?? self::DEFAULTS[$key];
    }

    public function all(): array
    {
        return collect(self::DEFAULTS)->map(fn ($v, $k) => $this->get($k))->all();
    }

    public function roleId(string $shortname): int
    {
        return (int) ($this->get('lms_role_ids')[$shortname] ?? throw new MoodleException("No Moodle role id is set for role {$shortname}."));
    }
}
