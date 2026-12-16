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
                    ->fields(['email' => 'email', 'message' => 'body'])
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

beforeEach(function () {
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
        && $submission['context']['behavioral_signals']['keyboard']['keypress_count'] === 142);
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
