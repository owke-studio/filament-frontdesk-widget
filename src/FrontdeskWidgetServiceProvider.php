<?php

namespace OwkeStudio\FilamentFrontdeskWidget;

use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Assets\Css;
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
        $this->loadTranslationsFrom(__DIR__ . '/../resources/lang', 'frontdesk-widget');

        $this->publishes(
            [__DIR__ . '/../config/frontdesk-widget.php' => config_path('frontdesk-widget.php')],
            'frontdesk-widget-config',
        );
        $this->publishes(
            [__DIR__ . '/../resources/lang' => $this->app->langPath('vendor/frontdesk-widget')],
            'frontdesk-widget-translations',
        );

        Livewire::component('frontdesk-widget', RaiseTicket::class);

        FilamentAsset::register(
            [
                AlpineComponent::make('raise-ticket', __DIR__ . '/../resources/js/raise-ticket.js'),
                Css::make('raise-ticket', __DIR__ . '/../resources/css/raise-ticket.css')->loadedOnRequest(),
            ],
            self::ASSET_PACKAGE,
        );
    }
}
