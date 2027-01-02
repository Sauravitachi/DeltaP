<?php

use App\Models\Call;
use App\Models\Hr\Employee;
use App\Models\Hr\Shift;
use App\Models\User;
use App\Models\Work\ChecklistItem;
use App\Models\Work\Client;
use App\Models\Work\Deal;
use App\Models\Work\Project;
use App\Models\Work\Task;
use App\Services\Hr\AttendanceService;
use App\Services\Work\ChecklistService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-09 11:00:00'); // a Wednesday
    $this->seed(RolePermissionSeeder::class);
    Role::create(['name' => 'Seller'])->givePermissionTo('admin_panel', 'deal_self:manage');
    Role::create(['name' => 'Plain'])->givePermissionTo('admin_panel');

    $this->boss = workUser('Boss Rao', 'Super Admin');
    $this->asha = workUser('Asha Verma', 'Seller');
    $this->ravi = workUser('Ravi Kumar', 'Plain');
});

function workUser(string $name, string $role): User
{
    return User::factory()->create(['name' => $name, 'status' => true])->assignRole($role);
}

test('pages open only for people with the permission, and everyone has a checklist', function () {
    foreach (['team', 'pipeline', 'clients', 'projects'] as $page) {
        $this->actingAs($this->boss)->get(route("admin.$page.index"))->assertOk();
        $this->actingAs($this->ravi)->get(route("admin.$page.index"))->assertForbidden();
    }
    $this->actingAs($this->asha)->get(route('admin.pipeline.index'))->assertOk();
    $this->get(route('admin.pipeline.index', ['view' => 'list']))->assertOk();
    $this->get(route('admin.team.index'))->assertForbidden();

    $this->actingAs($this->ravi)->get(route('admin.checklist.index'))->assertOk()
        ->assertSee('My Checklist')->assertDontSee('Employee Management')->assertDontSee('va-launch', false);
    $this->actingAs($this->boss)->get(route('admin.checklist.index'))->assertOk()->assertSee('va-launch', false);
});

test('a manager assigns daily work and it is ticked, reset at 6 AM and kept in the history', function () {
    $this->actingAs($this->boss)->post(route('admin.team.store'), [
        'kind' => 'daily', 'user_ids' => [$this->asha->id, $this->ravi->id], 'titles' => "Say good morning\n\nCheck email\nCheck email",
    ])->assertSessionHasNoErrors();

    expect(ChecklistItem::count())->toBe(4)->and($this->asha->notifications()->count())->toBe(1);
    [$first, $second] = ChecklistItem::where('user_id', $this->asha->id)->orderBy('id')->get();

    $this->actingAs($this->asha)->post(route('admin.checklist.items.tick', $first), ['done' => 1])->assertRedirect();
    $this->post(route('admin.checklist.items.tick', $first), ['done' => 1]);
    $this->actingAs($this->ravi)->post(route('admin.checklist.items.tick', $second), ['done' => 1])->assertNotFound();

    $service = app(ChecklistService::class);
    expect($service->days([$this->asha->id], '2026-12-09', 7)[$this->asha->id])->toHaveCount(7)
        ->and($service->days([$this->asha->id], '2026-12-09', 7)[$this->asha->id]['2026-12-09'])->toBe(['done' => 1, 'total' => 2])
        ->and($service->days([$this->asha->id], '2026-12-09', 7)[$this->asha->id]['2026-12-08'])->toBe(['done' => 0, 'total' => 0]);

    $this->actingAs($this->boss)->get(route('admin.team.index', ['user' => $this->asha->id]))->assertOk()
        ->assertSee('25%')->assertSee('1 of 4 items')->assertSeeInOrder(['Still to do', 'Check email', 'Done', 'Say good morning']);
    $this->get(route('admin.team.index', ['status' => 'not_started']))->assertOk()->assertViewHas('people', fn ($people) => $people->pluck('name')->all() === ['Ravi Kumar']);

    $this->travelTo('2026-12-10 05:59:00');
    expect($service->today())->toBe('2026-12-09');
    $this->travelTo('2026-12-10 06:00:00');
    expect($service->days([$this->asha->id], $service->today(), 2)[$this->asha->id])->toBe([
        '2026-12-09' => ['done' => 1, 'total' => 2], '2026-12-10' => ['done' => 0, 'total' => 2],
    ]);

    // Given by someone else: only a manager can take it off, and yesterday keeps its history
    $this->actingAs($this->asha)->delete(route('admin.checklist.items.destroy', $first))->assertForbidden();
    $this->actingAs($this->boss)->delete(route('admin.checklist.items.destroy', $first))->assertRedirect();
    expect($service->days([$this->asha->id], $service->today(), 2)[$this->asha->id])->toBe([
        '2026-12-09' => ['done' => 1, 'total' => 2], '2026-12-10' => ['done' => 0, 'total' => 1],
    ]);
});

