<?php

use App\Models\Hr\Employee;
use App\Models\User;
use App\Models\Work\ChecklistItem;
use App\Models\Work\Deal;
use App\Models\Work\Task;
use App\Services\Work\Assistant\BasicCommands;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-09 11:00:00'); // a Wednesday
    config(['services.gemini.api_key' => null, 'services.openai.api_key' => null]);
    Http::preventStrayRequests();
    $this->seed(RolePermissionSeeder::class);
    Role::create(['name' => 'Helper'])->givePermissionTo('admin_panel', 'assistant:use');

    $this->boss = User::factory()->create(['name' => 'Boss Rao', 'status' => true])->assignRole('Super Admin');
    $this->kritika = User::factory()->create(['name' => 'Kritika Shah', 'status' => true])->assignRole('Helper');
});

function tell($test, User $user, string $text, string $language = 'hinglish')
{
    return $test->actingAs($user)->postJson(route('admin.assistant.ask'), ['text' => $text, 'language' => $language]);
}

function geminiSays(array ...$parts): array
{
    return ['candidates' => [['content' => ['role' => 'model', 'parts' => $parts]]]];
}

test('common requests are understood in Hindi, Hinglish and English without a key', function (string $text, string $action, array $args = []) {
    [$name, $found] = app(BasicCommands::class)->understand($text);
    expect($name)->toBe($action)->and($found)->toBe($args);
})->with([
    ['Brief me', 'getBriefing'],
    ['Aaj kaun late aaya?', 'getAttendance'],
    ['Ek kam karo mere sath sabhi employee ki attendance check karke batao ki sab aaj present the ya nahin', 'getAttendance'],
    ['आज की अटेंडेंस चेक करके बताओ', 'getAttendance'],
    ['Pipeline kaisi chal rahi hai?', 'getPipeline'],
    ['Sabki checklist kaisi chal rahi hai?', 'getChecklist'],
    ['Kritika ka kaam dikhao, checklist', 'getChecklist', ['person' => 'Kritika Shah']],
    ['मेरी चेकलिस्ट दिखाओ', 'getChecklist', ['person' => 'me']],
    ['Kaunse project ka payment baaki hai', 'getProjects', ['state' => 'due']],
    ['Meri meetings dikhao', 'getMeetings'],
    ['mera ek personal task bana do ki mujhe Monday ko meeting leni hai', 'createTask', ['title' => 'Mujhe Monday ko meeting leni hai', 'person' => 'me', 'due_on' => '2026-12-14']],
    ['मेरा एक पर्सनल टास्क बना दो कि सोमवार को मीटिंग लेनी है', 'createTask', ['title' => 'सोमवार को मीटिंग लेनी है', 'person' => 'me', 'due_on' => '2026-12-14']],
    ['Kritika ki checklist me client follow-up add karo', 'createTask', ['title' => 'Client follow-up', 'person' => 'Kritika', 'daily' => true]],
    ['add a task to call the bank tomorrow', 'createTask', ['title' => 'Call the bank tomorrow', 'person' => 'me', 'due_on' => '2026-12-10']],
    ['add a task for Kritika to send the report', 'createTask', ['title' => 'Send the report', 'person' => 'Kritika']],
]);

test('it works without a key and replies in the chosen language', function () {
    $this->actingAs($this->boss);
    Employee::create(['code' => 'K', 'name' => 'Kritika Shah', 'joined_on' => '2026-12-01']);
    Deal::create(['title' => 'Website', 'value' => 50000]);

    tell($this, $this->boss, 'Aaj kaun late aaya?')->assertOk()->assertJsonPath('changed', false)
        ->assertJsonPath('panels.0.rows.0.name', 'Kritika Shah')->assertJsonFragment(['reply' => '1 mein se 0 log aaye hain. Abhi nahi aaye: Kritika Shah.']);
    expect(tell($this, $this->boss, 'pipeline', 'hi')->json('reply'))->toContain('डील खुली हैं')->toContain('₹50,000')
        ->and(tell($this, $this->boss, 'brief me', 'en')->json('reply'))->toContain('of 1 people are in')->toContain('no meetings')
        ->and(tell($this, $this->boss, 'xyz abc', 'en')->json('reply'))->toContain('few simple requests');

    foreach (['project', 'client', 'meeting', 'meri checklist', 'Kritika checklist'] as $text) {
        foreach (['hi', 'hinglish', 'en'] as $language) {
            expect(tell($this, $this->boss, $text, $language)->assertOk()->json('reply'))->not->toBeEmpty();
        }
    }
});

