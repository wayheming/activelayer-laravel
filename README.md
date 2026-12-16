# ActiveLayer for Laravel

Invisible spam protection for Laravel forms, powered by the [ActiveLayer](https://activelayer.com) API. No CAPTCHAs: each submission is checked on the server and blocked when it is spam.

- A validation rule for Form Requests: one line.
- A route middleware with configurable responses.
- A Blade component that collects client signals and adds a honeypot.
- A Livewire trait and a Filament form field.
- Events, and a fake for your tests.
- Fails open: if the API is slow or down, your forms keep working.

## Requirements

- PHP 8.2 or newer
- Laravel 12 or 13
- Optional: Livewire 4, Filament 5

## Installation

```bash
composer require activelayer/laravel
```

The service provider and the `ActiveLayer` facade are registered through package auto-discovery.

Add your project API key from the [ActiveLayer dashboard](https://app.activelayer.com) to `.env`:

```dotenv
ACTIVELAYER_KEY=your-api-key
```

Publish the config file if you want to change the defaults:

```bash
php artisan vendor:publish --tag=activelayer-config
```

Other publishable groups: `activelayer-views`, `activelayer-lang` and `activelayer-assets`.

## Quick start

Add the signals component inside the form:

```blade
<form method="POST" action="/contact">
    @csrf

    <input type="email" name="email">
    <input type="text" name="name">
    <textarea name="message"></textarea>

    <x-activelayer-signals />

    <button type="submit">Send</button>
</form>
```

Add the rule to the validation of that form:

```php
use ActiveLayer\Laravel\Rules\NotSpam;

$request->validate([
    'email' => ['required', 'email'],
    'message' => ['required', 'string', new NotSpam],
]);
```

That is all. Spam submissions fail validation with the message "Your submission could not be accepted. Please try again."

> **Behind a load balancer, a reverse proxy or Cloudflare?** Read [The visitor's IP address](#the-visitors-ip-address) before you go live. A wrong IP address is the most likely cause of false positives.

## Form Request

`NotSpam` reads the whole validated data set, so attach it to any one attribute. The attribute only decides where the error is shown.

```php
use ActiveLayer\Laravel\Rules\NotSpam;
use Illuminate\Foundation\Http\FormRequest;

class ContactRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'name' => ['nullable', 'string'],
            'body' => ['required', 'string', new NotSpam(
                fields: ['email' => 'email', 'name' => 'name', 'message' => 'body'],
                type: 'form',
            )],
        ];
    }
}
```

- `fields` maps the API fields (`email`, `name`, `message`) to your input names. Dot notation works (`'email' => 'contact.email'`), and a list of inputs is joined with new lines (`'message' => ['subject', 'body']`). Without `fields`, the map in `config/activelayer.php` is used.
- `type` is one of `form`, `comment`, `user_registration` or `review`.
- `context` adds extra context, for example `['form_id' => 'contact', 'form_name' => 'Contact form']`. The form ID defaults to the route name.
- `message` sets a custom error message.

The rule does not call the API when another rule has already failed, so put it on the last attribute to save requests. It runs even when its own attribute is empty.

## Route middleware

Protect a route without touching the controller:

```php
Route::post('/contact', ContactController::class)
    ->middleware('activelayer.protect:form,email=email,message=body');
```

The first parameter is the submission type. The others map an API field to an input name; join several inputs with `+` (`message=subject+body`). Without parameters, the type and field map from the config are used. You can also build the string in PHP:

```php
use ActiveLayer\Laravel\Http\Middleware\ProtectAgainstSpam;

Route::post('/reviews', ReviewController::class)
    ->middleware(ProtectAgainstSpam::using('review', ['email' => 'email', 'message' => ['title', 'body']]));
```

Requests with a safe method (`GET`, `HEAD`, `OPTIONS`) are not checked. In the controller, the verdict is available on the request:

```php
$verdict = $request->attributes->get(ProtectAgainstSpam::VERDICT_ATTRIBUTE);
$detectionId = $verdict?->detectionId();
```

### Responders

What happens to a spam submission is decided by a responder, set in `config/activelayer.php`:

| Responder | Behaviour |
| --- | --- |
| `RedirectBackResponder` (default) | Redirects back with the old input and an error under the `spam` key. Requests that expect JSON get a 422 in Laravel's validation error format. |
| `UnprocessableResponder` | Always answers with a 422. |
| `SilentAcceptResponder` | Pretends the submission was accepted, without running the route: a redirect back, or a 204 for JSON requests. |

```php
'responder' => \ActiveLayer\Laravel\Responders\SilentAcceptResponder::class,
```

Show the error in your form with `@error('spam') ... @enderror`. The key is the `error_key` config value.

For anything else, write your own responder:

```php
use ActiveLayer\Laravel\Contracts\SpamResponder;
use ActiveLayer\Laravel\Verdict;
use Closure;
use Illuminate\Http\Request;

class LogAndReject implements SpamResponder
{
    public function respond(Request $request, Closure $next, Verdict $verdict): mixed
    {
        logger()->info('Spam blocked', ['detection_id' => $verdict->detectionId()]);

        abort(422);
    }
}
```

## Client signals

`<x-activelayer-signals />` renders two hidden fields and a honeypot field. The client-signals script fills the hidden fields in the browser; the rule, the middleware, the Livewire trait and the Filament field read them and send them with the check. Real visitors never see the honeypot.

The component works without the script: the honeypot and the server-side data still protect the form.

### The script

The script is built from [`@activelayer/signals`](https://github.com/wayheming/activelayer-js) and is vendored into this package as `resources/dist/signals.js`. Publish it to `public/vendor/activelayer`:

```bash
php artisan vendor:publish --tag=activelayer-assets
```

The component adds the `<script>` tag once per page as soon as the published file exists. To load the script from another URL, set `ACTIVELAYER_SIGNALS_SCRIPT_URL`. Republish with `--force` after you update the package.

> The built script is not part of this package yet. Until it is, the component renders the fields without a script tag.

To put the script tag in your layout instead, turn it off on the component and use the directive:

```blade
<x-activelayer-signals :script="false" />

@activelayerSignalsScript
```

### Forms without the component

A form that does not render the component is still checked; it only sends no signals. If every protected form renders the component, set `signals.required` to `true` in the config so that missing fields are reported to the API.

The signal fields are named `activelayer_env_signals`, `activelayer_behavioral_signals` and `al_hp_email`. They are not part of `$request->validated()` unless you add them to your rules. `ActiveLayer\Laravel\Signals\SignalFields::names()` returns the list if you need to exclude them.

## Livewire

Add the trait to the component and call `protectAgainstSpam()` in the submit action:

```php
use ActiveLayer\Laravel\Livewire\ProtectsAgainstSpam;
use Livewire\Component;

class ContactForm extends Component
{
    use ProtectsAgainstSpam;

    public string $email = '';
    public string $body = '';

    public function submit(): void
    {
        $this->validate(['email' => 'required|email', 'body' => 'required']);

        $this->protectAgainstSpam(['email' => 'email', 'message' => 'body']);

        // Store the message...
    }
}
```

Bind the signals component to the trait's `activelayerSignals` property:

```blade
<form wire:submit="submit">
    <input type="email" wire:model="email">
    <textarea wire:model="body"></textarea>

    <x-activelayer-signals livewire-model="activelayerSignals" />

    @error('spam') <p>{{ $message }}</p> @enderror

    <button type="submit">Send</button>
</form>
```

- `protectAgainstSpam(?array $fields, ?string $type, array $context)` throws a validation error under the `spam` key when the submission is spam, and returns the verdict otherwise. The field map points to the component's public properties.
- `checkForSpam(...)` takes the same arguments and returns the verdict without throwing.
- If the component does not render `<x-activelayer-signals />`, override `rendersActiveLayerSignals()` to return `false`.

## Filament

Add the `SpamProtection` field to a form. It renders the signals and checks the form when it is validated:

```php
use ActiveLayer\Laravel\Filament\SpamProtection;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

public function form(Schema $schema): Schema
{
    return $schema
        ->components([
            TextInput::make('email')->email()->required(),
            Textarea::make('body')->required(),

            SpamProtection::make('activelayer')
                ->fields(['email' => 'email', 'message' => 'body'])
                ->type('form'),
        ])
        ->statePath('data');
}
```

- `fields()` maps the API fields to the names of the other fields in the same form. Without it, the config map is used.
- `type()` and `context()` work as on the rule.
- The field is not dehydrated, so it does not appear in `$this->form->getState()`.
- Put it last: the API is not called when another field has already failed validation.

## Using the client directly

```php
use ActiveLayer\Laravel\Facades\ActiveLayer;

$verdict = ActiveLayer::check([
    'data_type' => 'form',           // form, comment, user_registration or review
    'email' => $request->input('email'),
    'name' => $request->input('name'),
    'message' => $request->input('message'),
    'context' => ['form_id' => 'contact'],
]);

if ($verdict->isSpam()) {
    // ...
}

$verdict->detectionId();   // string|null, keep it to send feedback later
$verdict->failedOpen();    // true when the API could not be reached
```

The IP address, user agent, website URL and timestamp are filled in from the current request. Outside of an HTTP request, for example in a queued job, pass `ip` and `user_agent` yourself.

To map input names and read the client signals in one call:

```php
$verdict = ActiveLayer::checkRequest($request, ['email' => 'email', 'message' => 'body'], 'form');
```

Comments (`'data_type' => 'comment'`) are sent to the comment endpoint automatically.

### Feedback

When a verdict was wrong, tell the API. Store the detection ID with the submission so you can do this later:

```php
ActiveLayer::feedback($detectionId, isSpam: false); // it was not spam
ActiveLayer::feedback($detectionId, isSpam: true);  // it was spam
```

### Checking the key

```php
ActiveLayer::verify(); // true when the API accepts the configured key
```

## The visitor's IP address

Each check includes the visitor's IP address. **If your app sends the wrong IP, expect false positives**: behind a load balancer, a reverse proxy or a CDN, every visitor appears to come from the proxy's address unless Laravel is told to trust the proxy.

The package reads `$request->ip()`, which respects Laravel's `TrustProxies` middleware. Configure your trusted proxies in `bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->trustProxies(at: [
        '10.0.0.0/8',       // your load balancer
    ]);
})
```

On platforms where the proxy addresses are not known in advance (many container and serverless hosts), trust all proxies with `at: '*'`, and only if the app cannot be reached directly. See [Configuring trusted proxies](https://laravel.com/docs/requests#configuring-trusted-proxies) in the Laravel documentation.

To check your setup, log `request()->ip()` on a production request. It must be your own public IP address, not a private or proxy address.

### Cloudflare and custom headers

With Cloudflare in front of the app, either trust Cloudflare's IP ranges as proxies, or read the header Cloudflare sets with a custom resolver:

```php
use ActiveLayer\Laravel\Contracts\IpResolver;
use Illuminate\Http\Request;

