<?php

namespace App\Support\Testing;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class RunTestSuiteCommand extends Command
{
    /**
     * Signature command artisan test kompatibel dengan PHPUnit 11.
     *
     * @var string
     */
    protected $signature = 'test
        {file? : File atau direktori pengujian opsional}
        {--testdox : Tampilkan hasil pengujian dalam format TestDox}
        {--filter= : Filter nama pengujian}
        {--testsuite= : Jalankan testsuite tertentu (Unit/Feature)}
        {--stop-on-failure : Hentikan eksekusi saat gagal pertama}';

    /**
     * Deskripsi command artisan.
     *
     * @var string
     */
    protected $description = 'Menjalankan rangkaian pengujian otomatis aplikasi melalui PHPUnit';

    /**
     * Mengeksekusi binary PHPUnit dengan meneruskan opsi CLI.
     *
     * @return int
     */
    public function handle(): int
    {
        $binary = base_path('vendor/bin/phpunit');

        if (! file_exists($binary)) {
            $this->error('Binary vendor/bin/phpunit tidak ditemukan.');

            return self::FAILURE;
        }

        $command = [PHP_BINARY, $binary, '--colors=always'];

        if ($this->option('testdox')) {
            $command[] = '--testdox';
        }

        if ($filter = $this->option('filter')) {
            $command[] = '--filter='.$filter;
        }

        if ($suite = $this->option('testsuite')) {
            $command[] = '--testsuite='.$suite;
        }

        if ($this->option('stop-on-failure')) {
            $command[] = '--stop-on-failure';
        }

        if ($file = $this->argument('file')) {
            $command[] = (string) $file;
        }

        $env = [
            'APP_ENV' => false,
            'BCRYPT_ROUNDS' => false,
            'CACHE_STORE' => false,
            'DB_CONNECTION' => false,
            'DB_DATABASE' => false,
            'MAIL_MAILER' => false,
            'QUEUE_CONNECTION' => false,
            'SESSION_DRIVER' => false,
        ];

        $process = new Process($command, base_path(), $env);
        $process->setTimeout(300);

        return $process->run(function (string $type, string $buffer): void {
            $this->output->write($buffer);
        });
    }
}
