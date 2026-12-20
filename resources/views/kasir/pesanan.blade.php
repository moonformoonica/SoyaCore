@extends('layouts.app')

@section('title', 'Pesanan')

@push('styles')
@vite('resources/css/kasir/pesanan.css')
@endpush

@section('content')
<div class="pesanan-content">

    <div id="pesError" class="pes-error"></div>
    <div id="pesSuccess" class="pes-success-note"></div>

    <div class="pes-layout">

        <div class="pes-left">
            <div class="pes-masuk" id="pesMasukWrap" style="display:none;">
                <div class="pes-masuk-head">
                    <span class="pm-judul">
                        <i class="fa-solid fa-mobile-screen-button"></i>
                        Pesanan Masuk
                        <span class="pm-badge" id="pesMasukCount">0</span>
                    </span>
                    <span class="pm-note">dari SoyaScan &middot; diperbarui otomatis</span>
                </div>
                <div class="pes-masuk-row" id="pesMasukRow"></div>
            </div>

            <div class="pes-kategori-row" id="kategoriRow"></div>

            <div class="pes-search">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="7"></circle>
                    <path d="m21 21-4.35-4.35"></path>
                </svg>
                <input type="text" id="pesSearch" placeholder="Cari Produk (nama / kategori)" autocomplete="off">
            </div>

            <div class="pes-menu-grid" id="menuGrid">
                <div class="pes-empty">Memuat menu...</div>
            </div>

        </div>

        <div class="pes-right">
            <h3>Daftar Pesanan</h3>

            <div class="pes-section">
                <span class="pes-section-label">Pelanggan</span>

                <div class="pes-cust-search-row">
                    <div class="pes-cust-search">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="11" cy="11" r="7"></circle>
                            <path d="m21 21-4.35-4.35"></path>
                        </svg>
                        <input type="text" id="custSearch" placeholder="Cari Pelanggan (nama / No. WhatsApp)">
                    </div>
                    <button type="button" id="custAddBtn" class="pes-cust-add-btn" title="Daftarkan pelanggan baru" aria-label="Tambah pelanggan" aria-expanded="false" aria-controls="custNewForm">
                        <i class="fa-solid fa-user-plus"></i>
                    </button>
                </div>


                <div id="custResults" class="pes-cust-results"></div>

                <div id="custFoundCard" class="pes-cust-found" style="display:none;">
                    <div class="pes-cust-found-info">
                        <div class="cf-nama" id="custFoundNama"></div>
                        <div class="cf-meta" id="custFoundMeta"></div>
                    </div>
                    <button type="button" id="custLoyaltyBtn" class="pes-loyalty-btn" title="Redeem poin pelanggan">
                        <i class="fa-solid fa-gift"></i> Loyalty
                    </button>
                    <button type="button" id="custGantiBtn" class="pes-cust-ganti-btn" title="Cari pelanggan lain">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                <div id="custNewForm" class="pes-cust-new" style="display:none;">
                    <span class="pes-cust-new-label">Pelanggan baru <span class="pes-wajib">wajib diisi</span></span>
                    <input type="text" id="custNama" class="pes-input" placeholder="Nama pelanggan" autocomplete="off">
                    <input type="text" id="custNoWa" class="pes-input" placeholder="No. WhatsApp" inputmode="numeric" maxlength="12" autocomplete="off" style="margin-bottom:0;">
                </div>

                <div id="custLockedNote" class="pes-locked-note" style="display:none;">
                    Data pelanggan terkunci, pesanan sudah dimulai.
                </div>
            </div>

            <div class="pes-section">
                <span class="pes-section-label">Item Pesanan</span>
                <div class="pes-cart-list" id="cartList">
                    <div class="pes-cart-empty">Belum ada item dipesan.</div>
                </div>
            </div>

            <div class="pes-section pes-order-choice-section">
                <span class="pes-section-label">Tipe Pesanan</span>
                <div class="pes-tipe-segment" role="group" aria-label="Tipe pesanan">
                    <button type="button" class="pes-tipe-btn active" data-tipe="dine_in" aria-pressed="true">
                        <svg class="pes-choice-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3v6M4.5 3v4.5A2.5 2.5 0 0 0 7 10a2.5 2.5 0 0 0 2.5-2.5V3M7 10v11M16 3v18M16 3c2.2 2.1 3.2 4.6 3.2 7.2H16"/></svg><span>Makan di Tempat</span>
                    </button>
                    <button type="button" class="pes-tipe-btn" data-tipe="takeaway" aria-pressed="false">
                        <svg class="pes-choice-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 8h14l1 13H4L5 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/></svg><span>Bawa Pulang</span>
                    </button>
                </div>
            </div>

            <div class="pes-section pes-payment-choice-section">
                <span class="pes-section-label">Metode Pembayaran</span>
                <div class="pes-payment-methods" role="group" aria-label="Metode pembayaran">
                    <button type="button" class="pes-payment-method pes-metode-btn active" data-metode="cash" aria-pressed="true">
                        <svg class="pes-choice-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="2.5" y="5" width="19" height="14" rx="2"/><circle cx="12" cy="12" r="3"/><path d="M6 9a2 2 0 0 0 2-2M18 15a2 2 0 0 0-2 2"/></svg><span>Tunai</span>
                    </button>
                    <button type="button" class="pes-payment-method pes-metode-btn" data-metode="qris" aria-pressed="false">
                        <svg class="pes-choice-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3z"/><path d="M6 6h1M17 6h1M6 17h1M14 14h3v3h-3zM19 14v2M14 19h2M18 18h3v3h-3z"/></svg><span>QRIS</span>
                    </button>
                </div>
                <div class="pes-payment-cash" id="paymentCashPanel">
                    <label class="pes-payment-label" for="uangDiterima">Uang diterima</label>
                    <input class="pes-payment-input" id="uangDiterima" type="number" min="0" step="1000" inputmode="numeric" placeholder="Masukkan nominal">
                    <div class="pes-payment-quick">
                        <button type="button" data-nominal="exact">Uang pas</button>
                        <button type="button" data-nominal="20000">20.000</button>
                        <button type="button" data-nominal="50000">50.000</button>
                        <button type="button" data-nominal="100000">100.000</button>
                    </div>
                    <div class="pes-payment-change"><span>Kembalian</span><strong id="paymentChange">Rp 0</strong></div>
                </div>
                <div class="pes-payment-qris" id="paymentQrisPanel" hidden>
                    <img class="pes-qris-image" id="paymentQrisImage" alt="Barcode QRIS toko" hidden>
                    <span id="paymentQrisUnavailable" hidden>QRIS toko belum diunggah.</span>
                    <strong id="paymentQrisTotal">Rp 0</strong>
                    <span>Menunggu pembayaran…</span>
                </div>
            </div>

            <div class="pes-section">
                <button type="button" class="pes-diskon-toggle" id="diskonToggle" aria-expanded="false" aria-controls="diskonOptions">
                    <i class="fa-solid fa-plus" aria-hidden="true"></i>
                    <span>Tambah diskon</span>
                </button>
                <div class="pes-diskon-options" id="diskonOptions" hidden>
                    <button type="button" class="pes-diskon-preset pes-diskon-gmaps" data-persen="20" data-diskon-key="gmaps">Rating Google Maps</button>
                    <button type="button" class="pes-diskon-preset" data-persen="10" data-diskon-key="10">10%</button>
                    <button type="button" class="pes-diskon-preset" data-persen="20" data-diskon-key="20">20%</button>
                    <button type="button" class="pes-diskon-preset" data-persen="30" data-diskon-key="30">30%</button>
                </div>
            </div>

            <div class="pes-section">
                <div class="pes-summary-row">
                    <span>Subtotal</span>
                    <span id="ringkasanSubtotal">Rp 0</span>
                </div>
                <div class="pes-summary-row diskon">
                    <span>Diskon</span>
                    <span id="ringkasanDiskon">Rp 0</span>
                </div>
                <div class="pes-summary-row total">
                    <span>Total</span>
                    <span id="ringkasanTotal">Rp 0</span>
                </div>
            </div>

            <button type="button" class="pes-bayar-btn" id="bayarBtn" disabled>Bayar Sekarang</button>
            <button type="button" class="pes-batal-btn" id="batalBtn">Batalkan Pesanan</button>

        </div>

    </div>

