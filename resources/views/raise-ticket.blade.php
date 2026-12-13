@php
    use Filament\Support\Facades\FilamentAsset;
    use OwkeStudio\FilamentFrontdeskWidget\FrontdeskWidgetServiceProvider;
@endphp

<div
    x-load
    x-load-src="{{ FilamentAsset::getAlpineComponentSrc('raise-ticket', FrontdeskWidgetServiceProvider::ASSET_PACKAGE) }}"
    x-data="frontdeskWidgetRaiseTicket({
        snapdomSrc: @js(FilamentAsset::getScriptSrc('snapdom', FrontdeskWidgetServiceProvider::ASSET_PACKAGE)),
    })"
    x-on:frontdesk-widget-raise.window="raise()"
>
    <x-filament-actions::modals />
</div>
