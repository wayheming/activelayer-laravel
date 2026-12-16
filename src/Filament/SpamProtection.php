<?php

namespace ActiveLayer\Laravel\Filament;

use ActiveLayer\Laravel\Rules\NotSpam;
use ActiveLayer\Laravel\Signals\SignalFields;
use Filament\Forms\Components\Field;

/**
 * A Filament form field that renders the client signals and checks the form
 * for spam when it is validated.
 *
 * SpamProtection::make('activelayer')
 *     ->fields(['email' => 'email', 'message' => 'body'])
 *     ->type('form')
 */
class SpamProtection extends Field
{
    protected string $view = 'activelayer::filament.spam-protection';

    /** @var array<string, null> */
    private const SLOTS = ['environment' => null, 'behavioral' => null, 'honeypot' => null];

    /** @var array<string, string|list<string>>|null */
    protected ?array $spamFields = null;

    protected ?string $spamType = null;

    /** @var array<string, mixed> */
    protected array $spamContext = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->hiddenLabel();
        $this->dehydrated(false);
        $this->columnSpanFull();

        // Livewire cannot write "field.environment" from the browser while
        // the field's own state is null, so the slots always exist.
        $this->default(self::SLOTS);

        $this->afterStateHydrated(static function (SpamProtection $component, mixed $state): void {
            $component->state(array_merge(self::SLOTS, is_array($state) ? array_intersect_key($state, self::SLOTS) : []));
        });

        $this->rule(static fn (SpamProtection $component): NotSpam => new NotSpam(
            fields: $component->getSpamFields(),
            type: $component->getSpamType(),
            context: $component->getSpamContext(),
            input: static fn (): array => $component->getSpamInput(),
        ));
    }

    /**
     * Map API fields to the form's field names (state paths relative to this field).
     *
     * @param  array<string, string|list<string>>  $fields
     */
    public function fields(array $fields): static
    {
        $this->spamFields = $fields;

        return $this;
    }

    /**
     * The submission type: form, comment, user_registration or review.
     */
    public function type(string $type): static
    {
        $this->spamType = $type;

        return $this;
    }

    /**
     * Extra context entries, for example form_id or form_name.
     *
     * @param  array<string, mixed>  $context
     */
    public function context(array $context): static
    {
        $this->spamContext = $context;

        return $this;
    }

    /**
     * @return array<string, string|list<string>>
     */
    public function getSpamFields(): array
    {
        return $this->spamFields ?? (array) config('activelayer.fields', []);
    }

    public function getSpamType(): ?string
    {
        return $this->spamType;
    }

    /**
     * @return array<string, mixed>
     */
    public function getSpamContext(): array
    {
        return $this->spamContext + ['form_id' => $this->getLivewire()->getName()];
    }

    /**
     * The mapped form values plus the signal fields held in this field's state.
     *
     * The values are read through Filament's Get utility, relative to this
     * field. That works for forms with a state path ("data.email") and for
     * forms bound to the Livewire component's own properties ("email").
     *
     * @return array<string, mixed>
     */
    public function getSpamInput(): array
    {
        $get = $this->makeGetUtility();
        $input = [];

        foreach ($this->getSpamFields() as $names) {
            foreach ((array) $names as $name) {
                $input[$name] = $get($name);
            }
        }

        $signals = $this->getState();
        $signals = is_array($signals) ? $signals : [];

        $input[SignalFields::ENVIRONMENT] = $signals['environment'] ?? null;
        $input[SignalFields::BEHAVIORAL] = $signals['behavioral'] ?? null;
        $input[SignalFields::HONEYPOT] = $signals['honeypot'] ?? null;

        return $input;
    }
}
