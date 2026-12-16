<?php

namespace ActiveLayer\Laravel\Filament;

use ActiveLayer\Laravel\Rules\NotSpam;
use ActiveLayer\Laravel\Signals\SignalFields;
use Filament\Forms\Components\Field;
use Illuminate\Contracts\Support\Arrayable;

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
     * @return array<string, string|list<string>>|null
     */
    public function getSpamFields(): ?array
    {
        return $this->spamFields;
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
     * The sibling field state plus the signal fields held in this field's state.
     *
     * @return array<array-key, mixed>
     */
    public function getSpamInput(): array
    {
        $input = $this->getContainer()->getRawState();
        $input = $input instanceof Arrayable ? $input->toArray() : $input;

        $signals = $this->getState();
        $signals = is_array($signals) ? $signals : [];

        unset($input[$this->getName()]);

        $input[SignalFields::ENVIRONMENT] = $signals['environment'] ?? null;
        $input[SignalFields::BEHAVIORAL] = $signals['behavioral'] ?? null;
        $input[SignalFields::HONEYPOT] = $signals['honeypot'] ?? null;

        return $input;
    }
}
