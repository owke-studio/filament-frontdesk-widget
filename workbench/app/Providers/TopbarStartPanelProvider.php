<?php

namespace Workbench\App\Providers;

use Filament\Panel;
use Filament\View\PanelsRenderHook;
use OwkeStudio\FilamentFrontdeskWidget\FrontdeskWidget;

class TopbarStartPanelProvider extends AdminPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $this->workbenchPanel($panel->id('topbar-start')->path('topbar-start'));
    }

    protected function widget(): FrontdeskWidget
    {
        return FrontdeskWidget::make()->renderHook(PanelsRenderHook::TOPBAR_START);
    }
}
