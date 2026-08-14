<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = $this->tableName();

        if (! Schema::hasTable($tableName)) {
            return;
        }

        if (! Schema::hasColumn($tableName, 'last_seen_at')) {
            Schema::table($tableName, static function (Blueprint $table): void {
                $table->timestamp('last_seen_at')->nullable()->after('last_activity_at');
            });
        }
    }

    public function down(): void
    {
        // This migration repairs a field owned by the canonical create migration.
    }

    private function tableName(): string
    {
        $tableName = config('login-audit.table_name', 'login_audit');

        return is_string($tableName) && $tableName !== '' ? $tableName : 'login_audit';
    }
};
