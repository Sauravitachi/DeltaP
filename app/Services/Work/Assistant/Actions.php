<?php

namespace App\Services\Work\Assistant;

use App\Constants\Permission;
use App\Http\Requests\Admin\MeetingRequest;
use App\Models\Call;
use App\Models\Hr\Employee;
use App\Models\Hr\LeaveType;
use App\Models\User;
use App\Models\Work\Client;
use App\Models\Work\Deal;
use App\Models\Work\Project;
use App\Services\ActivityLogService;
use App\Services\CallService;
use App\Services\Hr\AttendanceService;
use App\Services\Hr\CurrentCompany;
use App\Services\Hr\HrException;
use App\Services\Hr\LeaveService;
use App\Services\Work\ChecklistService;
use App\Services\Work\DealService;
use App\View\Builders\AdminSidebar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Everything the voice assistant can do. The AI model only picks an action: every action
 * checks the signed-in person's permission here, whatever the model asked for.
 */
class Actions
{
    private const ATTENDANCE = ['present' => 'on time', 'late' => 'late', 'waiting' => 'not in yet', 'absent' => 'absent', 'leave' => 'on leave', 'off' => 'day off'];

    /** Actions that change something. */
    public const WRITES = [
        'createTask', 'completeTask', 'createMeeting', 'createClient', 'createDeal', 'updateDeal',
        'createProject', 'updateProject', 'checkIn', 'checkOut', 'requestLeave',
    ];

    /** Loaded once for each request, however many names are looked up. */
    private ?Collection $activeUsers = null;

    public function __construct(
        protected AttendanceService $attendance,
        protected ChecklistService $checklists,
        protected DealService $deals,
        protected CallService $calls,
        protected LeaveService $leaves,
        protected ActivityLogService $activityLogService,
    ) {}

