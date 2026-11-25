<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Data;

/**
 * The browser or client a sign-in came from: a stable identifier to compare
 * against earlier rows, and a short label for people reading the audit.
 */
final readonly class LoginDeviceData
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}
}
