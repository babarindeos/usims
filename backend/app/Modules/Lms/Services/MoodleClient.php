<?php

namespace App\Modules\Lms\Services;

use Illuminate\Support\Facades\Http;

/**
 * Moodle web services over REST (PRD 12.11): only documented core functions are called, never
 * Moodle's database. The site URL and token come from the environment (MOODLE_URL, MOODLE_TOKEN).
 * The token's service needs: core_webservice_get_site_info, core_user_get_users_by_field,
 * core_user_create_users, core_user_update_users, core_course_get_courses_by_field,
 * core_course_create_courses, core_course_update_courses, enrol_manual_enrol_users,
 * enrol_manual_unenrol_users.
 */
class MoodleClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.moodle.url')) && filled(config('services.moodle.token'));
    }

    public function call(string $function, array $params = []): mixed
    {
        if (! $this->isConfigured()) {
            throw new MoodleException('Moodle is not configured: set MOODLE_URL and MOODLE_TOKEN on the server.', notConfigured: true);
        }
        $response = Http::asForm()->acceptJson()->timeout(30)
            ->post(rtrim(config('services.moodle.url'), '/').'/webservice/rest/server.php', [
                'wstoken' => config('services.moodle.token'), 'wsfunction' => $function, 'moodlewsrestformat' => 'json',
            ] + $params);
        if (! $response->successful()) {
            throw new MoodleException("Moodle answered HTTP {$response->status()} to {$function}.");
        }
        $body = $response->json();
        if (is_array($body) && isset($body['exception'])) {
            throw new MoodleException(($body['message'] ?? 'Moodle error').' ['.($body['errorcode'] ?? '?')."] in {$function}", $body['errorcode'] ?? null);
        }

        return $body;
    }

    public function siteInfo(): array
    {
        return $this->call('core_webservice_get_site_info');
    }

    public function findUser(string $field, string $value): ?array
    {
        return $this->call('core_user_get_users_by_field', ['field' => $field, 'values' => [$value]])[0] ?? null;
    }

    public function createUser(array $user): int
    {
        return (int) $this->call('core_user_create_users', ['users' => [$user]])[0]['id'];
    }

    public function updateUser(array $user): void
    {
        $this->call('core_user_update_users', ['users' => [$user]]);
    }

    public function findCourse(string $field, string $value): ?array
    {
        return $this->call('core_course_get_courses_by_field', ['field' => $field, 'value' => $value])['courses'][0] ?? null;
    }

    public function createCourse(array $course): int
    {
        return (int) $this->call('core_course_create_courses', ['courses' => [$course]])[0]['id'];
    }

    public function updateCourse(array $course): void
    {
        $this->call('core_course_update_courses', ['courses' => [$course]]);
    }

    public function enrol(int $userId, int $courseId, int $roleId, bool $suspend = false): void
    {
        $this->call('enrol_manual_enrol_users', ['enrolments' => [['roleid' => $roleId, 'userid' => $userId, 'courseid' => $courseId, 'suspend' => $suspend ? 1 : 0]]]);
    }

    public function unenrol(int $userId, int $courseId): void
    {
        $this->call('enrol_manual_unenrol_users', ['enrolments' => [['userid' => $userId, 'courseid' => $courseId]]]);
    }
}
