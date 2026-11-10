<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = $this->tableName();

        if (! Schema::hasTable($tableName)) {
            return;
        }

        // A table adopted from the upstream authentication-log package may predate these columns.
        $columns = [
            'device_id' => static function (Blueprint $table): void {
                $table->string('device_id')->nullable()->index(TableName::namedIndex(Config::string('login-audit.table_name', 'login_audit'), 'login_audit_device_id_index'));
            },
            'device_name' => static function (Blueprint $table): void {
                $table->string('device_name')->nullable();
            },
            'is_trusted' => static function (Blueprint $table): void {
                $table->boolean('is_trusted')->default(false);
            },
            'last_activity_at' => static function (Blueprint $table): void {
                $table->timestamp('last_activity_at')->nullable();
            },
            'last_seen_at' => static function (Blueprint $table): void {
                $table->timestamp('last_seen_at')->nullable();
            },
            'is_suspicious' => static function (Blueprint $table): void {
                $table->boolean('is_suspicious')->default(false);
            },
            'suspicious_reason' => static function (Blueprint $table): void {
                $table->string('suspicious_reason')->nullable();
            },
            'created_at' => static function (Blueprint $table): void {
                $table->timestamp('created_at')->nullable();
            },
            'updated_at' => static function (Blueprint $table): void {
                $table->timestamp('updated_at')->nullable();
            },
        ];

        foreach ($columns as $column => $definition) {
            if (! Schema::hasColumn($tableName, $column)) {
                Schema::table($tableName, $definition);
            }
        }
    }

    public function down(): void
    {
        // This migration repairs a field owned by the canonical create migration.
    }

    private function tableName(): string
    {
        return TableName::resolve(Config::string('login-audit.table_name', 'login_audit'));
    }
};