</div>

<div class="pes-redeem-backdrop" id="opsiBackdrop">
    <div class="pes-redeem-modal">
        <div class="pes-redeem-head">
            <h3 id="opsiJudul">Takaran</h3>
            <button type="button" class="pes-redeem-close" id="opsiClose">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="pes-opsi-grup" id="opsiSugarWrap">
            <span class="pes-section-label" id="opsiSugarLabel">Gula</span>
            <div class="pes-opsi-row" id="opsiSugarRow"></div>
        </div>

        <div class="pes-opsi-grup" id="opsiIceWrap">
            <span class="pes-section-label">Ice</span>
            <div class="pes-opsi-row" id="opsiIceRow"></div>
        </div>

        <button type="button" class="pes-diskon-terapkan-btn" id="opsiTambahBtn">Tambah ke Pesanan</button>
    </div>
</div>

@php $katalogRedeem = \App\Support\LoyaltyRedemptionCatalog::all(); @endphp

<div class="pes-redeem-backdrop" id="redeemBackdrop">
    <div class="pes-redeem-modal">

        <div class="pes-redeem-head">
            <h3>Redeem Poin</h3>
            <button type="button" class="pes-redeem-close" id="redeemClose">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="pes-redeem-cust">
            <span class="rc-nama" id="redeemNama">—</span>
            <span class="rc-poin" id="redeemPoin">0 poin</span>
        </div>

        <div class="pes-redeem-note" id="redeemNote"></div>

        <div class="pes-redeem-list">
            @foreach ($katalogRedeem as $kode => $item)
                @if (! ($item['is_active'] ?? true)) @continue @endif
                <button type="button"
                        class="pes-redeem-item"
                        data-kode="{{ $kode }}"
                        data-poin="{{ $item['poin'] }}"
                        data-min="{{ $item['min_subtotal'] ?? 0 }}">
                    <span class="ri-info">
                        <span class="ri-label">{{ $item['label'] }}</span>
                        @php
                            $syarat = [];
                            if (($item['min_subtotal'] ?? 0) > 0) {
                                $syarat[] = 'min. belanja Rp '.number_format($item['min_subtotal'], 0, ',', '.');
                            }
                            if (($item['maks_potongan'] ?? null) !== null) {
                                $syarat[] = 'maks. potong Rp '.number_format($item['maks_potongan'], 0, ',', '.');
                            }
                            if ($syarat === []) {
                                $syarat[] = $item['tipe'] === 'diskon' ? 'Potongan harga' : 'Menu gratis';
                            }
                        @endphp
                        <span class="ri-syarat">{{ implode(' · ', $syarat) }}</span>
                    </span>
                    <span class="ri-poin">{{ $item['poin'] }} poin</span>
                </button>
            @endforeach
        </div>

    </div>
</div>

@endsection

@push('scripts')
@vite('resources/js/kasir/pesanan.js')
@endpush
