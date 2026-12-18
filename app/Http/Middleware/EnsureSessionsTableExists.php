<?php

namespace App\Http\Middleware;

use App\Services\SchemaAutoUpgradeService;
use App\Support\BootstrapState;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class EnsureSessionsTableExists
{
    /** Penanda proses agar pengecekan skema sesi hanya berjalan satu kali per worker */
    private static bool $verified = false;

    /** Penanda proses agar auto-upgrade skema v2 hanya berjalan satu kali per worker */
    private static bool $schemaUpgraded = false;

    /**
     * Memastikan tabel `sessions` tersedia secara otomatis saat menggunakan
     * SESSION_DRIVER=database serta melakukan auto-upgrade skema v1 -> v2 secara aman.
     *
     * @param  Request  $request  Request HTTP masuk.
     * @param  Closure(Request): Response  $next  Handler middleware berikutnya.
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Lewati seluruh pengecekan bila instance serverless ini sudah pernah memverifikasinya
        if (! self::$verified && BootstrapState::isReady('sessions')) {
            self::$verified = true;
        }
        if (! self::$schemaUpgraded && BootstrapState::isReady('schema')) {
            self::$schemaUpgraded = true;
        }

        if (! self::$verified && config('session.driver') === 'database') {
            try {
                $table = (string) config('session.table', 'sessions');
                if (preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1) {
                    throw new \InvalidArgumentException('Invalid session table name.');
                }
                if (! Schema::hasTable($table)) {
                    $driver = DB::getDriverName();
                    if ($driver === 'sqlite') {
                        DB::statement("CREATE TABLE IF NOT EXISTS \"{$table}\" (
                            \"id\" VARCHAR(255) NOT NULL PRIMARY KEY,
                            \"user_id\" INTEGER NULL,
                            \"ip_address\" VARCHAR(45) NULL,
                            \"user_agent\" TEXT NULL,
                            \"payload\" TEXT NOT NULL,
                            \"last_activity\" INTEGER NOT NULL
                        )");
                    } else {
                        DB::statement("CREATE TABLE IF NOT EXISTS `{$table}` (
                            `id` VARCHAR(255) NOT NULL PRIMARY KEY,
                            `user_id` BIGINT UNSIGNED NULL,
                            `ip_address` VARCHAR(45) NULL,
                            `user_agent` TEXT NULL,
                            `payload` LONGTEXT NOT NULL,
                            `last_activity` INT NOT NULL,
                            INDEX `idx_sessions_user_id` (`user_id`),
                            INDEX `idx_sessions_last_activity` (`last_activity`)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                    }
                }
                self::$verified = true;
                BootstrapState::markReady('sessions');
            } catch (Throwable) {
                config(['session.driver' => 'cookie']);
            }
        }

        if (! self::$schemaUpgraded && ! app()->environment('testing')) {
            try {
                $upgraded = app(SchemaAutoUpgradeService::class)->ensureUpgraded();
                if ($upgraded) {
                    self::$schemaUpgraded = true;
                    BootstrapState::markReady('schema');
                }
            } catch (Throwable) {
                // Abaikan bila koneksi database belum siap pada request awal
            }
        }

        return $next($request);
    }
}
