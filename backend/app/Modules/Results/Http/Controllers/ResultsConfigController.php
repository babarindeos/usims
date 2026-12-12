<?php

namespace App\Modules\Results\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Programmes\Models\Programme;
use App\Modules\Results\Models\AssessmentScheme;
use App\Modules\Results\Models\GradingScale;
use App\Modules\Results\Models\ResultPolicy;
use App\Modules\Results\Models\ResultSheet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Grading scales, assessment schemes and result policies (PRD 13.2, 13.5). A scale or scheme used by
 * an approved result is frozen, so approved grades can always be explained; create a new one instead.
 */
class ResultsConfigController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::any(['results.configure', 'results.view', 'results.enter']) || abort(403);

        return response()->json(['data' => [
            'scales' => GradingScale::with('bands')->orderBy('code')->get()->map(fn ($s) => $s->only(['id', 'code', 'name', 'active']) + [
                'bands' => $s->bands->map(fn ($b) => $b->only(['grade', 'min_score', 'max_score', 'point', 'passed', 'remark']))->values(),
                'frozen' => $this->used('grading_scale_id', $s->id),
            ]),
            'schemes' => AssessmentScheme::with('components')->orderBy('code')->get()->map(fn ($s) => $s->only(['id', 'code', 'name', 'active']) + [
                'components' => $s->components->map(fn ($c) => $c->only(['code', 'name', 'max_score']))->values(),
                'frozen' => $this->used('assessment_scheme_id', $s->id),
            ]),
            'policies' => ResultPolicy::with(['programme', 'scale', 'scheme'])->orderByRaw('programme_id nulls first')->get()->map(fn ($p) => $p->only(['id', 'name', 'probation_below', 'withdrawal_below', 'active', 'grading_scale_id', 'assessment_scheme_id']) + [
                'programme' => $p->programme ? ['id' => $p->programme->uuid, 'code' => $p->programme->code] : null,
            ]),
        ]]);
    }

    public function saveScale(Request $request, ?GradingScale $scale = null): JsonResponse
    {
        Gate::authorize('results.configure');
        $data = $request->validate([
            'code' => [$scale ? 'prohibited' : 'required', 'string', 'max:30', 'alpha_dash', 'unique:grading_scales,code'], 'name' => ['required', 'string', 'max:255'], 'active' => ['sometimes', 'boolean'],
            'bands' => ['required', 'array', 'min:2', 'max:20'], 'bands.*.grade' => ['required', 'string', 'max:5', 'distinct'],
            'bands.*.min_score' => ['required', 'numeric', 'between:0,100'], 'bands.*.max_score' => ['required', 'numeric', 'between:0,100'],
            'bands.*.point' => ['required', 'numeric', 'between:0,10'], 'bands.*.passed' => ['required', 'boolean'], 'bands.*.remark' => ['nullable', 'string', 'max:60'],
        ]);
        if ($scale && $this->used('grading_scale_id', $scale->id)) {
            throw ValidationException::withMessages(['bands' => 'This scale grades approved results and cannot change. Create a new scale and point the result policy at it.']);
        }
        $bands = collect($data['bands'])->sortBy('min_score')->values();
        $expected = 0.0;
        foreach ($bands as $b) {
            if ((float) $b['max_score'] < (float) $b['min_score'] || abs((float) $b['min_score'] - $expected) > 0.001) {
                throw ValidationException::withMessages(['bands' => "Bands must cover 0 to 100 without gaps or overlaps (check the band starting at {$b['min_score']})."]);
            }
            $expected = (float) $b['max_score'] + 1;
        }
        if (abs($expected - 101) > 0.001) {
            throw ValidationException::withMessages(['bands' => 'The highest band must end at 100.']);
        }
        $scale = DB::transaction(function () use ($scale, $data, $bands) {
            $scale ??= new GradingScale(['code' => strtoupper($data['code'])]);
            $scale->fill(['name' => $data['name'], 'active' => $data['active'] ?? true])->save();
            $scale->bands()->delete();
            $scale->bands()->createMany($bands->all());

            return $scale;
        });

        return response()->json(['data' => ['id' => $scale->id]], $request->isMethod('post') ? 201 : 200);
    }

    public function saveScheme(Request $request, ?AssessmentScheme $scheme = null): JsonResponse
    {
        Gate::authorize('results.configure');
        $data = $request->validate([
            'code' => [$scheme ? 'prohibited' : 'required', 'string', 'max:30', 'alpha_dash', 'unique:assessment_schemes,code'], 'name' => ['required', 'string', 'max:255'], 'active' => ['sometimes', 'boolean'],
            'components' => ['required', 'array', 'min:1', 'max:10'], 'components.*.code' => ['required', 'string', 'max:20', 'alpha_dash', 'distinct'],
            'components.*.name' => ['required', 'string', 'max:80'], 'components.*.max_score' => ['required', 'numeric', 'min:1', 'max:100'],
        ]);
        if ($scheme && $this->used('assessment_scheme_id', $scheme->id)) {
            throw ValidationException::withMessages(['components' => 'This scheme is used by approved results and cannot change. Create a new scheme instead.']);
        }
        $total = collect($data['components'])->sum(fn ($c) => (float) $c['max_score']);
        if (abs($total - 100) > 0.001) {
            throw ValidationException::withMessages(['components' => "Component maximums must add up to 100 (they add up to {$total})."]);
        }
        $scheme = DB::transaction(function () use ($scheme, $data) {
            $scheme ??= new AssessmentScheme(['code' => strtoupper($data['code'])]);
            $scheme->fill(['name' => $data['name'], 'active' => $data['active'] ?? true])->save();
            $scheme->components()->delete();
            foreach (array_values($data['components']) as $i => $c) {
                $scheme->components()->create(['code' => strtoupper($c['code']), 'name' => $c['name'], 'max_score' => $c['max_score'], 'sort_order' => $i]);
            }

            return $scheme;
        });

        return response()->json(['data' => ['id' => $scheme->id]], $request->isMethod('post') ? 201 : 200);
    }

    public function savePolicy(Request $request, ?ResultPolicy $policy = null): JsonResponse
    {
        Gate::authorize('results.configure');
        $data = $request->validate([
            'name' => [$policy ? 'sometimes' : 'required', 'string', 'max:120'], 'programme_id' => ['nullable', 'string', 'exists:programmes,uuid'],
            'grading_scale_id' => [$policy ? 'sometimes' : 'required', Rule::exists('grading_scales', 'id')->where('active', true)],
            'assessment_scheme_id' => [$policy ? 'sometimes' : 'required', Rule::exists('assessment_schemes', 'id')->where('active', true)],
            'probation_below' => ['nullable', 'numeric', 'between:0,10'], 'withdrawal_below' => ['nullable', 'numeric', 'between:0,10'], 'active' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('programme_id', $data)) {
            $data['programme_id'] = $data['programme_id'] ? Programme::where('uuid', $data['programme_id'])->value('id') : null;
        }
        $policy ??= new ResultPolicy;
        $policy->fill($data);
        if ($policy->active !== false && ResultPolicy::where('active', true)->where('id', '!=', $policy->id ?? 0)
            ->where(fn ($q) => $policy->programme_id ? $q->where('programme_id', $policy->programme_id) : $q->whereNull('programme_id'))->exists()) {
            throw ValidationException::withMessages(['programme_id' => 'An active result policy already covers this programme.']);
        }
        $policy->save();

        return response()->json(['data' => ['id' => $policy->id]], $request->isMethod('post') ? 201 : 200);
    }

    private function used(string $column, int $id): bool
    {
        return ResultSheet::where($column, $id)->whereIn('status', ['approved', 'published'])->exists();
    }
}
