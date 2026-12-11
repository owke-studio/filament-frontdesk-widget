<?php

namespace OwkeStudio\FilamentFrontdeskWidget;

use UnexpectedValueException;

final readonly class RaisedTicket
{
    public function __construct(
        public string $reference,
        public string $url,
        public bool $reporterHasAccount,
    ) {}

    public static function fromResponse(mixed $body): self
    {
        if (! is_array($body) || ! is_string($body['reference'] ?? null) || ! is_string($body['url'] ?? null)) {
            throw new UnexpectedValueException("frontdesk's response doesn't name the ticket it raised.");
        }

        return new self($body['reference'], $body['url'], ($body['reporter_has_account'] ?? false) === true);
    }
}
