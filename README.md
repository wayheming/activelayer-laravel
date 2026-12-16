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

`NotSpam` reads the whole form, so attach it to any one attribute. The attribute only decides where the error is shown. **Put it on the last attribute of your rules.**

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
- `context` adds extra context, for example `['form_id' => 'contact', 'form_name' => 'Contact form']`. The form ID defaults to the route name, or to the route's URI template (`invites/{token}`) for a route without a name. The resolved URL is never sent.
- `message` sets a custom error message.

Why last: Laravel validates attributes in order, and the rule sees the validator's raw data, not validated data. When an earlier attribute has already failed, the rule skips the API call. It cannot know that a later attribute will fail, so a rule placed early can spend a check on a submission that is rejected anyway. On the last attribute, a check is only spent on a submission that passed every other rule.

The rule runs even when its own attribute is empty. Only the mapped inputs and the signal fields are sent; other inputs, such as a password, never leave your app.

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
| `RedirectBackResponder` (default) | Handles spam like a failed validation: redirects back with the old input and an error under the `spam` key. Requests that expect JSON get a 422 in Laravel's validation error format. The inputs in your app's `dontFlash` list (passwords by default) and the signal fields are not flashed to the session. |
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

`<x-activelayer-signals />` renders three fields, each in a wrapper that keeps it off screen:

| Field | Name | Filled by |
| --- | --- | --- |
| Environment | `activelayer_env_signals` | The script, with a JSON string. |
| Behavioral | `activelayer_behavioral_signals` | The script, with a JSON string. |
| Honeypot | `al_hp_email` | Nobody. It must stay empty; real visitors never see it. |

