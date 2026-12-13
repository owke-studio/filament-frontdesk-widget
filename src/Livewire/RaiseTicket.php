<?php

namespace OwkeStudio\FilamentFrontdeskWidget\Livewire;

use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component as SchemaComponent;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Image;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Features\SupportFileUploads\WithFileUploads;
use OwkeStudio\FilamentFrontdeskWidget\Frontdesk;
use OwkeStudio\FilamentFrontdeskWidget\FrontdeskWidget;
use OwkeStudio\FilamentFrontdeskWidget\UserAgent;
use UnexpectedValueException;

/**
 * @phpstan-import-type TicketForm from Frontdesk
 * @phpstan-import-type FormField from Frontdesk
 * @phpstan-import-type ScreenshotLimits from Frontdesk
 */
final class RaiseTicket extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions {
        unmountAction as private unmountFilamentAction;
    }
    use InteractsWithSchemas;
    use WithFileUploads;

    private const string WHERE_FIELD = 'details.where';

    private const string BUG = 'bug';

    private const int MAX_CONSOLE_ERRORS = 20;

    private const int MAX_URL_LENGTH = 2048;

    public const string SENT_EVENT = 'frontdesk-widget-sent';

    public const string UPLOAD_SCREENSHOT_EVENT = 'frontdesk-widget-upload-screenshot';

    /** @var TicketForm|array{} */
    #[Locked]
    public array $ticketForm = [];

    /** @var array<string, string|list<string>|null> */
    #[Locked]
    public array $page = [];

    #[Locked]
    public ?string $idempotencyKey = null;

    #[Locked]
    public string $userAgent = '';

    #[Locked]
    public bool $hasScreenshot = false;

    #[Locked]
    public bool $screenshotRequested = false;

    public ?TemporaryUploadedFile $screenshot = null;

    public function mount(): void
    {
        $this->userAgent = (string) request()->userAgent();
    }

    /**
     * @param  array<array-key, mixed>  $page
     */
    public function open(array $page, bool $hasScreenshot): void
    {
        abort_unless(FrontdeskWidget::get()->isVisible(), 403);

        $this->forgetTicket();

        try {
            $this->ticketForm = Frontdesk::fromConfig()->ticketForm();
        } catch (ConnectionException | RequestException | ValidationException) {
            $this->notifyFailure(__("frontdesk can't be reached just now. Try again in a minute."));

            return;
        }

        $this->hasScreenshot = $hasScreenshot;
        $this->page = $this->pageContext($page);
        $this->idempotencyKey = (string) Str::uuid();

        $this->mountAction('raiseTicket');
    }

    public function skipScreenshot(): void
    {
        $this->hasScreenshot = false;
        $this->discardScreenshot();
    }

    public function updatingScreenshot(): void
    {
        $this->discardScreenshot();
    }

    public function updatedScreenshot(): void
    {
        if (! FrontdeskWidget::get()->isVisible()) {
            $this->discardScreenshot();

            abort(403);
        }

        if (! ($this->hasScreenshot && $this->screenshotRequested)) {
            $this->discardScreenshot();

            return;
        }

        $this->discardScreenshotUnlessWithin($this->ticketForm['screenshot'] ?? null);

        if ($this->screenshot === null) {
            $this->hasScreenshot = false;
        }
    }

    public function unmountAction(bool | string | null $cancelParentActions = null): void
    {
        $this->unmountFilamentAction($cancelParentActions);

        if ($this->mountedActions === []) {
            $this->forgetTicket();
        }
    }

    public function raiseTicketAction(): Action
    {
        return Action::make('raiseTicket')
            ->modalHeading(__('Raise a ticket'))
            ->modalSubmitActionLabel(__('Send'))
            ->slideOver()
            ->visible(fn (): bool => $this->ticketForm !== []
                && $this->idempotencyKey !== null
                && FrontdeskWidget::get()->isVisible())
            ->fillForm(fn (): array => $this->initialState())
            ->schema(fn (): array => $this->formComponents())
            ->action(fn (array $data, Action $action) => $this->send($data, $action));
    }

    public function render(): View
    {
        return view('frontdesk-widget::raise-ticket');
    }

    /**
     * @return array<string, mixed>
     */
    private function initialState(): array
    {
        $kinds = array_column($this->ticketForm['kinds'] ?? [], 'value');
        $url = $this->page['url'] ?? null;
        $title = $this->page['page_title'] ?? null;

        return Arr::undot([
            'kind' => in_array(self::BUG, $kinds, true) ? self::BUG : null,
            'priority' => $this->ticketForm['default_priority'] ?? null,
            self::WHERE_FIELD => is_string($title) && is_string($url) ? "{$title} ({$url})" : ($url ?? $title),
        ]);
    }

    /**
     * @return list<SchemaComponent|TextInput|Radio>
     */
    private function formComponents(): array
    {
        if ($this->ticketForm === []) {
            return [];
        }

        $form = $this->ticketForm;

        return [
            Radio::make('kind')
                ->hiddenLabel()
                ->options(array_column($form['kinds'], 'action', 'value'))
                ->descriptions(array_column($form['kinds'], 'description', 'value'))
                ->required()
                ->live(),
            TextInput::make($form['title']['name'])
                ->label($form['title']['label'])
                ->placeholder($form['title']['prompt'])
                ->required($form['title']['required'])
                ->maxLength($form['title']['max_length']),
            ...array_map(
                fn (array $kind): Group => Group::make(array_map($this->detailField(...), $kind['fields']))
                    ->visible(fn (Get $get): bool => $get('kind') === $kind['value']),
                $form['kinds'],
            ),
            Radio::make('priority')
                ->label(__('Priority'))
                ->options(array_column($form['priorities'], 'label', 'value'))
                ->descriptions(array_column($form['priorities'], 'description', 'value'))
                ->required(),
            Section::make(__('Screenshot'))
                ->description(__('Of the page as you saw it. Remove it if it shows something frontdesk shouldn’t.'))
                ->schema([
                    Image::make('', __('Screenshot of the page'))
                        ->imageWidth('100%')
                        ->imageHeight('auto')
                        ->extraAttributes(['x-bind:src' => 'screenshotUrl', 'wire:ignore' => true]),
                    Actions::make([
                        Action::make('removeScreenshot')
                            ->label(__('Remove'))
                            ->color('danger')
                            ->link()
                            ->action(fn () => $this->skipScreenshot()),
                    ])->key('screenshotActions'),
                ])
                ->visible(fn (): bool => $this->hasScreenshot),
        ];
    }

    /**
     * @param  FormField  $field
     */
    private function detailField(array $field): Textarea
    {
        return Textarea::make($field['name'])
            ->label($field['label'])
            ->placeholder($field['prompt'])
            ->required($field['required'])
            ->maxLength($field['max_length'])
            ->rows(3);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function send(array $data, Action $action): void
    {
        if ($this->hasScreenshot && $this->screenshot === null) {
            $this->requestScreenshot();
            $action->halt();

            return;
        }

        $user = filament()->auth()->user();

        try {
            $raised = Frontdesk::fromConfig()->raiseTicket(
                [
                    ...$data,
                    'reporter' => [
                        'name' => $user === null ? null : filament()->getUserName($user),
                        'email' => data_get($user, 'email'),
                    ],
                    'context' => [...$this->page, 'release' => self::text(config('frontdesk-widget.release'), 255)],
                ],
                $this->screenshot,
                (string) $this->idempotencyKey,
            );
        } catch (RequestException $exception) {
            $this->notifyFailure($this->refusal($exception));
            $action->halt();

            return;
        } catch (ConnectionException | UnexpectedValueException) {
            $this->notifyFailure(__("frontdesk can't be reached just now. Try again: it won't make a second ticket."));
            $action->halt();

            return;
        }

        $notification = Notification::make()
            ->success()
            ->title(__('Raised :reference', ['reference' => $raised->reference]));

        if ($raised->reporterHasAccount && $raised->url !== null) {
            $notification->actions([
                Action::make('open')
                    ->label(__('Open in frontdesk'))
                    ->url($raised->url, shouldOpenInNewTab: true),
            ]);
        }

        $notification->send();

        $this->forgetTicket();
        $this->dispatch(self::SENT_EVENT);
    }

    private function requestScreenshot(): void
    {
        if ($this->screenshotRequested) {
            return;
        }

        $this->screenshotRequested = true;
        $this->dispatch(self::UPLOAD_SCREENSHOT_EVENT);
    }

    private function forgetTicket(): void
    {
        $this->hasScreenshot = false;
        $this->screenshotRequested = false;
        $this->discardScreenshot();
        $this->ticketForm = [];
        $this->page = [];
        $this->idempotencyKey = null;
    }

    private function discardScreenshot(): void
    {
        if ($this->screenshot === null) {
            return;
        }

        // Livewire keeps a .json sidecar beside each upload, which delete() leaves behind.
        FileUploadConfiguration::storage()->delete(FileUploadConfiguration::path($this->screenshot->getFilename() . '.json'));
        $this->screenshot->delete();
        $this->screenshot = null;
    }

    /**
     * @param  ScreenshotLimits|null  $limits
     */
    private function discardScreenshotUnlessWithin(?array $limits): void
    {
        $screenshot = $this->screenshot;

        if ($screenshot === null) {
            return;
        }

        $fits = $limits !== null
            && $screenshot->exists()
            && in_array($screenshot->getMimeType(), $limits['types'], true)
            && in_array($screenshot->guessExtension(), $limits['extensions'], true)
            && $screenshot->getSize() <= $limits['max_size'];

        if (! $fits) {
            $this->discardScreenshot();
        }
    }

    private function refusal(RequestException $exception): string
    {
        $response = $exception->response;
        $retry = __("frontdesk couldn't take the ticket just now. Try again: it won't make a second ticket.");

        if ($response->status() !== 422) {
            return $retry;
        }

        $errors = collect(Arr::wrap($response->json('errors')))
            ->flatten()
            ->filter(fn (mixed $error): bool => is_string($error) && trim($error) !== '');

        return $errors->isNotEmpty()
            ? $errors->implode(' ')
            : (self::text($response->json('message'), 1000) ?? $retry);
    }

    private function notifyFailure(string $body): void
    {
        Notification::make()
            ->danger()
            ->title(__("The ticket wasn't sent"))
            ->body($body)
            ->persistent()
            ->send();
    }

    /**
     * @param  array<array-key, mixed>  $page
     * @return array<string, string|list<string>|null>
     */
    private function pageContext(array $page): array
    {
        $agent = new UserAgent($this->userAgent);
        $url = self::text($page['url'] ?? null, PHP_INT_MAX);
        $errors = is_array($page['console_errors'] ?? null) ? $page['console_errors'] : [];

        return [
            'url' => $url !== null && Str::length($url) <= self::MAX_URL_LENGTH && Str::isUrl($url, ['http', 'https']) ? $url : null,
            'page_title' => self::text($page['title'] ?? null, 255),
            'browser' => $agent->browser(),
            'os' => $agent->os(),
            'viewport' => self::text($page['viewport'] ?? null, 50),
            'console_errors' => array_slice(
                array_values(array_filter(
                    array_map(fn (mixed $error): ?string => self::text($error, 1000), $errors),
                    fn (?string $error): bool => $error !== null,
                )),
                -self::MAX_CONSOLE_ERRORS,
            ),
        ];
    }

    private static function text(mixed $value, int $length): ?string
    {
        return is_string($value) && trim($value) !== '' ? Str::substr(trim($value), 0, $length) : null;
    }
}
