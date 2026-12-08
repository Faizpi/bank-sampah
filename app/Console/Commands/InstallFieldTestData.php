<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Groceries\Models\GroceryPackage;
use App\Domain\Ledger\Models\LedgerAccount;
use App\Models\User;
use Database\Seeders\FieldTestingSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

final class InstallFieldTestData extends Command
{
    protected $signature = 'app:install-field-test
        {--database= : Nama database tepat, diketik ulang oleh operator}
        {--backup-confirmed : Operator memastikan backup database dan berkas sudah disimpan}
        {--confirm= : Wajib PASANG DATA UJI LAPANGAN untuk menjalankan reset dan seed}';

    protected $description = 'Reset database dummy hosting, jalankan migrasi, isi 20 warga uji (saldo Rp150.000), staf, wilayah, sampah, sembako, bangun ulang cache, dan buka layanan dalam satu langkah.';

    public function handle(): int
    {
        $lock = null;

        try {
            $database = trim((string) $this->option('database'));
            $this->validateTargetDatabase($database);

            if (! $this->option('backup-confirmed') || $this->option('confirm') !== 'PASANG DATA UJI LAPANGAN') {
                throw new LogicException('Backup dan konfirmasi PASANG DATA UJI LAPANGAN wajib sebelum perubahan.');
            }

            $lock = fopen(storage_path('framework/hosting-demo.lock'), 'c');
            if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
                throw new LogicException('Pemasangan data lain sedang berjalan.');
            }

            $this->validateTargetDatabase($database);
            $this->info('Target: '.DB::connection()->getDatabaseName().' @ '.DB::connection()->getConfig('host'));

            if ($this->call('down', ['--retry' => 60]) !== self::SUCCESS) {
                throw new LogicException('Maintenance gagal; database tidak dihapus.');
            }

            if ($this->call('db:wipe', ['--force' => true]) !== self::SUCCESS) {
                throw new LogicException('Penghapusan database gagal. Pulihkan backup sebelum membuka layanan.');
            }

            if ($this->call('migrate', ['--force' => true]) !== self::SUCCESS) {
                throw new LogicException('Migrasi gagal. Maintenance dipertahankan.');
            }

            if ($this->call('db:seed', ['--class' => FieldTestingSeeder::class, '--force' => true]) !== self::SUCCESS) {
                throw new LogicException('Seeding data pengujian lapangan gagal. Maintenance dipertahankan.');
            }

            $userCount = User::query()->count();
            $citizenCount = User::query()->where('role', 'warga')->count();
            $packageCount = GroceryPackage::query()->where('status', 'aktif')->count();
            $rtCount = DB::table('rt')->count();
            $wastePriceCount = DB::table('waste_prices')->count();
            $fundedCount = LedgerAccount::query()->get()->filter(
                static fn (LedgerAccount $account): bool => $account->availableBalance() === FieldTestingSeeder::OPENING_BALANCE,
            )->count();

            if ($userCount !== 24 || $citizenCount !== 21 || $fundedCount !== 21 || $packageCount !== 3 || $rtCount !== 19 || $wastePriceCount !== 4) {
                throw new LogicException(sprintf(
                    'Verifikasi data uji gagal (user=%d, warga=%d, saldo150k=%d, paket=%d, rt=%d, harga=%d).',
                    $userCount,
                    $citizenCount,
                    $fundedCount,
                    $packageCount,
                    $rtCount,
                    $wastePriceCount,
                ));
            }

            foreach ([
                ['optimize:clear', []],
                ['filament:clear-cached-components', []],
                ['config:cache', []],
                ['route:cache', []],
                ['view:cache', []],
                ['up', []],
            ] as [$command, $parameters]) {
                if ($this->call($command, $parameters) !== self::SUCCESS) {
                    throw new LogicException("Langkah {$command} gagal setelah seeding.");
                }
            }

            $this->info('Selesai! Database pengujian lapangan terpasang dan website kembali aktif.');
            $this->line('- Akun warga uji: w01 s/d w20 (Warga 1 s/d Warga 20) — saldo Rp150.000');
            $this->line('- Akun pemilik: faizbintang (Faiz Bintang, warga) — saldo Rp150.000');
            $this->line('- Akun staf: admin, petugas, bendahara');
            $this->line('- Master: 1 dusun, 5 RW, 19 RT, 4 jenis/harga sampah, 3 paket sembako aktif, pengaturan operasional');
            $this->warn('Hapus public/deploy.php (di public_html dan bank-sampah/public) setelah selesai.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error($exception instanceof LogicException ? $exception->getMessage() : 'Pemasangan data uji lapangan gagal. Periksa log aplikasi.');

            return self::FAILURE;
        } finally {
            if (is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    private function validateTargetDatabase(string $typedDatabase): void
    {
        $connection = DB::connection();
        $configured = (string) $connection->getDatabaseName();

        if ($typedDatabase === ''
            || $configured === ''
            || ! hash_equals($configured, $typedDatabase)
            || ! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)
            || ! is_string(config('app.key'))
            || config('app.key') === '') {
            throw new LogicException('Ditolak: ketik nama database persis sesuai DB_DATABASE di .env hosting.');
        }

        $actual = $connection->selectOne('SELECT DATABASE() AS database_name');
        if ($actual === null || ! is_string($actual->database_name) || ! hash_equals($configured, $actual->database_name)) {
            throw new LogicException('Database koneksi aktual berbeda; tidak ada data yang diubah.');
        }
    }
}
