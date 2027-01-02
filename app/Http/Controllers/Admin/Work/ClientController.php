<?php

namespace App\Http\Controllers\Admin\Work;

use App\Constants\Permission;
use App\Models\Work\Client;
use App\Models\Work\Deal;
use App\Services\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ClientController extends \App\Foundation\Controller
{
    public function __construct(protected ActivityLogService $activityLogService) {}

    public static function middleware(): array
    {
        return [permit(Permission::CLIENT_MANAGE)];
    }

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), ['inactive', 'all'], true) ? $request->query('status') : 'active';
        $search = trim((string) $request->query('search'));
        $sort = $request->query('sort') === 'newest' ? 'newest' : 'name';

        $clients = Client::withCount(['projects' => fn ($q) => $q->whereNull('archived_at')])
            ->withSum('projects as booked', 'value')
            ->withSum('projects as received', 'paid')
            ->when($status !== 'all', fn ($q) => $q->where('is_active', $status === 'active'))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%$search%")->orWhere('contact_name', 'like', "%$search%")->orWhere('phone', 'like', "%$search%")))
            ->when($sort === 'newest', fn ($q) => $q->latest('id'), fn ($q) => $q->orderBy('name'))
            ->paginate(25)
            ->withQueryString();

        return view('admin.work.clients', [
            'clients' => $clients,
            'status' => $status,
            'search' => $search,
            'sort' => $sort,
            'counts' => ['active' => Client::where('is_active', true)->count(), 'inactive' => Client::where('is_active', false)->count()],
        ]);
    }

    public function show(Request $request, Client $client): View
    {
        $user = $request->user();

        return view('admin.work.client', [
            'client' => $client,
            'projects' => $user->can(Permission::PROJECT_MANAGE->value) ? $client->projects()->latest('id')->get() : collect(),
            'deals' => $user->canAny([Permission::DEAL_MANAGE->value, Permission::DEAL_MANAGE_SELF->value])
                ? Deal::visibleTo($user)->where('client_id', $client->id)->latest('updated_at')->get() : collect(),
            // Meetings are private to the people invited
            'meetings' => $client->meetings()->whereHas('participants', fn ($q) => $q->where('user_id', $user->id))->latest('scheduled_at')->limit(20)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $client = Client::create($this->validated($request));
        $this->activityLogService->created("client {$client->name}", $client);
        $this->flashToast('success', 'Client added.');

        return back();
    }

    public function update(Request $request, Client $client): RedirectResponse
    {
        $client->update($this->validated($request, $client));
        $this->activityLogService->updated("client {$client->name}", $client);
        $this->flashToast('success', 'Client saved.');

        return back();
    }

    public function destroy(Client $client): RedirectResponse
    {
        if ($client->projects()->exists()) {
            $this->flashToast('warning', 'This client has projects. Make the client inactive instead.');

            return back();
        }

        $client->delete();
        $this->activityLogService->deleted("client {$client->name}", $client);
        $this->flashToast('success', 'Client deleted.');

        return redirect()->route('admin.clients.index');
    }

    private function validated(Request $request, ?Client $client = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('work_clients')->ignore($client)],
            'contact_name' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'note' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ]);
    }
}