test('people add, finish and remove their own tasks', function () {
    $this->actingAs($this->ravi)->post(route('admin.checklist.store'), ['kind' => 'task', 'title' => 'Call the bank', 'due_on' => '2026-12-08'])->assertSessionHasNoErrors();
    $task = Task::sole();
    $this->get(route('admin.checklist.index'))->assertSee('Call the bank')->assertSee('Overdue');
    $this->post(route('admin.checklist.tasks.tick', $task), ['done' => 1]);
    expect($task->fresh()->completed_at)->not->toBeNull();
    $this->get(route('admin.checklist.index'))->assertSee('Call the bank')->assertDontSee('Overdue');
    $this->travel(1)->days();
    $this->get(route('admin.checklist.index'))->assertDontSee('Call the bank');
    $this->actingAs($this->asha)->delete(route('admin.checklist.tasks.destroy', $task))->assertForbidden();
    $this->actingAs($this->ravi)->delete(route('admin.checklist.tasks.destroy', $task))->assertRedirect();
    expect(Task::count())->toBe(0);
});

test('the pipeline adds up and sellers only reach their own deals', function () {
    $deal = ['title' => 'Website', 'value' => 100000, 'probability' => 30, 'stage' => 'lead'];
    $this->actingAs($this->boss)->post(route('admin.pipeline.store'), [...$deal, 'owner_id' => $this->ravi->id])->assertSessionHasNoErrors();
    $this->actingAs($this->asha)->post(route('admin.pipeline.store'), [...$deal, 'title' => 'App', 'value' => 1234567, 'owner_id' => $this->ravi->id])->assertSessionHasNoErrors();

    $mine = Deal::firstWhere('title', 'App');
    $theirs = Deal::firstWhere('title', 'Website');
    expect($mine->owner_id)->toBe($this->asha->id)->and($theirs->owner_id)->toBe($this->ravi->id);

    $this->get(route('admin.pipeline.index'))->assertSee('₹12,34,567')->assertDontSee('Website');
    $this->put(route('admin.pipeline.update', $theirs), $deal)->assertNotFound();
    $this->postJson(route('admin.pipeline.move', $theirs), ['stage' => 'won'])->assertNotFound();
    $this->delete(route('admin.pipeline.destroy', $theirs))->assertNotFound();
    $this->postJson(route('admin.pipeline.move', $mine), ['stage' => 'nowhere'])->assertUnprocessable();
    $this->postJson(route('admin.pipeline.move', $mine), ['stage' => 'won'])->assertOk();
    expect($mine->fresh()->closed_at)->not->toBeNull();

    $this->actingAs($this->boss)->get(route('admin.pipeline.index'))->assertViewHas('stats', [
        'weighted' => 30000.0, 'open' => 1, 'open_value' => 100000.0, 'won_count' => 1, 'won_value' => 1234567.0, 'win_rate' => 100,
    ]);
    $this->postJson(route('admin.pipeline.move', $theirs), ['stage' => 'lost'])->assertOk();
    $this->get(route('admin.pipeline.index'))->assertViewHas('stats', fn ($stats) => $stats['win_rate'] === 50)->assertViewHas('deals', fn ($deals) => $deals->count() === 1);
    $this->postJson(route('admin.pipeline.move', $theirs), ['stage' => 'proposal'])->assertOk();
    expect($theirs->fresh()->closed_at)->toBeNull();
});

test('a project is complete only when it is delivered and fully paid', function () {
    $this->actingAs($this->boss)->post(route('admin.clients.store'), ['name' => 'Dev Astro', 'is_active' => 1])->assertSessionHasNoErrors();
    $client = Client::sole();
    $form = ['name' => 'Astro site', 'client_id' => $client->id, 'value' => 5000, 'paid' => 2000];

    $this->post(route('admin.projects.store'), [...$form, 'paid' => 6000])->assertSessionHasErrors('paid');
    $this->post(route('admin.projects.store'), $form)->assertSessionHasNoErrors();
    $project = Project::sole();
    expect($project->state())->toBe('active');

    $this->post(route('admin.projects.state', $project), ['action' => 'deliver']);
    expect($project->fresh()->state())->toBe('due');
    $this->put(route('admin.projects.update', $project), [...$form, 'paid' => 5000])->assertSessionHasNoErrors();
    expect($project->fresh()->state())->toBe('completed');

    foreach (['active' => 0, 'due' => 0, 'completed' => 1, 'all' => 1, 'archived' => 0] as $tab => $count) {
        $this->get(route('admin.projects.index', ['tab' => $tab]))->assertOk()->assertViewHas('projects', fn ($p) => $p->total() === $count);
    }
    $this->get(route('admin.projects.index', ['tab' => 'all', 'view' => 'list', 'search' => 'astro']))->assertOk()->assertSee('Astro site');
    $this->get(route('admin.clients.show', $client))->assertOk()->assertSee('Astro site');
    $this->delete(route('admin.clients.destroy', $client));
    expect(Client::count())->toBe(1);

    // An inactive client keeps its projects but gets no new ones
    $client->update(['is_active' => false]);
    $this->put(route('admin.projects.update', $project), [...$form, 'paid' => 5000])->assertSessionHasNoErrors();
    $this->post(route('admin.projects.store'), $form)->assertSessionHasErrors('client_id');
});

