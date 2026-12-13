<x-filament::icon-button
    :icon="\Filament\Support\Icons\Heroicon::OutlinedLifebuoy"
    :label="__('Raise a ticket')"
    :tooltip="__('Raise a ticket')"
    color="gray"
    x-data="{ busy: false }"
    x-on:frontdesk-widget-busy.window="busy = $event.detail"
    x-bind:disabled="busy"
    x-on:click="$dispatch('frontdesk-widget-raise')"
/>
