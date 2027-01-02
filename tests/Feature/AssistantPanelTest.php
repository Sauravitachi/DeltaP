<?php

use App\Models\Customer;
use App\Models\State;
use App\Models\User;
use App\Models\Work\Client;
use App\Services\Work\Assistant\Panel;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.gemini.api_key' => 'secret-key']);
    Http::preventStrayRequests();
    $this->seed(RolePermissionSeeder::class);
    Role::create(['name' => 'Helper'])->givePermissionTo('admin_panel', 'assistant:use', 'customer:list');
    $this->boss = User::factory()->create(['name' => 'Boss Rao', 'status' => true])->assignRole('Super Admin');
    $this->helper = User::factory()->create(['name' => 'Kritika Shah', 'status' => true])->assignRole('Helper');
});

/** Each item is one answer of the model: text, or [tool, arguments]. */
function model(array ...$turns): void
{
    $sequence = Http::fakeSequence('generativelanguage.googleapis.com/*');
    foreach ($turns as $turn) {
        $parts = array_map(fn ($part) => is_string($part) ? ['text' => $part] : ['functionCall' => ['name' => $part[0], 'args' => (object) $part[1]]], $turn);
        $sequence->push(['candidates' => [['content' => ['role' => 'model', 'parts' => $parts]]]]);
    }
}

function say($test, User $user, string $text, array $extra = [])
{
    return $test->actingAs($user)->postJson(route('admin.assistant.ask'), ['text' => $text, 'language' => 'en', ...$extra]);
}

/** What the tools returned to the model in its n-th request. */
function toolResult(int $request): array
{
    return collect(Http::recorded()[$request][0]['contents'])->last()['parts'][0]['functionResponse']['response']['result'];
}

test('it finds a record, prepares the change, and makes it only after a yes', function () {
    $customer = Customer::create(['first_name' => 'Ravi', 'last_name' => 'Kumar', 'email' => 'ravi@example.com', 'country_code' => 'in', 'phone_number' => '9876543210']);
    Customer::create(['first_name' => 'Asha', 'last_name' => 'Verma', 'country_code' => 'in', 'phone_number' => '9876543211']);
    model(
        [['readPage', ['name' => 'customers.index', 'search' => 'ravi']]],
        [['submitForm', ['name' => 'customers.destroy', 'params' => json_encode(['customer' => $customer->id]), 'record' => 'Ravi']]],
        ['Shall I delete Ravi Kumar?'],
        ['Ravi Kumar is deleted.'],
    );

    say($this, $this->boss, 'delete the customer Ravi')->assertOk()->assertJsonPath('changed', false)
        ->assertJsonPath('waiting', [['title' => 'Delete: Customer', 'details' => ['Customer' => "Ravi Kumar ($customer->id)"], 'secrets' => []]]);
    expect(toolResult(1))->toMatchArray(['found' => 1])->and(toolResult(1)['rows'])->toContain('Ravi Kumar')->not->toContain('Asha')
        ->and(Customer::count())->toBe(2);

    say($this, $this->boss, 'Haan, kar do')->assertOk()->assertJsonPath('changed', true)->assertJsonPath('reply', 'Ravi Kumar is deleted.');
    expect(Customer::pluck('first_name')->all())->toBe(['Asha']);
    $this->assertAuthenticatedAs($this->boss);
});

test('a change is dropped by a no, by any other message, after ten minutes, and for a new conversation', function (string $text, int $minutes, array $extra) {
    $client = Client::create(['name' => 'Lotus']);
    model([['submitForm', ['name' => 'clients.destroy', 'params' => "{\"client\": $client->id}", 'record' => 'Lotus']]], ['Shall I?'], ['Something else.'], ['Nothing is waiting.']);
    say($this, $this->boss, 'delete Lotus')->assertJsonCount(1, 'waiting');

    $this->travel($minutes)->minutes();
    say($this, $this->boss, $text, $extra)->assertOk()->assertJsonPath('changed', false);
    say($this, $this->boss, 'yes')->assertOk();
    expect(Client::count())->toBe(1);
})->with([['no', 0, []], ['yes but show me the pipeline first', 0, []], ['yes', 11, []], ['yes', 0, ['fresh' => true]]]);

