(function () {
    const API_BASE = '/api';

    function getToken() { return localStorage.getItem('auth_token'); }
    function fetchOptions(extra = {}) {
        const token = getToken();
        return {
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                ...(token ? { 'Authorization': 'Bearer ' + token } : {}),
            },
            ...extra,
        };
    }

    function rupiah(n) { return 'Rp ' + Number(n || 0).toLocaleString('id-ID'); }

    const errorEl = document.getElementById('pesError');
    const successEl = document.getElementById('pesSuccess');
    function showError(msg) { errorEl.textContent = msg; errorEl.style.display = 'block'; setTimeout(() => errorEl.style.display = 'none', 5000); }
    function showSuccess(msg) { successEl.textContent = msg; successEl.style.display = 'block'; setTimeout(() => successEl.style.display = 'none', 4000); }

    // ---- State ----
    let allMenu = [];        
    let kategoriList = [];  
    let activeKategori = ''; 
    let currentTransaksi = null; 
    let tipePesanan = 'dine_in'; 
    let metodeBayar = 'cash';
    let selectedCustomer = null; 
    let selectedDiskonKey = null;

    // ==================================================================
    // LOAD DATA AWAL
    // ==================================================================
    const KATEGORI_RANK = {
        'Soya Signature': 1,
        'Soya Chocolate': 2,
        'Soya Coffee': 3,
        'Soya Tropical': 4,
        'Soya Tea': 5,
        'Dessert & Cookies': 6,
    };
    const katRank = (nama) => KATEGORI_RANK[nama] || 99;

    async function loadKategori() {
        const res = await fetch(`${API_BASE}/kategori`, fetchOptions());
        const json = await res.json();
        kategoriList = (json.data || []).slice().sort((a, b) => katRank(a.nama) - katRank(b.nama));
        renderKategoriTabs();
    }

    // ==================================================================
    // OPSI SUGAR & ICE (aturan sama dengan SoyaScan)
    // ==================================================================
    let opsiSugar = [];
    let opsiIce = [];
    let opsiPending = null; 

    async function loadOpsiMinuman() {
        try {
            const res = await fetch(`${API_BASE}/menu`, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const meta = (await res.json()).meta || {};
            opsiSugar = meta.opsi_sugar || [];
            opsiIce = meta.opsi_ice || [];
        } catch (e) {
        }
    }

    function renderOpsiRow(rowId, daftar, terpilih) {
        const row = document.getElementById(rowId);
        row.innerHTML = daftar.map((o) =>
            `<button type="button" class="pes-opsi-btn ${o.kode === terpilih ? 'active' : ''}" data-kode="${o.kode}">${o.label}</button>`
        ).join('');
        row.querySelectorAll('.pes-opsi-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                row.querySelectorAll('.pes-opsi-btn').forEach((b) => b.classList.toggle('active', b === btn));
                if (rowId === 'opsiSugarRow') opsiPending.sugar = btn.dataset.kode;
                else opsiPending.ice = btn.dataset.kode;
            });
        });
    }

    function bukaOpsi(menu) {
        opsiPending = {
            menu,
            sugar: menu.bisa_pilih_sugar && opsiSugar.length ? opsiSugar[0].kode : null,
            ice: menu.bisa_pilih_ice && opsiIce.length ? opsiIce[0].kode : null,
        };

        document.getElementById('opsiJudul').textContent =
            menu.ukuran ? `${menu.nama} (${menu.ukuran})` : menu.nama;

        const pemanis = menu.pemanis || {};
        document.getElementById('opsiSugarLabel').textContent =
            pemanis.khusus ? pemanis.jenis : 'Gula';

        document.getElementById('opsiSugarWrap').style.display = menu.bisa_pilih_sugar ? 'block' : 'none';
        document.getElementById('opsiIceWrap').style.display = menu.bisa_pilih_ice ? 'block' : 'none';

        if (menu.bisa_pilih_sugar) renderOpsiRow('opsiSugarRow', opsiSugar, opsiPending.sugar);
        if (menu.bisa_pilih_ice) renderOpsiRow('opsiIceRow', opsiIce, opsiPending.ice);

        document.getElementById('opsiBackdrop').classList.add('open');
    }

    function tutupOpsi() {
        document.getElementById('opsiBackdrop').classList.remove('open');
        opsiPending = null;
    }

    document.getElementById('opsiClose').addEventListener('click', tutupOpsi);
    document.getElementById('opsiBackdrop').addEventListener('click', function (e) {
        if (e.target === this) tutupOpsi();
    });
    document.getElementById('opsiTambahBtn').addEventListener('click', function () {
        if (!opsiPending) return;
        const { menu, sugar, ice } = opsiPending;
        tutupOpsi();
        tambahItem(menu.id, sugar, ice);
    });

    async function loadMenu() {
        const res = await fetch(`${API_BASE}/menu-internal?is_active=1`, fetchOptions());
        const json = await res.json();
        allMenu = json.data || [];
        renderKategoriTabs();
        renderMenuGrid();
    }

    // ==================================================================
    // KATEGORI TABS
    // ==================================================================
    function renderKategoriTabs() {
        const wrap = document.getElementById('kategoriRow');
        const jumlahSemua = allMenu.length;

        let html = `<div class="pes-kategori-pill ${activeKategori === '' ? 'active' : ''}" data-id="">
            <div class="k-nama">Semua Kategori</div>
            <div class="k-jumlah">${jumlahSemua} Menu</div>
        </div>`;

        kategoriList.forEach(function (k) {
            const jumlah = allMenu.filter(m => m.kategori_id === k.id).length;
            html += `<div class="pes-kategori-pill ${String(activeKategori) === String(k.id) ? 'active' : ''}" data-id="${k.id}">
                <div class="k-nama">${k.nama}</div>
                <div class="k-jumlah">${jumlah} Menu</div>
            </div>`;
        });

        wrap.innerHTML = html;
        wrap.querySelectorAll('.pes-kategori-pill').forEach(function (pill) {
            pill.addEventListener('click', function () {
                activeKategori = pill.dataset.id;
                renderKategoriTabs();
                renderMenuGrid();
            });
        });
    }

    // ==================================================================
    // MENU GRID
    // ==================================================================
    function currentQtyInCart(menuId) {
        if (!currentTransaksi) return 0;
        const item = currentTransaksi.items.find(i => i.menu_id === menuId && !i.is_reward);
        return item ? item.qty : 0;
    }

    function renderMenuGrid() {
        const keyword = document.getElementById('pesSearch').value.trim().toLowerCase();
        let rows = allMenu;

        if (activeKategori) rows = rows.filter(m => String(m.kategori_id) === String(activeKategori));
        if (keyword) rows = rows.filter(m => m.nama.toLowerCase().includes(keyword));

        const grid = document.getElementById('menuGrid');

        if (rows.length === 0) {
            grid.innerHTML = '<div class="pes-empty">Tidak ada menu yang cocok.</div>';
            return;
        }

        grid.innerHTML = rows.map(function (m) {
            const qty = currentQtyInCart(m.id);
            const label = m.ukuran ? `${m.nama} (${m.ukuran})` : m.nama;

            return `<div class="pes-menu-card ${m.is_active ? '' : 'inactive'}" data-menu-id="${m.id}">
                <div class="m-kategori">${m.kategori ?? ''}</div>
                <div class="m-nama">${label}</div>
                <div class="m-ukuran">${m.rasa ?? ''}</div>
                <div class="m-harga">${rupiah(m.harga)}</div>
                <div class="pes-qty-stepper">
                    ${qty > 0
                        ? `<button class="qty-minus" data-menu-id="${m.id}">-</button>
                           <span class="qty-value">${qty}</span>
                           <button class="qty-plus" data-menu-id="${m.id}">+</button>`
                        : `<button class="pes-add-btn" data-menu-id="${m.id}">+ Tambah</button>`
                    }
                </div>
            </div>`;
        }).join('');

        grid.querySelectorAll('.pes-add-btn, .qty-plus').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const menuId = parseInt(btn.dataset.menuId, 10);
                const menu = allMenu.find(m => m.id === menuId);

                // Ukuran yang boleh diracik ditanyakan takarannya dulu, sama
                // seperti alur di SoyaScan.
                if (menu && (menu.bisa_pilih_sugar || menu.bisa_pilih_ice)) {
                    bukaOpsi(menu);
                    return;
                }
                tambahItem(menuId);
            });
        });
        grid.querySelectorAll('.qty-minus').forEach(function (btn) {
            btn.addEventListener('click', () => kurangiItem(parseInt(btn.dataset.menuId, 10)));
        });
    }

    // ==================================================================
    // TRANSAKSI: buat / tambah item / kurangi item / hapus
    // ==================================================================
    async function pastikanTransaksi() {
        if (currentTransaksi) return currentTransaksi;

        const payload = {};
        if (selectedCustomer) {
            payload.customer = { nama: selectedCustomer.nama, no_wa: selectedCustomer.no_wa };
        } else {
            const nama = document.getElementById('custNama').value.trim();
            const noWa = document.getElementById('custNoWa').value.trim();

            if (!nama || !noWa) {
                document.getElementById('custFoundCard').style.display = 'none';
                document.getElementById('custNewForm').style.display = 'block';
                document.getElementById('custAddBtn').setAttribute('aria-expanded', 'true');

                // Kolom yang kurang ditandai langsung di tempatnya. Pita error
                // di puncak halaman berada jauh dari isiannya, dan di layar
                // kasir yang lebar sering tidak terlihat sama sekali.
                const kurang = document.getElementById(nama ? 'custNoWa' : 'custNama');
                tandaiKurang(kurang);
                kurang.focus();

                throw new Error(!nama
                    ? 'Isi nama pelanggan dulu sebelum menambah item.'
                    : 'Lengkapi No. WhatsApp pelanggan dulu.');
            }

            payload.customer = { nama, no_wa: noWa };
        }

        const res = await fetch(`${API_BASE}/transaksi`, fetchOptions({ method: 'POST', body: JSON.stringify(payload) }));
        if (!res.ok) {
            const err = await res.json().catch(() => ({}));
            throw new Error(err.message || 'Gagal membuat transaksi baru.');
        }

        const json = await res.json();
        currentTransaksi = json.data;
        lockCustomerFields();
        return currentTransaksi;
    }

    function lockCustomerFields() {
        document.getElementById('custSearch').disabled = true;
        document.getElementById('custAddBtn').disabled = true;
        document.getElementById('custNama').disabled = true;
        document.getElementById('custNoWa').disabled = true;
        document.getElementById('custLockedNote').style.display = 'block';

        // Transaksinya sudah jalan, jadi tidak ada lagi yang "wajib diisi".
        tampilkanTandaWajib(false);

        segarkanTombolSilang();
    }

    /**
     * Tombol × punya DUA arti, tergantung keadaan pesanannya:
     *
     * - Belum ada transaksi   : lepas pelanggan yang barusan dipilih.
     * - Sudah redeem          : batalkan redeem-nya, poin pelanggan kembali.
     * - Sudah jalan, tanpa redeem : mati. Pelanggan terkunci ke transaksi yang
     *   sudah berjalan, dan menggantinya di tengah jalan akan memindahkan
     *   pesanan ke orang lain.
     *
     * Arti keduanya ditulis di `title` supaya tidak tertukar. Sebelum ini
     * tombolnya selalu mati begitu pesanan dimulai, sehingga salah pilih reward
     * tidak punya jalan keluar selain membatalkan seluruh transaksi.
     */
    function segarkanTombolSilang() {
        const btn = document.getElementById('custGantiBtn');
        if (!btn) return;

        const adaRedeem = Boolean(currentTransaksi && currentTransaksi.kode_redeem);

        btn.classList.toggle('is-batal-redeem', adaRedeem);
        btn.disabled = Boolean(currentTransaksi) && !adaRedeem;
        btn.title = adaRedeem
            ? 'Batalkan redeem poin, poin pelanggan dikembalikan'
            : 'Cari pelanggan lain';
    }

    function tampilkanTandaWajib(tampil) {
        document.querySelectorAll('.pes-wajib').forEach(function (el) {
            el.style.display = tampil ? '' : 'none';
        });
    }

    function unlockCustomerFields() {
        document.getElementById('custSearch').disabled = false;
        document.getElementById('custAddBtn').disabled = false;
        document.getElementById('custGantiBtn').disabled = false;
        document.getElementById('custNama').disabled = false;
        document.getElementById('custNoWa').disabled = false;
        document.getElementById('custSearch').value = '';
        document.getElementById('custNama').value = '';
        document.getElementById('custNoWa').value = '';
        document.getElementById('custLockedNote').style.display = 'none';
        document.getElementById('custNama').classList.remove('is-kurang');
        document.getElementById('custNoWa').classList.remove('is-kurang');
        selectedCustomer = null;
        tampilkanTandaWajib(true);
        bersihkanHasil();
        tampilkanFormKosong();
        segarkanTombolSilang();
    }

    // ==================================================================
    // PELANGGAN: cari by no WA (ver1 ketemu / ver2 daftar baru)
    // ==================================================================
    /**
     * Tandai satu isian yang masih kosong, dan lepas tandanya begitu kasir
     * mulai mengetik. Tanda yang menetap setelah diperbaiki membuat layar
     * terlihat masih salah padahal sudah benar.
     */
    function tandaiKurang(el) {
        el.classList.add('is-kurang');
        el.addEventListener('input', function lepas() {
            el.classList.remove('is-kurang');
            el.removeEventListener('input', lepas);
        });
    }

    function tampilkanPelangganKetemu(c) {
        document.getElementById('custNewForm').style.display = 'none';
        document.getElementById('custAddBtn').setAttribute('aria-expanded', 'false');
        document.getElementById('custFoundCard').style.display = 'flex';
        document.getElementById('custFoundNama').textContent = c.nama;
        document.getElementById('custFoundMeta').textContent = `${c.no_wa} · ${c.poin} poin`;
    }

    function tampilkanFormBaru(noWa) {
        selectedCustomer = null;
        document.getElementById('custFoundCard').style.display = 'none';
        document.getElementById('custNewForm').style.display = 'block';
        document.getElementById('custAddBtn').setAttribute('aria-expanded', 'true');
        document.getElementById('custNoWa').value = noWa || '';
        document.getElementById('custNama').value = '';
    }

    function tampilkanFormKosong() {
        document.getElementById('custFoundCard').style.display = 'none';
        document.getElementById('custNewForm').style.display = 'none';
        document.getElementById('custAddBtn').setAttribute('aria-expanded', 'false');
    }

    function bersihkanHasil() {
        document.getElementById('custResults').innerHTML = '';
    }

    function tampilkanHasil(daftar) {
        const wrap = document.getElementById('custResults');
        wrap.innerHTML = daftar.map((c, i) =>
            `<div class="pes-cust-result" data-i="${i}">
                <div>
                    <div class="cr-nama">${c.nama}</div>
                    <div class="cr-meta">${c.no_wa}</div>
                </div>
                <span class="cr-poin">${c.poin} poin</span>
            </div>`
        ).join('');

        wrap.querySelectorAll('.pes-cust-result').forEach(function (el) {
            el.addEventListener('click', function () {
                selectedCustomer = daftar[parseInt(el.dataset.i, 10)];
                bersihkanHasil();
                document.getElementById('custSearch').value = selectedCustomer.no_wa;
                tampilkanPelangganKetemu(selectedCustomer);
            });
        });
    }

    async function cariPelanggan() {
        const kata = document.getElementById('custSearch').value.trim();

        if (kata) {
            selectedCustomer = null;
            document.getElementById('custFoundCard').style.display = 'none';
            document.getElementById('custNewForm').style.display = 'none';
            document.getElementById('custAddBtn').setAttribute('aria-expanded', 'false');
        }

        if (!kata) {
            selectedCustomer = null;
            bersihkanHasil();
            tampilkanFormKosong();
            return;
        }
        const sebagaiNomor = !/[a-z]/i.test(kata);
        const jumlahDigit = kata.replace(/\D/g, '').length;

        if ((sebagaiNomor && jumlahDigit < 3) || (!sebagaiNomor && kata.length < 2)) {
            selectedCustomer = null;
            bersihkanHasil();
            tampilkanFormKosong();
            return;
        }

        const params = sebagaiNomor ? { no_wa: kata } : { nama: kata };

        try {
            const res = await fetch(`${API_BASE}/customers/cari?` + new URLSearchParams(params), fetchOptions());
            if (!res.ok) throw new Error('Gagal mencari pelanggan.');

            const daftar = (await res.json()).data || [];

            if (daftar.length === 0) {
                bersihkanHasil();
                return;
            }

            if (daftar.length === 1) {
                selectedCustomer = daftar[0];
                bersihkanHasil();
                tampilkanPelangganKetemu(selectedCustomer);
                return;
            }

            selectedCustomer = null;
            tampilkanFormKosong();
            tampilkanHasil(daftar);
        } catch (err) {
            showError(err.message);
        }
    }

    document.getElementById('custSearch').addEventListener('input', debounce(cariPelanggan, 500));
    document.getElementById('custAddBtn').addEventListener('click', function () {
        const search = document.getElementById('custSearch').value.trim();
        const phone = search && !/[a-z]/i.test(search) ? search : '';
        tampilkanFormBaru(phone);
    });

    document.getElementById('custNoWa').addEventListener('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 12);
    });
    document.getElementById('custGantiBtn').addEventListener('click', async function () {
        if (currentTransaksi && currentTransaksi.kode_redeem) {
            await batalkanRedeem();
            return;
        }

        selectedCustomer = null;
        document.getElementById('custSearch').value = '';
        bersihkanHasil();
        tampilkanFormKosong();
        document.getElementById('custSearch').focus();
    });

    async function batalkanRedeem() {
        if (!confirm('Batalkan redeem poin pesanan ini? Poin pelanggan akan dikembalikan dan hadiahnya dicabut dari pesanan.')) {
            return;
        }

        try {
            const res = await fetch(`${API_BASE}/transaksi/${currentTransaksi.id}/redeem-poin`, fetchOptions({
                method: 'DELETE',
            }));
            const json = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(json.message || 'Gagal membatalkan redeem poin.');

            currentTransaksi = json.data;

            if (selectedCustomer) {
                await segarkanPoinPelanggan();
            }

            renderCart();
            renderMenuGrid();
            segarkanTombolSilang();
            showSuccess('Redeem dibatalkan, poin pelanggan sudah dikembalikan.');
        } catch (err) {
            showError(err.message);
        }
    }

    async function segarkanPoinPelanggan() {
        try {
            const res = await fetch(
                `${API_BASE}/customers/cari?no_wa=${encodeURIComponent(selectedCustomer.no_wa)}`,
                fetchOptions(),
            );
            if (!res.ok) return;

            const data = (await res.json()).data;
            const cocok = Array.isArray(data) ? data[0] : data;
            if (cocok && cocok.poin !== undefined) {
                selectedCustomer.poin = cocok.poin;
                tampilkanPelangganKetemu(selectedCustomer);
            }
        } catch (e) {
        }
    }

    async function tambahItem(menuId, sugar = null, ice = null) {
        try {
            const transaksi = await pastikanTransaksi();

            const payload = { menu_id: menuId, qty: 1 };
            if (sugar) payload.level_sugar = sugar;
            if (ice) payload.level_ice = ice;

            const res = await fetch(`${API_BASE}/transaksi/${transaksi.id}/items`, fetchOptions({
                method: 'POST',
                body: JSON.stringify(payload),
            }));
            if (!res.ok) {
                const err = await res.json().catch(() => ({}));
                throw new Error(err.message || 'Gagal menambah item.');
            }

            const json = await res.json();
            currentTransaksi = json.data;
            renderCart();
            renderMenuGrid();
        } catch (err) {
            showError(err.message);
        }
    }

    async function kurangiItem(menuId) {
        if (!currentTransaksi) return;
        const cocok = currentTransaksi.items.filter(i => i.menu_id === menuId && !i.is_reward);
        const item = cocok[cocok.length - 1];
        if (!item) return;

        try {
            let res;
            if (item.qty <= 1) {
                res = await fetch(`${API_BASE}/transaksi/${currentTransaksi.id}/items/${item.id}`, fetchOptions({ method: 'DELETE' }));
            } else {
                res = await fetch(`${API_BASE}/transaksi/${currentTransaksi.id}/items/${item.id}`, fetchOptions({
                    method: 'PATCH',
                    body: JSON.stringify({ qty: item.qty - 1 }),
                }));
            }
            if (!res.ok) {
                const err = await res.json().catch(() => ({}));
                throw new Error(err.message || 'Gagal mengubah item.');
            }

            const json = await res.json();
            currentTransaksi = json.data;
            renderCart();
            renderMenuGrid();
        } catch (err) {
            showError(err.message);
        }
    }

    async function hapusItem(itemId) {
        if (!currentTransaksi) return;
        try {
            const res = await fetch(`${API_BASE}/transaksi/${currentTransaksi.id}/items/${itemId}`, fetchOptions({ method: 'DELETE' }));
            if (!res.ok) throw new Error('Gagal menghapus item.');
            const json = await res.json();
            currentTransaksi = json.data;
            renderCart();
            renderMenuGrid();
        } catch (err) {
            showError(err.message);
        }
    }

    async function ubahQtyItem(itemId, perubahan) {
        if (!currentTransaksi) return;
        const item = currentTransaksi.items.find(i => Number(i.id) === Number(itemId));
        if (!item || item.is_reward) return;
        const qty = Number(item.qty) + perubahan;
        try {
            const res = qty <= 0
                ? await fetch(`${API_BASE}/transaksi/${currentTransaksi.id}/items/${item.id}`, fetchOptions({ method: 'DELETE' }))
                : await fetch(`${API_BASE}/transaksi/${currentTransaksi.id}/items/${item.id}`, fetchOptions({
                    method: 'PATCH',
                    body: JSON.stringify({ qty }),
                }));
            if (!res.ok) {
                const err = await res.json().catch(() => ({}));
                throw new Error(err.message || 'Gagal mengubah jumlah item.');
            }
            currentTransaksi = (await res.json()).data;
            renderCart();
            renderMenuGrid();
        } catch (err) {
            showError(err.message);
        }
    }

    // ==================================================================
    // RENDER CART & RINGKASAN
    // ==================================================================
    function renderCart() {
        const list = document.getElementById('cartList');
        const items = currentTransaksi ? currentTransaksi.items : [];

        if (items.length === 0) {
            list.innerHTML = '<div class="pes-cart-empty">Belum ada item dipesan.</div>';
        } else {
            list.innerHTML = items.map(function (i) {
                const label = i.ukuran ? `${i.nama} (${i.ukuran})` : i.nama;
                const takaran = [i.level_sugar_label, i.level_ice_label].filter(Boolean).join(' · ');
                return `<div class="pes-cart-item">
                    <div class="ci-info">
                        <div class="ci-nama">${label} ${i.is_reward ? '🎁' : ''}</div>
                        ${takaran ? `<div class="ci-takaran">${takaran}</div>` : ''}
                        <div class="ci-harga">${i.qty} x ${rupiah(i.harga_satuan)} = ${rupiah(i.subtotal)}</div>
                    </div>
                    <div class="ci-actions">
                        ${i.is_reward ? '' : `<button type="button" class="ci-qty-btn" data-item-id="${i.id}" data-delta="-1" aria-label="Kurangi jumlah">−</button>
                        <span class="ci-qty-value">${i.qty}</span>
                        <button type="button" class="ci-qty-btn" data-item-id="${i.id}" data-delta="1" aria-label="Tambah jumlah">+</button>`}
                        <button class="ci-remove" data-item-id="${i.id}" title="Hapus"><i class="fa-regular fa-trash-can"></i></button>
                    </div>
                </div>`;
            }).join('');

            list.querySelectorAll('.ci-remove').forEach(function (btn) {
                btn.addEventListener('click', () => hapusItem(parseInt(btn.dataset.itemId, 10)));
            });
            list.querySelectorAll('.ci-qty-btn').forEach(function (btn) {
                btn.addEventListener('click', () => ubahQtyItem(parseInt(btn.dataset.itemId, 10), parseInt(btn.dataset.delta, 10)));
            });
        }

        renderRingkasan();
        updateBayarButtonState();
    }

    function renderRingkasan() {
        const subtotal = currentTransaksi ? currentTransaksi.subtotal : 0;
        const diskonNilai = currentTransaksi ? currentTransaksi.diskon_nilai : 0;
        const total = currentTransaksi ? currentTransaksi.total : 0;

        document.getElementById('ringkasanSubtotal').textContent = rupiah(subtotal);
        document.getElementById('ringkasanDiskon').textContent = '- ' + rupiah(diskonNilai);
        document.getElementById('ringkasanTotal').textContent = rupiah(total);
        document.getElementById('paymentQrisTotal').textContent = rupiah(total);
        updatePaymentState();
    }

    function updateBayarButtonState() {
        const btn = document.getElementById('bayarBtn');
        const adaItem = currentTransaksi && currentTransaksi.items.length > 0;
        const received = Number(document.getElementById('uangDiterima').value || 0);
        btn.disabled = !adaItem || (metodeBayar === 'cash' && received < Number(currentTransaksi.total || 0));
        document.querySelectorAll('.pes-diskon-preset').forEach(button => {
            button.disabled = !adaItem;
        });
    }

    // ==================================================================
    // TIPE PESANAN (Dine In / Bawa Pulang)
    // ==================================================================
    document.querySelectorAll('.pes-tipe-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            tipePesanan = btn.dataset.tipe;
            document.querySelectorAll('.pes-tipe-btn').forEach(b => {
                const active = b === btn;
                b.classList.toggle('active', active);
                b.setAttribute('aria-pressed', String(active));
            });
        });
    });

    // ==================================================================
    // DISKON
    // ==================================================================
    async function terapkanDiskon(tipe, nilai) {
        if (!currentTransaksi) {
            showError('Tambahkan item dulu sebelum menerapkan diskon.');
            return false;
        }

        try {
            const res = await fetch(`${API_BASE}/transaksi/${currentTransaksi.id}/diskon`, fetchOptions({
                method: 'POST',
                body: JSON.stringify({ tipe, nilai }),
            }));
            if (!res.ok) {
                const err = await res.json().catch(() => ({}));
                throw new Error(err.message || 'Gagal menerapkan diskon.');
            }
            const json = await res.json();
            currentTransaksi = json.data;
            renderCart();
            showSuccess(nilai > 0 ? 'Diskon diterapkan.' : 'Diskon dihapus.');
            return true;
        } catch (err) {
            showError(err.message);
            return false;
        }
    }

    const diskonToggle = document.getElementById('diskonToggle');
    const diskonOptions = document.getElementById('diskonOptions');
    diskonToggle.addEventListener('click', function () {
        const buka = this.getAttribute('aria-expanded') !== 'true';
        this.setAttribute('aria-expanded', String(buka));
        diskonOptions.hidden = !buka;
    });

    document.querySelectorAll('.pes-diskon-preset').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            const key = btn.dataset.diskonKey;
            const batal = selectedDiskonKey === key;
            const persen = batal ? 0 : parseInt(btn.dataset.persen, 10);
            if (!await terapkanDiskon('custom_persen', persen)) return;

            selectedDiskonKey = batal ? null : key;
            document.querySelectorAll('.pes-diskon-preset').forEach(b => {
                b.classList.toggle('active', !batal && b === btn);
            });
        });
    });

    // ==================================================================
    // PEMBAYARAN
    // ==================================================================
    const bayarBtn = document.getElementById('bayarBtn');
    const uangDiterima = document.getElementById('uangDiterima');
    const paymentQrisImage = document.getElementById('paymentQrisImage');
    const paymentQrisUnavailable = document.getElementById('paymentQrisUnavailable');

    async function muatBarcodeQris() {
        try {
            const res = await fetch(`${API_BASE}/pengaturan/toko`, fetchOptions());
            if (!res.ok) throw new Error('QRIS toko tidak tersedia.');
            const json = await res.json();
            const url = json.data && json.data.qris_url;
            if (!url) throw new Error('QRIS toko belum diunggah.');
            paymentQrisImage.src = url;
            paymentQrisImage.hidden = false;
            paymentQrisUnavailable.hidden = true;
        } catch (err) {
            paymentQrisImage.removeAttribute('src');
            paymentQrisImage.hidden = true;
            paymentQrisUnavailable.hidden = false;
        }
    }

    paymentQrisImage.addEventListener('error', function () {
        paymentQrisImage.hidden = true;
        paymentQrisUnavailable.hidden = false;
    });
    muatBarcodeQris();

    function updatePaymentState() {
        const total = Number(currentTransaksi ? currentTransaksi.total : 0);
        const received = Number(uangDiterima.value || 0);
        document.getElementById('paymentQrisTotal').textContent = rupiah(total);
        document.getElementById('paymentChange').textContent = rupiah(Math.max(0, received - total));
        document.getElementById('paymentCashPanel').hidden = metodeBayar !== 'cash';
        document.getElementById('paymentQrisPanel').hidden = metodeBayar !== 'qris';
        updateBayarButtonState();
    }

    function pilihMetodePembayaran(metode) {
        metodeBayar = metode;
        document.querySelectorAll('.pes-metode-btn').forEach(function (btn) {
            const active = btn.dataset.metode === metode;
            btn.classList.toggle('active', active);
            btn.setAttribute('aria-pressed', String(active));
        });
        updatePaymentState();
    }

    bayarBtn.addEventListener('click', async function () {
        if (!currentTransaksi || !currentTransaksi.items.length || !metodeBayar) return;
        if (metodeBayar === 'cash' && Number(uangDiterima.value || 0) < Number(currentTransaksi.total || 0)) return;

        bayarBtn.disabled = true;
        bayarBtn.textContent = 'Memproses...';
        try {
            const res = await fetch(`${API_BASE}/transaksi/${currentTransaksi.id}/bayar`, fetchOptions({
                method: 'POST',
                body: JSON.stringify({ metode_bayar: metodeBayar }),
            }));
            if (!res.ok) {
                const err = await res.json().catch(() => ({}));
                throw new Error(err.message || 'Gagal memproses pembayaran.');
            }
            const json = await res.json();
            showSuccess(`Pembayaran berhasil, ${json.data.kode_pesanan} (${rupiah(json.data.total)}).`);
            resetPesananBaru();
        } catch (err) {
            showError(err.message);
        } finally {
            bayarBtn.textContent = 'Bayar Sekarang';
            updatePaymentState();
        }
    });
    document.querySelectorAll('.pes-metode-btn').forEach(btn => {
        btn.addEventListener('click', () => pilihMetodePembayaran(btn.dataset.metode));
    });
    uangDiterima.addEventListener('input', updatePaymentState);
    document.querySelectorAll('[data-nominal]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const total = Number(currentTransaksi ? currentTransaksi.total : 0);
            uangDiterima.value = btn.dataset.nominal === 'exact' ? total : Number(btn.dataset.nominal);
            updatePaymentState();
        });
    });
    updatePaymentState();

    // ==================================================================
    // BATALKAN PESANAN
    // ==================================================================
    document.getElementById('batalBtn').addEventListener('click', async function () {
        if (!currentTransaksi) return;
        if (!confirm('Batalkan pesanan ini? Item yang sudah ditambahkan akan hilang.')) return;

        try {
            await fetch(`${API_BASE}/transaksi/${currentTransaksi.id}/batal`, fetchOptions({ method: 'POST' }));
        } catch (err) {
        }
        resetPesananBaru();
    });

    function resetPesananBaru() {
        currentTransaksi = null;
        metodeBayar = 'cash';
        uangDiterima.value = '';
        selectedDiskonKey = null;
        diskonOptions.hidden = true;
        diskonToggle.setAttribute('aria-expanded', 'false');
        document.querySelectorAll('.pes-metode-btn').forEach(b => {
            const active = b.dataset.metode === 'cash';
            b.classList.toggle('active', active);
            b.setAttribute('aria-pressed', String(active));
        });
        document.querySelectorAll('.pes-diskon-preset').forEach(b => b.classList.remove('active'));
        unlockCustomerFields();
        renderCart();
        updatePaymentState();
        renderMenuGrid();
        loadPesananMasuk();
    }

    // ==================================================================
    // REDEEM POIN (LoyalSeed), POST /api/transaksi/{id}/redeem-poin
    // Aturan backend: butuh transaksi pending + customer, dan hanya boleh
    // SATU redemption per transaksi.
    // ==================================================================
    const redeemBackdrop = document.getElementById('redeemBackdrop');

    function catatanRedeem(pesan, isError) {
        const el = document.getElementById('redeemNote');
        el.textContent = pesan || '';
        el.className = 'pes-redeem-note' + (pesan ? ' show' : '') + (isError ? ' error' : '');
    }

    function bukaRedeem() {
        if (!selectedCustomer) return;

        document.getElementById('redeemNama').textContent = selectedCustomer.nama;
        document.getElementById('redeemPoin').textContent = (selectedCustomer.poin ?? 0) + ' poin tersedia';
        catatanRedeem('');

        segarkanOpsiRedeem();
        redeemBackdrop.classList.add('open');
    }

    function tutupRedeem() {
        redeemBackdrop.classList.remove('open');
    }

    function segarkanOpsiRedeem() {
        const poin = selectedCustomer?.poin ?? 0;
        const subtotal = currentTransaksi ? currentTransaksi.subtotal : 0;
        const sudahRedeem = currentTransaksi && currentTransaksi.kode_redeem;

        if (!currentTransaksi) {
            catatanRedeem('Tambahkan minimal satu item dulu sebelum redeem poin.', false);
        } else if (sudahRedeem) {
            catatanRedeem('Transaksi ini sudah memakai redeem "' + currentTransaksi.kode_redeem + '". Hanya satu redemption per transaksi.', true);
        }

        document.querySelectorAll('.pes-redeem-item').forEach(function (btn) {
            const butuhPoin = parseInt(btn.dataset.poin, 10);
            const minBelanja = parseInt(btn.dataset.min, 10) || 0;
            btn.disabled = !currentTransaksi
                || !!sudahRedeem
                || poin < butuhPoin
                || subtotal < minBelanja;
        });
    }

    async function kirimRedeem(kode) {
        if (!currentTransaksi) return catatanRedeem('Tambahkan item dulu sebelum redeem poin.', true);

        try {
            const res = await fetch(`${API_BASE}/transaksi/${currentTransaksi.id}/redeem-poin`, fetchOptions({
                method: 'POST',
                body: JSON.stringify({ kode_redeem: kode }),
            }));

            const json = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(json.message || 'Redeem poin gagal.');

            currentTransaksi = json.data;

            // Poin pelanggan berkurang sesuai biaya katalog.
            const biaya = parseInt(document.querySelector(`.pes-redeem-item[data-kode="${kode}"]`)?.dataset.poin, 10) || 0;
            if (selectedCustomer) {
                selectedCustomer.poin = Math.max(0, (selectedCustomer.poin ?? 0) - biaya);
                tampilkanPelangganKetemu(selectedCustomer);
            }

            tutupRedeem();
            renderCart();
            renderMenuGrid();
            segarkanTombolSilang();
            showSuccess('Redeem berhasil diterapkan ke pesanan. Salah pilih? Tekan tombol × di kartu pelanggan.');
        } catch (err) {
            catatanRedeem(err.message, true);
            segarkanOpsiRedeem();
        }
    }

    document.getElementById('custLoyaltyBtn')?.addEventListener('click', bukaRedeem);
    document.getElementById('redeemClose')?.addEventListener('click', tutupRedeem);
    redeemBackdrop?.addEventListener('click', function (e) {
        if (e.target === redeemBackdrop) tutupRedeem();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') tutupRedeem();
    });

    document.querySelectorAll('.pes-redeem-item').forEach(function (btn) {
        btn.addEventListener('click', () => kirimRedeem(btn.dataset.kode));
    });

    // ==================================================================
    // PESANAN MASUK dari SoyaScan (self-order, status pending)
    // ==================================================================
    let pesananMasuk = [];

    function isSelfOrder(trx) {
        if (Array.isArray(trx.items) && trx.items.length) {
            return trx.items.some(i => i.sumber === 'self_order');
        }
        return typeof trx.kode_pesanan === 'string' && trx.kode_pesanan.startsWith('#A');
    }

    function jamDari(iso) {
        if (!iso) return '';
        const d = new Date(iso);
        return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
    }

    async function loadPesananMasuk() {
        try {
            const res = await fetch(`${API_BASE}/transaksi?` + new URLSearchParams({
                status: 'pending', per_page: '50',
            }), fetchOptions());
            if (!res.ok) return; // diam-diam saja, jangan ganggu kerja kasir
            const json = await res.json();
            pesananMasuk = (json.data || []).filter(isSelfOrder);
            renderPesananMasuk();
        } catch (err) {
        }
    }

    function renderPesananMasuk() {
        const wrap = document.getElementById('pesMasukWrap');
        const row = document.getElementById('pesMasukRow');
        if (!wrap || !row) return;

        if (pesananMasuk.length === 0) {
            wrap.style.display = 'none';
            return;
        }
        wrap.style.display = 'block';
        document.getElementById('pesMasukCount').textContent = pesananMasuk.length;

        row.innerHTML = pesananMasuk.map(function (trx) {
            const aktif = currentTransaksi && currentTransaksi.id === trx.id;
            const ringkas = (trx.items || [])
                .map(i => `${i.qty}× ${i.nama}${i.ukuran ? ' (' + i.ukuran + ')' : ''}`)
                .join(', ');
            const bayar = trx.metode_bayar
                ? (trx.metode_bayar === 'qris' ? 'QRIS' : 'Tunai')
                : 'Belum pilih';

            return `<div class="pm-card ${aktif ? 'active' : ''}">
                <div class="pm-top">
                    <span class="pm-kode">${trx.kode_pesanan || '—'}</span>
                </div>
                <div class="pm-nama">${trx.customer ? trx.customer.nama : 'Tanpa nama'}</div>
                <div class="pm-items">${ringkas || '-'}</div>
                <div class="pm-bot">
                    <div>
                        <div class="pm-total">${rupiah(trx.total)}</div>
                        <div class="pm-bayar">${bayar} &middot; <span class="pm-waktu">${jamDari(trx.created_at)}</span></div>
                    </div>
                    <button type="button" class="pm-proses" data-trx-id="${trx.id}" ${aktif ? 'disabled' : ''}>
                        ${aktif ? 'Diproses' : 'Proses'}
                    </button>
                </div>
            </div>`;
        }).join('');

        row.querySelectorAll('.pm-proses').forEach(function (btn) {
            btn.addEventListener('click', () => prosesPesananMasuk(parseInt(btn.dataset.trxId, 10)));
        });
    }

    async function prosesPesananMasuk(id) {
        const trx = pesananMasuk.find(t => t.id === id);
        if (!trx) return;

        if (currentTransaksi && currentTransaksi.id !== id && currentTransaksi.items.length > 0) {
            if (!confirm('Ada pesanan lain yang sedang disusun. Tinggalkan dan proses pesanan ini?')) return;
        }

        currentTransaksi = trx;
        metodeBayar = trx.metode_bayar || 'cash';
        document.querySelectorAll('.pes-metode-btn').forEach(function (b) {
            const active = b.dataset.metode === metodeBayar;
            b.classList.toggle('active', active);
            b.setAttribute('aria-pressed', String(active));
        });
        uangDiterima.value = '';

        if (trx.customer) {
            selectedCustomer = { nama: trx.customer.nama, no_wa: trx.customer.no_wa, poin: 0 };
            try {
                const res = await fetch(`${API_BASE}/loyalty/${encodeURIComponent(trx.customer.no_wa)}`, {
                    headers: { 'Accept': 'application/json' },
                });
                if (res.ok) {
                    const l = await res.json();
                    selectedCustomer.poin = l.poin ?? 0;
                }
            } catch (err) {
            }
            tampilkanPelangganKetemu(selectedCustomer);
        }
        lockCustomerFields();

        renderCart();
        renderMenuGrid();
        renderPesananMasuk();
        showSuccess(`Pesanan ${trx.kode_pesanan} dimuat. Lanjutkan pembayaran di panel kanan.`);
    }

    // ==================================================================
    // INIT
    // ==================================================================
    document.getElementById('pesSearch').addEventListener('input', debounce(renderMenuGrid, 250));

    function debounce(fn, delay) {
        let timer;
        return function (...args) {
            clearTimeout(timer);
            timer = setTimeout(() => fn.apply(this, args), delay);
        };
    }

    (async function init() {
        try {
            await Promise.all([loadKategori(), loadMenu(), loadOpsiMinuman()]);
            renderCart();
        } catch (err) {
            showError('Gagal memuat data awal. Coba refresh halaman.');
        }
        loadPesananMasuk();
        setInterval(loadPesananMasuk, 10000);
    })();
})();
