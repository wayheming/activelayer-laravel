<?php

use ActiveLayer\Laravel\Facades\ActiveLayer;
use ActiveLayer\Laravel\Filament\SpamProtection;
use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\FormsServiceProvider;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Livewire\Component;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;

class FilamentContactForm extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public bool $sent = false;

    public bool $fill = true;

    public function mount(bool $fill = true): void
    {
        if ($fill) {
            $this->form->fill();
        }
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('email')->email()->required(),
                Textarea::make('body'),
                SpamProtection::make('activelayer')
                    ->type('form')
                    ->context(['form_name' => 'Contact']),
            ])
            ->statePath('data');
    }

    public function submit(): void
    {
        $this->form->getState();

        $this->sent = true;
    }

    public function render(): string
    {
        return '<div><form wire:submit="submit">{{ $this->form }}</form></div>';
    }
}

/**
 * A form bound to the component's own properties, without a state path.
 */
class FilamentRootStateForm extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    public ?string $email = null;

    public ?string $body = null;

    /** @var array<string, mixed>|null */
    public ?array $activelayer = null;

    public bool $sent = false;

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('email')->email()->required(),
            Textarea::make('body'),
            SpamProtection::make('activelayer')->fields(['email' => 'email', 'message' => 'body']),
        ]);
    }

    public function submit(): void
    {
        $this->form->getState();

        $this->sent = true;
    }

    public function render(): string
    {
        return '<div><form wire:submit="submit">{{ $this->form }}</form></div>';
    }
}

beforeEach(function () {
    config(['activelayer.fields' => ['email' => 'email', 'message' => 'body']]);

    foreach ([
        LivewireServiceProvider::class,
        BladeIconsServiceProvider::class,
        BladeHeroiconsServiceProvider::class,
        SupportServiceProvider::class,
        ActionsServiceProvider::class,
        SchemasServiceProvider::class,
        FormsServiceProvider::class,
    ] as $provider) {
        if (class_exists($provider)) {
            $this->app->register($provider);
        }
    }
});

it('renders the signal fields bound to the field state', function () {
    Livewire::test(FilamentContactForm::class)
        ->assertSeeHtml('wire:model="data.activelayer.environment"')
        ->assertSeeHtml('wire:model="data.activelayer.behavioral"')
        ->assertSeeHtml('wire:model="data.activelayer.honeypot"');
});

it('lets a clean submission through with the signals in the context', function () {
    $fake = ActiveLayer::fake();
    $signals = $this->signalFields();

    Livewire::test(FilamentContactForm::class)
        ->set('data.email', 'jane@example.com')
        ->set('data.body', 'Hello')
        ->set('data.activelayer.environment', $signals['activelayer_env_signals'])
        ->set('data.activelayer.behavioral', $signals['activelayer_behavioral_signals'])
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('sent', true);

    $fake->assertChecked(fn (array $submission) => $submission['data_type'] === 'form'
        && $submission['email'] === 'jane@example.com'
        && $submission['message'] === 'Hello'
        && $submission['context']['form_name'] === 'Contact'
        && $submission['context']['signal_integrity'] === ['environment' => 'ok', 'behavioral' => 'ok', 'honeypot' => 'present']
        && $submission['context']['behavioral_signals']['keypress_count'] === 142);
});

it('fails validation for spam', function () {
    ActiveLayer::fake(true);

    Livewire::test(FilamentContactForm::class)
        ->set('data.email', 'jane@example.com')
        ->set('data.body', 'Buy now')
        ->call('submit')
        ->assertHasErrors('data.activelayer')
        ->assertSet('sent', false);
});

it('still checks when the form was never filled', function () {
    $fake = ActiveLayer::fake(true);

    Livewire::test(FilamentContactForm::class, ['fill' => false])
        ->set('data.email', 'jane@example.com')
        ->call('submit')
        ->assertHasErrors('data.activelayer')
        ->assertSet('sent', false);

    $fake->assertCheckedTimes(1);
});

