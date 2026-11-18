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

        // Failed attempts against an unknown account have no actor; they keep a keyed hash of the identifier instead.
        Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
            if (! Schema::hasColumn($tableName, 'identifier_hash')) {
                $table->char('identifier_hash', 64)->nullable()->index(
                    TableName::namedIndex(Config::string('login-audit.table_name', 'login_audit'), 'login_audit_identifier_hash_index'),
                );
            }
        });

        Schema::table($tableName, function (Blueprint $table): void {
            $table->string('authenticatable_type')->nullable()->change();
            $table->unsignedBigInteger('authenticatable_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Actorless rows cannot satisfy the original non-null columns, so they are removed on rollback.
        $tableName = $this->tableName();

        if (! Schema::hasTable($tableName)) {
            return;
        }

        if (Schema::hasColumn($tableName, 'identifier_hash')) {
            Schema::getConnection()->table($tableName)->whereNull('authenticatable_id')->delete();

            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropIndex(TableName::namedIndex(Config::string('login-audit.table_name', 'login_audit'), 'login_audit_identifier_hash_index'));
                $table->dropColumn('identifier_hash');
            });
        }
    }

    private function tableName(): string
    {
        return TableName::resolve(Config::string('login-audit.table_name', 'login_audit'));
    }
};
