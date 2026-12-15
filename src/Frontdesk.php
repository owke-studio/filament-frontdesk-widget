<?php

namespace OwkeStudio\FilamentFrontdeskWidget;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * @phpstan-type FormField array{name: string, label: string, prompt: string|null, required: bool, max_length: int|null, required_with?: string|null}
 * @phpstan-type FormKind array{value: string, action: string, description: string, fields: list<FormField>}
 * @phpstan-type FormPriority array{value: string, label: string, description: string}
 * @phpstan-type ScreenshotLimits array{types: list<string>, extensions: list<string>, max_size: int}
 * @phpstan-type TicketForm array{kinds: list<FormKind>, title: FormField, priorities: list<FormPriority>, default_priority: string, needed_by: FormField, needed_by_reason: FormField, screenshot: ScreenshotLimits}
 */
final readonly class Frontdesk
{
    public const int FORM_CACHE_SECONDS = 300;

    public function __construct(
        private ?string $url,
        #[SensitiveParameter]
        private ?string $token,
    ) {}

    public static function fromConfig(): self
    {
        $url = config('frontdesk-widget.url');
        $token = config('frontdesk-widget.token');

        return new self(
            is_string($url) && self::isSafeAddress(trim($url)) ? rtrim(trim($url), '/') : null,
            is_string($token) && trim($token) !== '' ? trim($token) : null,
        );
    }

    private static function isSafeAddress(string $url): bool
    {
        return str_starts_with($url, 'https://') || (str_starts_with($url, 'http://') && app()->isLocal());
    }

    public function isConfigured(): bool
    {
        return $this->url !== null && $this->token !== null;
    }

    /**
     * @return TicketForm
     *
     * @throws ConnectionException
     * @throws RequestException
     * @throws ValidationException
     */
    public function ticketForm(): array
    {
        /** @var TicketForm */
        return Cache::remember(
            'frontdesk-widget:ticket-form:' . sha1((string) $this->url),
            self::FORM_CACHE_SECONDS,
            fn (): array => self::parseTicketForm($this->request()->timeout(10)->get('ticket-form')->throw()->json()),
        );
    }

    /**
     * @param  array<string, mixed>  $ticket
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function raiseTicket(array $ticket, ?UploadedFile $screenshot, string $idempotencyKey): RaisedTicket
    {
        $request = $this->request()
            ->timeout(30)
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->asMultipart();

        if ($screenshot instanceof UploadedFile) {
            $request->attach(
                'screenshot',
                (string) $screenshot->get(),
                'screenshot.' . ($screenshot->guessExtension() ?? 'png'),
                ['Content-Type' => $screenshot->getMimeType() ?? 'image/png'],
            );
        }

        return RaisedTicket::fromResponse(
            $request->post('tickets', self::multipartFields($ticket))->throw()->json(),
            (string) $this->url,
        );
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private static function parseTicketForm(mixed $body): array
    {
        $field = static fn (string $path): array => [
            $path => ['required', 'array'],
            "{$path}.name" => ['required', 'string'],
            "{$path}.label" => ['required', 'string'],
            "{$path}.prompt" => ['present', 'nullable', 'string'],
            "{$path}.required" => ['required', 'boolean'],
            "{$path}.max_length" => ['present', 'nullable', 'integer'],
            "{$path}.required_with" => ['nullable', 'string'],
        ];

        return Validator::make(is_array($body) ? $body : [], [
            'kinds' => ['required', 'list'],
            'kinds.*.value' => ['required', 'string'],
            'kinds.*.action' => ['required', 'string'],
            'kinds.*.description' => ['required', 'string'],
            'kinds.*.fields' => ['present', 'list'],
            ...$field('kinds.*.fields.*'),
            ...$field('title'),
            'priorities' => ['required', 'list'],
            'priorities.*.value' => ['required', 'string'],
            'priorities.*.label' => ['required', 'string'],
            'priorities.*.description' => ['required', 'string'],
            'default_priority' => ['required', 'string'],
            ...$field('needed_by'),
            ...$field('needed_by_reason'),
            'screenshot' => ['required', 'array'],
            'screenshot.types' => ['required', 'list'],
            'screenshot.types.*' => ['string'],
            'screenshot.extensions' => ['required', 'list'],
            'screenshot.extensions.*' => ['string'],
            'screenshot.max_size' => ['required', 'integer', 'min:1'],
        ])->validate();
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl("{$this->url}/api/v1")
            ->withToken((string) $this->token)
            ->acceptJson()
            ->connectTimeout(5);
    }

    /**
     * Laravel's multipart body doesn't flatten nested arrays, so `reporter.name` goes as `reporter[name]`.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, string>
     */
    private static function multipartFields(array $fields): array
    {
        $flat = [];

        foreach (Arr::dot($fields) as $key => $value) {
            if ($value === null || $value === []) {
                continue;
            }

            $segments = explode('.', (string) $key);
            $name = array_shift($segments) . implode('', array_map(fn (string $segment): string => "[{$segment}]", $segments));
            $flat[$name] = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
        }

        return $flat;
    }
}
