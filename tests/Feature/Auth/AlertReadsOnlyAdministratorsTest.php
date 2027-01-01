<?php

declare(strict_types=1);

use Capell\LoginAudit\Actions\SendLoginAuditAdminAlertAction;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;

uses(CreatesAdminUser::class);

it('alerts the administrators without reading the accounts of everybody else', function (): void {
    // Catches: a site with thousands of customers that reads every one of them while somebody signs in.
    $this->actingAsAdmin();
    $administrator = $this->authenticatedUser();
    $people = User::factory()->count(3)->create();
    $log = LoginAudit::factory()->createOne([
        'authenticatable_type' => $administrator->getMorphClass(),
        'authenticatable_id' => $administrator->getKey(),
    ]);
    $administrator->notifications()->delete();

    $othersRead = 0;
    User::retrieved(function (User $user) use ($people, &$othersRead): void {
        $othersRead += $people->contains($user) ? 1 : 0;
    });

    SendLoginAuditAdminAlertAction::run($log, 'new_device');

    expect($administrator->notifications()->count())->toBe(1)
        ->and($othersRead)->toBe(0);
});