test('it creates work only for people the user may give work to', function () {
    tell($this, $this->boss, 'Kritika ki checklist me client follow-up add karo')->assertOk()->assertJsonPath('changed', true);
    expect(ChecklistItem::sole()->only('user_id', 'title', 'created_by'))->toBe(['user_id' => $this->kritika->id, 'title' => 'Client follow-up', 'created_by' => $this->boss->id]);

    tell($this, $this->kritika, 'Boss ki checklist me chai add karo')->assertJsonPath('changed', false)->assertJsonPath('reply', 'Aapke paas iski permission nahi hai.');
    tell($this, $this->kritika, 'attendance')->assertJsonPath('reply', 'Aapke paas iski permission nahi hai.')->assertJsonPath('panels', []);
    tell($this, $this->kritika, 'pipeline')->assertJsonPath('reply', 'Aapke paas iski permission nahi hai.');
    tell($this, $this->kritika, 'task bana do ki report bhejni hai')->assertJsonPath('changed', true);
    expect(ChecklistItem::count())->toBe(1)->and(Task::sole()->user_id)->toBe($this->kritika->id);

    Role::findByName('Helper')->revokePermissionTo('assistant:use');
    tell($this, $this->kritika->fresh(), 'brief me')->assertForbidden();
});

test('with a key, the model picks the action and its own turn goes back unchanged', function () {
    config(['services.gemini.api_key' => 'secret-key']);
    Http::fakeSequence('generativelanguage.googleapis.com/*')
        ->push(geminiSays(['functionCall' => ['name' => 'getMeetings', 'args' => (object) []], 'thoughtSignature' => 'sig']))
        ->push(geminiSays(['functionCall' => ['name' => 'createTask', 'args' => ['title' => 'Meeting lena', 'due_on' => '2026-12-14', 'person' => '']]]))
        ->push(geminiSays(['text' => 'Task set kar diya hai.']))
        ->push(geminiSays(['text' => 'Theek hai.']));

    tell($this, $this->boss, 'monday ko meeting ka task')->assertOk()->assertJsonPath('reply', 'Task set kar diya hai.')->assertJsonPath('changed', true);
    expect(Task::sole()->only('title', 'due_on', 'user_id'))->toBe(['title' => 'Meeting lena', 'due_on' => '2026-12-14', 'user_id' => $this->boss->id]);

    $sent = Http::recorded()->map(fn ($pair): Request => $pair[0]);
    expect($sent[0]->url())->not->toContain('secret-key')->and($sent[0]->hasHeader('x-goog-api-key', 'secret-key'))->toBeTrue()
        ->and($sent[1]->body())->toContain('"args":{}')->toContain('"thoughtSignature":"sig"');

    tell($this, $this->boss, 'dhanyavaad')->assertJsonPath('reply', 'Theek hai.');
    expect(Http::recorded()->last()[0]->body())->toContain('monday ko meeting ka task');
});

test('the model cannot go past the permissions of the user', function () {
    config(['services.gemini.api_key' => 'secret-key']);
    Deal::create(['title' => 'Hidden deal', 'value' => 50000]);
    Http::fakeSequence('generativelanguage.googleapis.com/*')
        ->push(geminiSays(
            ['functionCall' => ['name' => 'getPipeline', 'args' => (object) []]],
            ['functionCall' => ['name' => 'person', 'args' => ['name' => 'Boss Rao']]],
            ['functionCall' => ['name' => 'createTask', 'args' => ['title' => 'x', 'person' => 'everyone']]],
        ))
        ->push(geminiSays(['text' => 'Permission nahi hai.']));

    tell($this, $this->kritika, 'sab dikhao')->assertOk()->assertJsonPath('panels', [])->assertJsonPath('changed', false);
    $first = Http::recorded()[0][0];
    $tools = collect($first['tools'][0]['functionDeclarations'])->pluck('name');
    expect($tools)->not->toContain('getPipeline')->not->toContain('getAttendance')->toContain('createTask')
        ->and(Http::recorded()[1][0]->body())->not->toContain('Hidden deal')
        ->and(Task::count())->toBe(0);
});