it('does not call the API when another field is invalid', function () {
    $fake = ActiveLayer::fake(true);

    Livewire::test(FilamentContactForm::class)
        ->set('data.email', 'not-an-email')
        ->call('submit')
        ->assertHasErrors('data.email')
        ->assertSet('sent', false);

    $fake->assertNothingChecked();
});

it('keeps the field out of the form state', function () {
    ActiveLayer::fake();

    $component = Livewire::test(FilamentContactForm::class)->set('data.email', 'jane@example.com');

    expect($component->instance()->form->getState())->not->toHaveKey('activelayer');
});

it('reads the mapped fields of a form bound to top-level Livewire properties', function () {
    $fake = ActiveLayer::fake();
    $signals = $this->signalFields();

    Livewire::test(FilamentRootStateForm::class)
        ->assertSeeHtml('wire:model="activelayer.environment"')
        ->set('email', 'jane@example.com')
        ->set('body', 'Hello from the root')
        ->set('activelayer.environment', $signals['activelayer_env_signals'])
        ->set('activelayer.behavioral', $signals['activelayer_behavioral_signals'])
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('sent', true);

    $fake->assertChecked(fn (array $submission) => $submission['email'] === 'jane@example.com'
        && $submission['message'] === 'Hello from the root'
        && $submission['context']['signal_integrity'] === ['environment' => 'ok', 'behavioral' => 'ok', 'honeypot' => 'present']);
});

it('fails validation for spam in a root-state form', function () {
    ActiveLayer::fake(true);

    Livewire::test(FilamentRootStateForm::class)
        ->set('email', 'jane@example.com')
        ->call('submit')
        ->assertHasErrors('activelayer')
        ->assertSet('sent', false);
});

it('uses the config field map when none is set', function () {
    config(['activelayer.fields' => ['email' => 'email', 'message' => 'email']]);

    $fake = ActiveLayer::fake();

    Livewire::test(FilamentContactForm::class)
        ->set('data.email', 'jane@example.com')
        ->set('data.body', 'Hello')
        ->call('submit')
        ->assertSet('sent', true);

    $fake->assertChecked(fn (array $submission) => $submission['message'] === 'jane@example.com');
});

it('initializes the signal slots so the browser can write to them', function (string $component, string $path) {
    // After the fill the state is an array of slots, never null: Livewire
    // cannot set "activelayer.environment" through a null parent.
    Livewire::test($component)->assertSet($path, ['environment' => null, 'behavioral' => null, 'honeypot' => null]);
})->with([
    'state path' => [FilamentContactForm::class, 'data.activelayer'],
    'root state' => [FilamentRootStateForm::class, 'activelayer'],
]);

it('initializes the signal slots when the form is filled with existing data', function () {
    $component = Livewire::test(FilamentContactForm::class);

    $component->instance()->form->fill(['email' => 'jane@example.com', 'activelayer' => null]);

    expect($component->instance()->data['activelayer'])->toBe(['environment' => null, 'behavioral' => null, 'honeypot' => null]);
});

it('keeps a value written by a browser input event until the form is submitted', function () {
    $fake = ActiveLayer::fake();
    $signals = $this->signalFields();

    // Each update below is its own Livewire request, as an input event from
    // the script would be. The other fields change in between.
    Livewire::test(FilamentContactForm::class)
        ->set('data.activelayer.environment', $signals['activelayer_env_signals'])
        ->set('data.email', 'jane@example.com')
        ->set('data.activelayer.honeypot', 'bot@spam.test')
        ->set('data.body', 'Hello')
        ->set('data.activelayer.behavioral', $signals['activelayer_behavioral_signals'])
        ->assertSet('data.activelayer.environment', $signals['activelayer_env_signals'])
        ->call('submit')
        ->assertSet('sent', true);

    $fake->assertChecked(fn (array $submission) => $submission['context']['signal_integrity'] === ['environment' => 'ok', 'behavioral' => 'ok', 'honeypot' => 'present']
        && $submission['context']['environment_signals']['timezone'] === 'Europe/Berlin'
        && $submission['context']['honeypot_signals']['honeypot_filled'] === true);
});
