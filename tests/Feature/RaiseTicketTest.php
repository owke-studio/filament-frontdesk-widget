<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;
use OwkeStudio\FilamentFrontdeskWidget\Frontdesk;
use OwkeStudio\FilamentFrontdeskWidget\FrontdeskWidget;
use OwkeStudio\FilamentFrontdeskWidget\Livewire\RaiseTicket;
use Workbench\App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\travel;

const FORM_URL = 'https://frontdesk.test/api/v1/ticket-form';
const TICKETS_URL = 'https://frontdesk.test/api/v1/tickets';
const SAFARI_ON_A_MAC = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15';

beforeEach(function (): void {
    Http::preventStrayRequests();
    Storage::fake(FileUploadConfiguration::disk());
    actingAs(User::factory()->create());
});

function uploadsKept(): int
{
    return count(FileUploadConfiguration::storage()->allFiles(FileUploadConfiguration::path()));
}

/**
 * @return array<string, mixed>
 */
function thePage(): array
{
    return [
        'url' => 'https://ark.test/awards/12',
        'title' => 'Award 12 · ark',
        'viewport' => '1440×900',
        'console_errors' => ['TypeError: names is undefined'],
    ];
}

function raised(bool $reporterHasAccount = true, mixed $url = 'https://frontdesk.test/tickets/123'): mixed
{
    return Http::response([
        'reference' => 'GA-123',
        'url' => $url,
        'reporter_has_account' => $reporterHasAccount,
    ], 201);
}

/**
 * @return array<string, mixed>
 */
function aBug(): array
{
    return [
        'kind' => 'bug',
        'details' => [
            'what_happened' => 'The PDF has no names on it.',
            'expected' => "Each winner's name.",
            'steps' => 'Open an award and print its certificates.',
        ],
    ];
}

