<?php

declare(strict_types=1);

use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Providers\LoginAuditServiceProvider;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Capell\PrivacyCenter\Support\PrivacySubjectExporterRegistry;
use Capell\Tests\Fixtures\Models\User;

it('exports and erases subject login audits through the privacy registries', function (): void {
    app()->singleton(PrivacySubjectEraserRegistry::class);
    app()->singleton(PrivacySubjectExporterRegistry::class);

    $provider = new LoginAuditServiceProvider(app());
    $registerContributors = new ReflectionMethod($provider, 'registerPrivacyCenterContributors');
    $registerContributors->invoke($provider);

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

    $exportRegistry = app(PrivacySubjectExporterRegistry::class);
    $eraserRegistry = app(PrivacySubjectEraserRegistry::class);
    $export = $exportRegistry->export($subject);

    expect($exportRegistry->registeredKeys())->toBe(['login-audit'])
        ->and($eraserRegistry->registeredKeys())->toBe(['login-audit'])
        ->and($export['login-audit']['login_audits'])->toHaveCount(1)
        ->and($export['login-audit']['login_audits'][0]['user_agent'])->toBe('Subject Browser')
        ->and($export['login-audit']['login_audits'][0])->not->toHaveKey('ip_address_hash')
        ->and($export['login-audit']['login_audits'][0])->not->toHaveKey('user_agent_hash')
        ->and($eraserRegistry->anonymize($subject))->toBe(1)
        ->and(LoginAudit::query()->whereKey($otherAudit->getKey())->exists())->toBeTrue()
        ->and(LoginAudit::query()->count())->toBe(1);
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
