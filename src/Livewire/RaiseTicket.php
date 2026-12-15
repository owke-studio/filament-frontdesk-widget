<?php

namespace OwkeStudio\FilamentFrontdeskWidget\Livewire;

use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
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
 * @phpstan-import-type FormKind from Frontdesk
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

    private const string WHERE_CHOICE = 'where';

    private const string THIS_PAGE = 'this_page';

    private const string OTHER_PAGE = 'other';

    private const array KIND_ICONS = [
        'question' => Heroicon::OutlinedQuestionMarkCircle,
        'bug' => Heroicon::OutlinedBugAnt,
        'change' => Heroicon::OutlinedPencilSquare,
        'feature' => Heroicon::OutlinedSparkles,
    ];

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

    public function hydrate(): void
    {
        abort_unless(FrontdeskWidget::get()->isVisible(), 403);
    }

    /**
     * @param  array<array-key, mixed>  $page
     */
    public function open(array $page, bool $hasScreenshot): void
    {
        $this->forgetTicket();

        try {
            $this->ticketForm = Frontdesk::fromConfig()->ticketForm();
        } catch (ConnectionException | RequestException | ValidationException $exception) {
            report($exception);
            $this->notifyFailure(self::line('not_opened.title'), self::line('not_opened.body'));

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
            ->modalHeading(fn (): string => $this->chosenKind()['action'] ?? self::line('form.heading'))
            ->modalDescription(fn (): ?string => match (true) {
                $this->chosenKind() === null => self::line('form.description'),
                $this->hasScreenshot => self::line('form.screenshot_notice'),
                default => null,
            })
            ->modalSubmitActionLabel(self::line('form.send'))
            ->modalSubmitAction(fn (Action $action): Action | false => $this->chosenKind() === null ? false : $action)
            ->slideOver()
            ->modalWidth(Width::FiveExtraLarge)
            ->closeModalByClickingAway(false)
            ->visible(fn (): bool => $this->ticketForm !== [] && $this->idempotencyKey !== null)
            ->fillForm(fn (): array => $this->initialState())
            ->schema(fn (Schema $schema): Schema => $schema->inlineLabel()->components($this->formComponents()))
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
        return [
            'kind' => null,
            'priority' => $this->ticketForm['default_priority'] ?? null,
            self::WHERE_CHOICE => self::THIS_PAGE,
        ];
    }

    /**
     * @return list<ViewField|Group>
     */
    private function formComponents(): array
    {
        if ($this->ticketForm === []) {
            return [];
        }

        $form = $this->ticketForm;

        return [
            ViewField::make('kind')
                ->view('frontdesk-widget::kind-list', [
                    'kinds' => array_map(fn (array $kind): array => [
                        ...$kind,
                        'icon' => self::KIND_ICONS[$kind['value']] ?? Heroicon::OutlinedTicket,
                    ], $form['kinds']),
                ])
                ->hiddenLabel()
                ->inlineLabel(false)
                ->in(array_column($form['kinds'], 'value'))
                ->required()
                ->live(),
            Group::make([
                ...array_map(
                    fn (array $kind): Group => Group::make(array_map($this->detailField(...), $kind['fields']))
                        ->visible(fn (Get $get): bool => $get('kind') === $kind['value']),
                    $form['kinds'],
                ),
                Radio::make('priority')
                    ->label(self::line('form.priority'))
                    ->options(array_column($form['priorities'], 'label', 'value'))
                    ->descriptions(array_column($form['priorities'], 'description', 'value'))
                    ->columns(4)
                    ->extraAttributes(['class' => 'frontdesk-widget-priorities'])
                    ->required(),
                DatePicker::make($form['needed_by']['name'])
                    ->label($form['needed_by']['label'])
                    ->required($form['needed_by']['required'])
                    ->minDate(today())
                    ->live(),
                Textarea::make($form['needed_by_reason']['name'])
                    ->label($form['needed_by_reason']['label'])
                    ->required(fn (Get $get): bool => $form['needed_by_reason']['required'] || filled($get($form['needed_by']['name'])))
                    ->visible(fn (Get $get): bool => filled($get($form['needed_by']['name'])))
                    ->maxLength($form['needed_by_reason']['max_length'])
                    ->rows(2),
            ])->visible(fn (Get $get): bool => filled($get('kind'))),
        ];
    }

    /**
     * @return FormKind|null
     */
    private function chosenKind(): ?array
    {
        $value = $this->getMountedAction()?->getRawData()['kind'] ?? null;

        return Arr::first($this->ticketForm['kinds'] ?? [], fn (array $kind): bool => $kind['value'] === $value);
    }

    /**
     * @param  FormField  $field
     */
    private function detailField(array $field): Textarea | Group
    {
        if ($field['name'] === self::WHERE_FIELD) {
            return $this->whereField($field);
        }

        return Textarea::make($field['name'])
            ->label($field['label'])
            ->placeholder($field['prompt'])
            ->required($field['required'])
            ->maxLength($field['max_length'])
            ->rows(3);
    }

    /**
     * @param  FormField  $field
     */
    private function whereField(array $field): Group
    {
        return Group::make([
            ToggleButtons::make(self::WHERE_CHOICE)
                ->label($field['label'])
                ->options([
                    self::THIS_PAGE => self::line('form.where.this_page'),
                    self::OTHER_PAGE => self::line('form.where.other'),
                ])
                ->grouped()
                ->required()
                ->live(),
            TextInput::make($field['name'])
                ->label($field['label'])
                ->hiddenLabel()
                ->placeholder(self::line('form.where.url_placeholder'))
                ->url()
                ->required()
                ->maxLength(min($field['max_length'] ?? self::MAX_URL_LENGTH, self::MAX_URL_LENGTH))
                ->visible(fn (Get $get): bool => $get(self::WHERE_CHOICE) === self::OTHER_PAGE),
        ]);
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

        if (Arr::pull($data, self::WHERE_CHOICE) === self::THIS_PAGE) {
            data_set($data, self::WHERE_FIELD, $this->page['url'] ?? null);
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
            if ($exception->response->status() !== 422) {
                report($exception);
            }

            $this->notifyFailure(self::line('not_sent.title'), $this->refusal($exception));
            $action->halt();

            return;
        } catch (ConnectionException | UnexpectedValueException $exception) {
            report($exception);
            $this->notifyFailure(self::line('not_sent.title'), self::line('not_sent.unreachable'));
            $action->halt();

            return;
        }

        $notification = Notification::make()
            ->success()
            ->title(self::line('raised.title', ['reference' => $raised->reference]));

        if ($raised->reporterHasAccount && $raised->url !== null) {
            $notification->actions([
                Action::make('open')
                    ->label(self::line('raised.open'))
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
        $retry = self::line('not_sent.refused');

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

    private function notifyFailure(string $title, string $body): void
    {
        Notification::make()
            ->danger()
            ->title($title)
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

    /**
     * @param  array<string, string>  $replace
     */
    private static function line(string $key, array $replace = []): string
    {
        $line = __("frontdesk-widget::frontdesk-widget.{$key}", $replace);

        return is_string($line) ? $line : $key;
    }

    private static function text(mixed $value, int $length): ?string
    {
        return is_string($value) && trim($value) !== '' ? Str::substr(trim($value), 0, $length) : null;
    }
}
