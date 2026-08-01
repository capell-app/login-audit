<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Tests\Fixtures;

use Capell\LoginAudit\Observers\ProcessCreatedLoginAuditObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Rappasoft\LaravelAuthenticationLog\Models\AuthenticationLog;

#[ObservedBy(ProcessCreatedLoginAuditObserver::class)]
final class AfterCommitAuthenticationLog extends AuthenticationLog {}
