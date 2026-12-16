<?php

namespace ActiveLayer\Laravel\Tests\Fixtures\Livewire;

use ActiveLayer\Laravel\Livewire\ProtectsAgainstSpam;
use Livewire\Component;

class PlainForm extends Component
{
    use ProtectsAgainstSpam;

    public string $message = 'Hello';

    public ?bool $spam = null;

    public function submit(): void
    {
        $this->spam = $this->checkForSpam()->isSpam();
    }

    protected function rendersActiveLayerSignals(): bool
    {
        return false;
    }

    public function render(): string
    {
        return '<div></div>';
    }
}
