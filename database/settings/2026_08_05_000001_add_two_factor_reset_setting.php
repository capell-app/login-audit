<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        if (! $this->migrator->exists('login_audit.allow_staff_approved_two_factor_resets')) {
            $this->migrator->add('login_audit.allow_staff_approved_two_factor_resets', false);
        }
    }
};
