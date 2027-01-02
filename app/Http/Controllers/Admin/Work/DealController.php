<?php

namespace App\Http\Controllers\Admin\Work;

use App\Constants\Permission;
use App\Models\User;
use App\Models\Work\Client;
use App\Models\Work\Deal;
use App\Services\ActivityLogService;
use App\Services\Work\DealService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DealController extends \App\Foundation\Controller
{
    public function __construct(protected DealService $service, protected ActivityLogService $activityLogService) {}

    public static function middleware(): array
    {
        return [permit([Permission::DEAL_MANAGE, Permission::DEAL_MANAGE_SELF])];
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $view = $request->query('view') === 'list' ? 'list' : 'board';

        $deals = Deal::visibleTo($user)->with(['owner', 'client'])
            // The board keeps open deals and the latest wins. The list has everything.
            ->when($view === 'board', fn ($q) => $q->where(fn ($q) => $q
                ->whereNotIn('stage', Deal::CLOSED)
                ->orWhere(fn ($q) => $q->where('stage', 'won')->where('closed_at', '>=', now()->subDays(90)))))
            ->latest('updated_at')->limit(500)->get();

        return view('admin.work.pipeline', [
            'view' => $view,
            'deals' => $deals,
            'stats' => $this->service->stats($user),
            'owners' => $this->owners($user),
            'clients' => $user->can(Permission::CLIENT_MANAGE->value) ? Client::orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $deal = new Deal($this->validated($request));
        $deal->owner_id ??= $request->user()->id;
        $deal->save();
        $this->activityLogService->created("deal {$deal->title}", $deal);
        $this->flashToast('success', 'Deal added.');

        return back();
    }

    public function update(Request $request, Deal $deal): RedirectResponse
    {
        $this->authorizeDeal($request, $deal);
        $deal->update($this->validated($request));
        $this->activityLogService->updated("deal {$deal->title}", $deal);
        $this->flashToast('success', 'Deal saved.');

        return back();
    }

    public function move(Request $request, Deal $deal): JsonResponse
    {
        $this->authorizeDeal($request, $deal);
        $deal->update($request->validate(['stage' => ['required', Rule::in(array_keys(Deal::STAGES))]]));
        $this->activityLogService->updated("stage of deal {$deal->title} to ".Deal::STAGES[$deal->stage], $deal);

        return response()->json(['stage' => $deal->stage]);
    }

    public function destroy(Request $request, Deal $deal): RedirectResponse
    {
        $this->authorizeDeal($request, $deal);
        $deal->delete();
        $this->activityLogService->deleted("deal {$deal->title}", $deal);
        $this->flashToast('success', 'Deal deleted.');

        return back();
    }

    private function validated(Request $request): array
    {
        $user = $request->user();
        $rules = [
            'title' => ['required', 'string', 'max:150'],
            'contact' => ['nullable', 'string', 'max:150'],
            'service' => ['nullable', 'string', 'max:60'],
            'value' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'probability' => ['required', 'integer', 'between:0,100'],
            'stage' => ['required', Rule::in(array_keys(Deal::STAGES))],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d'],
        ];

        // Fields the person cannot see are left as they are
        if ($user->can(Permission::DEAL_MANAGE->value)) {
            $rules['owner_id'] = ['nullable', 'integer', Rule::exists('users', 'id')];
        }
        if ($user->can(Permission::CLIENT_MANAGE->value)) {
            $rules['client_id'] = ['nullable', 'integer', Rule::exists('work_clients', 'id')];
        }

        return $request->validate($rules);
    }

    private function authorizeDeal(Request $request, Deal $deal): void
    {
        abort_unless(Deal::visibleTo($request->user())->whereKey($deal->id)->exists(), 404);
    }

    private function owners(User $user)
    {
        return $user->can(Permission::DEAL_MANAGE->value)
            ? User::where('status', true)->orderBy('name')->pluck('name', 'id')
            : collect();
    }
}
