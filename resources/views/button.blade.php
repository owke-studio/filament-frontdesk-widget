@php
    use Filament\Support\Icons\Heroicon;

    use function Filament\Support\generate_icon_html;

    $label = __('frontdesk-widget::frontdesk-widget.button.label');
@endphp

{{-- A disabled button drops focus, so Filament's modal couldn't hand it back on closing. aria-disabled keeps it. --}}
<button
    type="button"
    class="fi-icon-btn fi-size-md"
    aria-label="{{ $label }}"
    x-data="{ busy: false }"
    x-tooltip="{ content: @js($label), theme: $store.theme }"
    x-on:frontdesk-widget-busy.window="busy = $event.detail"
    x-on:click="busy || $dispatch('frontdesk-widget-raise')"
    x-bind:aria-disabled="busy"
    x-bind:aria-busy="busy"
    x-bind:class="{ 'fi-loading fi-disabled': busy }"
>
    <x-filament::loading-indicator />
    {{ generate_icon_html(Heroicon::OutlinedLifebuoy, alias: 'frontdesk-widget::raise-ticket') }}
</button>