    /**
     * The actions this person may use, described for the model.
     */
    public function declarations(User $user): array
    {
        $text = fn (string $description): array => ['type' => 'string', 'description' => $description];
        $rupees = fn (string $what): array => ['type' => 'number', 'description' => "$what in rupees, as a full number: 2 lakh is 200000"];
        $stages = implode(', ', array_keys(Deal::STAGES));
        $who = $text('"me", "everyone", or a person\'s name exactly as in the list of people');
        $all = [
            'getBriefing' => ['Short overview of the day: attendance, checklists, sales pipeline, tasks and meetings', []],
            'getAttendance' => ['Who is on time, late, absent, on leave or not in yet', ['date' => $text('YYYY-MM-DD, today if left out')]],
            'getChecklist' => ['Progress on daily checklists, and the pending work and open tasks of one person', ['person' => $who]],
            'createTask' => ['Give someone a task, or add to their daily checklist', [
                'title' => $text('What to do, short, in the words the user used'),
                'person' => $who,
                'due_on' => $text('YYYY-MM-DD, only if a day was mentioned'),
                'daily' => ['type' => 'boolean', 'description' => 'True to add it to the daily checklist, done every day'],
            ], ['title']],
            'completeTask' => ['Tick off one of the user\'s own pending tasks or checklist items', ['title' => $text('Words from its title')], ['title']],
            'getPipeline' => ['Sales deals with stages and totals', ['stage' => $text('Only this stage: '.implode(', ', array_keys(Deal::STAGES))), 'search' => $text('Deal, company or service')]],
            'getProjects' => ['Projects with delivery and payment status', ['state' => $text('active, due (delivered but not fully paid), completed or archived')]],
            'getClients' => ['Clients and their contact details', ['search' => $text('Part of the name')]],
            'getMeetings' => ['The user\'s upcoming meetings', []],
            'createMeeting' => ['Arrange a video meeting and invite people. Use only when the people and the time are known, otherwise ask', [
                'title' => $text('What it is about'),
                'people' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Names exactly as in the list of people'],
                'starts_at' => $text('YYYY-MM-DD HH:MM, 24-hour India time'),
                'minutes' => ['type' => 'integer', 'description' => 'Length, 30 if not said'],
            ], ['title', 'people', 'starts_at']],
            'createClient' => ['Add a client', ['name' => $text('Client or company'), 'contact_name' => $text('Contact person'), 'phone' => $text('Phone'), 'email' => $text('Email')], ['name']],
            'createDeal' => ['Add a deal to the sales pipeline', [
                'title' => $text('What is being sold'), 'contact' => $text('Client, company or person'), 'value' => $rupees('Value'),
                'stage' => $text("One of $stages. lead if not said"), 'service' => $text('Kind of service'), 'follow_up_on' => $text('YYYY-MM-DD'),
            ], ['title']],
            'updateDeal' => ['Move a deal to another stage, or change its value or follow-up date', [
                'deal' => $text('Words from its title'), 'stage' => $text("One of $stages"), 'value' => $rupees('New value'), 'follow_up_on' => $text('YYYY-MM-DD'),
            ], ['deal']],
            'createProject' => ['Add a project for an existing client', ['name' => $text('Project name'), 'client' => $text('Client name'), 'value' => $rupees('Value'), 'due_on' => $text('YYYY-MM-DD')], ['name', 'client']],
            'updateProject' => ['Record a payment received for a project, or mark it delivered', [
                'project' => $text('Words from its name'), 'received' => $rupees('The new payment only, not the total'), 'delivered' => ['type' => 'boolean', 'description' => 'True when the work is delivered'],
            ], ['project']],
            'checkIn' => ['Mark the user\'s own attendance when they start work', []],
            'checkOut' => ['Mark that the user leaves work for the day', []],
            'requestLeave' => ['Ask for leave for the user', [
                'type' => $text('Kind of leave, such as Casual'), 'starts_on' => $text('YYYY-MM-DD'), 'ends_on' => $text('YYYY-MM-DD, the same day if left out'),
                'half_day' => ['type' => 'boolean', 'description' => 'True for half a day'], 'reason' => $text('Reason, in the words the user used'),
            ], ['type', 'starts_on', 'reason']],
            'openPage' => ['Open a page of the panel for the user. Also for things you have no action for, such as adding a user', [
                'page' => $text('One of: '.implode(', ', array_keys($this->pages($user)))),
            ], ['page']],
        ];

        $declarations = [];
        foreach ($all as $name => $action) {
            if (! $this->allowed($user, $name)) {
                continue;
            }
            $declaration = ['name' => $name, 'description' => $action[0]];
            if ($action[1]) {
                $declaration['parameters'] = ['type' => 'object', 'properties' => $action[1], 'required' => $action[2] ?? []];
            }
            $declarations[] = $declaration;
        }

        return $declarations;
    }

    public function allowed(User $user, string $name): bool
    {
        return match ($name) {
            'getAttendance' => $user->can(Permission::HR_ATTENDANCE_MANAGE->value),
            'getPipeline', 'createDeal', 'updateDeal' => $user->canAny([Permission::DEAL_MANAGE->value, Permission::DEAL_MANAGE_SELF->value]),
            'getProjects', 'createProject', 'updateProject' => $user->can(Permission::PROJECT_MANAGE->value),
            'getClients', 'createClient' => $user->can(Permission::CLIENT_MANAGE->value),
            'getBriefing', 'getChecklist', 'createTask', 'completeTask', 'getMeetings', 'createMeeting', 'checkIn', 'checkOut', 'requestLeave', 'openPage' => true, // for themselves, or checked again below
            default => false,
        };
    }

    /**
     * @return array{data: array, panel: ?array, url?: string} "data" has an "error" key if it could not be done
     */
    public function run(User $user, string $name, array $args): array
    {
        if (! $this->allowed($user, $name)) {
            return ['data' => ['error' => 'You do not have permission for this.', 'reason' => 'permission'], 'panel' => null];
        }

        // The model sometimes sends empty strings for things that were not said
        $args = array_filter($args, fn ($value) => $value !== null && $value !== '');

        try {
            return $this->$name($user, $args) + ['panel' => null];
        } catch (ValidationException $e) {
            return ['data' => ['error' => implode(' ', $e->validator->errors()->all())], 'panel' => null];
        } catch (HttpExceptionInterface) {
            return ['data' => ['error' => 'You do not have permission for this.', 'reason' => 'permission'], 'panel' => null];
        } catch (NotUnderstood|HrException $e) {
            return ['data' => ['error' => $e->getMessage()], 'panel' => null];
        }
    }

