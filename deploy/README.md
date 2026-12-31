# Sanggar Kesya V2.21 — Docker production + PWA

## Arsitektur

Satu VPS, 2 vCPU / 4 GB RAM / 60 GB disk. Nginx yang telah melayani MANTU tetap
menjadi satu-satunya reverse proxy publik (80/443). Kesya memiliki aplikasi
PHP 8.4 + Apache internal, database MySQL 8.4 terpisah, dan volume terpisah.

```text
Internet → Nginx yang sudah ada (HTTPS)
             ├── MANTU (konfigurasi lama tetap)
             └── kesya-edge → kesya-web:80 → Laravel
                                        ├── private → db:3306
                                        └── volume images (foto privat)
```

Tidak ada port Kesya atau MySQL yang dipublikasikan ke host. Build melakukan
Composer install production dan build Vite Plus di image Linux. Tidak ada Vite
dev server atau public/hot di production. PHP OPcache aktif. Tidak perlu MinIO,
Redis atau worker untuk fitur yang saat ini sinkron. Jangan mengubah stack MANTU
tanpa melihat konfigurasi aktualnya.

## 1. Siapkan source dan DNS

Terapkan patch ke checkpoint V2.20, commit, lalu push ke repository privat.
Clone repository Kesya ke direktori terpisah, misalnya /var/www/sanggar-kesya,
di VPS. Jangan salin .env lokal, node_modules, vendor atau database dummy.
Jika ingin membawa data lama, buat dan verifikasi backup serta rencanakan
restore sebelum membuka untuk pelanggan.

Di panel DNS domain buat record A ke IP publik VPS. Tambah AAAA hanya bila VPS
dan Nginx benar-benar melayani IPv6. Jangan ubah record MANTU. Jika menggunakan
proxy DNS pihak ketiga, gunakan metode sertifikat yang sudah dipakai dan TLS
origin tervalidasi; jangan pakai mode HTTP ke origin.

## 2. Network dan konfigurasi

Jalankan dari direktori project di VPS:

```sh
docker network inspect kesya-edge >/dev/null 2>&1 || docker network create kesya-edge
docker network inspect kesya-edge --format '{{range .IPAM.Config}}{{println .Subnet}}{{end}}'
```

Hubungkan Nginx MANTU yang sudah berjalan ke network ini. Cek nama container
dan network terlebih dahulu. Jika benar namanya mantu-nginx dan belum bergabung:

```sh
docker network connect kesya-edge mantu-nginx
```

Sambungan manual bertahan saat restart, tetapi tidak saat container direcreate.
Tambahkan juga network eksternal **kesya-edge** ke service Nginx pada Compose
MANTU. Gabungkan dengan network lama, jangan menggantinya. Contoh konsep
(bukan file Compose pengganti):

```yaml
services:
  nginx:
    networks:
      - default # atau nama network lama yang benar
      - kesya-edge
networks:
  kesya-edge:
    external: true
    name: kesya-edge
```

Untuk production, simpan environment sekali. Jangan menimpa file yang sudah ada.

```sh
umask 077
test -e .env.production || cp .env.production.example .env.production
chmod 600 .env.production
openssl rand -base64 32
openssl rand -hex 32
openssl rand -hex 32
nano .env.production
```

Isi APP_URL dengan https://domain-asli; APP_KEY dengan prefix base64: dan
hasil perintah base64; DB_PASSWORD dan DB_ROOT_PASSWORD dengan dua hasil hex
berbeda; KESYA_TRUSTED_PROXIES dengan subnet kesya-edge yang tadi ditampilkan
(IPv4 CIDR). Tidak boleh wildcard atau jaringan publik. Jangan membagikan
password/key, dan jangan menjalankan generator ulang untuk data yang telah hidup.

Stack app hanya menerima password database aplikasi, bukan password root.
PHP menggunakan UTC seperti versi lokal; laporan tetap menghitung tanggal WIB.
Compose memasang foto barang privat ke volume images, database ke volume database.

## 3. Build dan inisialisasi

```sh
dc() { docker compose --env-file .env.production -f compose.production.yaml "$@"; }
dc config --quiet
dc build app
dc up -d db
dc run --rm --user www-data app php artisan migrate --force
dc up -d app
dc ps
dc exec --user www-data app php artisan kesya:bootstrap-superadmin
```

