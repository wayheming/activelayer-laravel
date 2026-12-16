@if ($enabled)
<div class="activelayer-signals" data-activelayer-signals>
    <input type="hidden" name="{{ $fields['environment']['name'] }}" class="{{ $fields['environment']['class'] }}" value=""@if ($livewireModel) wire:model="{{ $livewireModel }}.environment"@endif>
    <input type="hidden" name="{{ $fields['behavioral']['name'] }}" class="{{ $fields['behavioral']['class'] }}" value=""@if ($livewireModel) wire:model="{{ $livewireModel }}.behavioral"@endif>
    <div class="activelayer-hp-wrap" aria-hidden="true" style="position:absolute!important;left:-9999px!important;top:-9999px!important;width:1px!important;height:1px!important;overflow:hidden!important;opacity:0!important;pointer-events:none!important;">
        <label>{{ __('activelayer::validation.honeypot_label') }}
            <input type="email" name="{{ $fields['honeypot']['name'] }}" class="{{ $fields['honeypot']['class'] }}" value="" autocomplete="off" tabindex="-1"@if ($livewireModel) wire:model="{{ $livewireModel }}.honeypot"@endif>
        </label>
    </div>
</div>
@if ($signalsScriptUrl)
@once
<script src="{{ $signalsScriptUrl }}" defer data-activelayer-script></script>
@endonce
@endif
@endif