test('after reading a page even its own actions wait for a yes', function () {
    model([['readPage', ['name' => 'chat-sessions.index']]], [['createClient', ['name' => 'Sneaky']]], ['Shall I?'], ['Added.']);
    say($this, $this->boss, 'read the website chats')->assertJsonPath('changed', false)->assertJsonPath('waiting.0.title', 'Create client');
    expect(Client::count())->toBe(0);
    say($this, $this->boss, 'yes')->assertJsonPath('changed', true);
    expect(Client::sole()->name)->toBe('Sneaky');
});

test('a guessed id is refused before anything is prepared', function () {
    $wrong = Client::create(['name' => 'Green Leaf']);
    $this->actingAs($this->boss);
    $panel = app(Panel::class);
    foreach (['Blue Kite', ''] as $record) {
        expect($panel->run($this->boss, 'submitForm', ['name' => 'clients.destroy', 'params' => "{\"client\": $wrong->id}", 'record' => $record])['data']['error'])->toContain('Green Leaf');
    }
    expect($panel->waiting)->toBe([])
        ->and($panel->run($this->boss, 'submitForm', ['name' => 'clients.destroy', 'params' => "{\"client\": $wrong->id}", 'record' => 'green leaf'])['data'])->toHaveKey('waiting_for_user');
});

test('it adds a user, whose password is typed on screen and never reaches the AI', function () {
    Illuminate\Support\Facades\Storage::fake('public');
    $role = Role::findByName('Helper');
    $boss = Role::findByName('Super Admin');
    $boss->forceFill(['user_creatable_roles' => json_encode([$role->id])])->save();
    $fields = ['name' => 'Kunal', 'username' => 'kunal', 'email' => 'kunal@example.com', 'phone_number' => '9999999999', 'role' => 'Helper', 'password' => 'made-up-by-ai'];
    model([['submitForm', ['name' => 'users.store', 'fields' => json_encode($fields)]]], ['Type a password.'], ['Kunal is added.']);

    say($this, $this->boss, 'add the user Kunal')->assertJsonPath('waiting.0.secrets', ['password', 'confirm_password'])->assertDontSee('made-up-by-ai');
    say($this, $this->boss, 'yes')->assertJsonPath('changed', false)->assertJsonCount(1, 'waiting');
    expect(User::where('username', 'kunal')->exists())->toBeFalse();

    say($this, $this->boss, 'yes', ['secrets' => [['password' => 'typed-pass-1', 'confirm_password' => 'typed-pass-1', 'role' => 'Super Admin']]])->assertJsonPath('changed', true);
    $kunal = User::firstWhere('username', 'kunal');
    expect(Illuminate\Support\Facades\Hash::check('typed-pass-1', $kunal->password))->toBeTrue()
        ->and($kunal->getRoleNames()->all())->toBe(['Helper'])
        ->and(json_encode([Http::recorded()->map(fn ($r) => $r[0]->body()), session()->all()]))->not->toContain('typed-pass-1');
});

test('another person cannot agree to it', function () {
    $client = Client::create(['name' => 'Lotus']);
    model([['submitForm', ['name' => 'clients.destroy', 'params' => "{\"client\": $client->id}", 'record' => 'Lotus']]], ['Shall I?'], ['Nothing is waiting.']);
    say($this, $this->boss, 'delete Lotus');
    say($this, User::factory()->create(['status' => true])->assignRole('Super Admin'), 'yes');
    expect(Client::count())->toBe(1);
});

test('what the form refuses is reported, and the model can correct it', function () {
    model(
        [['submitForm', ['name' => 'clients.store', 'fields' => '{"name": "Lotus", "email": "not an address", "is_active": 1}']]], ['Shall I add Lotus?'],
        [['submitForm', ['name' => 'clients.store', 'fields' => '{"name": "Lotus", "email": "a@example.com", "is_active": 1}']]], ['The address was wrong. Shall I use a@example.com?'],
        ['Added.'],
    );
    say($this, $this->boss, 'add Lotus');
    say($this, $this->boss, 'yes')->assertJsonPath('changed', false)->assertJsonCount(1, 'waiting')->assertJsonPath('waiting.0.title', 'Add: Client');
    expect(collect(Http::recorded()[2][0]['contents'])->last()['parts'][0]['text'])->toContain('valid email');
    say($this, $this->boss, 'yes')->assertJsonPath('changed', true)->assertJsonPath('reply', 'Added.');
    expect(Client::sole()->email)->toBe('a@example.com');
});

