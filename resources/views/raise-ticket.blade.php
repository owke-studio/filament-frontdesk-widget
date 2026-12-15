@php
    use Filament\Support\Facades\FilamentAsset;
    use OwkeStudio\FilamentFrontdeskWidget\FrontdeskWidgetServiceProvider;
    use OwkeStudio\FilamentFrontdeskWidget\Livewire\RaiseTicket;
@endphp

<div
    x-load
    x-load-src="{{ FilamentAsset::getAlpineComponentSrc('raise-ticket', FrontdeskWidgetServiceProvider::ASSET_PACKAGE) }}"
    x-load-css="[@js(FilamentAsset::getStyleHref('raise-ticket', FrontdeskWidgetServiceProvider::ASSET_PACKAGE))]"
    x-data="frontdeskWidgetRaiseTicket()"
    x-on:frontdesk-widget-raise.window="raise()"
    x-on:{{ RaiseTicket::UPLOAD_SCREENSHOT_EVENT }}="uploadScreenshot()"
    x-on:{{ RaiseTicket::SENT_EVENT }}="forgetScreenshot()"
>
    <x-filament-actions::modals />
</div>
