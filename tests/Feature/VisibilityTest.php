<?php

use Illuminate\Foundation\ViteManifestNotFoundException;
use Illuminate\Support\Facades\Exceptions;
use OwkeStudio\FilamentFrontdeskWidget\FrontdeskWidget;
use Workbench\App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

const WIDGET_PARTS = ['frontdesk-widget-raise', 'frontdeskWidgetConsoleErrors', 'wire:name="frontdesk-widget"'];

beforeEach(function (): void {
    $this->withoutVite();
    actingAs(User::factory()->create());
});

it('puts the button beside the user menu, the console error keeper in the head and the modal at the end of the body', function (): void {
    get('/admin')
        ->assertOk()
        ->assertSeeInOrder(['<head', 'frontdeskWidgetConsoleErrors', '</head>'], escape: false)
        ->assertSeeInOrder(['fi-topbar-end', 'aria-label="Raise a ticket"', 'fi-user-menu'], escape: false)
        ->assertSeeInOrder([
            'wire:name="frontdesk-widget"',
            '/js/owke-studio/filament-frontdesk-widget/components/raise-ticket.js',
            'raise-ticket.css?v=',
            '</body>',
        ], escape: false);
});

it('shows the button and reports the missing entry when the host has not built snapdom', function (): void {
    Exceptions::fake();
    $this->withVite();

    get('/admin')->assertOk()->assertSee('aria-label="Raise a ticket"', escape: false);

    Exceptions::assertReported(ViteManifestNotFoundException::class);
});

it('puts the button in the render hook the panel names', function (): void {
    $page = get('/topbar-start')
        ->assertOk()
        ->assertSeeInOrder(['class="fi-topbar"', 'aria-label="Raise a ticket"', 'fi-topbar-start'], escape: false);

    expect(substr_count($page->getContent(), 'aria-label="Raise a ticket"'))->toBe(1);
});

it('asks the visible() closure on every page', function (): void {
    $visibleTo = 'pat.quinn@example.com';
    FrontdeskWidget::get()->visible(function () use (&$visibleTo): bool {
        return auth()->user()?->email === $visibleTo;
    });

    get('/admin')->assertSee(WIDGET_PARTS, escape: false);

    $visibleTo = 'someone.else@example.com';

    get('/admin')->assertDontSee(WIDGET_PARTS, escape: false);
});

it('hides everything when the panel hides it, or frontdesk has no URL or token', function (Closure $hide): void {
    $hide();

    get('/admin')->assertOk()->assertDontSee(WIDGET_PARTS, escape: false);
})->with([
    'visible(false)' => fn () => FrontdeskWidget::get()->visible(false),
    'no URL' => fn () => config(['frontdesk-widget.url' => null]),
    'no token' => fn () => config(['frontdesk-widget.token' => '']),
    'an http:// URL outside local' => fn () => config(['frontdesk-widget.url' => 'http://frontdesk.test']),
]);

it('asks the visible() closure once a page', function (): void {
    $asked = 0;
    FrontdeskWidget::get()->visible(function () use (&$asked): bool {
        $asked++;

        return true;
    });

    get('/admin')->assertSee(WIDGET_PARTS, escape: false);

    expect($asked)->toBe(1);
});

it('shows nothing to a visitor who is not signed in, without asking visible()', function (): void {
    FrontdeskWidget::get()->visible(fn (): bool => auth()->user()->email !== '');
    auth()->logout();

    get('/admin/login')->assertOk()->assertDontSee(WIDGET_PARTS, escape: false);
});

it('never puts the token in the page', function (): void {
    get('/admin')->assertSee(WIDGET_PARTS, escape: false)->assertDontSee('connected-app-token');
});
