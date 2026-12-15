<?php

namespace OwkeStudio\FilamentFrontdeskWidget;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Support\Concerns\EvaluatesClosures;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Vite;
use Illuminate\Foundation\ViteException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use WeakMap;

final class FrontdeskWidget implements Plugin
{
    use EvaluatesClosures;

    public const string ID = 'frontdesk-widget';

    private bool | Closure $visible = true;

    private string $renderHook = PanelsRenderHook::USER_MENU_BEFORE;

    /** @var WeakMap<Request, bool> */
    private WeakMap $visibleTo;

    public function __construct()
    {
        $this->visibleTo = new WeakMap;
    }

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
        $this->visibleTo = new WeakMap;

        return $this;
    }

    public function renderHook(string $name): self
    {
        $this->renderHook = $name;

        return $this;
    }

    public function isVisible(): bool
    {
        return $this->visibleTo[request()] ??= Frontdesk::fromConfig()->isConfigured()
            && filament()->auth()->check()
            && (bool) $this->evaluate($this->visible);
    }

    public function register(Panel $panel): void
    {
        $panel
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): string | View => $this->viewIfVisible('frontdesk-widget::console-errors'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string | Htmlable => $this->isVisible() ? self::snapdomScript() : '')
            ->renderHook($this->renderHook, fn (): string | View => $this->viewIfVisible('frontdesk-widget::button'))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string | View => $this->viewIfVisible('frontdesk-widget::body-end'));
    }

    public function boot(Panel $panel): void {}

    private static function snapdomScript(): string | Htmlable
    {
        try {
            return app(Vite::class)(self::snapdomViteEntry());
        } catch (ViteException $exception) {
            report($exception);

            return '';
        }
    }

    /**
     * Vite keys its manifest by real path, so a symlinked install, such as a Composer path repository, is found under its target.
     */
    private static function snapdomViteEntry(): string
    {
        return Str::after((string) realpath(__DIR__ . '/../resources/js/snapdom.js'), base_path() . DIRECTORY_SEPARATOR);
    }

    /**
     * @param  view-string  $view
     */
    private function viewIfVisible(string $view): string | View
    {
        return $this->isVisible() ? view($view) : '';
    }
}
