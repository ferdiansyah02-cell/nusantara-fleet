<?php

namespace App\Support;

use Throwable;

/**
 * Penanda status bootstrap (skema sesi, auto-upgrade v2, seeding awal) yang
 * disimpan sebagai file kecil di direktori sementara (`/tmp` pada Vercel).
 *
 * Pada runtime serverless, properti statis PHP ter-reset di setiap worker/cold start,
 * sehingga pengecekan skema (puluhan query information_schema ke TiDB Cloud) akan
 * berulang terus. File di `/tmp` bertahan selama instance container masih hidup,
 * sehingga pengecekan cukup dilakukan sekali per instance.
 */
final class BootstrapState
{
    /** Versi skema; naikkan nilai ini agar seluruh instance menjalankan ulang pengecekan */
    public const SCHEMA_VERSION = 'v2.2';

    /** @var array<string, bool> Cache in-memory per proses agar tidak memanggil file_exists berulang */
    private static array $memo = [];

    /**
     * Menentukan apakah penanda bootstrap aktif digunakan.
     * Dinonaktifkan pada environment testing agar setiap test berjalan deterministik.
     *
     * @return bool
     */
    public static function enabled(): bool
    {
        try {
            return ! app()->environment('testing');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Mengecek apakah langkah bootstrap tertentu sudah pernah selesai di instance ini.
     *
     * @param  string  $key  Nama langkah bootstrap (mis. `sessions`, `schema`).
     * @return bool
     */
    public static function isReady(string $key): bool
    {
        if (! self::enabled()) {
            return false;
        }

        if (isset(self::$memo[$key])) {
            return true;
        }

        if (@is_file(self::path($key))) {
            self::$memo[$key] = true;

            return true;
        }

        return false;
    }

    /**
     * Menandai langkah bootstrap telah selesai sehingga request berikutnya melewatinya.
     *
     * @param  string  $key  Nama langkah bootstrap.
     * @return void
     */
    public static function markReady(string $key): void
    {
        if (! self::enabled()) {
            return;
        }

        self::$memo[$key] = true;
        @file_put_contents(self::path($key), (string) time());
    }

    /**
     * Menyusun path file penanda yang unik per koneksi database & versi skema,
     * sehingga perpindahan database otomatis memicu pengecekan ulang.
     *
     * @param  string  $key  Nama langkah bootstrap.
     * @return string
     */
    private static function path(string $key): string
    {
        $connection = (string) config('database.default');
        $fingerprint = substr(sha1(implode('|', [
            self::SCHEMA_VERSION,
            $connection,
            (string) config("database.connections.{$connection}.url"),
            (string) config("database.connections.{$connection}.host"),
            (string) config("database.connections.{$connection}.port"),
            (string) config("database.connections.{$connection}.database"),
        ])), 0, 12);

        return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            .DIRECTORY_SEPARATOR."nusantara_{$key}_{$fingerprint}.flag";
    }
}
