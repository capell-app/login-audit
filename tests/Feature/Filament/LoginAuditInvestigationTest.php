<?php

declare(strict_types=1);

use Capell\LoginAudit\Data\LoginAuditEventData;
use Capell\LoginAudit\Enums\LoginAuditOutcome;
use Capell\LoginAudit\Enums\LoginAuditSessionState;
use Capell\LoginAudit\Filament\Resources\LoginAudits\Schemas\LoginAuditInfolist;
use Capell\LoginAudit\Filament\Resources\LoginAudits\Tables\LoginAuditsTable;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Infolists\Components\TextEntry;
use Illuminate\Support\Facades\DB;

uses(CreatesAdminUser::class);

/**
 * @param  array<string, mixed>  $attributes
 */
function makeLoginAudit(array $attributes = []): LoginAudit
{
    $user = User::factory()->create(['name' => 'Ben Johnson']);

    return LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'login_successful' => true,
        'login_at' => now()->subHour(),
        'logout_at' => null,
        'user_agent' => 'Mozilla/5.0 (Macintosh) Chrome/120.0',
        'device_name' => null,
        'is_trusted' => false,
        'location' => ['city' => 'Leeds', 'country' => 'United Kingdom'],
        ...$attributes,
    ]);
}

it('projects a successful active login into a readable event', function (): void {
    $event = LoginAuditEventData::fromRecord(makeLoginAudit());

    expect($event->outcome)->toBe(LoginAuditOutcome::Successful)
        ->and($event->outcomeLabel())->toBe('Successful')
        ->and($event->sessionState)->toBe(LoginAuditSessionState::Active)
        ->and($event->sessionState->label())->toBe('Active')
        ->and($event->userLabel())->toBe('Ben Johnson')
        ->and($event->userMissing)->toBeFalse()
        ->and($event->location)->toBe('Leeds, United Kingdom')
        ->and($event->suspiciousSummary())->toBeNull();
});

it('projects a failed attempt as having no session', function (): void {
    $event = LoginAuditEventData::fromRecord(makeLoginAudit([
        'login_successful' => false,
    ]));

    expect($event->outcome)->toBe(LoginAuditOutcome::Failed)
        ->and($event->outcomeLabel())->toBe('Failed')
        ->and($event->outcome->color())->toBe('danger')
        ->and($event->sessionState)->toBe(LoginAuditSessionState::NotApplicable)
        ->and($event->sessionState->label())->toBe('No session');
});

it('projects a closed session as ended', function (): void {
    $event = LoginAuditEventData::fromRecord(makeLoginAudit([
        'logout_at' => now(),
    ]));

    expect($event->sessionState)->toBe(LoginAuditSessionState::Ended)
        ->and($event->endedAt)->not->toBeNull();
});

it('decodes typed suspicious findings into operator readable messages', function (): void {
    $event = LoginAuditEventData::fromRecord(makeLoginAudit([
        'is_suspicious' => true,
        'suspicious_reason' => json_encode([
            ['type' => 'multiple_failed_logins', 'message' => '5 failed login attempts in 60 minutes'],
            ['type' => 'rapid_location_change', 'message' => 'Login from multiple countries within the configured window'],
        ], JSON_THROW_ON_ERROR),
    ]));

    expect($event->isSuspicious)->toBeTrue()
        ->and($event->suspiciousFindings)->toBe([
            '5 failed login attempts in 60 minutes',
            'Login from multiple countries within the configured window',
        ])
        ->and($event->suspiciousSummary())->toContain('5 failed login attempts');
});

it('falls back to the raw reason for legacy non json findings', function (): void {
    $event = LoginAuditEventData::fromRecord(makeLoginAudit([
        'is_suspicious' => true,
        'suspicious_reason' => 'Legacy sentence reason',
    ]));

    expect($event->suspiciousFindings)->toBe(['Legacy sentence reason'])
        ->and($event->suspiciousSummary())->toBe('Legacy sentence reason');
});

it('summarises a flagged row that carries no decodable reason', function (): void {
    $event = LoginAuditEventData::fromRecord(makeLoginAudit([
        'is_suspicious' => true,
        'suspicious_reason' => null,
    ]));

    expect($event->suspiciousFindings)->toBe([])
        ->and($event->suspiciousSummary())->toBe(__('capell-login-audit::settings.suspicious_unspecified'));
});

it('marks an orphaned authenticatable as missing without throwing', function (): void {
    $record = new LoginAudit;
    $record->forceFill([
        'authenticatable_type' => (new User)->getMorphClass(),
        'authenticatable_id' => 999_999,
        'login_at' => now(),
        'login_successful' => true,
    ]);
    $record->save();

    $event = LoginAuditEventData::fromRecord($record);

    expect($event->userMissing)->toBeTrue()
        ->and($event->userLabel())->toBe(__('capell-admin::generic.missing'));
});

it('labels a missing device and derives a browser when one was captured', function (): void {
    $withoutDevice = LoginAuditEventData::fromRecord(makeLoginAudit([
        'user_agent' => null,
    ]));
    $withBrowser = LoginAuditEventData::fromRecord(makeLoginAudit());
    $withDevice = LoginAuditEventData::fromRecord(makeLoginAudit([
        'device_name' => 'Ben MacBook',
    ]));

    expect($withoutDevice->deviceLabel)->toBeNull()
        ->and($withoutDevice->deviceLabelOrMissing())->toBe(__('capell-admin::generic.missing'))
        ->and($withBrowser->deviceLabel)->toBe('Chrome')
        ->and($withDevice->deviceLabel)->toBe('Ben MacBook');
});