class CloudflareIpResolver implements IpResolver
{
    public function resolve(Request $request): ?string
    {
        return $request->header('CF-Connecting-IP') ?? $request->ip();
    }
}
```

```php
// config/activelayer.php
'ip_resolver' => \App\Support\CloudflareIpResolver::class,
```

Only read such a header when all traffic is forced through that proxy. Otherwise anyone can set it.

## Failing open

A form must keep working when the API cannot be reached. By default:

- the request times out after 2 seconds (`ACTIVELAYER_TIMEOUT`),
- there are no retries (`ACTIVELAYER_RETRIES`),
- a timeout, a connection error or an error response lets the submission through, and a warning is written to the log.

`$verdict->failedOpen()` tells you when this happened. Submission data is never written to the log.

The API is rate-limited to 100 requests a minute per key. A rate-limited request also fails open.

Set `ACTIVELAYER_FAIL_OPEN=false` to have the client throw an `ActiveLayerException` instead.

Without an API key, or with `ACTIVELAYER_ENABLED=false`, no request is made and every submission is let through.

## Events

| Event | When |
| --- | --- |
| `ActiveLayer\Laravel\Events\SubmissionChecked` | After every check, including checks that failed open or were skipped. |
| `ActiveLayer\Laravel\Events\SpamDetected` | When a submission is marked as spam. |

Both carry the `$submission` that was sent and the `$verdict`.

```php
use ActiveLayer\Laravel\Events\SpamDetected;
use Illuminate\Support\Facades\Event;

