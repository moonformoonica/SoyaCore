<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/** Set `APP_URL` dan `SOYASCAN_URL` di `.env` ke domain tunnel atau kembalikan ke lokal. */
class SiapkanPreview extends Command
{
    protected $signature = 'preview:url
        {domain? : Domain tunnel, mis. abcd-1-2-3.ngrok-free.app}
        {--pulihkan : Kembalikan ke http://127.0.0.1:8000}';

    protected $description = 'Arahkan APP_URL & SOYASCAN_URL ke domain tunnel (atau kembalikan ke lokal).';

    private const LOKAL = 'http://127.0.0.1:8000';

    public function handle(): int
    {
        $berkas = base_path('.env');

        if (! is_writable($berkas)) {
            $this->error('.env tidak bisa ditulis.');

            return self::FAILURE;
        }

        $dasar = $this->option('pulihkan') ? self::LOKAL : $this->dasarDariArgumen();

        if ($dasar === null) {
            return self::FAILURE;
        }

        $isi = file_get_contents($berkas);
        $isi = $this->setel($isi, 'APP_URL', $dasar);
        $isi = $this->setel($isi, 'SOYASCAN_URL', $dasar.'/scan');

        file_put_contents($berkas, $isi);

        $this->call('config:clear');

        // Hapus `public/hot` agar browser HTTPS ngrok memuat aset dari `/build/`, bukan localhost:5173.
        $hot = public_path('hot');
        $hotDihapus = false;
        if (! $this->option('pulihkan') && is_file($hot)) {
            @unlink($hot);
            $hotDihapus = true;
        }

        $this->newLine();
        $this->line("  APP_URL      = <fg=green>{$dasar}</>");
        $this->line("  SOYASCAN_URL = <fg=green>{$dasar}/scan</>");
        if ($hotDihapus) {
            $this->line('  public/hot   = <fg=yellow>dihapus (pakai hasil npm run build)</>');
        }
        $this->newLine();

        if (! $this->option('pulihkan')) {
            if (! is_file(public_path('build/manifest.json'))) {
                $this->warn('  public/build/manifest.json belum ada. Jalankan `npm run build` sebelum membuka tunnel.');
                $this->newLine();
            }
            $this->warn('  Jangan jalankan `npm run dev` selama sesi ngrok (pakai `npm run build`).');
            $this->warn('  Jangan lupa `php artisan preview:url --pulihkan` setelah selesai,');
            $this->warn('  supaya QR menu tidak ikut mencetak alamat tunnel yang sudah mati.');
            $this->newLine();
        }

        return self::SUCCESS;
    }

    private function dasarDariArgumen(): ?string
    {
        $domain = trim((string) $this->argument('domain'));

        if ($domain === '') {
            $this->error('Domain tunnel wajib diisi. Contoh: php artisan preview:url abcd.ngrok-free.app');

            return null;
        }

        $domain = preg_replace('#^https?://#i', '', $domain);
        $domain = rtrim((string) $domain, '/');

        return 'https://'.$domain;
    }

    private function setel(string $isi, string $kunci, string $nilai): string
    {
        $baris = $kunci.'='.$nilai;

        if (preg_match('/^'.preg_quote($kunci, '/').'=.*$/m', $isi)) {
            return preg_replace('/^'.preg_quote($kunci, '/').'=.*$/m', $baris, $isi);
        }

        return rtrim($isi)."\n".$baris."\n";
    }
}
