<?php

namespace OwkeStudio\FilamentFrontdeskWidget;

use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use OwkeStudio\FilamentFrontdeskWidget\Livewire\RaiseTicket;

final class FrontdeskWidgetServiceProvider extends ServiceProvider
{
    public const string ASSET_PACKAGE = 'owke-studio/filament-frontdesk-widget';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/frontdesk-widget.php', 'frontdesk-widget');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'frontdesk-widget');

        $this->publishes(
            [__DIR__ . '/../config/frontdesk-widget.php' => config_path('frontdesk-widget.php')],
            'frontdesk-widget-config',
        );

        Livewire::component('frontdesk-widget', RaiseTicket::class);

        FilamentAsset::register(
            [
                AlpineComponent::make('raise-ticket', __DIR__ . '/../resources/js/raise-ticket.js'),
                Js::make('snapdom', __DIR__ . '/../resources/dist/snapdom.js')->loadedOnRequest(),
            ],
            self::ASSET_PACKAGE,
        );
    }
}