test('when the model fails it falls back, and never does the same thing twice', function () {
    config(['services.gemini.api_key' => 'secret-key']);
    Http::fakeSequence('generativelanguage.googleapis.com/*')
        ->push([], 500)
        ->push(geminiSays(['functionCall' => ['name' => 'createTask', 'args' => ['title' => 'Report bhejna']]]))
        ->push([], 500);

    expect(tell($this, $this->boss, 'pipeline')->assertOk()->json('reply'))->toContain('deal open hain');
    expect(tell($this, $this->boss, 'task bana do ki report bhejna')->assertOk()->json('reply'))->toContain('Report bhejna');
    expect(Task::count())->toBe(1);
});

test('meetings are arranged with known people at a future time only', function () {
    $actions = app(App\Services\Work\Assistant\Actions::class);
    $this->actingAs($this->boss);
    $meeting = ['title' => 'Review', 'people' => ['Kritika'], 'starts_at' => '2026-12-10 15:00'];

    expect($actions->run($this->boss, 'createMeeting', [...$meeting, 'people' => ['Nobody']])['data']['error'])->toContain('nobody called Nobody')
        ->and($actions->run($this->boss, 'createMeeting', [...$meeting, 'starts_at' => '2026-12-01 15:00'])['data'])->toHaveKey('error')
        ->and($actions->run($this->boss, 'createMeeting', $meeting)['data'])->toHaveKey('arranged', 'Review');
    expect(App\Models\Call::sole()->scheduled_at->format('Y-m-d H:i'))->toBe('2026-12-10 15:00')
        ->and($this->kritika->notifications()->count())->toBe(1);
});

test('people tick off their own work by name', function () {
    $this->actingAs($this->boss);
    $actions = app(App\Services\Work\Assistant\Actions::class);
    Task::create(['user_id' => $this->boss->id, 'title' => 'Call the bank']);
    Task::create(['user_id' => $this->kritika->id, 'title' => 'Send the report']);

    expect($actions->run($this->boss, 'completeTask', ['title' => 'report'])['data'])->toHaveKey('error')
        ->and($actions->run($this->boss, 'completeTask', ['title' => 'bank'])['data'])->toBe(['completed' => 'Call the bank'])
        ->and(Task::whereNotNull('completed_at')->count())->toBe(1);
});

test('natural voices need an OpenAI key', function () {
    $say = fn () => $this->actingAs($this->boss)->postJson(route('admin.assistant.speak'), ['text' => 'Namaste', 'voice' => 'fable']);
    $say()->assertNotFound();

    config(['services.openai.api_key' => 'voice-key']);
    Http::fakeSequence('api.openai.com/*')->push('mp3-bytes')->push([], 500);
    $say()->assertOk()->assertHeader('Content-Type', 'audio/mpeg')->assertContent('mp3-bytes');
    $say()->assertStatus(502);
});

test('it does what a user can do: clients, deals, projects, payments', function () {
    $do = fn (string $name, array $args) => app(App\Services\Work\Assistant\Actions::class)->run($this->boss, $name, $args)['data'];
    $this->actingAs($this->boss);

    tell($this, $this->boss, 'client Lotus Jewellers add karo')->assertJsonPath('changed', true);
    expect($do('createClient', ['name' => 'Lotus Jewellers']))->toHaveKey('error');

    tell($this, $this->boss, 'deal Website 2.5 lakh ki add karo')->assertJsonPath('reply', 'Deal add kar di hai: Website, ₹2,50,000.');
    expect(Deal::sole()->only('title', 'value', 'stage', 'owner_id'))->toBe(['title' => 'Website', 'value' => 250000.0, 'stage' => 'lead', 'owner_id' => $this->boss->id]);
    tell($this, $this->boss, 'Website deal ko won karo')->assertJsonPath('reply', 'Website ab Won mein hai.');
    expect(Deal::sole()->closed_at)->not->toBeNull()
        ->and($do('updateDeal', ['deal' => 'Website']))->toHaveKey('error')
        ->and($do('updateDeal', ['deal' => 'Nothing', 'stage' => 'won']))->toHaveKey('error');

    expect($do('createProject', ['name' => 'Site', 'client' => 'Unknown']))->toHaveKey('error')
        ->and($do('createProject', ['name' => 'Site', 'client' => 'lotus', 'value' => 1000]))->toMatchArray(['project' => 'Site', 'state' => 'In progress'])
        ->and($do('updateProject', ['project' => 'Site', 'received' => 400]))->toMatchArray(['paid' => 400.0])
        ->and($do('updateProject', ['project' => 'Site', 'received' => 700])['error'])->toContain('₹600')
        ->and($do('updateProject', ['project' => 'Site', 'received' => 600, 'delivered' => true]))->toMatchArray(['paid' => 1000.0, 'state' => 'Completed']);
});

