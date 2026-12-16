<?php

namespace ActiveLayer\Laravel\Livewire;

use ActiveLayer\Laravel\ActiveLayer;
use ActiveLayer\Laravel\Signals\SignalFields;
use ActiveLayer\Laravel\Verdict;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Spam protection for Livewire components.
 *
 * Render <x-activelayer-signals livewire-model="activelayerSignals" /> inside
 * the form and call $this->protectAgainstSpam() in the submit action.
 *
 * @mixin Component
 */
trait ProtectsAgainstSpam
{
    /**
     * The client signals, bound to the fields of <x-activelayer-signals />.
     *
     * @var array<string, mixed>
     */
    public array $activelayerSignals = [
        'environment' => null,
        'behavioral' => null,
        'honeypot' => null,
    ];

    /**
     * Check the component state and throw a validation error when it is spam.
     *
     * @param  array<string, string|list<string>>|null  $fields  API field => property name(s). Null uses the config map.
     * @param  array<string, mixed>  $context
     *
     * @throws ValidationException
     */
    protected function protectAgainstSpam(?array $fields = null, ?string $type = null, array $context = []): Verdict
    {
        $verdict = $this->checkForSpam($fields, $type, $context);

        if ($verdict->isSpam()) {
            throw ValidationException::withMessages([
                (string) config('activelayer.error_key', 'spam') => (string) trans('activelayer::validation.spam'),
            ]);
        }

        return $verdict;
    }

    /**
     * Check the component state and return the verdict.
     *
     * @param  array<string, string|list<string>>|null  $fields  API field => property name(s). Null uses the config map.
     * @param  array<string, mixed>  $context
     */
    protected function checkForSpam(?array $fields = null, ?string $type = null, array $context = []): Verdict
    {
        $input = $this->all();

        unset($input['activelayerSignals']);

        if ($this->rendersActiveLayerSignals()) {
            $input[SignalFields::ENVIRONMENT] = $this->activelayerSignals['environment'] ?? null;
            $input[SignalFields::BEHAVIORAL] = $this->activelayerSignals['behavioral'] ?? null;
            $input[SignalFields::HONEYPOT] = $this->activelayerSignals['honeypot'] ?? null;
        }

        return app(ActiveLayer::class)->checkInput($input, $fields, $type, $context + ['form_id' => $this->getName()]);
    }

    /**
     * Whether the component's view renders <x-activelayer-signals />. Return
     * false when it does not, so missing signals are not reported as stripped.
     */
    protected function rendersActiveLayerSignals(): bool
    {
        return true;
    }
}
