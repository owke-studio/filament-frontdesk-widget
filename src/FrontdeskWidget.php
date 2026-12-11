<?php

namespace OwkeStudio\FilamentFrontdeskWidget;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Support\Concerns\EvaluatesClosures;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;

final class FrontdeskWidget implements Plugin
{
    use EvaluatesClosures;

    public const string ID = 'frontdesk-widget';

    private bool | Closure $visible = true;

    private string $renderHook = PanelsRenderHook::USER_MENU_BEFORE;

    public static function make(): self
    {
        return app(self::class);
    }

    public static function get(): self
    {
        /** @var self */
        return filament(self::ID);
    }

    public function getId(): string
    {
        return self::ID;
    }

    public function visible(bool | Closure $condition = true): self
    {
        $this->visible = $condition;

        return $this;
    }

    public function renderHook(string $name): self
    {
        $this->renderHook = $name;

        return $this;
    }

    public function isVisible(): bool
    {
        return Frontdesk::fromConfig()->isConfigured()
            && filament()->auth()->check()
            && (bool) $this->evaluate($this->visible);
    }

    public function register(Panel $panel): void
    {
        $panel
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): string | View => $this->viewIfVisible('frontdesk-widget::console-errors'))
            ->renderHook($this->renderHook, fn (): string | View => $this->viewIfVisible('frontdesk-widget::button'))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string | View => $this->viewIfVisible('frontdesk-widget::body-end'));
    }

    public function boot(Panel $panel): void {}

    /**
     * @param  view-string  $view
     */
    private function viewIfVisible(string $view): string | View
    {
        return $this->isVisible() ? view($view) : '';
    }
}