Event::listen(function (SpamDetected $event) {
    logger()->info('Spam blocked', ['detection_id' => $event->verdict->detectionId()]);
});
```

## Testing

`ActiveLayer::fake()` replaces the client, so your tests never call the API:

```php
use ActiveLayer\Laravel\Facades\ActiveLayer;

it('rejects spam', function () {
    ActiveLayer::fake(true); // every check returns spam

    $this->post('/contact', ['email' => 'jane@example.com', 'message' => 'Hello'])
        ->assertSessionHasErrors('message');
});

it('stores a clean message', function () {
    $fake = ActiveLayer::fake(); // every check returns clean

    $this->post('/contact', ['email' => 'jane@example.com', 'message' => 'Hello'])
        ->assertRedirect();

    $fake->assertChecked(fn (array $submission) => $submission['email'] === 'jane@example.com');
});
```

Set verdicts:

```php
ActiveLayer::fake()->spam();
ActiveLayer::fake()->clean();
ActiveLayer::fake()->sequence(true, false);       // first spam, then clean, then the default
ActiveLayer::fake()->failOpen();                  // as if the API was down
ActiveLayer::fake(fn (array $submission) => str_contains($submission['message'], 'casino'));
```

Assertions: `assertChecked(?Closure $callback)`, `assertCheckedTimes(int $times)`, `assertNothingChecked()`, `assertFeedbackSent(string $detectionId, ?bool $isSpam)` and `assertNoFeedbackSent()`.

The events are still dispatched when the client is faked.

## Configuration

| Key | Env | Default | Meaning |
| --- | --- | --- | --- |
| `key` | `ACTIVELAYER_KEY` | | Your project API key. |
| `enabled` | `ACTIVELAYER_ENABLED` | `true` | Turns all checks on or off. |
| `base_url` | `ACTIVELAYER_BASE_URL` | `https://api.activelayer.com/api/v1` | The API URL. |
| `timeout` | `ACTIVELAYER_TIMEOUT` | `2.0` | Request timeout in seconds. |
| `connect_timeout` | `ACTIVELAYER_CONNECT_TIMEOUT` | `2.0` | Connection timeout in seconds. |
| `retries` | `ACTIVELAYER_RETRIES` | `0` | Extra attempts after a failure. |
| `fail_open` | `ACTIVELAYER_FAIL_OPEN` | `true` | Let submissions through when the API fails. |
| `log_channel` | `ACTIVELAYER_LOG_CHANNEL` | default channel | Where failures are logged. |
| `fields` | | `email`, `name`, `message` | The default field map. |
| `type` | | `form` | The default submission type. |
| `website_url` | `ACTIVELAYER_WEBSITE_URL` | `app.url` | The site the submissions belong to. |
| `ip_resolver` | | `RequestIpResolver` | The class that resolves the visitor's IP. |
| `responder` | | `RedirectBackResponder` | What the middleware does with spam. |
| `error_key` | | `spam` | The error bag key for the responders and Livewire. |
| `signals.enabled` | `ACTIVELAYER_SIGNALS` | `true` | Render and read the client signals. |
| `signals.required` | | `false` | Report missing signal fields to the API. |
| `signals.script_url` | `ACTIVELAYER_SIGNALS_SCRIPT_URL` | published asset | The URL of the client-signals script. |

