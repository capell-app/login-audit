<?php

declare(strict_types=1);

use Capell\LoginAudit\Actions\UpdateLastSeenForActorAction;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\Tests\Fixtures\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

it('preserves a competing committed heartbeat with MariaDB snapshot isolation enabled', function (): void {
    // Explicit opt-in, like the Shop concurrency harness: owns only its random database.
    foreach (['CAPELL_TEST_MARIADB_HOST', 'CAPELL_TEST_MARIADB_PORT', 'CAPELL_TEST_MARIADB_USERNAME', 'CAPELL_TEST_MARIADB_PASSWORD'] as $key) {
        expect(getenv($key))->not->toBeFalse('Set ' . $key . ' for the MariaDB test runtime.');
    }

    $database = 'capell_test_heartbeat_' . bin2hex(random_bytes(8));
    $configuration = [
        'driver' => 'mysql', 'host' => getenv('CAPELL_TEST_MARIADB_HOST'),
        'port' => getenv('CAPELL_TEST_MARIADB_PORT'), 'database' => null,
        'username' => getenv('CAPELL_TEST_MARIADB_USERNAME'), 'password' => getenv('CAPELL_TEST_MARIADB_PASSWORD'),
        'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true,
    ];
    config()->set('database.connections.heartbeat', $configuration);
    $server = DB::connection('heartbeat');
    $version = $server->scalar('SELECT VERSION()');
    expect(strtolower(is_string($version) ? $version : ''))->toContain('mariadb');
    $server->statement('CREATE DATABASE `' . $database . '`');
    $previousDefault = DB::getDefaultConnection();
    try {
        DB::purge('heartbeat');
        $configuration['database'] = $database;
        config()->set('database.connections.heartbeat', $configuration);
        config()->set('database.connections.heartbeat_competitor', $configuration);
        DB::setDefaultConnection('heartbeat');
        foreach (glob(dirname(__DIR__, 2) . '/database/migrations/*.php') ?: [] as $file) {
            $migration = require $file;
            assert($migration instanceof Migration && method_exists($migration, 'up'));
            $migration->up();
        }

        DB::setDefaultConnection($previousDefault);
        config()->set('authentication-log.db_connection', 'heartbeat');
        $connection = DB::connection('heartbeat');
        $connection->statement('SET SESSION innodb_snapshot_isolation = ON');
        $connection->statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $now = CarbonImmutable::now()->startOfSecond();
        $this->travelTo($now);
        $user = User::factory()->create();
        $audit = LoginAudit::factory()->create([
            'authenticatable_type' => $user->getMorphClass(), 'authenticatable_id' => $user->getKey(),
            'ip_address' => null, 'user_agent' => 'Heartbeat race browser',
            'login_at' => $now->subMinutes(2), 'login_successful' => true, 'logout_at' => null,
            'last_activity_at' => $now->subMinutes(2),
        ]);
        $advanced = $now->subSeconds(10);
        LoginAudit::retrieved(function (LoginAudit $loaded) use ($audit, $advanced): void {
            if ($loaded->is($audit)) {
                DB::connection('heartbeat_competitor')->table($loaded->getTable())
                    ->where('id', $loaded->getKey())->update([
                        'last_seen_at' => $advanced, 'last_activity_at' => $advanced,
                    ]);
            }
        });
        $request = Request::create('/_heartbeat', 'POST', server: ['HTTP_USER_AGENT' => 'Heartbeat race browser']);
        // Requests without an address still match on their user-agent hash.
        $request->server->remove('REMOTE_ADDR');
        $connection->transaction(function () use ($user, $request, $now): void {
            UpdateLastSeenForActorAction::run($user, $request, $now);
        });
        $row = $connection->table($audit->getTable())->where('id', $audit->getKey())->first();
        expect($row?->last_seen_at)->toBe($advanced->toDateTimeString())
            ->and($row?->last_activity_at)->toBe($advanced->toDateTimeString());
    } finally {
        DB::setDefaultConnection($previousDefault);
        DB::purge('heartbeat_competitor');
        DB::purge('heartbeat');
        config()->set('database.connections.heartbeat.database');
        DB::connection('heartbeat')->statement('DROP DATABASE `' . $database . '`');
        DB::purge('heartbeat');
    }
});
