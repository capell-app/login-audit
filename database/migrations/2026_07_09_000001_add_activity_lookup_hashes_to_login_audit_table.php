<?php

declare(strict_types=1);

use Capell\LoginAudit\Models\LoginAudit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string INDEX = 'login_audit_activity_lookup_hash_index';

    public function up(): void
    {
        $tableName = $this->tableName();

        if (! Schema::hasTable($tableName)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
            if (! Schema::hasColumn($tableName, 'ip_address_hash')) {
                $table->char('ip_address_hash', 64)->nullable()->after('ip_address');
            }

            if (! Schema::hasColumn($tableName, 'user_agent_hash')) {
                $table->char('user_agent_hash', 64)->nullable()->after('user_agent');
            }
        });

        $this->backfillHashes($tableName);

        if (! Schema::hasIndex($tableName, self::INDEX)) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->index(
                    ['authenticatable_type', 'authenticatable_id', 'ip_address_hash', 'user_agent_hash', 'login_at'],
                    self::INDEX,
                );
            });
        }
    }

    public function down(): void
    {
        $tableName = $this->tableName();

        if (! Schema::hasTable($tableName)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
            if (Schema::hasIndex($tableName, self::INDEX)) {
                $table->dropIndex(self::INDEX);
            }

            if (Schema::hasColumn($tableName, 'ip_address_hash')) {
                $table->dropColumn('ip_address_hash');
            }

            if (Schema::hasColumn($tableName, 'user_agent_hash')) {
                $table->dropColumn('user_agent_hash');
            }
        });
    }

    private function tableName(): string
    {
        $tableName = config('login-audit.table_name', 'login_audit');

        return is_string($tableName) && $tableName !== '' ? $tableName : 'login_audit';
    }

    private function backfillHashes(string $tableName): void
    {
        DB::table($tableName)
            ->select(['id', 'ip_address', 'user_agent'])
            ->orderBy('id')
            ->chunkById(500, function (Collection $rows) use ($tableName): void {
                foreach ($rows as $row) {
                    DB::table($tableName)
                        ->where('id', $row->id)
                        ->update([
                            'ip_address_hash' => LoginAudit::ipAddressHash($row->ip_address),
                            'user_agent_hash' => LoginAudit::userAgentHash($row->user_agent),
                        ]);
                }
            });
    }
};