it('abbreviates the ip fingerprint in the table and keeps the full value for the detail action', function (): void {
    $record = makeLoginAudit(['ip_address' => '203.0.113.10']);
    $event = LoginAuditEventData::fromRecord($record->refresh());

    expect($event->ipFingerprint)->toBeString()
        ->and(mb_strlen((string) $event->ipFingerprint))->toBe(64)
        ->and($event->ipFingerprintLabel())->toBe(mb_substr((string) $event->ipFingerprint, 0, 12) . '…')
        ->and($event->ipFingerprintLabel())->not->toContain('203.0.113.10')
        ->and($event->ipTrackingUnavailable)->toBeFalse();
});

it('states that the ip fingerprint is untracked when tracking is disabled', function (): void {
    $event = LoginAuditEventData::fromRecord(makeLoginAudit([
        'ip_address' => null,
    ]));

    expect($event->ipFingerprint)->toBeNull()
        ->and($event->ipTrackingUnavailable)->toBeTrue()
        ->and($event->ipFingerprintLabel())->toBe(__('capell-login-audit::settings.ip_fingerprint_untracked'));
});

it('never renders a plaintext ip address in the projection', function (): void {
    $event = LoginAuditEventData::fromRecord(makeLoginAudit(['ip_address' => '203.0.113.10']));

    expect(json_encode($event->toArray(), JSON_THROW_ON_ERROR))->not->toContain('203.0.113.10');
});

it('filters by outcome session state and suspicion at the database level', function (): void {
    $active = makeLoginAudit();
    $ended = makeLoginAudit(['logout_at' => now()]);
    $failed = makeLoginAudit(['login_successful' => false]);

    $successfulIds = LoginAuditsTable::applyOutcomeFilter(LoginAudit::query(), 'successful')->pluck('id');
    $failedIds = LoginAuditsTable::applyOutcomeFilter(LoginAudit::query(), 'failed')->pluck('id');
    $activeIds = LoginAuditsTable::applySessionStateFilter(LoginAudit::query(), 'active')->pluck('id');
    $endedIds = LoginAuditsTable::applySessionStateFilter(LoginAudit::query(), 'ended')->pluck('id');
    $unfiltered = LoginAuditsTable::applySessionStateFilter(LoginAudit::query(), null)->pluck('id');

    expect($successfulIds)->toContain($active->getKey(), $ended->getKey())
        ->and($successfulIds)->not->toContain($failed->getKey())
        ->and($failedIds)->toContain($failed->getKey())
        ->and($activeIds)->toContain($active->getKey())
        ->and($activeIds)->not->toContain($ended->getKey())
        ->and($activeIds)->not->toContain($failed->getKey())
        ->and($endedIds)->toContain($ended->getKey())
        ->and($unfiltered->count())->toBe(3);
});

it('projects an eager loaded page without issuing a query per row', function (): void {
    makeLoginAudit();
    makeLoginAudit();
    makeLoginAudit();

    $records = LoginAudit::query()->with('authenticatable')->get();

    DB::enableQueryLog();
    DB::flushQueryLog();

    $records->each(fn (LoginAudit $record): LoginAuditEventData => LoginAuditEventData::fromRecord($record));

    expect(DB::getQueryLog())->toBe([]);

    DB::disableQueryLog();
});

it('discloses full investigation detail in the row detail schema', function (): void {
    $event = LoginAuditEventData::fromRecord(makeLoginAudit([
        'is_suspicious' => true,
        'suspicious_reason' => json_encode([['type' => 'unusual_login_time', 'message' => 'Login at unusual time: 3:00']], JSON_THROW_ON_ERROR),
    ]));

    $names = [];

    foreach (LoginAuditInfolist::components($event) as $section) {
        $childComponents = (new ReflectionProperty($section, 'childComponents'))->getValue($section);
        $defaultComponents = is_array($childComponents) ? ($childComponents['default'] ?? []) : [];

        if (! is_array($defaultComponents)) {
            continue;
        }

        foreach ($defaultComponents as $entry) {
            if ($entry instanceof TextEntry) {
                $names[] = $entry->getName();
            }
        }
    }

    expect($names)->toContain('user_agent', 'location', 'ip_address_hash', 'is_trusted', 'last_activity_at', 'logout_at', 'suspicious_findings');
});

it('offers a row detail action on the access log index', function (): void {
    $action = LoginAuditsTable::inspectAction();

    expect($action->getName())->toBe('inspectLoginAudit')
        ->and($action->getLabel())->toBe(__('capell-login-audit::settings.inspect'));
});

it('gates the fingerprint disclosure behind the login audit view ability', function (): void {
    $record = makeLoginAudit();
    $action = LoginAuditsTable::inspectAction()->record($record);

    test()->actingAsUser();

    expect($action->isAuthorized())->toBeFalse();

    test()->actingAsAdmin();

    expect($action->isAuthorized())->toBeTrue();
});
