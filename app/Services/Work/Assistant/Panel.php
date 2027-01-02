<?php

namespace App\Services\Work\Assistant;

use App\Models\User;
use App\Services\Hr\HrException;
use App\Support\HtmlText;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Lets the assistant use every page and form of the panel as the signed-in person, without code for each one.
 *
 * The list comes from the routes, so a new module is known as soon as it exists. Each request goes through the
 * page's own permission checks, validation and logging. Anything that changes data waits until the person agrees.
 */
class Panel
{
    public const TOOLS = ['describe', 'readPage', 'submitForm'];

    /** Never used by the assistant: signing in, acting as others, live calls, files, and settings that hold keys or can lock people out. */
    private const OFF_LIMITS = [
        'admin.auth.*', 'admin.assistant.*', 'admin.calls.*', 'admin.server.*', 'admin.users.login*', 'admin.upload-file',
        'admin.settings.login', 'admin.settings.chatbot', 'admin.settings.update-chatbot.settings', 'admin.office.*', 'admin.preferences.theme',
    ];

    /** Can be read, but are changed only by hand: they decide who may do what. */
    private const READ_ONLY = ['admin.roles.*', 'admin.permissions.*'];

    private const MAX_WAITING = 10;

    private const MAX_TEXT = 12000;

    private const SCAN_ROWS = 1000;

    /** @var array<array> A form (name, params, fields) or an action (action, args), each with a title and details to show */
    public array $waiting = [];

    public function __construct(protected Router $router) {}

    /**
     * Every page and form this person may use, one on each line.
     */
    public function catalogue(User $user): string
    {
        return collect($this->router->getRoutes()->getRoutesByName())
            ->filter(fn (Route $route, string $name): bool => $this->allowed($user, $route, $name))
            ->map(fn (Route $route, string $name): string => Str::after($name, 'admin.').' '.($this->isPage($route) ? 'page' : 'form').' '.$route->uri())
            ->implode("\n");
    }

    public function declarations(): array
    {
        $text = fn (string $description): array => ['type' => 'string', 'description' => $description];
        $params = $text('JSON object with the values in {braces} of its address, such as {"customer": 5}');

        return [
            ['name' => 'describe', 'description' => 'The code behind a page or form: which fields it takes, its rules and filters. Use it before submitForm, and to explain how the system works', 'parameters' => [
                'type' => 'object', 'properties' => ['name' => $text('Name from the list')], 'required' => ['name'],
            ]],
            ['name' => 'readPage', 'description' => 'Read a page: lists with their ids, one record, a report, or the choices in a form', 'parameters' => [
                'type' => 'object', 'properties' => [
                    'name' => $text('Name from the list'), 'params' => $params,
                    'query' => $text('JSON object with filters for the address, as the page defines them'),
                    'search' => $text('Return only rows of a list containing this text'),
                ], 'required' => ['name'],
            ]],
            ['name' => 'submitForm', 'description' => 'Add, change or delete something with a form. Nothing happens until the user agrees on screen. Call it once for each change', 'parameters' => [
                'type' => 'object', 'properties' => ['name' => $text('Name from the list'), 'params' => $params, 'record' => $text('Needed with params: the name of the record the user means, to check that the id is right'), 'fields' => $text('JSON object with the fields of the form')], 'required' => ['name'],
            ]],
        ];
    }

    /**
     * @return array{data: array, panel: null}
     */
    public function run(User $user, string $tool, array $args): array
    {
        try {
            $name = 'admin.'.Str::after(trim((string) ($args['name'] ?? '')), 'admin.');
            $route = $this->router->getRoutes()->getByName($name);

            if (! $route || ! $this->allowed($user, $route, $name)) {
                throw new NotUnderstood('This is not in the list, or the user may not use it.');
            }

            $data = match ($tool) {
                'describe' => ['code' => $this->source($route)],
                'readPage' => $this->read($route, $name, $this->json($args, 'params'), $this->json($args, 'query'), trim((string) ($args['search'] ?? ''))),
                'submitForm' => $this->prepare($route, $name, $this->json($args, 'params'), $this->json($args, 'fields'), trim((string) ($args['record'] ?? ''))),
            };
        } catch (NotUnderstood $e) {
            $data = ['error' => $e->getMessage()];
        }

        return ['data' => $data, 'panel' => null];
    }

