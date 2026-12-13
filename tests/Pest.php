<?php

use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use OwkeStudio\FilamentFrontdeskWidget\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

/**
 * @return array<string, mixed>
 */
function ticketForm(): array
{
    return json_decode((string) file_get_contents(__DIR__ . '/Fixtures/ticket-form.json'), true);
}

/**
 * @return Collection<int, array<string, mixed>>
 */
function sentNotifications(): Collection
{
    app(NotificationMailbox::class)->flush();

    $notifications = new Notifications;
    $notifications->mount();
    $notifications->pullNotifications();

    return $notifications->notifications->values()->map(fn (Notification $notification): array => $notification->toArray());
}

/**
 * @return array<string, string>
 */
function multipartFields(Request $request): array
{
    return collect($request->data())
        ->reject(fn (array $part): bool => isset($part['filename']))
        ->mapWithKeys(fn (array $part): array => [$part['name'] => (string) $part['contents']])
        ->all();
}
