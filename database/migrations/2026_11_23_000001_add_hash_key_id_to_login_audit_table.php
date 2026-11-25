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

        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'hash_key_id')) {
            return;
        }

        // Identifies which hash secret wrote a row's keyed hashes, so an operator can tell when no row
        // still depends on a previous secret. It is derived from the secret and cannot be reversed into it.
        // Existing rows stay null: the secret that wrote them is unknown, so they count as pre-rotation rows.
        Schema::table($tableName, function (Blueprint $table): void {
            $table->char('hash_key_id', 16)->nullable()->index(
                TableName::namedIndex(Config::string('login-audit.table_name', 'login_audit'), 'login_audit_hash_key_id_index'),
            );
        });
    }

    public function down(): void
    {
        $tableName = $this->tableName();

        if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'hash_key_id')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table): void {
            $table->dropIndex(TableName::namedIndex(Config::string('login-audit.table_name', 'login_audit'), 'login_audit_hash_key_id_index'));
            $table->dropColumn('hash_key_id');
        });
    }

    private function tableName(): string
    {
        return TableName::resolve(Config::string('login-audit.table_name', 'login_audit'));
    }
};