    /**
     * Does one change the person has agreed to. Permission is checked again, by the form itself as well.
     *
     * @param  array{name: string, params: array, fields: array, title: string}  $change
     */
    public function perform(User $user, array $change): array
    {
        $route = $this->router->getRoutes()->getByName($change['name']);

        if (! $route || $this->isPage($route) || ! $this->allowed($user, $route, $change['name'])) {
            return ['error' => 'You do not have permission for this.', 'reason' => 'permission'];
        }

        try {
            $response = $this->send($route, $change['name'], $change['params'], $change['fields']);
        } catch (NotUnderstood $e) {
            return ['error' => $e->getMessage()];
        }

        // Forms report through the session or JSON, as they do in the browser
        $toast = session()->pull('toast');
        $errors = session()->pull('errors');
        $json = json_decode((string) $response->getContent(), true);
        $json = is_array($json) ? $json : [];
        $toast = $json['toast'] ?? $toast;
        $message = $json['message'] ?? (is_array($toast) ? ($toast['message'] ?? null) : $toast);

        if ($errors?->any()) {
            return ['error' => implode(' ', $errors->all())];
        }
        if (($json['success'] ?? true) === false || (is_array($toast) && in_array($toast['type'] ?? '', ['error', 'warning'], true))) {
            return ['error' => $message ?: 'It was not accepted.'];
        }

        return array_filter(['done' => $change['title'], 'message' => $message, 'id' => Arr::get($json, 'data.id')]);
    }

    /**
     * Keeps one of the assistant's own actions until the person agrees, like a form.
     */
    public function hold(string $action, array $args): array
    {
        if (count($this->waiting) >= self::MAX_WAITING) {
            return ['data' => ['error' => 'That is enough for one time. Ask the user to agree to these first.'], 'panel' => null];
        }

        $details = [];
        foreach ($args as $key => $value) {
            $details[Str::headline((string) $key)] = is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        $title = Str::ucfirst(Str::lower(Str::headline($action)));
        $this->waiting[] = ['action' => $action, 'args' => $args, 'title' => $title, 'details' => $details, 'secrets' => []];

        return ['data' => ['waiting_for_user' => $title, 'details' => $details], 'panel' => null];
    }

    private function allowed(User $user, Route $route, string $name): bool
    {
        if (! Str::startsWith($name, 'admin.') || Str::is(self::OFF_LIMITS, $name) || ! str_contains($route->getActionName(), '@')) {
            return false;
        }

        if (! $this->isPage($route) && (Str::is(self::READ_ONLY, $name) || $this->isSecret($route))) {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && Str::startsWith($middleware, [PermissionMiddleware::class.':', 'permission:'])) {
                $permissions = explode('|', Str::before(Str::after($middleware, ':'), ','));

                if (! $user->canAny($permissions)) {
                    return false;
                }
            }
        }

        return true;
    }

    /** An address that also takes changes counts as a form, because reading it could change something. */
    private function isPage(Route $route): bool
    {
        return ! array_diff($route->methods(), ['GET', 'HEAD']);
    }

    /**
     * Passwords and keys must not pass through an AI service. When adding a record the person types them on screen;
     * any other form with them is filled in by hand.
     */
    private function isSecret(Route $route): bool
    {
        return preg_match('/password|api_key|secret/i', $this->source($route))
            && (! Str::endsWith((string) $route->getName(), '.store') || ! $this->secretFields($route));
    }

    /** @return array<string> Names of the password fields in the rules of a form */
    private function secretFields(Route $route): array
    {
        preg_match_all("/'(\\w*(?:password|api_key|secret)\\w*)'(?:\\s*=>|\\]\\s*=)/i", $this->source($route), $found);

        return array_values(array_unique($found[1]));
    }

    private function json(array $args, string $key): array
    {
        $value = $args[$key] ?? [];
        $value = is_string($value) ? ($value === '' ? [] : json_decode($value, true)) : $value;

        return is_array($value) ? $value : throw new NotUnderstood("\"$key\" must be a JSON object.");
    }

    /**
     * The code of the action, of the rules it uses, and of the class's own methods it calls.
     */
    private function source(Route $route): string
    {
        static $cache = [];

        return $cache[$route->getActionName()] ??= (function () use ($route): string {
            $class = new ReflectionClass($route->getControllerClass());

            if (! $class->hasMethod($route->getActionMethod())) {
                return '';
            }

            $method = $class->getMethod($route->getActionMethod());
            $code = $this->lines($method);
            preg_match_all('/\$this->(\w+)\(/', $code, $calls);

            foreach (array_unique($calls[1]) as $name) {
                if ($name !== $method->name && $class->hasMethod($name) && $class->getMethod($name)->class === $class->name) {
                    $code .= "\n".$this->lines($class->getMethod($name));
                }
            }

            foreach ($method->getParameters() as $parameter) {
                $type = $parameter->getType();
                if ($type instanceof ReflectionNamedType && is_subclass_of($type->getName(), FormRequest::class) && method_exists($type->getName(), 'rules')) {
                    $code .= "\n".$this->lines(new ReflectionMethod($type->getName(), 'rules'));
                }
            }

            return Str::limit($code, 9000);
        })();
    }

