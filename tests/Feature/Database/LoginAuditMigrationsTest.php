<?php

declare(strict_types=1);

use Capell\Tests\Support\Concerns\UsesIsolatedMigrationDatabase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// These migration scenarios create custom and legacy authentication-log schemas.
uses(UsesIsolatedMigrationDatabase::class);

it('loads the package-owned authentication log table migration', function (): void {
    $tableName = config('login-audit.table_name', 'login_audit');

    expect(Schema::hasTable($tableName))->toBeTrue()
        ->and(Schema::hasColumn($tableName, 'last_seen_at'))->toBeTrue()
        ->and(Schema::hasColumn($tableName, 'device_id'))->toBeTrue()
        ->and(Schema::hasColumn($tableName, 'device_name'))->toBeTrue()
        ->and(Schema::hasColumn($tableName, 'is_trusted'))->toBeTrue()
        ->and(Schema::hasColumn($tableName, 'last_activity_at'))->toBeTrue()
        ->and(Schema::hasColumn($tableName, 'is_suspicious'))->toBeTrue()
        ->and(Schema::hasColumn($tableName, 'suspicious_reason'))->toBeTrue();
});

it('creates the final authentication log schema with a custom table name', function (): void {
    $tableName = 'custom_login_audit';

    config()->set('login-audit.table_name', $tableName);

    Schema::dropIfExists('login_audit');
    Schema::dropIfExists($tableName);

    $migrationPath = dirname(__DIR__, 3) . '/database/migrations';
    $createMigration = include $migrationPath . '/2026_05_10_190857_01_create_login_audit_table.php';

    $createMigration->up();

    expect(Schema::hasTable($tableName))->toBeTrue()
        ->and(Schema::hasColumn($tableName, 'last_seen_at'))->toBeTrue()
        ->and(Schema::hasIndex($tableName, [
            'authenticatable_type',
            'authenticatable_id',
            'login_at',
        ]))->toBeTrue();

    Schema::dropIfExists($tableName);
});

it('repairs the legacy vendor authentication log schema adopted by the package', function (): void {
    $tableName = 'legacy_login_audit';

    config()->set('login-audit.table_name', $tableName);
    Schema::dropIfExists($tableName);
    Schema::create($tableName, function (Blueprint $table): void {
        $table->id();
        $table->morphs('authenticatable');
        $table->timestamp('login_at')->nullable();
        $table->timestamp('last_activity_at')->nullable();
    });

    $migrationPath = dirname(__DIR__, 3) . '/database/migrations';
    $repairMigration = include $migrationPath . '/2026_08_12_000001_repair_legacy_login_audit_schema.php';

    $repairMigration->up();
    $repairMigration->up();

    expect(Schema::hasColumn($tableName, 'last_seen_at'))->toBeTrue();

    Schema::dropIfExists($tableName);
});
