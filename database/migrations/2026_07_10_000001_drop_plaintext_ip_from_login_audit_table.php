<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Capell\LoginAudit\Models\LoginAudit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @contract-migration-approved Drops the plaintext ip_address column after backfilling ip_address_hash above; the raw value is a privacy liability we intentionally stop storing. */
    public function up(): void
    {
        $tableName = $this->tableName();

        if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'ip_address')) {
            return;
        }

        if (Schema::hasColumn($tableName, 'ip_address_hash')) {
            $this->backfillKeyedHashes($tableName);
        }

        Schema::table($tableName, static function (Blueprint $table): void {
            $table->dropColumn('ip_address');
        });
    }

    public function down(): void
    {
        $tableName = $this->tableName();

        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'ip_address')) {
            return;
        }

        Schema::table($tableName, static function (Blueprint $table): void {
            $table->string('ip_address', 45)->nullable()->after('authenticatable_id');
        });
    }

    private function tableName(): string
    {
        return TableName::resolve(Config::string('login-audit.table_name', 'login_audit'));
    }

    private function backfillKeyedHashes(string $tableName): void
    {
        DB::table($tableName)
            ->select(['id', 'ip_address'])
            ->orderBy('id')
            ->chunkById(500, function (Collection $rows) use ($tableName): void {
                foreach ($rows as $row) {
                    DB::table($tableName)
                        ->where('id', $row->id)
                        ->update([
                            'ip_address_hash' => LoginAudit::ipAddressHash($row->ip_address),
                        ]);
                }
            });
    }
};