function aScreenshot(): UploadedFile
{
    return UploadedFile::fake()->createWithContent(
        'screenshot.png',
        (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='),
    );
}

/**
 * @return list<Request>
 */
function ticketsSent(): array
{
    return Http::recorded(fn (Request $request): bool => $request->url() === TICKETS_URL)
        ->map(fn (array $pair): Request => $pair[0])
        ->values()
        ->all();
}

it("lists frontdesk's kinds first, then shows the chosen kind's fields with a Bug's Where set to this page", function (): void {
    Http::fake([FORM_URL => Http::response(ticketForm())]);

    Livewire::test(RaiseTicket::class)
        ->call('open', thePage(), false)
        ->assertActionMounted('raiseTicket')
        ->assertSchemaStateSet([
            'kind' => null,
            'priority' => 'normal',
            'where' => 'this_page',
        ])
        ->assertMountedActionModalSee([
            'Raise a ticket', 'Ask a question', 'Report a bug', 'Ask for a change', 'Ask for a feature',
            "Something doesn't work as it should.",
        ])
        ->assertFormFieldHidden('priority')
        ->fillForm(['kind' => 'bug'])
        ->assertMountedActionModalSee([
            'All kinds', 'What happened', 'Steps to reproduce', 'Where it happened', 'This page', 'Other',
            'How urgent is it?', 'Low', 'Urgent', "A live system is broken or work has stopped, and it can't wait.",
            'Needed by',
        ])
        ->assertFormFieldVisible('where')
        ->assertFormFieldHidden('details.where')
        ->assertFormFieldHidden('details.need')
        ->assertFormFieldHidden('needed_by_reason')
        ->fillForm(['kind' => 'feature'])
        ->assertFormFieldVisible('details.need')
        ->assertFormFieldVisible('details.why')
        ->assertFormFieldHidden('where')
        ->assertFormFieldHidden('details.steps');

    Http::assertSent(fn (Request $request): bool => $request->url() === FORM_URL
        && $request->method() === 'GET'
        && $request->hasHeader('Authorization', 'Bearer 1|connected-app-token'));
});

it('asks frontdesk for the form once in a few minutes', function (): void {
    Http::fake([FORM_URL => Http::response(ticketForm())]);

    Livewire::test(RaiseTicket::class)->call('open', thePage(), false)->call('open', thePage(), false);
    Http::assertSentCount(1);

    travel(Frontdesk::FORM_CACHE_SECONDS + 1)->seconds();
    Livewire::test(RaiseTicket::class)->call('open', thePage(), false);
    Http::assertSentCount(2);
});

it("tells the person and the host when frontdesk's form can't be fetched, and opens nothing", function (mixed $response): void {
    Exceptions::fake();
    Http::fake([FORM_URL => $response]);

    Livewire::test(RaiseTicket::class)
        ->call('open', thePage(), false)
        ->assertActionNotMounted('raiseTicket')
        ->assertNotified("The ticket form didn't open");

    Exceptions::assertReportedCount(1);
})->with([
    'an error' => fn () => Http::response(['message' => 'Server Error'], 500),
    'no connection' => fn () => Http::failedConnection(),
    'a form it no longer understands' => fn () => Http::response(['kinds' => 'bug']),
]);

it("sends the ticket from the host's server, with the reporter, the page's context and an idempotency key", function (): void {
    Http::fake([FORM_URL => Http::response(ticketForm()), TICKETS_URL => raised()]);

    Livewire::withHeaders(['User-Agent' => SAFARI_ON_A_MAC])
        ->test(RaiseTicket::class)
        ->call('open', thePage(), false)
        ->fillForm(aBug())
        ->callMountedAction()
        ->assertActionNotMounted('raiseTicket');

    [$sent] = ticketsSent();

    expect($sent->method())->toBe('POST')
        ->and($sent->hasHeader('Authorization', 'Bearer 1|connected-app-token'))->toBeTrue()
        ->and($sent->header('Idempotency-Key')[0] ?? '')->not->toBeEmpty()
        ->and($sent->hasFile('screenshot'))->toBeFalse()
        ->and(multipartFields($sent))->toEqualCanonicalizing([
            'kind' => 'bug',
            'priority' => 'normal',
            'details[what_happened]' => 'The PDF has no names on it.',
            'details[expected]' => "Each winner's name.",
            'details[steps]' => 'Open an award and print its certificates.',
            'details[where]' => 'https://ark.test/awards/12',
            'reporter[name]' => 'Pat Quinn',
            'reporter[email]' => 'pat.quinn@example.com',
            'context[url]' => 'https://ark.test/awards/12',
            'context[page_title]' => 'Award 12 · ark',
            'context[browser]' => 'Safari 18',
            'context[os]' => 'macOS',
            'context[viewport]' => '1440×900',
            'context[console_errors][0]' => 'TypeError: names is undefined',
            'context[release]' => '2026.12.3',
        ]);
});

it("sends only the chosen kind's details", function (): void {
    Http::fake([FORM_URL => Http::response(ticketForm()), TICKETS_URL => raised()]);

    Livewire::test(RaiseTicket::class)
        ->call('open', thePage(), false)
        ->fillForm(['kind' => 'question', 'details' => ['question' => 'Where?']])
        ->callMountedAction()
        ->assertActionNotMounted('raiseTicket');

    expect(array_keys(array_filter(
        multipartFields(ticketsSent()[0]),
        fn (string $name): bool => str_starts_with($name, 'details'),
        ARRAY_FILTER_USE_KEY,
    )))->toBe(['details[question]']);
});

it('asks for the URL when the bug happened on another page, and sends that URL', function (): void {
    Http::fake([FORM_URL => Http::response(ticketForm()), TICKETS_URL => raised()]);

    $widget = Livewire::test(RaiseTicket::class)
        ->call('open', thePage(), false)
        ->fillForm([...aBug(), 'where' => 'other'])
        ->assertFormFieldVisible('details.where')
        ->callMountedAction()
        ->assertHasFormErrors(['details.where' => 'required'])
        ->fillForm(['details' => ['where' => 'the certificates page']])
        ->callMountedAction()
        ->assertHasFormErrors(['details.where' => 'url']);

    expect(ticketsSent())->toBe([]);

    $widget->fillForm(['details' => ['where' => 'https://ark.test/certificates']])
        ->callMountedAction()
        ->assertActionNotMounted('raiseTicket');

    expect(multipartFields(ticketsSent()[0]))->toMatchArray(['details[where]' => 'https://ark.test/certificates'])
        ->not->toHaveKey('where');
});

it('checks the form against the limits frontdesk gave before sending', function (): void {
    Http::fake([FORM_URL => Http::response(ticketForm())]);

    Livewire::test(RaiseTicket::class)
        ->call('open', thePage(), false)
        ->fillForm(['kind' => 'bug', 'details' => ['what_happened' => '', 'expected' => str_repeat('a', 10001)]])
        ->callMountedAction()
        ->assertHasFormErrors(['details.expected' => 'max', 'details.what_happened' => 'required'])
        ->assertActionMounted('raiseTicket');

    expect(ticketsSent())->toBe([]);
});

it('asks why once a Needed by date is set, and sends both', function (): void {
    Http::fake([FORM_URL => Http::response(ticketForm()), TICKETS_URL => raised()]);
    $neededBy = today()->addWeek()->toDateString();

    Livewire::test(RaiseTicket::class)
        ->call('open', thePage(), false)
        ->fillForm([...aBug(), 'needed_by' => $neededBy])
        ->assertFormFieldVisible('needed_by_reason')
        ->callMountedAction()
        ->assertHasFormErrors(['needed_by_reason' => 'required'])
        ->fillForm(['needed_by_reason' => 'The awards evening is that night.'])
        ->callMountedAction()
        ->assertActionNotMounted('raiseTicket');

    expect(multipartFields(ticketsSent()[0]))->toMatchArray([
        'needed_by' => $neededBy,
        'needed_by_reason' => 'The awards evening is that night.',
    ]);
});

it("turns away a Needed by date that's already gone", function (): void {
    Http::fake([FORM_URL => Http::response(ticketForm())]);

    Livewire::test(RaiseTicket::class)
        ->call('open', thePage(), false)
        ->fillForm([...aBug(), 'needed_by' => today()->subDay()->toDateString(), 'needed_by_reason' => 'It was due.'])
        ->callMountedAction()
        ->assertHasFormErrors(['needed_by'])
        ->assertActionMounted('raiseTicket');

    expect(ticketsSent())->toBe([]);
});

it('confirms the ticket, with a link to it when the reporter has a frontdesk account', function (bool $hasAccount): void {
    Http::fake([FORM_URL => Http::response(ticketForm()), TICKETS_URL => raised($hasAccount)]);

    Livewire::test(RaiseTicket::class)
        ->call('open', thePage(), false)
        ->fillForm(aBug())
        ->callMountedAction()
        ->assertActionNotMounted('raiseTicket')
        ->assertDispatched(RaiseTicket::SENT_EVENT);

    $confirmation = sentNotifications()->sole();

    expect($confirmation['title'])->toBe('Raised GA-123')
        ->and($confirmation['status'])->toBe('success')
        ->and(array_map(fn (array $action): array => [$action['label'], $action['url']], $confirmation['actions']))
        ->toBe($hasAccount ? [['Open in frontdesk', 'https://frontdesk.test/tickets/123']] : []);
})->with(['with an account' => true, 'without one' => false]);

it('links to the ticket only at an address on frontdesk', function (mixed $url): void {
    Http::fake([FORM_URL => Http::response(ticketForm()), TICKETS_URL => raised(url: $url)]);

    Livewire::test(RaiseTicket::class)
        ->call('open', thePage(), false)
        ->fillForm(aBug())
        ->callMountedAction()
        ->assertActionNotMounted('raiseTicket');

    $confirmation = sentNotifications()->sole();

    expect($confirmation['title'])->toBe('Raised GA-123')
        ->and($confirmation['actions'])->toBe([]);
})->with([
    'a script' => ['javascript:alert(1)'],
    'another host' => ['https://frontdesk.test.example.com/tickets/123'],
    'another scheme' => ['http://frontdesk.test/tickets/123'],
    'not an address' => ['https://frontdesk.test/tickets/ 123'],
    'no address' => [null],
    'an address with a line break' => ["https://frontdesk.test/tickets/123\n"],
]);

it('links to the ticket when frontdesk names its default port', function (): void {
    Http::fake([FORM_URL => Http::response(ticketForm()), TICKETS_URL => raised(url: 'https://frontdesk.test:443/tickets/123')]);

    Livewire::test(RaiseTicket::class)->call('open', thePage(), false)->fillForm(aBug())->callMountedAction();

    expect(sentNotifications()->sole()['actions'][0]['url'] ?? null)->toBe('https://frontdesk.test:443/tickets/123');
});

it('keeps the form and what was typed when frontdesk fails, and a retry sends the same idempotency key', function (
    mixed $failure,
    string $reason,
): void {
    Http::fake([
        FORM_URL => Http::response(ticketForm()),
        TICKETS_URL => Http::sequence()->pushResponse($failure)->pushResponse(raised())->pushResponse(raised()),
    ]);

    $widget = Livewire::test(RaiseTicket::class)
        ->call('open', thePage(), false)
        ->fillForm(aBug())
        ->callMountedAction()
        ->assertActionMounted('raiseTicket')
        ->assertSchemaStateSet(['details.steps' => 'Open an award and print its certificates.'])
        ->assertNotDispatched(RaiseTicket::SENT_EVENT);

    $error = sentNotifications()->sole();
    expect($error['title'])->toBe("The ticket wasn't sent")
        ->and($error['status'])->toBe('danger')
        ->and($error['body'])->toContain($reason);

    $widget->callMountedAction()->assertActionNotMounted('raiseTicket')->assertNotified('Raised GA-123');

    [$first, $retry] = ticketsSent();
    expect($retry->header('Idempotency-Key'))->toBe($first->header('Idempotency-Key'));

    $widget->call('open', thePage(), false)->fillForm(aBug())->callMountedAction();

    expect(ticketsSent()[2]->header('Idempotency-Key'))->not->toBe($first->header('Idempotency-Key'));
})->with([
    'frontdesk is down' => [fn () => Http::response(['message' => 'Server Error'], 503), "won't make a second ticket"],
    'too many tickets' => [fn () => Http::response(['message' => 'Too Many Attempts.'], 429), "won't make a second ticket"],
    'the token is refused' => [fn () => Http::response(['message' => 'Unauthenticated.'], 401), "won't make a second ticket"],
    "the token can't raise tickets" => [fn () => Http::response(['message' => 'Invalid ability provided.'], 403), "won't make a second ticket"],
    'a reply without a reference' => [fn () => Http::response(['url' => 'https://frontdesk.test/tickets/123'], 201), "won't make a second ticket"],
    'frontdesk refuses it' => [
        fn () => Http::response(['message' => 'Invalid.', 'errors' => ['reporter.email' => ["The reporter's email field must be a valid email address."]]], 422),
        "The reporter's email field must be a valid email address.",
    ],
    'frontdesk refuses it without naming a field' => [
        fn () => Http::response(['message' => 'This connected app has been switched off.', 'errors' => []], 422),
        'This connected app has been switched off.',
    ],
]);

it("reports frontdesk's failures to the host, but not a ticket frontdesk refuses", function (mixed $failure, ?string $reported): void {
    Exceptions::fake();
    Http::fake([FORM_URL => Http::response(ticketForm()), TICKETS_URL => $failure]);

    Livewire::test(RaiseTicket::class)->call('open', thePage(), false)->fillForm(aBug())->callMountedAction();

    $reported === null ? Exceptions::assertNothingReported() : Exceptions::assertReported($reported);
})->with([
    'frontdesk is down' => [fn () => Http::response(status: 503), RequestException::class],
    'the token is refused' => [fn () => Http::response(['message' => 'Unauthenticated.'], 401), RequestException::class],
    'no connection' => [fn () => Http::failedConnection(), ConnectionException::class],
    'a reply without a reference' => [fn () => Http::response([], 201), UnexpectedValueException::class],
    'frontdesk refuses it' => [fn () => Http::response(['message' => 'Invalid.', 'errors' => ['details.what_happened' => ['Too long.']]], 422), null],
]);

it("keeps the form when frontdesk can't be reached", function (): void {
    Http::fake([FORM_URL => Http::response(ticketForm()), TICKETS_URL => Http::failedConnection()]);

    Livewire::test(RaiseTicket::class)
        ->call('open', thePage(), false)
        ->fillForm(aBug())
        ->callMountedAction()
        ->assertActionMounted('raiseTicket')
        ->assertSchemaStateSet(['details.what_happened' => 'The PDF has no names on it.'])
        ->assertNotified("The ticket wasn't sent");
});

it('uploads the screenshot only once the form is sent, and sends it with the ticket', function (): void {
    Http::fake([FORM_URL => Http::response(ticketForm()), TICKETS_URL => raised()]);

    $widget = Livewire::test(RaiseTicket::class)
        ->call('open', thePage(), true)
        ->fillForm(aBug())
        ->callMountedAction()
        ->assertDispatched(RaiseTicket::UPLOAD_SCREENSHOT_EVENT)
        ->assertActionMounted('raiseTicket');

    expect(ticketsSent())->toBe([]);

    $widget->set('screenshot', aScreenshot())
        ->callMountedAction()
        ->assertActionNotMounted('raiseTicket');

    expect(ticketsSent()[0]->hasFile('screenshot', filename: 'screenshot.png'))->toBeTrue()
        ->and(uploadsKept())->toBe(0);
});

it('asks for the screenshot once, however often Send is pressed while it uploads', function (): void {
    Http::fake([FORM_URL => Http::response(ticketForm())]);

    Livewire::test(RaiseTicket::class)
        ->call('open', thePage(), true)
        ->fillForm(aBug())
        ->callMountedAction()
        ->assertDispatched(RaiseTicket::UPLOAD_SCREENSHOT_EVENT)
        ->callMountedAction()
        ->assertNotDispatched(RaiseTicket::UPLOAD_SCREENSHOT_EVENT)
        ->assertActionMounted('raiseTicket');

    expect(ticketsSent())->toBe([]);
});

it('sends the ticket without a screenshot when its upload fails', function (): void {
    Http::fake([FORM_URL => Http::response(ticketForm()), TICKETS_URL => raised()]);

    Livewire::test(RaiseTicket::class)
        ->call('open', thePage(), true)
        ->fillForm(aBug())
        ->callMountedAction()
        ->assertDispatched(RaiseTicket::UPLOAD_SCREENSHOT_EVENT)
        ->call('skipScreenshot')
        ->callMountedAction()
        ->assertActionNotMounted('raiseTicket');

    expect(ticketsSent()[0]->hasFile('screenshot'))->toBeFalse();
});

it("keeps no upload it didn't ask for, or that a later one replaced", function (): void {
    Http::fake([FORM_URL => Http::response(ticketForm())]);

    $widget = Livewire::test(RaiseTicket::class)
        ->call('open', thePage(), true)
        ->set('screenshot', aScreenshot())
        ->assertSet('screenshot', null);

    expect(uploadsKept())->toBe(0);

    $widget->fillForm(aBug())->callMountedAction()->set('screenshot', aScreenshot())->set('screenshot', aScreenshot());

    expect(FileUploadConfiguration::storage()->files(FileUploadConfiguration::path()))->toHaveCount(2);
});

it('deletes the screenshot when the person closes the form, or opens it again', function (string $method, array $arguments): void {
    Http::fake([FORM_URL => Http::response(ticketForm())]);

    Livewire::test(RaiseTicket::class)
        ->call('open', thePage(), true)
        ->fillForm(aBug())
        ->callMountedAction()
        ->set('screenshot', aScreenshot())
        ->call($method, ...$arguments)
        ->assertSet('screenshot', null);

    expect(uploadsKept())->toBe(0);
})->with([
    'closed' => ['unmountAction', []],
    'opened again with no screenshot' => ['open', [thePage(), false]],
]);

it("turns away and deletes a screenshot frontdesk wouldn't take, and sends the ticket without it", function (Closure $file, array $form): void {
    Http::fake([FORM_URL => Http::response($form), TICKETS_URL => raised()]);

    Livewire::test(RaiseTicket::class)
        ->call('open', thePage(), true)
        ->fillForm(aBug())
        ->callMountedAction()
        ->set('screenshot', $file())
        ->assertSet('screenshot', null)
        ->callMountedAction()
        ->assertActionNotMounted('raiseTicket');

    expect(ticketsSent()[0]->hasFile('screenshot'))->toBeFalse()
        ->and(uploadsKept())->toBe(0);
})->with([
    'a text file' => [fn () => UploadedFile::fake()->createWithContent('notes.txt', 'Not a picture.'), ticketForm()],
    'an SVG' => [fn () => UploadedFile::fake()->createWithContent('screenshot.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'), ticketForm()],
    'a picture over the size frontdesk takes' => [fn () => aScreenshot(), array_replace_recursive(ticketForm(), ['screenshot' => ['max_size' => 10]])],
]);

it('opens the form only through open(), and not again after a send', function (): void {
    Http::fake([FORM_URL => Http::response(ticketForm()), TICKETS_URL => raised()]);

    Livewire::test(RaiseTicket::class)
        ->call('mountAction', 'raiseTicket')
        ->assertActionNotMounted('raiseTicket')
        ->call('open', thePage(), false)
        ->fillForm(aBug())
        ->callMountedAction()
        ->call('mountAction', 'raiseTicket')
        ->assertActionNotMounted('raiseTicket');

    expect(ticketsSent())->toHaveCount(1)
        ->and(ticketsSent()[0]->header('Idempotency-Key')[0] ?? '')->not->toBeEmpty();
});

it('turns away a visitor who is not signed in', function (): void {
    Http::fake([FORM_URL => Http::response(ticketForm())]);
    auth()->logout();

    Livewire::test(RaiseTicket::class)->call('open', thePage(), false)->assertForbidden();

    Http::assertNothingSent();
});

it('refuses every call once the widget is hidden from the person, uploads too', function (string $method, array $arguments): void {
    Http::fake([FORM_URL => Http::response(ticketForm()), TICKETS_URL => raised()]);

    $widget = Livewire::test(RaiseTicket::class)->call('open', thePage(), true)->fillForm(aBug());
    FrontdeskWidget::get()->visible(false);
    $widget->call($method, ...$arguments)->assertForbidden();

    expect(ticketsSent())->toBe([])
        ->and(uploadsKept())->toBe(0);
})->with([
    'opening the form' => ['open', [thePage(), false]],
    'sending the ticket' => ['callMountedAction', []],
    'asking to upload a screenshot' => ['_startUpload', ['screenshot', [['name' => 'screenshot.png', 'size' => 68, 'type' => 'image/png']], false]],
    'skipping the screenshot' => ['skipScreenshot', []],
    'closing the form' => ['unmountAction', []],
]);

it("keeps only what frontdesk takes from the page's context", function (): void {
    Http::fake([FORM_URL => Http::response(ticketForm()), TICKETS_URL => raised()]);

    Livewire::test(RaiseTicket::class)
        ->call('open', [
            'url' => 'javascript:alert(1)',
            'title' => str_repeat('t', 300),
            'viewport' => ['not', 'text'],
            'console_errors' => [...array_map(fn (int $error): string => "Error {$error}", range(1, 24)), '', 42],
            'reporter' => ['email' => 'someone.else@example.com'],
        ], false)
        ->fillForm(aBug())
        ->callMountedAction();

    $fields = multipartFields(ticketsSent()[0]);

    expect($fields)->not->toHaveKeys(['context[url]', 'context[viewport]'])
        ->and($fields['context[page_title]'])->toBe(str_repeat('t', 255))
        ->and($fields['reporter[email]'])->toBe('pat.quinn@example.com')
        ->and(array_values(array_filter($fields, fn (string $name): bool => str_starts_with($name, 'context[console_errors]'), ARRAY_FILTER_USE_KEY)))
        ->toBe(array_map(fn (int $error): string => "Error {$error}", range(5, 24)));
});

it("sends the page's address only when frontdesk would take it", function (string $url): void {
    Http::fake([FORM_URL => Http::response(ticketForm()), TICKETS_URL => raised()]);

    Livewire::test(RaiseTicket::class)
        ->call('open', [...thePage(), 'url' => $url], false)
        ->fillForm(aBug())
        ->callMountedAction();

    expect(multipartFields(ticketsSent()[0]))->not->toHaveKey('context[url]');
})->with([
    'a script' => 'javascript:alert(1)',
    'not an address' => 'https://not an address',
    'another scheme' => 'ftp://ark.test/awards/12',
    'too long' => 'https://ark.test/' . str_repeat('a', 2048),
]);