Buat superadmin dengan password kuat. Perintah bootstrap hanya untuk database
baru tanpa superadmin; tidak perlu jika mengimpor database dengan akun yang benar.
Tidak menjalankan db:seed dummy atau migrate:fresh. Pastikan layanan sehat:
```sh
dc logs --tail=100 app
dc exec app curl -fsS http://127.0.0.1/up
```

Build awal membutuhkan akses Docker Hub, registry npm/Composer dan sumber font
Bunny. Karena MANTU juga berjalan, pantau free -h dan df -h; jadwalkan build
di luar jam kerja. Jangan hentikan container MANTU atau melakukan prune global.

## 4. Nginx & TLS

Sebelum mengubah Nginx, ambil informasi mount konfigurasi serta sertifikat:

```sh
docker inspect mantu-nginx --format '{{range .Mounts}}{{println .Source "->" .Destination}}{{end}}'
docker inspect mantu-nginx --format '{{range $key, $value := .NetworkSettings.Networks}}{{println $key}}{{end}}'
```

Template deploy/nginx/kesya-http.conf.example untuk HTTP challenge; template
kesya-https.conf.example untuk HTTPS. Keduanya **bukan** file yang diaktifkan
bersamaan. Ganti KESYA_DOMAIN dengan domain sungguhan. Cocokkan webroot ACME,
directory conf.d dan lokasi sertifikat dengan mount Nginx yang tersedia.
Gunakan mekanisme Certbot/ACME existing dan buat sertifikat untuk domain Kesya
saja, bukan domain MANTU. Jika menggunakan DNS challenge, template HTTP tidak
wajib. Jangan aktifkan konfigurasi HTTPS sebelum sertifikat tersedia.

Simpan config Kesya secara terpisah. Uji config sebelum reload:

```sh
docker exec mantu-nginx nginx -t && docker exec mantu-nginx nginx -s reload
```

Jika validasi gagal, kembalikan hanya file Kesya yang baru ditambahkan.
Pastikan renewal sertifikat juga melakukan reload Nginx sesuai mekanisme lama.
Jangan overwrite seluruh nginx.conf, sertifikat atau konfigurasi MANTU.

Periksa domain Kesya melalui HTTPS dan pastikan domain MANTU tetap bekerja.
Di Kesya: login, master barang (foto), buat DP/lunas, pengembalian, laporan,
cetak nota, reload halaman, dan cek manifest /manifest.webmanifest serta /sw.js.
Di browser yang mendukung PWA, buka menu akun → Instal Aplikasi. Safari iPhone/
iPad memakai Bagikan → Tambahkan ke Layar Utama; Safari Mac memakai Add to Dock.
PWA tetap online, tidak menyimpan transaksi offline. Instal PWA tidak otomatis
menghubungkan printer Bluetooth; uji Woya 58 mm dengan perangkat kasir asli.

## 5. Update & backup

Sebelum update, backup dan pastikan backup dapat dibuka. Saat tidak ada
transaksi, gunakan mode maintenance untuk backup database dan foto yang konsisten:

```sh
dc exec --user www-data app php artisan down
umask 077
backup="$HOME/kesya-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$backup"
dc exec -T db sh -c 'exec mysqldump --single-transaction --no-tablespaces -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' > "$backup/database.sql"
dc exec -T app tar -czf - -C /var/www/html/storage/app/private . > "$backup/images.tar.gz"
test -s "$backup/database.sql" && tar -tzf "$backup/images.tar.gz"
dc exec --user www-data app php artisan up
```

Simpan salinan backup terenkripsi di luar VPS; simpan .env.production/APP_KEY
juga secara aman dan terpisah. Jika perintah backup gagal, jangan lanjut update
sebelum backup dikonfirmasi; buka kembali aplikasi dengan artisan up.

Update normal (siapkan periode maintenance dan build sebelum mematikan app):

```sh
git pull --ff-only
dc build app
dc stop app
dc run --rm --user www-data app php artisan migrate --force
dc up -d app
dc ps
```

Bila migrasi gagal, jangan mulai app baru. Evaluasi log dan backup.
Jangan gunakan docker compose down -v atau docker volume prune. Kedua tindakan
itu bisa menghapus data persisten. Simpan versi image/source dan backup sebelum
migrasi untuk rencana rollback. Jangan mengeksekusi migrasi mundur otomatis.

## Catatan uji

Patch ini diuji melalui unit test frontend, TypeScript dan git apply. Build
Docker, migration dan integrasi TLS wajib diuji di Linux VPS karena workspace
pengembangan patch tidak memiliki Docker/PHP. Periksa seluruh smoke test sebelum
memberi akses client.