    private function getAttendance(User $user, array $args): array
    {
        $today = now(CurrentCompany::get()->timezone)->toDateString();
        $date = Validator::validate($args, ['date' => ['nullable', 'date_format:Y-m-d', "before_or_equal:$today"]])['date'] ?? $today;
        $day = $this->attendance->day($date);
        $people = $day->map(fn (array $row): array => array_filter([
            'name' => $row['employee']->name,
            'status' => self::ATTENDANCE[$row['status']],
            'checked_in' => $row['attendance']?->checked_in_at?->setTimezone($row['employee']->company->timezone)->format('H:i'),
            'late_minutes' => $row['attendance']?->late_minutes ?: null,
        ]))->values()->all();
        $tones = ['on time' => 'good', 'late' => 'warn', 'absent' => 'bad'];

        return [
            'data' => ['date' => $date, 'counts' => array_count_values(array_column($people, 'status')), 'people' => $people],
            'panel' => $this->panel("Attendance, $date", 'admin.hr.attendance.index', array_map(fn (array $p): array => [
                $p['name'],
                $p['status'].(isset($p['late_minutes']) ? " by {$p['late_minutes']} min" : '').(isset($p['checked_in']) ? ", in at {$p['checked_in']}" : ''),
                $tones[$p['status']] ?? '',
            ], $people)),
        ];
    }

    private function getChecklist(User $user, array $args): array
    {
        $today = $this->checklists->today();
        $seesAll = $user->can(Permission::CHECKLIST_MANAGE->value);
        $who = $args['person'] ?? ($seesAll ? 'everyone' : 'me');

        if (strtolower($who) === 'everyone') {
            abort_unless($seesAll, 403);
            $users = $this->checklists->people();
            $days = $this->checklists->days($users->pluck('id')->all(), $today, 1);
            $people = $users->map(fn (User $u): array => ['name' => $u->name, ...$days[$u->id][$today]])->where('total', '>', 0)->values()->all();

            return [
                'data' => ['done' => array_sum(array_column($people, 'done')), 'total' => array_sum(array_column($people, 'total')), 'people' => $people],
                'panel' => $this->panel('Checklists today', 'admin.team.index', array_map(fn (array $p): array => [
                    $p['name'], "{$p['done']} of {$p['total']} done", $p['done'] === $p['total'] ? 'good' : ($p['done'] ? 'warn' : 'bad'),
                ], $people)),
            ];
        }

        $person = $this->person($user, $who);
        abort_unless($this->checklists->canAssign($user, $person), 403);
        $items = $this->checklists->items($person, $today);
        $pending = $items->whereNull('tick')->pluck('title')->values()->all();
        $tasks = $this->checklists->tasks($person, $today)->whereNull('completed_at')
            ->map(fn ($task): array => array_filter(['title' => $task->title, 'due_on' => $task->due_on]))->values()->all();

        return [
            'data' => ['name' => $person->name, 'is_me' => $person->is($user), 'done' => $items->count() - count($pending), 'total' => $items->count(), 'pending' => $pending, 'open_tasks' => $tasks],
            'panel' => $this->panel("Pending: $person->name", $person->is($user) ? 'admin.checklist.index' : 'admin.team.index', [
                ...array_map(fn (string $title): array => [$title, 'daily checklist', 'warn'], $pending),
                ...array_map(fn (array $task): array => [$task['title'], isset($task['due_on']) ? "due {$task['due_on']}" : 'task', ''], $tasks),
            ]),
        ];
    }

