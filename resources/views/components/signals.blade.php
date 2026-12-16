@php($activelayerHidden = 'position:absolute!important;left:-9999px!important;top:-9999px!important;width:1px!important;height:1px!important;overflow:hidden!important;opacity:0!important;pointer-events:none!important;')
@if (in_array(true, $collectors, true))
{{-- The inline style is the default. With activelayer.signals.inline_styles off, signals.css hides the wrappers by the activelayer-offscreen class. --}}
{{-- The markup matches "Field markup for server templates" of @activelayer/signals. The script finds the inputs by class. --}}
@if ($collectors['environment'])
<div class="activelayer-env-wrap activelayer-offscreen" aria-hidden="true"@if ($inlineStyles) style="{{ $activelayerHidden }}"@endif>
    <input type="text" name="{{ $fields['environment']['name'] }}" value="" class="{{ $fields['environment']['class'] }}" autocomplete="off" tabindex="-1"@if ($livewireModel) wire:model="{{ $livewireModel }}.environment"@endif />
</div>
@endif
@if ($collectors['behavioral'])
<div class="activelayer-behavioral-wrap activelayer-offscreen" aria-hidden="true"@if ($inlineStyles) style="{{ $activelayerHidden }}"@endif>
    <input type="text" name="{{ $fields['behavioral']['name'] }}" value="" class="{{ $fields['behavioral']['class'] }}" autocomplete="off" tabindex="-1"@if ($livewireModel) wire:model="{{ $livewireModel }}.behavioral"@endif />
</div>
@endif
@if ($collectors['honeypot'])
<div class="activelayer-hp-wrap activelayer-offscreen" aria-hidden="true"@if ($inlineStyles) style="{{ $activelayerHidden }}"@endif>
    <label class="activelayer-sr-only">{{ __('activelayer::validation.honeypot_label') }}</label><input type="email" name="{{ $fields['honeypot']['name'] }}" value="" class="{{ $fields['honeypot']['class'] }}" autocomplete="off" tabindex="-1"@if ($livewireModel) wire:model="{{ $livewireModel }}.honeypot"@endif />
</div>
@endif
@if ($signalsScriptUrl)
@once
<script src="{{ $signalsScriptUrl }}" defer data-activelayer-script></script>
@endonce
@endif
@endif
