# Belajar deployment

### `Dockerfile`
**Peran file:** membangun image PHP + Apache untuk aplikasi Laravel. Instruksi Docker berlapis: base image, install extension, salin source, Composer, permission, expose port, command. Build-time berbeda dari runtime; secret tidak boleh dimasukkan ke image atau layer.
**Konsep:** `FROM`, `RUN`, `COPY`, `WORKDIR`, `EXPOSE`, `CMD/ENTRYPOINT`; layer cache membuat build efisien. PHP extension harus cocok dengan composer requirements.
**Bedah alur:** Apache melayani `public/`; Composer memasang dependency; ownership/permission harus memungkinkan user proses menulis storage/cache. Jangan menyalin `.env` ke image.
**Contoh:** container menerima request HTTP di port yang diekspos, lalu meneruskan ke Laravel front controller.
**Jebakan:** menjalankan sebagai root, image dev dependencies, asset build hilang, secret tertinggal di layer.
**Latihan:** 1) Apa tujuan `WORKDIR`? 2) Request port container masuk ke apa? 3) Risiko `COPY .env`?

### `compose.yaml`
**Peran file:** mendefinisikan service lokal, port, environment, volume dan dependency service. `services` menentukan proses/container; volume bisa mempertahankan data; env mengonfigurasi runtime.
**Konsep:** Compose service, bind mount, named volume, healthcheck, port mapping. Contoh `8080:80` berarti host 8080 diarahkan ke container 80.
**Jebakan:** jangan mengikat production DB dari compose lokal; volume lama menyimpan skema/data yang berbeda.
**Latihan:** 1) Arti mapping `8080:80`? 2) Apa efek named volume DB? 3) Apa risiko memakai credential production?

### `render.yaml`
**Peran file:** blueprint deployment Render berisi runtime, build/start command, region dan environment. Periksa konfigurasi setiap deploy agar migration/asset/runtime konsisten.
**Konsep:** declarative infrastructure config; region Singapore menentukan lokasi service, env var menghubungkan config tanpa commit rahasia.
**Jebakan:** perubahan build/start dapat mengganti perilaku deployment; jangan menjalankan destructive migration otomatis tanpa strategi.
**Latihan:** 1) Apa fungsi blueprint? 2) Region deployment? 3) Apa akibat menghapus env wajib?

### `docker/entrypoint.sh` dan `docker/apache-soyacore.conf`
Entry point menyiapkan proses container lalu exec proses utama; Apache config menentukan document root, rewrite, port, dan PHP handler. `exec` menjaga sinyal shutdown diterima proses utama. File shell harus punya line ending/permission benar.
**Jebakan:** document root harus `public`, rewrite harus meneruskan route Laravel, dan proses foreground diperlukan supaya container tetap hidup.

## Glosarium
**Image:** paket filesystem aplikasi. **Container:** proses terisolasi dari image. **Volume:** penyimpanan persisten. **Blueprint:** definisi deployment. **Document root:** direktori yang dilayani web server.

## Kunci Jawaban
Menetapkan direktori kerja; Apache port 80; rahasia dapat bocor permanen di image/layer.
