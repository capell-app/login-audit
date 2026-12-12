<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->deleteIfExists('login_audit.show_login_audits');
        $this->migrator->deleteIfExists('login_audit.enable_user_resource_bridge');
    }
};
