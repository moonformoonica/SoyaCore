## Audit: routes + bootstrap + config
### Ringkasan
Route memisahkan endpoint publik, Sanctum, dan manager dengan rapi; CORS dibatasi ke origin lokal/LAN/ngrok yang didokumentasikan, serta exception API distandarkan. Temuan keamanan utama ialah route login publik tidak memiliki throttle di Laravel. Konfigurasi `trustProxies('*')` disengaja menurut komentar, tetapi keamanannya bergantung pada aplikasi yang hanya dapat dijangkau melalui proxy.
### Temuan
| # | File:baris | Dimensi | Keparahan | Temuan | Dampak | Saran perbaikan |
|---|-----------|---------|-----------|--------|--------|-----------------|
| 1 | `routes/api.php:20` | Keamanan | Tinggi | `POST /api/login` didaftarkan tanpa middleware throttle. Berbeda dengan polling status order yang diberi batas eksplisit (`routes/api.php:30-37`), login dapat menerima percobaan kredensial berulang dari satu sumber. | Password manager/kasir dapat ditebak dan token Sanctum diterbitkan untuk akun yang diambil alih. | Tambahkan limiter khusus login berdasarkan IP dan identitas akun, dengan respons 429; uji burst request dan pastikan akun sah tidak mudah terkunci permanen. |
| 2 | `bootstrap/app.php:24-37` | Keamanan | Info | `trustProxies(at: '*')` mempercayai header proxy dari alamat mana pun. Komentar menyebut ini aman selama aplikasi hanya dapat dijangkau melalui tunnel/proxy; bila origin aplikasi dapat diakses langsung, klien dapat memalsukan forwarded host/proto/IP. Keputusan ini sudah didokumentasikan, jadi dicatat sebagai kondisi deployment, bukan bug pasti. | URL yang dibangun Laravel dan alamat IP yang dipakai middleware dapat memakai nilai header palsu pada jalur akses langsung. | Pastikan origin tidak terekspos langsung dan hanya proxy resmi yang dapat mencapai app; bila topologi berubah, batasi trusted proxy ke alamat/range proxy yang dipakai. |
### Yang sudah baik
- Seluruh route internal berada di `auth:sanctum`, sedangkan mutasi katalog/toko/user/laporan sensitif berada pada grup `role:manager` (`routes/api.php:45-46,118-191`).
- Tiga endpoint self-order yang locked tetap publik dan bentuk response tidak diubah melalui routing (`routes/api.php:22-25`; kontrak `docs/kontrak-api-v1.md`).
- Polling publik diberi throttle 180/menit dengan alasan kapasitas WiFi toko didokumentasikan (`routes/api.php:27-37`).
- CORS tidak memakai wildcard origin dan hanya menerima localhost/LAN/ngrok; credentials cookie dinonaktifkan (`config/cors.php:1-58`).
- Renderer error API konsisten untuk API error, unauthenticated, validasi, dan model/route not found (`bootstrap/app.php:40-82`).
- Timezone aplikasi ditetapkan UTC seperti aturan proyek, dan URL SoyaScan berasal dari config/env (`config/app.php:55-68`, `config/soyascan.php:1-20`).
### Tes yang kurang
- `AuthTest` belum membuktikan throttle login (tidak tampak konfigurasi limiter/rute login yang diberi throttle). Perlu tes beberapa kegagalan login lalu verifikasi 429 dan login sah.
- Belum tampak pemeriksaan deployment yang memastikan app tidak menerima trafik langsung ketika wildcard trusted proxy aktif.
### Pertanyaan untuk Monica
- Apakah deployment Render dan tunnel preview selalu memblokir akses langsung ke origin Laravel, atau ada jalur publik langsung ke container?
- Apakah expiry token Sanctum yang tidak dibatasi (`config/sanctum.php:68-73`) memang keputusan operasional? Jika ya, pastikan prosedur revoke token saat perangkat hilang tetap dipahami.