The markup is the "Field markup for server templates" of [`@activelayer/signals`](https://github.com/wayheming/activelayer-js), and the names and classes are the same as in the ActiveLayer WordPress plugin. The script finds the inputs by their class, so keep both if you publish and change the view.

The rule, the middleware, the Livewire trait and the Filament field read the fields and send them with the check.

### The script

The script is the standalone build of `@activelayer/signals` (`packages/signals/dist/activelayer-signals.min.js`, also exported as `@activelayer/signals/standalone`). It attaches itself to every form that contains the fields, including forms added to the page later.

It is vendored in this package as `resources/dist/signals.js` (`@activelayer/signals` v0.1.1), together with its stylesheet `resources/dist/signals.css`. Both are served from `public/vendor/activelayer/`. Publish them with:

```bash
php artisan vendor:publish --tag=activelayer-assets
```

Republish with `--force` after you update the package. To serve the script from somewhere else, set `ACTIVELAYER_SIGNALS_SCRIPT_URL`; with a Content Security Policy, that origin must be allowed in `script-src`.

The component adds the `<script>` tag once per page. To put the tag in your layout instead, turn it off on the component and use the directive:

```blade
<x-activelayer-signals :script="false" />

@activelayerSignalsScript
```

### Without the script

While the script is not installed (no published file and no `script_url`), the component renders the honeypot only. The environment and behavioral fields are not rendered, not read and not reported, so their absence is never held against a visitor. The honeypot and the server-side data still protect the form.

You can also switch single collectors off:

```php
// config/activelayer.php
'signals' => [
    'collectors' => ['environment' => true, 'behavioral' => false, 'honeypot' => true],
],
```

### What is sent

A payload is only sent when it is usable. The package applies the same checks as the WordPress plugin: the payload must be valid JSON within the size limit, and its timestamps must be recent (at most one hour old) and consistent. With each check the package also reports what arrived for every collector in use: `ok`, `empty` (the field arrived blank, as when no script ran), `invalid` (a payload arrived but was dropped) or `absent`; for the honeypot, `present` or `absent`.

### Content Security Policy

Each field sits in a wrapper with the class `activelayer-offscreen`, which keeps it off screen. By default the wrapper also carries the same rule as an inline `style` attribute, so the fields stay hidden before any stylesheet has loaded.

A policy that forbids inline styles (a `style-src` without `'unsafe-inline'`) blocks those attributes. For such a site, hide the fields with the stylesheet of `@activelayer/signals` instead:

1. Publish it: `php artisan vendor:publish --tag=activelayer-assets` copies `signals.css` to `public/vendor/activelayer/`.
2. Load it in the `<head>` of your layout with `@activelayerSignalsStyles`. It has one rule, for `.activelayer-offscreen` and the three wrapper classes.
3. Confirm that it loads: open a page with a protected form, and check in the browser's developer tools that `signals.css` was fetched without a CSP error in the console and that the wrappers are off screen.
4. Turn the inline styles off: `ACTIVELAYER_SIGNALS_INLINE_STYLES=false`.

**Do step 4 last.** With inline styles off and no stylesheet applied, the fields are visible to your visitors.

#### A stylesheet from another URL

`ACTIVELAYER_SIGNALS_STYLESHEET_URL` makes `@activelayerSignalsStyles` link a stylesheet from another URL, for example your CDN or your own bundle. Two things to do before you turn the inline styles off:

- **Allow the origin in your policy.** The stylesheet's origin must be in `style-src`, for example `style-src 'self' https://cdn.example.com`. A stylesheet from an origin that the policy does not allow is blocked, exactly like the inline styles were.
- **Confirm that it loads on a real page**, as in step 3. A wrong URL, a missing file or a blocked origin all end the same way: no rule is applied and the fields are visible.

If you bundle the rule into your own CSS instead of linking the file, keep it as it is. The fields are moved off screen on purpose, not hidden with `display: none`.

#### The script

The script tag carries no nonce. If your policy needs one, render the tag yourself with the URL from `ActiveLayer\Laravel\View\Components\Signals::scriptUrl()`. One environment check starts a short-lived Web Worker from a `blob:` URL; if your policy forbids that (`worker-src`), that check reports "not available" and everything else keeps working.

### Forms without the component

A form that does not render the component is still checked; it only sends no signals. If every protected form renders the component, set `signals.required` to `true` in the config so that missing fields are reported to the API.

The signal fields are not part of `$request->validated()` unless you add them to your rules, and they are never flashed to the session as old input. `ActiveLayer\Laravel\Signals\SignalFields::names()` returns their names if you need to exclude them elsewhere.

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
- The script dispatches an `input` event on every write to a signal field, so `wire:model` picks the value up.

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

- `fields()` maps the API fields to the names of the other fields in the same form. Without it, the config map is used. It works for forms with a state path (`->statePath('data')`) and for forms bound to the component's own properties.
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

Of the top-level keys, only the API fields are sent: `data_type`, `message`, `email`, `name`, `ip`, `user_agent`, `website_url`, `timestamp` and `context`. Any other top-level key is dropped before the request and before the events are dispatched.

**`context` is forwarded as you give it.** Its values are cast and shortened to the API's limits, but every key you put there is sent. Build the submission and its context explicitly, field by field. Never pass raw request input, such as `$request->all()`, into `context`: a password or a token in it would leave your app.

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

### Cloudflare

With Cloudflare in front of the app, keep the default resolver and trust [Cloudflare's IP ranges](https://www.cloudflare.com/ips/) as proxies with `trustProxies`, as shown above. `$request->ip()` then returns the visitor's address from `X-Forwarded-For`, and only for requests that came from a trusted proxy. Keep the list of ranges up to date.

Do not read `CF-Connecting-IP`, `True-Client-IP` or a similar header on your own. A request header is whatever the sender says it is, and two common setups do not change that:

- A firewall that only allows Cloudflare's IP ranges lets any Cloudflare customer reach your origin, not only your own zone.
- Authenticated Origin Pulls with Cloudflare's shared certificate proves that a request came from Cloudflare, not that it came through your zone.

In both cases someone else can route a request through their own Cloudflare account to your origin and choose the header, and so the IP address they are checked with. See [Trust visitor IP headers](https://developers.cloudflare.com/fundamentals/reference/http-headers/#trust-visitor-ip-headers) in the Cloudflare documentation.

### Custom resolvers

A custom resolver implements `ActiveLayer\Laravel\Contracts\IpResolver` and is set as `ip_resolver` in `config/activelayer.php`. Only write one that reads a proxy header when the ingress is authenticated to **your own zone or hostname**, for example:

- a Cloudflare Tunnel, with every other route to the origin closed; or
- per-zone or per-hostname Authenticated Origin Pulls with your own certificate, enforced by the origin.

Without that, use trusted proxies. When a resolver returns nothing, or something that is not an IP address, the package falls back to `$request->ip()`.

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
| `signals.collectors` | | all `true` | Switch the environment, behavioral or honeypot collector off. |
| `signals.inline_styles` | `ACTIVELAYER_SIGNALS_INLINE_STYLES` | `true` | Hide the fields with inline styles. Turn off under a strict CSP. |
| `signals.stylesheet_url` | `ACTIVELAYER_SIGNALS_STYLESHEET_URL` | published asset | The URL of the stylesheet for `@activelayerSignalsStyles`. |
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
