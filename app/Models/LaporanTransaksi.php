<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesDashboardCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $kode
 * @property Carbon $tanggal
 * @property ?string $platform
 * @property ?string $nama_pelanggan
 * @property ?string $no_wa
 * @property string $nama_produk
 * @property ?string $rasa
 * @property ?string $ukuran
 * @property int $qty
 * @property int $harga_satuan
 * @property int $total
 * @property int $poin_loyalty
 * @property ?int $kasir_user_id
 * @property ?string $kasir_nama
 * @property ?string $catatan
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
class LaporanTransaksi extends Model
{
    use InvalidatesDashboardCache;

    protected $table = 'laporan_transaksi';

    protected $fillable = [
        'kode',
        'tanggal',
        'platform',
        'nama_pelanggan',
        'no_wa',
        'nama_produk',
        'rasa',
        'ukuran',
        'qty',
        'harga_satuan',
        'total',
        'poin_loyalty',
        'kasir_user_id',
        'kasir_nama',
        'catatan',
    ];

    /** Prefix baris proyeksi POS; impor CSV historis berawalan `TR-`. */
    public const PREFIX_POS = 'TRX-';

    protected $casts = [
        'tanggal' => 'date',
        'qty' => 'integer',
        'harga_satuan' => 'integer',
        'total' => 'integer',
        'poin_loyalty' => 'integer',
        'kasir_user_id' => 'integer',
    ];
}