    private function createTask(User $user, array $args): array
    {
        $data = Validator::validate($args, [
            'title' => ['required', 'string', 'max:200'],
            'person' => ['nullable', 'string'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'daily' => ['nullable', 'boolean'],
        ]);
        $who = $data['person'] ?? 'me';
        $people = strtolower($who) === 'everyone' ? $this->checklists->people() : collect([$this->person($user, $who)]);
        $daily = (bool) ($data['daily'] ?? false);

        $this->checklists->assign($user, $people, $daily ? 'daily' : 'task', [$data['title']], $data['due_on'] ?? null);
        $this->activityLogService->created(($daily ? 'daily checklist item' : 'task')." with the assistant: {$data['title']}");

        return ['data' => [
            'created' => $data['title'],
            'for' => $people->count() > 1 ? 'everyone' : $people->first()->name,
            'is_me' => $people->count() === 1 && $people->first()->is($user),
            'daily' => $daily,
            'due_on' => $daily ? null : ($data['due_on'] ?? null),
        ]];
    }

    private function completeTask(User $user, array $args): array
    {
        $title = Validator::validate($args, ['title' => ['required', 'string', 'max:200']])['title'];
        $today = $this->checklists->today();
        $work = $this->checklists->items($user, $today)->whereNull('tick')->toBase()
            ->concat($this->checklists->tasks($user, $today)->whereNull('completed_at'));
        $found = $work->filter(fn ($w): bool => mb_strtolower($w->title) === mb_strtolower($title));
        $found = $found->isNotEmpty() ? $found : $work->filter(fn ($w): bool => Str::contains($w->title, $title, ignoreCase: true));

        if ($found->count() !== 1) {
            throw new NotUnderstood(($found->isEmpty() ? 'Nothing pending matches. Pending: ' : 'More than one matches: ')
                .($found->isEmpty() ? $work : $found)->pluck('title')->take(15)->join('; '));
        }

        $one = $found->first();
        $one instanceof \App\Models\Work\Task ? $this->checklists->tickTask($one, true) : $this->checklists->tickItem($one, true);

        return ['data' => ['completed' => $one->title]];
    }

    private function getPipeline(User $user, array $args): array
    {
        $stage = strtolower($args['stage'] ?? '');
        $search = $args['search'] ?? null;
        $deals = Deal::visibleTo($user)->with(['client', 'owner'])
            ->when(isset(Deal::STAGES[$stage]), fn ($q) => $q->where('stage', $stage), fn ($q) => $q->when(! $search, fn ($q) => $q->whereNotIn('stage', Deal::CLOSED)))
            ->when($search, fn ($q) => $q->where(fn ($q) => $q->where('title', 'like', "%$search%")->orWhere('contact', 'like', "%$search%")
                ->orWhere('service', 'like', "%$search%")->orWhereHas('client', fn ($q) => $q->where('name', 'like', "%$search%"))))
            ->orderByDesc('value')->limit(20)->get();

        return [
            'data' => [
                ...$this->deals->stats($user),
                'by_stage' => Deal::visibleTo($user)->whereNotIn('stage', Deal::CLOSED)->pluck('stage')->countBy()->all(),
                'deals' => $deals->map(fn (Deal $deal): array => array_filter([
                    'id' => $deal->id,
                    'title' => $deal->title, 'client' => $deal->client?->name ?? $deal->contact, 'stage' => Deal::STAGES[$deal->stage], 'value' => $deal->value,
                    'chance' => $deal->probability, 'owner' => $deal->owner?->name, 'follow_up_on' => $deal->follow_up_on,
                ]))->all(),
            ],
            'panel' => $this->panel('Sales pipeline', 'admin.pipeline.index', $deals->map(fn (Deal $deal): array => [
                $deal->title, Deal::STAGES[$deal->stage].', '.rupees($deal->value), $deal->stage === 'won' ? 'good' : '',
            ])->all()),
        ];
    }

    private function getProjects(User $user, array $args): array
    {
        $state = isset(Project::STATES[$args['state'] ?? '']) ? $args['state'] : 'active';
        $projects = Project::inState($state)->with('client')->latest('id')->limit(30)->get();

        return [
            'data' => [
                'counts' => collect(Project::STATES)->map(fn (string $label, string $key) => Project::inState($key)->count())->all(),
                'shown' => $state,
                'projects' => $projects->map(fn (Project $p): array => array_filter(['id' => $p->id, 'name' => $p->name, 'client' => $p->client->name, 'value' => $p->value, 'paid' => $p->paid, 'due_on' => $p->due_on]))->all(),
            ],
            'panel' => $this->panel('Projects: '.Project::STATES[$state], 'admin.projects.index', $projects->map(fn (Project $p): array => [
                $p->name, $p->client->name.', '.rupees($p->paid).' of '.rupees($p->value).' paid', $state === 'due' ? 'warn' : '',
            ])->all()),
        ];
    }

    private function getClients(User $user, array $args): array
    {
        $clients = Client::when($args['search'] ?? null, fn ($q, $s) => $q->where('name', 'like', "%$s%"))->orderBy('name')->limit(30)->get();

        return [
            'data' => ['active' => Client::where('is_active', true)->count(), 'clients' => $clients->map->only('id', 'name', 'contact_name', 'phone', 'email', 'is_active')->all()],
            'panel' => $this->panel('Clients', 'admin.clients.index', $clients->map(fn (Client $c): array => [$c->name, collect([$c->contact_name, $c->phone])->filter()->join(', '), ''])->all()),
        ];
    }

    private function getMeetings(User $user): array
    {
        $meetings = Call::where('kind', 'meeting')->whereIn('status', ['scheduled', 'active'])
            ->whereHas('participants', fn ($q) => $q->where('user_id', $user->id))
            ->where('scheduled_at', '>=', now()->subHours(4))->orderBy('scheduled_at')->limit(15)->get()
            ->reject(fn (Call $meeting): bool => $meeting->isOver())->values();

        return [
            'data' => ['meetings' => $meetings->map(fn (Call $m): array => ['id' => $m->id, 'title' => $m->title, 'starts_at' => $m->scheduled_at->format('Y-m-d H:i'), 'minutes' => $m->duration_minutes])->all()],
            'panel' => $this->panel('Your meetings', 'admin.meetings.index', $meetings->map(fn (Call $m): array => [$m->title, $m->scheduled_at->format('D j M, g:i a'), ''])->all()),
        ];
    }

    private function createMeeting(User $user, array $args): array
    {
        $data = Validator::validate($args, ['title' => ['required', 'string'], 'people' => ['required', 'array'], 'people.*' => ['string'], 'starts_at' => ['required', 'date_format:Y-m-d H:i'], 'minutes' => ['nullable', 'integer']]);
        $request = new MeetingRequest;
        $request->setUserResolver(fn (): User => $user);
        $meeting = $this->calls->scheduleMeeting($user, Validator::validate([
            'title' => $data['title'],
            'type' => 'video',
            'scheduled_at' => CarbonImmutable::parse($data['starts_at'])->toIso8601String(),
            'duration_minutes' => $data['minutes'] ?? 30,
            'participants' => collect($data['people'])->map(fn (string $name): int => $this->person($user, $name)->id)->unique()->reject(fn (int $id): bool => $id === $user->id)->values()->all(),
        ], $request->rules(), $request->messages()));
        $this->activityLogService->created("meeting with the assistant: {$meeting->title}", $meeting);

        return ['data' => ['arranged' => $meeting->title, 'starts_at' => $data['starts_at'], 'people' => $data['people']]] + $this->getMeetings($user);
    }

    private function getBriefing(User $user): array
    {
        $parts = ['my_work' => $this->getChecklist($user, ['person' => 'me']), 'meetings' => $this->getMeetings($user)];

        if ($this->allowed($user, 'getAttendance')) {
            $parts['attendance'] = $this->getAttendance($user, []);
        }
        if ($user->can(Permission::CHECKLIST_MANAGE->value)) {
            $parts['team_checklists'] = $this->getChecklist($user, ['person' => 'everyone']);
        }
        if ($this->allowed($user, 'getPipeline')) {
            $parts['pipeline'] = $this->getPipeline($user, []);
        }

        return [
            'data' => array_map(fn (array $part): array => $part['data'], $parts),
            'panel' => $parts['attendance']['panel'] ?? $parts['my_work']['panel'],
        ];
    }

    private function person(User $user, string $name): User
    {
        $name = trim($name);

        if (in_array(mb_strtolower($name), ['me', 'myself', mb_strtolower($user->name)], true)) {
            return $user;
        }

        $this->activeUsers ??= User::where('status', true)->orderBy('name')->get();

        return $this->oneOf($this->activeUsers, 'name', $name, "There is nobody called $name.");
    }

    /**
     * The one record with this name, or the only one containing it.
     */
    private function oneOf(Collection $records, string $field, string $name, string $none): mixed
    {
        $exact = $records->filter(fn ($record): bool => mb_strtolower($record->$field) === mb_strtolower($name));
        $found = $exact->isNotEmpty() ? $exact : $records->filter(fn ($record): bool => Str::contains($record->$field, $name, ignoreCase: true));

        return match ($found->count()) {
            0 => throw new NotUnderstood($none),
            1 => $found->first(),
            default => throw new NotUnderstood("More than one matches $name: ".$found->pluck($field)->take(10)->join(', ').'.'),
        };
    }

    private function createClient(User $user, array $args): array
    {
        $client = Client::create(Validator::validate($args, [
            'name' => ['required', 'string', 'max:150', Rule::unique('work_clients')],
            'contact_name' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
        ]));
        $this->activityLogService->created("client with the assistant: {$client->name}", $client);

        return [
            'data' => ['client' => $client->name],
            'panel' => $this->panel('New client', 'admin.clients.index', [[$client->name, collect([$client->contact_name, $client->phone])->filter()->join(', '), 'good']]),
        ];
    }

    private function createDeal(User $user, array $args): array
    {
        $data = Validator::validate($args, [
            'title' => ['required', 'string', 'max:150'],
            'contact' => ['nullable', 'string', 'max:150'],
            'service' => ['nullable', 'string', 'max:60'],
            'value' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'stage' => ['nullable', Rule::in(array_keys(Deal::STAGES))],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $deal = new Deal($data + ['stage' => 'lead', 'value' => 0, 'probability' => 20]);
        $deal->owner_id = $user->id;

        if (isset($data['contact']) && $this->allowed($user, 'getClients')) {
            $deal->client_id = Client::where('name', $data['contact'])->value('id');
        }

        $deal->save();
        $this->activityLogService->created("deal with the assistant: {$deal->title}", $deal);

        return $this->dealResult($deal, 'New deal');
    }

    private function updateDeal(User $user, array $args): array
    {
        $data = Validator::validate($args, [
            'deal' => ['required', 'string'],
            'stage' => ['required_without_all:value,follow_up_on', Rule::in(array_keys(Deal::STAGES))],
            'value' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $deal = $this->oneOf(Deal::visibleTo($user)->latest('updated_at')->limit(1000)->get(), 'title', $data['deal'], "There is no deal called {$data['deal']}.");
        $deal->update(Arr::only($data, ['stage', 'value', 'follow_up_on']));
        $this->activityLogService->updated("deal with the assistant: {$deal->title}", $deal);

        return $this->dealResult($deal, 'Deal changed');
    }

    private function dealResult(Deal $deal, string $heading): array
    {
        $stage = Deal::STAGES[$deal->stage];

        return [
            'data' => ['deal' => $deal->title, 'stage' => $stage, 'value' => $deal->value, 'follow_up_on' => $deal->follow_up_on],
            'panel' => $this->panel($heading, 'admin.pipeline.index', [[$deal->title, "$stage, ".rupees($deal->value), 'good']]),
        ];
    }

    private function createProject(User $user, array $args): array
    {
        $data = Validator::validate($args, [
            'name' => ['required', 'string', 'max:150'],
            'client' => ['required', 'string'],
            'value' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $client = $this->oneOf(Client::where('is_active', true)->get(['id', 'name']), 'name', $data['client'], "There is no active client called {$data['client']}. Add the client first.");
        $project = Project::create([
            'name' => $data['name'], 'client_id' => $client->id, 'owner_id' => $user->id, 'value' => $data['value'] ?? 0, 'paid' => 0, 'due_on' => $data['due_on'] ?? null,
        ]);
        $this->activityLogService->created("project with the assistant: {$project->name}", $project);

        return $this->projectResult($project, 'New project');
    }

    private function updateProject(User $user, array $args): array
    {
        $data = Validator::validate($args, [
            'project' => ['required', 'string'],
            'received' => ['required_without:delivered', 'numeric', 'gt:0', 'max:9999999999'],
            'delivered' => ['nullable', 'boolean'],
        ]);
        $found = $this->oneOf(Project::whereNull('archived_at')->get(['id', 'name']), 'name', $data['project'], "There is no project called {$data['project']}.");

        $project = DB::transaction(function () use ($found, $data): Project {
            $project = Project::lockForUpdate()->findOrFail($found->id);
            $paid = $project->paid + ($data['received'] ?? 0);

            if ($paid > $project->value) {
                throw new NotUnderstood('Only '.rupees($project->value - $project->paid)." is left to pay on {$project->name}.");
            }

            $project->update(['paid' => $paid, 'delivered_at' => ! empty($data['delivered']) ? ($project->delivered_at ?? now()) : $project->delivered_at]);

            return $project;
        });
        $this->activityLogService->updated("project with the assistant: {$project->name}", $project);

        return $this->projectResult($project, 'Project changed');
    }

    private function projectResult(Project $project, string $heading): array
    {
        $state = Project::STATES[$project->state()];

        return [
            'data' => ['project' => $project->name, 'state' => $state, 'paid' => $project->paid, 'value' => $project->value],
            'panel' => $this->panel($heading, 'admin.projects.index', [[$project->name, "$state, ".rupees($project->paid).' of '.rupees($project->value).' paid', 'good']]),
        ];
    }

    private function checkIn(User $user): array
    {
        $attendance = $this->attendance->checkIn($this->employee($user));

        return ['data' => ['checked_in' => now()->format('g:i a'), 'late_minutes' => $attendance->late_minutes]];
    }

    private function checkOut(User $user): array
    {
        $attendance = $this->attendance->checkOut($this->employee($user));

        return ['data' => ['checked_out' => now()->format('g:i a'), 'worked_minutes' => $attendance->worked_minutes]];
    }

    private function requestLeave(User $user, array $args): array
    {
        $data = Validator::validate($args, [
            'type' => ['required', 'string'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'half_day' => ['nullable', 'boolean'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $employee = $this->employee($user);
        $types = LeaveType::orderBy('name')->get();
        $type = $this->oneOf($types, 'name', $data['type'], 'Choose one of these kinds of leave: '.$types->pluck('name')->join(', ').'.');
        $leave = $this->leaves->apply($employee, [
            'leave_type_id' => $type->id, 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'] ?? $data['starts_on'],
            'is_half_day' => $data['half_day'] ?? false, 'reason' => $data['reason'],
        ]);

        return ['data' => ['leave' => $type->name, 'days' => (float) $leave->days, 'starts_on' => $leave->starts_on, 'status' => 'waiting for approval']];
    }

    private function openPage(User $user, array $args): array
    {
        $page = Validator::validate($args, ['page' => ['required', 'string']])['page'];
        $pages = collect($this->pages($user))->map(fn (string $url, string $title): object => (object) compact('title', 'url'))->values();
        $found = $this->oneOf($pages, 'title', $page, "There is no page called $page that you can open.");

        return ['data' => ['opening' => $found->title], 'url' => $found->url];
    }

    /**
     * The pages in this person's menu, so nobody is offered one they cannot open.
     *
     * @return array<string, string> title => url
     */
    private function pages(User $user): array
    {
        $pages = [];

        foreach (AdminSidebar::menu($user)->get() as $item) {
            foreach ($item->hasSubmenu ? $item->submenu : [$item] as $page) {
                $pages[$page->title] = $page->url;
            }
        }
        if ($user->can(Permission::USER_CREATE->value)) {
            $pages['New user'] = route('admin.users.create');
        }
        if ($user->can(Permission::HR_EMPLOYEE_MANAGE->value)) {
            $pages['New employee'] = route('admin.hr.employees.create');
        }

        return $pages;
    }

    private function employee(User $user): Employee
    {
        $employee = CurrentCompany::employeeOf($user) ?? throw new NotUnderstood('Your login is not linked to an employee record. Ask HR to add you.');
        CurrentCompany::use($employee->company_id);

        return $employee;
    }

    /** @param  array<array{0: string, 1: string, 2: string}>  $rows */
    private function panel(string $title, string $route, array $rows): array
    {
        return ['title' => $title, 'url' => route($route), 'rows' => array_map(
            fn (array $row): array => ['name' => $row[0], 'text' => $row[1], 'tone' => $row[2]], array_values($rows)
        )];
    }
}
