<?php

declare(strict_types=1);

use Capell\LoginAudit\Data\LoginAuditEventData;
use Capell\LoginAudit\Models\LoginAudit;
use Rappasoft\LaravelAuthenticationLog\Models\AuthenticationLog;

it('stores only a coarse user agent summary on package and vendor audit rows', function (bool $vendorModel, ?string $raw, ?string $summary): void {
    $audit = $vendorModel ? new AuthenticationLog : new LoginAudit;
    $audit->forceFill([
        'authenticatable_type' => 'user',
        'authenticatable_id' => 999999,
        'user_agent' => $raw,
        'login_at' => now(),
        'login_successful' => true,
    ])->save();

    expect($audit->refresh()->getAttribute('user_agent'))->toBe($summary)
        ->and($audit->getAttribute('user_agent_hash'))->toBe(LoginAudit::userAgentHash($raw));

    $audit->setAttribute('last_activity_at', now()->addMinute());
    $audit->save();

    expect($audit->refresh()->getAttribute('user_agent'))->toBe($summary)
        ->and($audit->getAttribute('user_agent_hash'))->toBe(LoginAudit::userAgentHash($raw));
})->with(['package model' => false, 'vendor model' => true])->with([
    'chrome' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0.6778.85 Safari/537.36 private-token', 'Chrome 131; Windows; desktop'],
    'edge' => ['Mozilla/5.0 (Windows NT 10.0) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.1.2', 'Edge 131; Windows; desktop'],
    'opera' => ['Mozilla/5.0 (X11; Linux x86_64) Chrome/131.0.0.0 OPR/115.0.1.2', 'Opera 115; Linux; desktop'],
    'iphone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) Version/18.1 Mobile/15E148 Safari/604.1', 'Safari 18; iOS; mobile'],
    'ipad' => ['Mozilla/5.0 (iPad; CPU OS 18_1 like Mac OS X) Version/18.1 Mobile/15E148 Safari/604.1', 'Safari 18; iOS; tablet'],
    'android' => ['Mozilla/5.0 (Linux; Android 14; Pixel 8) Chrome/130.0.1.2 Mobile Safari/537.36', 'Chrome 130; Android; mobile'],
    'android tablet' => ['Mozilla/5.0 (Linux; Android 14; Tablet Model) Chrome/130.0.1.2 Safari/537.36', 'Chrome 130; Android; tablet'],
    'firefox' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 14.7) Gecko/20100101 Firefox/132.0', 'Firefox 132; macOS; desktop'],
    'unknown' => ['Private client/123.456 unique-customer-id', 'Unknown; Unknown; unknown'],
    'empty' => ['', null],
    'missing' => [null, null],
]);

it('leaves legacy raw values and their lookup hashes unchanged during activity updates', function (): void {
    $raw = 'Legacy private user agent/1.2.3';
    $audit = LoginAudit::factory()->create();
    $audit->getConnection()->table($audit->getTable())->where('id', $audit->id)->update([
        'user_agent' => $raw,
        'user_agent_hash' => LoginAudit::userAgentHash($raw),
    ]);
    $audit->refresh()->update(['last_activity_at' => now()->addMinute()]);

    expect($audit->refresh()->user_agent)->toBe($raw)
        ->and($audit->user_agent_hash)->toBe(LoginAudit::userAgentHash($raw));
});

it('retains browser labels when rendering normalised device summaries', function (): void {
    $audit = LoginAudit::factory()->create([
        'device_name' => null,
        'user_agent' => 'Mozilla/5.0 (X11; Linux x86_64) Chrome/131.0.0.0 OPR/115.0.1.2',
    ]);

    expect(LoginAuditEventData::fromRecord($audit)->deviceLabel)->toBe('Opera');
});
