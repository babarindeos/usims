<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Gateways\GatewayRegistry;
use App\Modules\Finance\Models\FeeCategory;
use App\Modules\Finance\Models\FeeItem;
use App\Modules\Finance\Models\PaymentGateway;
use App\Modules\Finance\Services\ReconciliationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Fee categories and items, and which payment gateways are switched on. */
class FeeConfigController extends Controller
{
    public function categories(Request $request): JsonResponse
    {
        $rows = FeeCategory::query()->when(! $request->boolean('include_inactive'), fn ($q) => $q->where('active', true))->orderBy('name')->get();

        return response()->json(['data' => $rows->map->only(['id', 'code', 'name', 'active'])]);
    }

    public function saveCategory(Request $request, ?FeeCategory $category = null): JsonResponse
    {
        Gate::authorize('fees.configure');
        $creating = ! $category?->exists;
        $data = $request->validate([
            'code' => $creating ? ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_]+$/', 'unique:fee_categories,code'] : ['prohibited'],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:120'], 'active' => ['sometimes', 'boolean'],
        ]);
        $category ??= new FeeCategory;
        $category->fill($data)->save();

        return response()->json(['data' => $category->only(['id', 'code', 'name', 'active'])], $creating ? 201 : 200);
    }

    public function items(Request $request): JsonResponse
    {
        $rows = FeeItem::with('category')->when(! $request->boolean('include_inactive'), fn ($q) => $q->where('active', true))->orderBy('name')->get();

        return response()->json(['data' => $rows->map(fn ($i) => $this->item($i))]);
    }

    public function saveItem(Request $request, ?FeeItem $item = null): JsonResponse
    {
        Gate::authorize('fees.configure');
        $creating = ! $item?->exists;
        $data = $request->validate([
            'code' => $creating ? ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_]+$/', 'unique:fee_items,code'] : ['prohibited'],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:120'],
            'category' => [$creating ? 'required' : 'sometimes', 'string', Rule::exists('fee_categories', 'code')],
            'description' => ['nullable', 'string', 'max:1000'], 'active' => ['sometimes', 'boolean'],
        ]);
        if (isset($data['category'])) {
            $data['fee_category_id'] = FeeCategory::where('code', $data['category'])->value('id');
            unset($data['category']);
        }
        $item ??= new FeeItem;
        $item->fill($data)->save();

        return response()->json(['data' => $this->item($item->load('category'))], $creating ? 201 : 200);
    }

    public function gateways(GatewayRegistry $registry, ReconciliationService $reconciliation): JsonResponse
    {
        Gate::authorize('payments.view');

        return response()->json(['data' => PaymentGateway::orderBy('id')->get()->map(fn ($g) => [
            'code' => $g->code, 'name' => $g->name, 'enabled' => $g->enabled,
            'online' => $registry->isOnline($g->code),
            'configured' => ! $registry->isOnline($g->code) || $registry->driver($g->code)->isConfigured(),
            'webhook_url' => $registry->isOnline($g->code) ? url("/api/v1/payments/webhooks/{$g->code}") : null,
            'unreconciled' => $reconciliation->unmatched($g->code),
        ])]);
    }

    public function updateGateway(Request $request, string $code, GatewayRegistry $registry): JsonResponse
    {
        Gate::authorize('gateways.manage');
        $gateway = PaymentGateway::where('code', $code)->firstOrFail();
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        if ($data['enabled'] && $registry->isOnline($code) && ! $registry->driver($code)->isConfigured()) {
            throw ValidationException::withMessages(['enabled' => "{$gateway->name} has no merchant credentials on the server yet. Add them to the environment, then enable it."]);
        }
        $gateway->update($data);

        return response()->json(['data' => ['code' => $gateway->code, 'enabled' => $gateway->enabled]]);
    }

    private function item(FeeItem $i): array
    {
        return $i->only(['id', 'code', 'name', 'description', 'active']) + ['category' => $i->category ? ['code' => $i->category->code, 'name' => $i->category->name] : null];
    }
}
