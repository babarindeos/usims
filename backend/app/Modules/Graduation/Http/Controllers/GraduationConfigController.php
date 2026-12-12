<?php

namespace App\Modules\Graduation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Alumni\Listeners\CreateAlumnusOnAward;
use App\Modules\Graduation\Models\DegreeAward;
use App\Modules\Graduation\Models\DegreeClassScheme;
use App\Modules\Graduation\Models\GraduationClearanceUnit;
use App\Modules\Graduation\Models\GraduationPolicy;
use App\Modules\Graduation\Services\GraduationService;
use App\Modules\Institution\Models\OrgUnit;
use App\Modules\Institution\Models\Setting;
use App\Modules\Programmes\Models\Programme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Degree classes, graduation requirements per programme, and the units that clear graduands. */
class GraduationConfigController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::any(['graduation.configure', 'graduation.view']) || abort(403);

        return response()->json(['data' => [
            'schemes' => DegreeClassScheme::with('classes')->orderBy('code')->get()->map(fn ($s) => $s->only(['id', 'code', 'name', 'active']) + [
                'classes' => $s->classes->map(fn ($c) => $c->only(['name', 'min_cgpa']))->values(),
                'frozen' => $this->schemeUsed($s),
            ]),
            'policies' => GraduationPolicy::with(['programme', 'scheme'])->orderByRaw('programme_id nulls first')->get()->map(fn ($p) => $p->only(['id', 'name', 'min_cgpa', 'min_semesters', 'require_fees_cleared', 'active', 'degree_class_scheme_id']) + [
                'programme' => $p->programme ? ['id' => $p->programme->uuid, 'code' => $p->programme->code] : null,
            ]),
            'formats' => $this->formats(),
            'units' => GraduationClearanceUnit::with('orgUnit')->orderBy('sort_order')->orderBy('id')->get()->map(fn ($u) => $u->only(['id', 'code', 'name', 'target', 'instructions', 'sort_order', 'active']) + [
                'org_unit' => $u->orgUnit ? ['id' => $u->orgUnit->uuid, 'name' => $u->orgUnit->name] : null,
            ]),
        ]]);
    }

    /** Award, certificate and alumni number formats. Tokens: {YEAR}, {SESSION}, {PROG} (not for alumni) and {SEQ:n}. */
    public function saveFormats(Request $request): JsonResponse
    {
        Gate::authorize('graduation.configure');
        $rule = fn (bool $programme) => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9\/\-_.{}:]+$/', function ($attribute, $value, $fail) use ($programme) {
            if (preg_match_all('/\{SEQ:[1-9]\}/', $value) !== 1) {
                return $fail('Include exactly one {SEQ:n} token, n from 1 to 9.');
            }
            $unknown = array_diff(preg_match_all('/\{[^}]*\}/', $value, $m) ? $m[0] : [], ['{YEAR}', '{SESSION}', ...($programme ? ['{PROG}'] : [])]);
            $unknown = array_filter($unknown, fn ($t) => ! preg_match('/^\{SEQ:[1-9]\}$/', $t));
            if ($unknown) {
                $fail('Unknown token(s): '.implode(', ', $unknown).'.');
            }
        }];
        $data = $request->validate(['award' => $rule(true), 'certificate' => $rule(true), 'alumni' => $rule(false)]);
        foreach (['award' => 'award_number_format', 'certificate' => 'certificate_number_format', 'alumni' => 'alumni_number_format'] as $field => $key) {
            Setting::updateOrCreate(['key' => $key], ['value' => $data[$field]]);
        }

        return response()->json(['data' => $this->formats()]);
    }

    private function formats(): array
    {
        $value = fn (string $key, string $default) => Setting::where('key', $key)->value('value') ?? $default;

        return [
            'award' => $value('award_number_format', GraduationService::DEFAULT_AWARD_FORMAT),
            'certificate' => $value('certificate_number_format', GraduationService::DEFAULT_CERTIFICATE_FORMAT),
            'alumni' => $value('alumni_number_format', CreateAlumnusOnAward::DEFAULT_FORMAT),
        ];
    }

    public function saveScheme(Request $request, ?DegreeClassScheme $scheme = null): JsonResponse
    {
        Gate::authorize('graduation.configure');
        $data = $request->validate([
            'code' => [$scheme ? 'prohibited' : 'required', 'string', 'max:30', 'alpha_dash', 'unique:degree_class_schemes,code'], 'name' => ['required', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'], 'classes' => ['required', 'array', 'min:1', 'max:12'], 'classes.*.name' => ['required', 'string', 'max:80', 'distinct'],
            'classes.*.min_cgpa' => ['required', 'numeric', 'between:0,10', 'distinct'],
        ]);
        if ($scheme && $this->schemeUsed($scheme)) {
            throw ValidationException::withMessages(['classes' => 'Degrees have been awarded with these classes. Create a new scheme and point the graduation policy at it.']);
        }
        $scheme = DB::transaction(function () use ($scheme, $data) {
            $scheme ??= new DegreeClassScheme(['code' => strtoupper($data['code'])]);
            $scheme->fill(['name' => $data['name'], 'active' => $data['active'] ?? true])->save();
            $scheme->classes()->delete();
            foreach (collect($data['classes'])->sortByDesc('min_cgpa')->values() as $i => $c) {
                $scheme->classes()->create(['name' => $c['name'], 'min_cgpa' => $c['min_cgpa'], 'sort_order' => $i]);
            }

            return $scheme;
        });

        return response()->json(['data' => ['id' => $scheme->id]], $request->isMethod('post') ? 201 : 200);
    }

    public function savePolicy(Request $request, ?GraduationPolicy $policy = null): JsonResponse
    {
        Gate::authorize('graduation.configure');
        $data = $request->validate([
            'name' => [$policy ? 'sometimes' : 'required', 'string', 'max:120'], 'programme_id' => ['nullable', 'string', 'exists:programmes,uuid'],
            'degree_class_scheme_id' => [$policy ? 'sometimes' : 'required', Rule::exists('degree_class_schemes', 'id')->where('active', true)],
            'min_cgpa' => ['nullable', 'numeric', 'between:0,10'], 'min_semesters' => ['nullable', 'integer', 'min:1', 'max:40'],
            'require_fees_cleared' => ['sometimes', 'boolean'], 'active' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('programme_id', $data)) {
            $data['programme_id'] = $data['programme_id'] ? Programme::where('uuid', $data['programme_id'])->value('id') : null;
        }
        $policy ??= new GraduationPolicy;
        $policy->fill($data);
        if ($policy->active !== false && GraduationPolicy::where('active', true)->where('id', '!=', $policy->id ?? 0)
            ->where(fn ($q) => $policy->programme_id ? $q->where('programme_id', $policy->programme_id) : $q->whereNull('programme_id'))->exists()) {
            throw ValidationException::withMessages(['programme_id' => 'An active graduation policy already covers this programme.']);
        }
        $policy->save();

        return response()->json(['data' => ['id' => $policy->id]], $request->isMethod('post') ? 201 : 200);
    }

    public function saveUnit(Request $request, ?GraduationClearanceUnit $unit = null): JsonResponse
    {
        Gate::authorize('graduation.configure');
        $data = $request->validate([
            'code' => [$unit ? 'prohibited' : 'required', 'string', 'max:30', 'alpha_dash', 'unique:graduation_clearance_units,code'], 'name' => [$unit ? 'sometimes' : 'required', 'string', 'max:255'],
            'target' => [$unit ? 'sometimes' : 'required', Rule::in(GraduationClearanceUnit::TARGETS)], 'org_unit_id' => ['nullable', 'string', 'exists:org_units,uuid'],
            'instructions' => ['nullable', 'string', 'max:2000'], 'sort_order' => ['sometimes', 'integer', 'min:0', 'max:999'], 'active' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('org_unit_id', $data)) {
            $data['org_unit_id'] = $data['org_unit_id'] ? OrgUnit::where('uuid', $data['org_unit_id'])->value('id') : null;
        }
        if (isset($data['code'])) {
            $data['code'] = strtoupper($data['code']);
        }
        $unit ??= new GraduationClearanceUnit;
        $unit->fill($data);
        if ($unit->target === 'fixed' && ! $unit->org_unit_id) {
            throw ValidationException::withMessages(['org_unit_id' => 'Choose the office that clears for this unit.']);
        }
        $unit->save();

        return response()->json(['data' => ['id' => $unit->id]], $request->isMethod('post') ? 201 : 200);
    }

    private function schemeUsed(DegreeClassScheme $scheme): bool
    {
        return DegreeAward::where('degree_class_scheme_id', $scheme->id)->exists();
    }
}
