<?php

namespace ActiveLayer\Laravel\Tests\Fixtures\Livewire;

use ActiveLayer\Laravel\Livewire\ProtectsAgainstSpam;
use Livewire\Component;

class ContactForm extends Component
{
    use ProtectsAgainstSpam;

    public string $email = '';

    public string $body = '';

    public bool $sent = false;

    public function submit(): void
    {
        $this->protectAgainstSpam(['email' => 'email', 'message' => 'body']);

        $this->sent = true;
    }

    public function render(): string
    {
        return <<<'BLADE'
            <form wire:submit="submit">
                <input type="email" wire:model="email">
                <textarea wire:model="body"></textarea>
                <x-activelayer-signals livewire-model="activelayerSignals" />
                @error('spam') <span class="error">{{ $message }}</span> @enderror
            </form>
        BLADE;
    }
}