## Development

```bash
composer install
composer test      # Pest
composer analyse   # PHPStan with Larastan
composer lint      # Pint, check only
composer format    # Pint, fix
```

## Releasing

Releases are Git tags. Packagist reads the version from the tag, so `composer.json` has no `version` field.

1. Make sure `main` is green in GitHub Actions.
2. Update `CHANGELOG.md`: move the entries under `Unreleased` to a new version heading with today's date, and update the compare links at the bottom.
3. Commit the changelog to `main` through a pull request.
4. Tag the release and push the tag:

   ```bash
   git checkout main && git pull
   git tag -a v0.1.0 -m "v0.1.0"
   git push origin v0.1.0
   ```

5. Create a GitHub release for the tag and paste the changelog entry into it.

Packagist setup, once, by a maintainer:

1. Submit `https://github.com/wayheming/activelayer-laravel` at [packagist.org/packages/submit](https://packagist.org/packages/submit) under the `activelayer` vendor.
2. Connect the GitHub account on Packagist, or add the Packagist webhook to the repository, so that new tags are picked up automatically.

After that, every pushed tag becomes a new version on Packagist within minutes. Follow semantic versioning: while the package is `0.x`, a minor version may contain breaking changes, and these must be listed in the changelog.

## License

The MIT License (MIT). See [LICENSE](LICENSE).