    private function lines(ReflectionMethod $method): string
    {
        $lines = array_slice(file($method->getFileName()), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1);

        return implode('', $lines);
    }

    private function read(Route $route, string $name, array $params, array $query, string $search): array
    {
        if (! $this->isPage($route)) {
            throw new NotUnderstood('This is a form. Use submitForm.');
        }

        // Lists made with DataTables send their rows separately
        $isTable = str_contains($this->source($route), 'ajax()');
        $response = $this->send($route, $name, $params, $isTable ? ['draw' => 1, 'start' => 0, 'length' => $search !== '' ? self::SCAN_ROWS : 25, ...$query] : $query, $isTable);

        if ($response->isRedirection()) {
            return ['error' => 'This page sends the user somewhere else: '.$response->headers->get('Location')];
        }

        $json = json_decode((string) $response->getContent(), true);

        if (! is_array($json)) {
            $text = HtmlText::from((string) $response->getContent());

            if ($search !== '') {
                $text = collect(explode("\n", $text))->filter(fn (string $line): bool => Str::contains($line, $search, ignoreCase: true))->implode("\n") ?: 'Nothing on this page contains that text.';
            }

            return ['text' => Str::limit($text, self::MAX_TEXT)];
        }

        $rows = $json['data'] ?? $json;

        if (! is_array($rows) || ! array_is_list($rows)) {
            return ['data' => Str::limit(json_encode($this->plain($json), JSON_UNESCAPED_UNICODE), self::MAX_TEXT)];
        }

        $rows = collect($rows)->map(fn ($row) => is_array($row) ? $this->plain($row) : $row)
            ->when($search !== '', fn ($rows) => $rows->filter(fn ($row): bool => Str::contains(json_encode($row, JSON_UNESCAPED_UNICODE), $search, ignoreCase: true)))->values();
        $total = $json['recordsFiltered'] ?? count($rows);

        return array_filter([
            'total' => $total,
            'found' => $search !== '' ? $rows->count() : null,
            'note' => $search !== '' && $total > self::SCAN_ROWS ? 'Only the first '.self::SCAN_ROWS.' rows were searched.' : null,
            'rows' => Str::limit(json_encode($rows->take(25)->all(), JSON_UNESCAPED_UNICODE), self::MAX_TEXT),
        ], fn ($value): bool => $value !== null);
    }

