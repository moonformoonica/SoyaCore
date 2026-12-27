<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Throwable;

/** Salin akun dari SQLite lokal ke database aktif tanpa menampilkan password hash. */
class ImportAkunSqlite extends Command
{
    protected $signature = 'users:import-sqlite
        {--source= : Path database SQLite sumber}
        {--apply : Tulis perubahan ke database aktif}';

    protected $description = 'Impor akun SQLite lokal ke database aktif; default hanya dry-run.';

    public function handle(): int
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->error('Database aktif harus PostgreSQL. Periksa DB_CONNECTION sebelum impor.');

            return self::FAILURE;
        }

        if (! Schema::hasTable('users')) {
            $this->error('Tabel users belum ada di database aktif. Jalankan migration terlebih dahulu.');

            return self::FAILURE;
        }

        $path = (string) ($this->option('source') ?: database_path('database.sqlite'));

        if (! is_file($path) || ! is_readable($path)) {
            $this->error('Database SQLite sumber tidak ditemukan atau tidak bisa dibaca.');

            return self::FAILURE;
        }

        try {
            $source = new PDO('sqlite:'.$path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $columns = array_column($source->query('PRAGMA table_info("users")')->fetchAll(PDO::FETCH_ASSOC), 'name');
            $required = ['nama', 'email', 'password', 'role'];

            if (array_diff($required, $columns) !== []) {
                $this->error('Skema tabel users di SQLite tidak cocok. Impor dibatalkan.');

                return self::FAILURE;
            }

            $select = array_values(array_intersect([
                'nama', 'email', 'email_verified_at', 'password', 'role', 'is_active',
                'no_telepon', 'created_at', 'updated_at',
            ], $columns));
            $quoted = implode(', ', array_map(static fn (string $column): string => '"'.$column.'"', $select));
            $accounts = $source->query("SELECT {$quoted} FROM \"users\" ORDER BY \"email\"")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            $this->error('Tidak bisa membaca tabel users dari SQLite. Impor dibatalkan.');

            return self::FAILURE;
        }

        if ($accounts === []) {
            $this->warn('SQLite tidak berisi akun; tidak ada perubahan.');

            return self::SUCCESS;
        }

        foreach ($accounts as $account) {
            if (trim((string) $account['email']) === '' || trim((string) $account['nama']) === '' || trim((string) $account['role']) === '') {
                $this->error('Ada akun dengan email, nama, atau role kosong. Impor dibatalkan.');

                return self::FAILURE;
            }

            if ((password_get_info((string) $account['password'])['algoName'] ?? 'unknown') === 'unknown') {
                $this->error('Ada password hash yang tidak dikenali. Impor dibatalkan tanpa mengubah database.');

                return self::FAILURE;
            }
        }

        $emails = array_column($accounts, 'email');
        $targetEmails = DB::table('users')->whereIn('email', $emails)->pluck('email')->all();
        $existing = array_fill_keys($targetEmails, true);
        $updates = count(array_filter($emails, static fn (string $email): bool => isset($existing[$email])));
        $inserts = count($accounts) - $updates;

        $this->info("Akun SQLite: ".count($accounts)."; akun Supabase diperbarui: {$updates}; akun baru: {$inserts}.");

        if (! $this->option('apply')) {
            $this->comment('Dry-run saja. Tambahkan --apply untuk menulis; password hash tidak ditampilkan.');

            return self::SUCCESS;
        }

        if (! $this->confirm('Salin akun SQLite ke PostgreSQL? Hash password akun dengan email sama akan diganti dari SQLite.')) {
            $this->comment('Dibatalkan; database tidak diubah.');

            return self::SUCCESS;
        }

        $phoneExists = Schema::hasColumn('users', 'no_telepon');

        DB::transaction(function () use ($accounts, $phoneExists): void {
            foreach ($accounts as $account) {
                $values = [
                    'email' => $account['email'],
                    'nama' => $account['nama'],
                    'email_verified_at' => $account['email_verified_at'] ?? null,
                    'password' => $account['password'],
                    'role' => $account['role'],
                    'is_active' => isset($account['is_active']) ? (bool) $account['is_active'] : true,
                    'updated_at' => $account['updated_at'] ?? now(),
                ];

                if ($phoneExists) {
                    $values['no_telepon'] = $account['no_telepon'] ?? null;
                }

                $updated = DB::table('users')->where('email', $account['email'])->update($values);

                if ($updated === 0 && ! DB::table('users')->where('email', $account['email'])->exists()) {
                    DB::table('users')->insert($values + [
                        'created_at' => $account['created_at'] ?? now(),
                        'remember_token' => null,
                    ]);
                }
            }
        });

        $this->info('Impor selesai. Akun dan password hash SQLite sudah disalin. Sesi login lama tidak disalin.');

        return self::SUCCESS;
    }
}