test('a meeting can be arranged for a client, and stays private to the people in it', function () {
    $client = Client::create(['name' => 'Dev Astro']);
    $meeting = ['title' => 'Kick-off call', 'type' => 'video', 'scheduled_at' => now()->addDay()->toIso8601String(), 'duration_minutes' => 30, 'client_id' => $client->id];

    $this->actingAs($this->asha)->post(route('admin.meetings.store'), [...$meeting, 'participants' => [$this->ravi->id]])->assertSessionHasErrors('client_id');
    $this->actingAs($this->boss)->post(route('admin.meetings.store'), [...$meeting, 'participants' => [$this->ravi->id]])->assertSessionHasNoErrors();
    expect(Call::sole()->client_id)->toBe($client->id);
    $this->get(route('admin.clients.show', $client))->assertSee('Kick-off call');
    $this->get(route('admin.meetings.index'))->assertOk()->assertSee('Dev Astro');

    $other = workUser('Other Admin', 'Super Admin');
    $this->actingAs($other)->get(route('admin.clients.show', $client))->assertOk()->assertDontSee('Kick-off call');
});

test('the attendance page shows who is on time, late and not in yet today', function () {
    $this->actingAs($this->boss);
    $shift = Shift::create(['name' => 'Day', 'starts_at' => '09:30', 'ends_at' => '18:30', 'grace_minutes' => 10, 'weekly_off' => [0]]);
    $people = collect(['Early', 'Tardy', 'Missing'])->mapWithKeys(fn ($name) => [$name => Employee::create(['code' => $name, 'name' => $name, 'shift_id' => $shift->id, 'joined_on' => '2026-12-01'])]);
    $service = app(AttendanceService::class);
    $service->mark($people['Early'], ['date' => '2026-12-09', 'status' => 'present', 'checked_in' => '09:20'], $this->boss);
    $service->mark($people['Tardy'], ['date' => '2026-12-09', 'status' => 'present', 'checked_in' => '10:15'], $this->boss);

    expect($service->day('2026-12-09')->pluck('status')->all())->toBe(['present', 'waiting', 'late']) // Early, Missing, Tardy
        ->and($service->day('2026-12-08')->pluck('status')->unique()->all())->toBe(['absent'])
        ->and($service->day('2026-12-06')->pluck('status')->unique()->all())->toBe(['off']);
    $this->get(route('admin.hr.attendance.index'))->assertOk()->assertSee('45 min late')->assertSee('Not in yet');
});

test('a manager can add work for any one person or everyone from their own checklist page', function () {
    $off = User::factory()->create(['name' => 'Switched Off', 'status' => false]);
    $add = fn (User $by, $for, string $kind = 'task') => $this->actingAs($by)->post(route('admin.checklist.store'), ['kind' => $kind, 'title' => 'Send the report', 'for' => (string) $for]);

    $this->actingAs($this->boss)->get(route('admin.checklist.index'))->assertSee('For everyone')->assertSee('Ravi Kumar')->assertDontSee('Switched Off');
    $this->actingAs($this->ravi)->get(route('admin.checklist.index'))->assertDontSee('For everyone');

    $add($this->boss, $this->ravi->id)->assertSessionHasNoErrors();
    expect(Task::sole()->user_id)->toBe($this->ravi->id)->and($this->ravi->notifications()->count())->toBe(1);

    $add($this->boss, 'all', 'daily')->assertSessionHasNoErrors();
    expect(ChecklistItem::pluck('user_id')->sort()->values()->all())->toBe([$this->boss->id, $this->asha->id, $this->ravi->id]);

    $add($this->boss, $off->id)->assertSessionHasErrors('for');
    $add($this->ravi, $this->asha->id)->assertForbidden();
    $add($this->ravi, 'all')->assertForbidden();
    expect(Task::count())->toBe(1)->and(ChecklistItem::count())->toBe(3);
});
