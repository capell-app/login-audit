<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Data;

use Capell\LoginAudit\Models\LoginAudit;
use Spatie\LaravelData\Data;

final class ProcessedLoginAuditData extends Data
{
    public function __construct(
        public readonly LoginAudit $loginAudit,
        public readonly ?string $alertType,
    ) {}
}
