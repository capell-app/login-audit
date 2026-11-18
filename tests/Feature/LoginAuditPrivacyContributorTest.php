<?php

declare(strict_types=1);

use Capell\Core\Data\Privacy\PrivacyErasureReceiptData;
use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\Core\Enums\PrivacyErasureMode;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Packages\InstalledRuntimeLifecycle;
use Capell\Core\Support\Privacy\PrivacySubjectRegistry;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Providers\LoginAuditServiceProvider;
use Capell\Tests\Fixtures\Models\User;

it('exports and erases subject login audits through the Core privacy registry', function (): void {
    CapellCore::forcePackageInstalled(LoginAuditServiceProvider::$packageName);
    app()->instance(InstalledRuntimeLifecycle::class, new InstalledRuntimeLifecycle(app()));
    app()->forgetInstance(PrivacySubjectRegistry::class);
    app()->register(LoginAuditServiceProvider::class, force: true);

    $subject = User::factory()->create();
    $otherSubject = User::factory()->create();

    LoginAudit::factory()->create([
        'authenticatable_type' => $subject->getMorphClass(),
        'authenticatable_id' => $subject->getKey(),
        'ip_address' => '203.0.113.10',
        'user_agent' => 'Subject Browser',
    ]);
    $otherAudit = LoginAudit::factory()->create([
        'authenticatable_type' => $otherSubject->getMorphClass(),
        'authenticatable_id' => $otherSubject->getKey(),
    ]);

    $registry = resolve(PrivacySubjectRegistry::class);
    $privacySubject = PrivacySubject::forModel($subject);
    $export = $registry->export($privacySubject);
    $exportedAudits = $export['login-audit']->data['login_audits'] ?? null;
    $exportedAudit = is_array($exportedAudits) && is_array($exportedAudits[0] ?? null) ? $exportedAudits[0] : [];
    $result = $registry->erase($privacySubject, PrivacyErasureMode::Delete);
    $loginAuditReceipts = array_values(array_filter(
        $result->receipts,
        static fn (PrivacyErasureReceiptData $receipt): bool => $receipt->contributor === 'login-audit',
    ));

    expect(array_keys($registry->exporters()))->toContain('login-audit')
        ->and(array_keys($registry->erasers()))->toContain('login-audit')
        ->and($exportedAudits)->toHaveCount(1)
        ->and($exportedAudit['user_agent'] ?? null)->toBe('Unknown; Unknown; unknown')
        ->and(json_encode($exportedAudit))->not->toContain('Subject Browser')
        ->and($exportedAudit)->not->toHaveKey('ip_address_hash')
        ->and($exportedAudit)->not->toHaveKey('user_agent_hash')
        ->and($result->failures)->toBe([])
        ->and($loginAuditReceipts)->toHaveCount(1)
        ->and($loginAuditReceipts[0]->contributor)->toBe('login-audit')
        ->and($loginAuditReceipts[0]->affectedRecords)->toBe(1)
        ->and(LoginAudit::query()->whereKey($otherAudit->getKey())->exists())->toBeTrue()
        ->and(LoginAudit::query()->count())->toBe(1)
        ->and($registry->export($privacySubject))->not->toHaveKey('login-audit');
});

it('uses keyed hashes for retained login audit fingerprints', function (): void {
    config()->set('login-audit.hash_secret', 'first-secret');
    $firstHash = LoginAudit::ipAddressHash('203.0.113.10');

    config()->set('login-audit.hash_secret', 'second-secret');
    $secondHash = LoginAudit::ipAddressHash('203.0.113.10');

    expect($firstHash)->toHaveLength(64)
        ->and($secondHash)->toHaveLength(64)
        ->and($firstHash)->not->toBe($secondHash)
        ->and($firstHash)->not->toBe(hash('sha256', '203.0.113.10'));
});
