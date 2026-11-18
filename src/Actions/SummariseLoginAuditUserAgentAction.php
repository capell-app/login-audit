<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class SummariseLoginAuditUserAgentAction
{
    use AsFake;
    use AsObject;

    public function handle(?string $userAgent): ?string
    {
        if ($userAgent === null || trim($userAgent) === '') {
            return null;
        }

        $browser = 'Unknown';

        // Specific Chromium variants must precede Chrome and Safari.
        foreach ([
            'Edge' => '/(?:Edg|EdgA|EdgiOS|Edge)\/(\d{1,4})(?:[. ]|$)/',
            'Opera' => '/(?:OPR|Opera)\/(\d{1,4})(?:[. ]|$)/',
            'Chrome' => '/(?:Chrome|CriOS)\/(\d{1,4})(?:[. ]|$)/',
            'Firefox' => '/(?:Firefox|FxiOS)\/(\d{1,4})(?:[. ]|$)/',
            'Safari' => '/Version\/(\d{1,4})[. ].*Safari\//',
            'Internet Explorer' => '/(?:MSIE |rv:)(\d{1,4})(?:[. ]|$)/',
        ] as $family => $pattern) {
            if (preg_match($pattern, $userAgent, $matches) === 1) {
                $browser = $family . ' ' . $matches[1];

                break;
            }
        }

        $platform = match (true) {
            preg_match('/iPhone|iPad|iPod/i', $userAgent) === 1 => 'iOS',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'Windows') => 'Windows',
            preg_match('/Macintosh|Mac OS X/', $userAgent) === 1 => 'macOS',
            str_contains($userAgent, 'CrOS') => 'ChromeOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'Unknown',
        };

        $device = match (true) {
            str_contains($userAgent, 'iPad'),
            $platform === 'Android' && ! str_contains($userAgent, 'Mobile') => 'tablet',
            preg_match('/Mobile|iPhone|iPod/', $userAgent) === 1 => 'mobile',
            in_array($platform, ['Windows', 'macOS', 'ChromeOS', 'Linux'], true) => 'desktop',
            default => 'unknown',
        };

        // No arbitrary token, device model, OS release or minor version survives.
        return $browser . '; ' . $platform . '; ' . $device;
    }
}