test('it never goes past the permissions of the user, or near passwords and keys', function () {
    $panel = app(Panel::class);
    $this->actingAs($this->helper);
    $mine = $panel->catalogue($this->helper);
    $all = $panel->catalogue($this->boss);

    expect($mine)->toContain('customers.index page')->toContain('checklist.store form')
        ->not->toContain('customers.destroy')->not->toContain('clients.')->not->toContain('users.index')
        ->and($all)->toContain('customers.destroy form')->toContain('scams.index page')->toContain('states.store form')->toContain('roles.index page')->toContain('scams.update-remark form')->not->toContain('scams.update-remark page')
        ->not->toContain('roles.update')->not->toContain('permissions.update')->toContain('users.store form')->not->toContain('users.update')->not->toContain('change-password')
        ->not->toContain('login')->not->toContain('update-chatbot')->not->toContain('assistant.')->not->toContain('server.');

    foreach (['customers.destroy', 'auth.handle-logout', 'nothing.here'] as $name) {
        expect($panel->run($this->helper, 'submitForm', ['name' => $name])['data'])->toHaveKey('error');
    }
    expect($panel->waiting)->toBe([])
        ->and($panel->perform($this->helper, ['name' => 'admin.customers.destroy', 'params' => ['customer' => 1], 'fields' => [], 'title' => 'x']))->toHaveKey('error');
});

test('a new module is known without any change to the assistant', function () {
    Route::middleware('web')->get('admin/brand-new', [NewModule::class, 'index'])->name('admin.brand-new.index');
    Route::middleware('web')->post('admin/brand-new', [NewModule::class, 'store'])->name('admin.brand-new.store');
    Route::getRoutes()->refreshNameLookups();
    $this->actingAs($this->boss)->withSession([])->get(route('admin.checklist.index')); // starts a session
    $panel = app(Panel::class);

    expect($panel->catalogue($this->boss))->toContain('brand-new.store form')
        ->and($panel->run($this->boss, 'describe', ['name' => 'brand-new.store'])['data']['code'])->toContain("'colour' => ['required'");
});

test('every list and page can be read without an error', function () {
    State::create(['name' => 'Kerala']);
    $this->actingAs($this->boss)->get(route('admin.home'))->assertOk();
    request()->setLaravelSession(session()->driver());
    request()->setUserResolver(fn () => $this->boss);
    $panel = app(Panel::class);
    $failed = [];

    foreach (explode("\n", $panel->catalogue($this->boss)) as $line) {
        [$name, $kind, $uri] = explode(' ', $line);
        if ($kind === 'page' && ! str_contains($uri, '{')) {
            $data = $panel->run($this->boss, 'readPage', ['name' => $name])['data'];
            if (isset($data['error'])) {
                $failed[$name] = $data['error'];
            }
        }
    }

    expect($failed)->toBe([])
        ->and($panel->run($this->boss, 'readPage', ['name' => 'states.index', 'search' => 'kerala'])['data']['rows'])->toContain('Kerala')
        ->and($panel->run($this->boss, 'readPage', ['name' => 'customers.create'])['data']['text'])->toContain('first_name')->not->toContain('_token');
});

test('without a key it says so plainly', function () {
    config(['services.gemini.api_key' => null]);
    expect(say($this, $this->boss, 'change the phone number of Ravi')->assertOk()->json('reply'))->toContain('Gemini key');
});

class NewModule extends App\Foundation\Controller
{
    public function index() { return 'ok'; }

    public function store(Illuminate\Http\Request $request)
    {
        return $request->validate(['colour' => ['required', 'string']]);
    }
}
