<?php

namespace OwkeStudio\FilamentFrontdeskWidget;

final readonly class UserAgent
{
    private const array BROWSERS = [
        'EdgiOS' => 'Edge',
        'EdgA' => 'Edge',
        'Edg' => 'Edge',
        'OPR' => 'Opera',
        'Firefox' => 'Firefox',
        'FxiOS' => 'Firefox',
        'CriOS' => 'Chrome',
        'Chrome' => 'Chrome',
        'Version' => 'Safari',
    ];

    private const array SYSTEMS = [
        '/iPhone|iPad/' => 'iOS',
        '/Android/' => 'Android',
        '/CrOS/' => 'ChromeOS',
        '/Windows/' => 'Windows',
        '/Mac OS X/' => 'macOS',
        '/Linux/' => 'Linux',
    ];

    public function __construct(private string $agent) {}

    public function browser(): ?string
    {
        foreach (self::BROWSERS as $token => $name) {
            if (preg_match("~\\b{$token}/(\\d{1,5})~", $this->agent, $match) === 1) {
                return "{$name} {$match[1]}";
            }
        }

        return null;
    }

    public function os(): ?string
    {
        foreach (self::SYSTEMS as $pattern => $name) {
            if (preg_match($pattern, $this->agent) === 1) {
                return $name;
            }
        }

        return null;
    }
}