test('it checks people in and out and asks for leave, only for themselves', function () {
    tell($this, $this->kritika, 'Mera check in karo')->assertJsonPath('changed', false);

    $this->actingAs($this->boss);
    $employee = new Employee(['code' => 'K', 'name' => 'Kritika Shah', 'joined_on' => '2026-12-01']);
    $employee->user_id = $this->kritika->id;
    $employee->save();
    App\Models\Hr\LeaveType::create(['name' => 'Casual', 'days_per_year' => 5, 'is_paid' => true]);

    tell($this, $this->kritika, 'Mera check in karo')->assertJsonPath('changed', true)->assertJsonPath('reply', 'Aapka check in 11:00 am par ho gaya hai.');
    tell($this, $this->kritika, 'check in')->assertJsonPath('changed', false);
    $this->travel(8)->hours();
    tell($this, $this->kritika, 'check out karo')->assertJsonPath('changed', true);
    expect(App\Models\Hr\Attendance::withoutGlobalScopes()->sole()->worked_minutes)->toBe(480);

    $ask = fn (array $args) => app(App\Services\Work\Assistant\Actions::class)->run($this->kritika, 'requestLeave', ['starts_on' => '2026-12-14', 'reason' => 'Family', ...$args])['data'];
    expect($ask(['type' => 'Sick'])['error'])->toContain('Casual')->and($ask(['type' => 'casual']))->toMatchArray(['leave' => 'Casual', 'days' => 1.0]);
});

test('it opens only pages the user has, and the user form instead of making logins itself', function () {
    tell($this, $this->boss, 'पाइपलाइन खोलो')->assertJsonPath('url', route('admin.pipeline.index'));
    tell($this, $this->boss, 'add a new user')->assertJsonPath('url', route('admin.users.create'))->assertJsonPath('changed', false);
    tell($this, $this->kritika, 'pipeline kholo')->assertJsonPath('url', null);
    tell($this, $this->kritika, 'add a new user')->assertJsonPath('url', null);

    foreach (['client X add karo', 'deal X add karo', 'X deal ko won karo'] as $text) {
        tell($this, $this->kritika, $text)->assertJsonPath('changed', false)->assertJsonPath('reply', 'Aapke paas iski permission nahi hai.');
    }
});

test('commands without a key do not take questions for orders', function (string $text, string $action, array $args = []) {
    expect(app(BasicCommands::class)->understand($text))->toBe([$action, $args]);
})->with([
    ['क्लाइंट लोटस ज्वेलर्स जोड़ दो', 'createClient', ['name' => 'लोटस ज्वेलर्स']],
    ['add deal Website for 50,000', 'createDeal', ['title' => 'Website', 'value' => 50000.0]],
    ['move Website to proposal', 'updateDeal', ['deal' => 'Website', 'stage' => 'proposal']],
    ['call the bank ho gaya', 'completeTask', ['title' => 'call the bank']],
    ['aaj kaun check in late hua', 'getAttendance'],
    ['clients dikhao', 'getClients'],
    ['kaunsi deal won hui', 'getPipeline'],
]);

test('the number of queries does not grow with the number of people', function () {
    $people = User::factory()->count(30)->create(['status' => true]);
    $this->actingAs($this->boss);
    $queries = function (string $action, array $args): int {
        $actions = app(App\Services\Work\Assistant\Actions::class);
        $this->boss->can('admin_panel');
        DB::flushQueryLog();
        DB::enableQueryLog();
        expect($actions->run($this->boss, $action, $args)['data'])->not->toHaveKey('error');
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $meeting = fn (int $count) => ['title' => 'Review', 'people' => $people->take($count)->pluck('name')->all(), 'starts_at' => '2026-12-10 15:00'];

    expect($queries('createMeeting', $meeting(7)))->toBe($queries('createMeeting', $meeting(1)))
        ->and($queries('createTask', ['title' => 'x', 'person' => 'everyone']))->toBeLessThan(10)
        ->and(Task::count())->toBe(32)
        ->and($people[0]->notifications()->count())->toBe(3);
});