    /** Without the buttons and markup that lists put in their cells. */
    private function plain(array $row): array
    {
        $plain = [];

        foreach ($row as $key => $value) {
            if (is_array($value)) {
                $plain[$key] = $this->plain($value);
            } elseif ($value !== null && $value !== '' && ! preg_match('/password|token|secret/i', (string) $key)) {
                $plain[$key] = is_string($value) ? Str::limit(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($value)))), 300) : $value;
            }
        }

        return $plain;
    }

    private function prepare(Route $route, string $name, array $params, array $fields, string $record): array
    {
        if ($this->isPage($route)) {
            throw new NotUnderstood('This is a page. Use readPage.');
        }
        if (count($this->waiting) >= self::MAX_WAITING) {
            throw new NotUnderstood('That is enough for one time. Ask the user to agree to these first.');
        }

        $this->address($name, $params);
        $secrets = Str::endsWith($name, '.store') ? $this->secretFields($route) : [];
        $fields = Arr::except($fields, ['_token', '_method', ...$secrets]);

        // Written here from what will really be sent, never by the model
        $action = Str::headline(Str::afterLast($name, '.'));
        $subject = Str::headline(Str::singular(Str::afterLast(Str::beforeLast(Str::after($name, 'admin.'), '.'), '.')));
        $details = [];
        $labels = [];
        foreach ($params as $key => $value) {
            $label = $this->nameOf($route, (string) $key, $value);
            $details[Str::headline($key)] = $label ? "$label ($value)" : (string) $value;
            $labels[] = $label;
        }
        $this->checkRecord(array_filter($labels), $record);

        foreach ($fields as $key => $value) {
            $details[Str::headline((string) $key)] = is_scalar($value) || $value === null ? (string) (is_bool($value) ? ($value ? 'Yes' : 'No') : $value) : json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        $title = match ($action) {
            'Store' => "Add: $subject", 'Update' => "Change: $subject", 'Destroy' => "Delete: $subject", default => "$subject: $action"
        };
        $this->waiting[] = compact('name', 'params', 'fields', 'title', 'details', 'secrets');

        return ['waiting_for_user' => $title, 'details' => $details, ...($secrets ? ['user_types_on_screen' => $secrets] : [])];
    }

    /**
     * The model sometimes guesses an id, so the name it has in mind must be the name the record really has.
     */
    private function checkRecord(array $labels, string $record): void
    {
        if (! $labels) {
            return;
        }

        $isSame = $record !== '' && collect($labels)->contains(fn (string $label): bool => Str::contains($label, $record, ignoreCase: true) || Str::contains($record, $label, ignoreCase: true));

        if (! $isSame) {
            throw new NotUnderstood('Nothing was prepared. This id belongs to "'.implode(', ', $labels).'"'.($record === '' ? ', and "record" is missing.' : ", not \"$record\".").' Find the right id with readPage. Never guess an id.');
        }
    }

    /** The name of the record an id stands for, if it has one. */
    private function nameOf(Route $route, string $key, mixed $value): ?string
    {
        foreach ($route->signatureParameters(UrlRoutable::class) as $parameter) {
            if (in_array($parameter->name, [$key, Str::camel($key)], true)) {
                $model = app($parameter->getType()->getName())->resolveRouteBinding($value)
                    ?? throw new NotUnderstood("There is no $key $value.");

                return $model->name ?? $model->title ?? $model->getAttribute('full_name') ?? $model->getAttribute('first_name');
            }
        }

        return null;
    }

    private function address(string $name, array $params, array $query = []): string
    {
        $unknown = array_diff(array_keys($params), $this->router->getRoutes()->getByName($name)->parameterNames());

        if ($unknown) {
            throw new NotUnderstood('Unknown params: '.implode(', ', $unknown).'.');
        }

        try {
            return route($name, [...$params, ...$query]);
        } catch (UrlGenerationException) {
            throw new NotUnderstood('Params needed: '.implode(', ', $this->router->getRoutes()->getByName($name)->parameterNames()).'.');
        }
    }

    /**
     * Sends a request inside this one, as the same person and in the same session.
     */
    private function send(Route $route, string $name, array $params, array $input, bool $ajax = false): Response
    {
        $isPage = $this->isPage($route);
        $method = $isPage ? 'GET' : Arr::first($route->methods(), fn (string $m): bool => ! in_array($m, ['GET', 'HEAD'], true));
        $outer = request();
        $action = $route->getAction();
        $request = Request::create($this->address($name, $params), $method, $input, [], [], ['REMOTE_ADDR' => $outer->ip(), 'HTTP_USER_AGENT' => (string) $outer->userAgent()]);
        $request->setLaravelSession($outer->session());
        $request->setUserResolver($outer->getUserResolver());

        if ($ajax || ! $isPage) {
            $request->headers->set('X-Requested-With', 'XMLHttpRequest');
            $request->headers->set('Accept', 'application/json');
        }

        // This request already started the session and checked the CSRF token
        $route->withoutMiddleware([StartSession::class, EncryptCookies::class, AddQueuedCookiesToResponse::class, ValidateCsrfToken::class]);

        try {
            $this->bind($request);

            return $this->checked($this->router->dispatch($request));
        } catch (NotUnderstood $e) {
            throw $e;
        } catch (ValidationException $e) {
            throw new NotUnderstood('Not accepted: '.implode(' ', $e->validator->errors()->all()));
        } catch (HrException $e) {
            throw new NotUnderstood($e->getMessage());
        } catch (ModelNotFoundException) {
            throw new NotUnderstood('It was not found.');
        } catch (AuthorizationException) {
            throw new NotUnderstood('The user does not have permission for this.');
        } catch (HttpExceptionInterface $e) {
            throw new NotUnderstood(match ($e->getStatusCode()) { 403 => 'The user does not have permission for this.', 404 => 'It was not found.', default => $e->getMessage() ?: 'It was refused.' });
        } catch (Throwable $e) {
            report($e);
            throw new NotUnderstood('That page has a problem and could not be used.');
        } finally {
            $route->setAction($action);
            $this->bind($outer);
        }
    }

    private function bind(Request $request): void
    {
        app()->instance('request', $request);
        Facade::clearResolvedInstance('request');
    }

    /** The router turns most exceptions into pages itself. */
    private function checked(Response $response): Response
    {
        if ($response->getStatusCode() < 400) {
            return $response;
        }

        $json = json_decode((string) $response->getContent(), true) ?: [];
        $errors = isset($json['errors']) ? implode(' ', Arr::flatten((array) $json['errors'])) : '';

        throw new NotUnderstood(match ($response->getStatusCode()) {
            403 => 'The user does not have permission for this.',
            404 => 'It was not found.',
            422 => 'Not accepted: '.($errors ?: ($json['message'] ?? '')),
            default => 'That page has a problem and could not be used.',
        });
    }
}
