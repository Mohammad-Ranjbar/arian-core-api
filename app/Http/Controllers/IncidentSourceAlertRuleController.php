<?php

namespace App\Http\Controllers;

use App\Http\Requests\IncidentSourceAlertRuleRequest;
use App\Http\Resources\IncidentSourceAlertRuleResource;
use App\Models\IncidentSourceAlertRule;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IncidentSourceAlertRuleController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return IncidentSourceAlertRuleResource::collection(
            IncidentSourceAlertRule::query()->with(IncidentSourceAlertRuleResource::RELATIONS)
                ->latest('id')->paginate(15, page: $validated['page'] ?? 1)
        );
    }

    public function recipients(Request $request): JsonResponse
    {
        $search = $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? null;
        $users = User::query()->where('is_active', true)
            ->when($search !== null, fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')->orderBy('id')->limit(20)->get(['id', 'name']);

        return response()->json(['data' => $users]);
    }

    public function store(IncidentSourceAlertRuleRequest $request): IncidentSourceAlertRuleResource
    {
        return $this->save($request);
    }

    public function update(
        IncidentSourceAlertRuleRequest $request,
        IncidentSourceAlertRule $alertRule,
    ): IncidentSourceAlertRuleResource {
        return $this->save($request, $alertRule);
    }

    public function status(Request $request, IncidentSourceAlertRule $alertRule): IncidentSourceAlertRuleResource
    {
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        $rule = DB::transaction(function () use ($validated, $alertRule) {
            $rule = IncidentSourceAlertRule::query()->lockForUpdate()->findOrFail($alertRule->id);
            $rule->is_active = $validated['is_active'];
            if ($rule->isDirty('is_active') && $rule->is_active) {
                $rule->restartCounting();
            }
            $rule->save();

            return $rule->load(IncidentSourceAlertRuleResource::RELATIONS);
        }, 3);

        return new IncidentSourceAlertRuleResource($rule);
    }

    public function destroy(IncidentSourceAlertRule $alertRule): Response
    {
        $alertRule->delete();

        return response()->noContent();
    }

    private function save(
        IncidentSourceAlertRuleRequest $request,
        ?IncidentSourceAlertRule $alertRule = null,
    ): IncidentSourceAlertRuleResource {
        $data = $request->safe()->except(['supervisor_ids', 'manager_ids']);
        $recipients = $request->safe()->only(['supervisor_ids', 'manager_ids']);
        try {
            $rule = DB::transaction(function () use ($alertRule, $data, $recipients) {
                $rule = $alertRule === null
                    ? new IncidentSourceAlertRule()
                    : IncidentSourceAlertRule::query()->lockForUpdate()->findOrFail($alertRule->id);
                $rule->fill($data);
                if ($rule->exists && $rule->isDirty(['element_id', 'incident_id', 'intensity'])) {
                    $rule->restartCounting();
                }
                $rule->save();
                foreach (IncidentSourceAlertRule::AUDIENCES as $audience) {
                    if (isset($recipients[$audience.'_ids'])) {
                        $rule->recipients($audience)->sync($recipients[$audience.'_ids']);
                    }
                }

                return $rule->refresh()->load(IncidentSourceAlertRuleResource::RELATIONS);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'incident_id' => 'برای این قطعه، ایراد و سطح، قانون دیگری ثبت شده است.',
            ]);
        }

        return new IncidentSourceAlertRuleResource($rule);
    }
}
