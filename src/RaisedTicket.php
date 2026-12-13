<?php

namespace OwkeStudio\FilamentFrontdeskWidget;

use Illuminate\Support\Str;
use UnexpectedValueException;

final readonly class RaisedTicket
{
    private const array DEFAULT_PORTS = ['http' => 80, 'https' => 443];

    public function __construct(
        public string $reference,
        public ?string $url,
        public bool $reporterHasAccount,
    ) {}

    public static function fromResponse(mixed $body, string $frontdeskUrl): self
    {
        if (! is_array($body) || ! is_string($body['reference'] ?? null)) {
            throw new UnexpectedValueException("frontdesk's response doesn't name the ticket it raised.");
        }

        return new self(
            $body['reference'],
            self::sameOrigin($body['url'] ?? null, $frontdeskUrl) ? $body['url'] : null,
            ($body['reporter_has_account'] ?? false) === true,
        );
    }

    /**
     * @phpstan-assert-if-true string $url
     */
    private static function sameOrigin(mixed $url, string $frontdeskUrl): bool
    {
        if (! is_string($url) || preg_match('/\s/', $url) === 1 || ! Str::isUrl($url, ['http', 'https'])) {
            return false;
        }

        $origin = function (string $url): array {
            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

            return [$scheme, strtolower((string) parse_url($url, PHP_URL_HOST)), parse_url($url, PHP_URL_PORT) ?? self::DEFAULT_PORTS[$scheme] ?? null];
        };

        return $origin($url) === $origin($frontdeskUrl);
    }
}
