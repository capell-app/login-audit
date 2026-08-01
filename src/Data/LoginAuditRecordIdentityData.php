<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Data;

use Rappasoft\LaravelAuthenticationLog\Models\AuthenticationLog;
use Spatie\LaravelData\Data;
use UnexpectedValueException;

final class LoginAuditRecordIdentityData extends Data
{
    public function __construct(
        public readonly int|string $recordKey,
        public readonly string $recordKeyName,
        public readonly ?string $connectionName,
        public readonly string $tableName,
    ) {}

    public static function fromAuthenticationLog(AuthenticationLog $authenticationLog): self
    {
        $recordKey = $authenticationLog->getKey();

        if (! is_int($recordKey) && ! is_string($recordKey)) {
            throw new UnexpectedValueException('A created login audit must have an integer or string record key.');
        }

        return new self(
            recordKey: $recordKey,
            recordKeyName: $authenticationLog->getKeyName(),
            connectionName: $authenticationLog->getConnectionName(),
            tableName: $authenticationLog->getTable(),
        );
    }
}
