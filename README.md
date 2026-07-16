# Silsilah Bani KH. Ibrohim Ghozali API

Backend Laravel untuk mengelola profil anggota keluarga, pernikahan, relasi
orang tua-anak, pembacaan silsilah rekursif, provenance data, dan koreksi
struktur family tree. Seluruh endpoint backend memakai prefix `/api`.

> [!IMPORTANT]
> **Status keamanan: hanya untuk pengembangan lokal atau jaringan internal.**
>
> Login kompatibilitas saat ini belum menerbitkan token atau session. Endpoint
> baca maupun tulis belum dilindungi autentikasi dan otorisasi, sedangkan CORS
> masih terbuka. Jangan mengekspos aplikasi atau database keluarga ke internet
> sebelum lapisan keamanan produksi diselesaikan.

## Fitur utama

- CRUD profil anggota keluarga.
- Pencatatan satu atau beberapa pernikahan per anggota.
- Pencatatan anak berdasarkan pernikahan asal yang eksplisit.
- Pembacaan family tree secara rekursif.
- Pencarian berdasarkan ID teknis, NIT, atau nama.
- Koreksi anak yang terhubung ke pernikahan yang keliru.
- Audit dan normalisasi ID teknis serta level generasi.
- Penyimpanan sumber dan status verifikasi data.
- Export data anggota ke Excel.
- Endpoint kompatibilitas untuk client lama.

## Dokumentasi

- [Kontrak API dan aturan family tree](docs/family-tree-api.md)
- [Postman collection](postman/Darel_Silsilah_API.postman_collection.json)
- [Daftar route API](routes/api.php)

`docs/family-tree-api.md` adalah acuan utama untuk bentuk request, response,
status HTTP, aturan ID, dan workflow koreksi relasi. Ketika kontrak berubah,
perbarui controller, test, dokumentasi API, dan Postman collection dalam
perubahan yang sama.

## Teknologi

| Komponen | Penggunaan |
| --- | --- |
| PHP 8.1 atau lebih baru | Runtime backend |
| Laravel 10 | Framework API |
| MySQL/MariaDB | Database pengembangan dan deployment |
| Eloquent ORM | Model dan relasi database |
| Maatwebsite Excel | Export data |
| PHPUnit 10 | Unit dan feature test |
| SQLite in-memory | Database test terisolasi |
| Laravel Pint | Pemeriksaan format PHP |
| Vite | Asset bawaan Laravel; opsional untuk pengembangan API |

Laravel Sanctum tersedia sebagai dependensi, tetapi autentikasi token belum
diaktifkan pada route proyek ini.

## Model domain

| Entitas | Fungsi |
| --- | --- |
| `users` | Menyimpan profil orang, baik anggota inti maupun orang yang hanya menjadi pasangan. |
| `marriages` | Menyimpan anggota, pasangan, dan urutan setiap pernikahan. |
| `parent_child_relations` | Menghubungkan anak dengan parent melalui pernikahan asal dan urutan anak. |

`marriages` dan `parent_child_relations` adalah sumber kebenaran struktur
keluarga. Kolom relasi lama pada `users` hanya cache kompatibilitas dan tidak
boleh dijadikan dasar untuk membangun graph baru.

### Identifier

| Field | Fungsi |
| --- | --- |
| `user_id` | Primary key internal database. |
| `nit` / `legacy_family_tree_id` | Identitas sumber lama dan identitas login kompatibilitas. |
| `family_tree_id` | ID teknis posisi orang pada tree yang dihitung backend. |
| `level` | Level generasi eksplisit yang dihitung backend. |

Jangan membentuk atau mengubah `family_tree_id`, `level`, `marriage_order`,
atau `child_order` dari client. Nilai tersebut dihitung backend berdasarkan
relasi eksplisit.

## Prasyarat

Pastikan perangkat pengembangan memiliki:

- PHP 8.1 atau lebih baru.
- Composer 2.
- MySQL atau MariaDB dengan driver PHP `pdo_mysql`.
- Driver `pdo_sqlite` untuk menjalankan test.
- Extension PHP yang diperlukan Composer, termasuk XML, ZIP, GD, cURL, dan
  Fileinfo.
- Git.
- Node.js dan npm hanya jika asset Vite juga akan dikembangkan.
- Postman bersifat opsional untuk mencoba koleksi API.

Periksa kebutuhan platform PHP dengan:

```bash
composer check-platform-reqs
```

## Instalasi lokal

### 1. Ambil source code dan install dependensi

```bash
git clone <repository-url>
cd <nama-folder-proyek>
composer install
```

### 2. Buat konfigurasi lokal

Linux/macOS:

```bash
cp .env.example .env
```

Windows PowerShell:

```powershell
Copy-Item .env.example .env
```

Kemudian buat application key:

```bash
php artisan key:generate
```

Jangan meminta atau menyalin `.env` milik developer lain. Setiap lingkungan
harus mempunyai `.env`, `APP_KEY`, credential database, dan secret login
sendiri.

Isi `FAMILY_LOGIN_PASSWORD` dengan secret baru yang panjang dan acak melalui
password manager. Jangan memakai kembali credential lama atau mengirim nilainya
melalui chat. Jika variabel ini kosong, endpoint login sengaja mengembalikan
HTTP `503`.

### 3. Siapkan database

Buat database lokal kosong menggunakan character set `utf8mb4` dan collation
`utf8mb4_unicode_ci`. Isi koneksi database hanya di `.env` lokal.

Contoh SQL untuk MySQL/MariaDB (ganti placeholder password secara lokal):

```sql
CREATE DATABASE silsilah_local
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

CREATE USER 'silsilah_local'@'localhost'
    IDENTIFIED BY '<PASSWORD_LOKAL_BARU>';

GRANT ALL PRIVILEGES ON silsilah_local.*
    TO 'silsilah_local'@'localhost';

FLUSH PRIVILEGES;
```

Jangan menyalin placeholder tersebut sebagai password. Buat nilai acak sendiri
dan simpan hanya pada `DB_PASSWORD` di `.env` lokal.

Untuk database baru:

```bash
php artisan migrate
php artisan migrate:status
```

### 4. Import dataset development privat (opsional)

Repository menyediakan importer dan seeder generik, tetapi **tidak menyimpan
payload keluarga asli di Git**. Developer yang berwenang harus memperoleh file
berikut melalui jalur internal tim:

```text
private-data/family-tree.json
```

Pastikan Git benar-benar mengabaikannya:

```bash
git check-ignore -v private-data/family-tree.json
```

Aktifkan hanya pada `.env` lokal:

```dotenv
FAMILY_PRIVATE_SEED_ENABLED=true
FAMILY_PRIVATE_SEED_PATH=private-data/family-tree.json
```

Kemudian bersihkan cache konfigurasi dan jalankan seeder:

```bash
php artisan optimize:clear
php artisan db:seed
```

Perintah eksplisit berikut memberikan hasil yang sama:

```bash
php artisan db:seed --class=PrivateFamilyTreeSeeder
```

Seeder hanya berjalan saat `APP_ENV=local`, memvalidasi seluruh payload sebelum
menulis, membentuk `marriages` dan `parent_child_relations`, lalu menghitung ID
teknis serta level melalui service backend. Payload yang sama aman dijalankan
ulang; konflik dengan data manual dihentikan agar tidak tertimpa diam-diam.

Contoh format sintetis tersedia di
`database/seeders/examples/private-family-tree.example.json`. Test otomatis
selalu memakai data sintetis dan tidak membaca payload privat.

Untuk membuat ulang database development dari nol:

```bash
php artisan migrate:fresh --seed
```

> [!CAUTION]
> `migrate:fresh` menghapus seluruh tabel dan data pada database aktif. Jalankan
> hanya pada database lokal yang memang boleh dihapus setelah memastikan
> konfigurasi `DB_*` mengarah ke target yang benar.

Seeder hanya menyediakan identitas NIT. Password tidak disimpan di dataset.
Login menggunakan salah satu NIT hasil seed dan nilai lokal
`FAMILY_LOGIN_PASSWORD`.

### 5. Jalankan API

```bash
php artisan serve
```

Base URL lokal default:

```text
http://127.0.0.1:8000/api
```

Periksa route yang aktif:

```bash
php artisan route:list --path=api --except-vendor
```

### 6. Asset frontend opsional

API tidak membutuhkan Vite agar dapat berjalan. Jika halaman atau asset bawaan
Laravel juga dikembangkan:

```bash
npm ci
npm run dev
```

Build asset:

```bash
npm run build
```

## Konfigurasi environment

Variabel berikut dikonfigurasi di `.env`, bukan di source code, dokumentasi,
Postman collection, atau pesan tim:

| Grup | Variabel | Catatan |
| --- | --- | --- |
| Aplikasi | `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL` | `APP_KEY` wajib unik per lingkungan. |
| Database | `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Credential tidak boleh di-commit. |
| Login kompatibilitas | `FAMILY_LOGIN_PASSWORD` | Shared secret sementara; wajib berbeda per lingkungan dan tidak boleh di-commit. |
| Seeder privat | `FAMILY_PRIVATE_SEED_ENABLED`, `FAMILY_PRIVATE_SEED_PATH` | Aktifkan hanya di local; payload wajib berada di `private-data/`. |
| Logging | `LOG_CHANNEL`, `LOG_LEVEL` | Hindari payload keluarga pada log. |
| Penyimpanan | `FILESYSTEM_DISK` | Sesuaikan dengan lingkungan. |
| Runtime | `CACHE_DRIVER`, `QUEUE_CONNECTION`, `SESSION_DRIVER` | Gunakan driver yang tersedia. |
| Email | Seluruh variabel `MAIL_*` | Hanya diperlukan bila fitur email digunakan. |
| Layanan eksternal | Credential AWS, Redis, Pusher, dan layanan lain | Hanya isi layanan yang diaktifkan. |

Aturan environment:

- Commit hanya `.env.example` yang sudah disanitasi.
- Jangan mengisi `.env.example` dengan credential yang dapat digunakan.
- Jangan meletakkan secret pada variabel berawalan `VITE_` karena nilainya
  dapat masuk ke bundle client.
- Gunakan secret manager pada staging dan production.
- Rotasi segera credential yang pernah muncul pada commit, log, screenshot,
  issue, atau percakapan publik.
- Setelah mengubah `.env`, bersihkan cache konfigurasi:

```bash
php artisan optimize:clear
```

## Ringkasan endpoint canonical

Seluruh path berikut memakai prefix `/api`.

| Area | Endpoint utama | Fungsi |
| --- | --- | --- |
| Anggota | `/family-members` | List, create, detail, update, dan safe delete anggota. |
| Anak | `/family-members/{parent_id}/children` | Membuat anak pada pernikahan tertentu. |
| Pernikahan | `/marriages` | Create, detail, update, dan delete pernikahan. |
| Relasi anak | `/parent-child-relations/{id}` | Melihat atau mengoreksi pernikahan asal anak. |
| Tree | `/family-tree/{family_tree_id}` | Membaca tree berdasarkan ID teknis. |
| Pencarian | `/search` | Mencari ID teknis, NIT, atau nama. |
| Ringkasan | `/family/count/{identifier}` | Menghitung anggota dalam satu cabang. |
| Export | `/export-users` | Mengunduh data anggota ke Excel. |
| Login lama | `/users/login` | Memeriksa credential kompatibilitas; belum menghasilkan token/session. |

Endpoint dengan nama `/users`, `/user`, `/spouse`, dan `/family/update-*`
dipertahankan untuk client lama. Jangan gunakan endpoint lama untuk integrasi
baru. Daftar lengkap dan kontrak payload tersedia di
[docs/family-tree-api.md](docs/family-tree-api.md).

## Menggunakan Postman

Import collection berikut:

```text
postman/Darel_Silsilah_API.postman_collection.json
```

Siapkan Postman tanpa menyimpan secret ke repository:

1. Buat Postman environment lokal yang tidak ikut di-export atau di-commit.
2. Tambahkan `base_url` sesuai API lokal atau staging yang memang diizinkan.
3. Tambahkan variabel `login_password`, ubah tipenya menjadi **secret**, lalu
   isi hanya dengan nilai lokal dari `FAMILY_LOGIN_PASSWORD` pada lingkungan
   yang sama.
4. Pastikan nilai `login_password` tidak disimpan sebagai initial/current value
   pada collection yang akan di-commit.
5. Pilih environment lokal tersebut sebelum mengirim request.
6. Coba folder baca terlebih dahulu.
7. Jalankan folder CRUD atau workflow hanya pada database pengujian.
8. Periksa kembali `member_id`, `marriage_id`, dan `relation_id` sebelum
   request update atau delete.

Folder `80 - Alur Contoh` menjalankan operasi tulis nyata. Folder
`90 - Kompatibilitas Lama` hanya digunakan untuk menguji client lama.

Jangan commit atau membagikan Postman environment, `login_password`, access
token, cookie, maupun saved response yang berisi data keluarga nyata.

## Test dan quality check

Test dikonfigurasi menggunakan SQLite in-memory melalui `phpunit.xml`, sehingga
tidak memakai database MySQL dari `.env`. Test importer menggunakan payload
sintetis dan tidak pernah membuka `private-data/family-tree.json`.

```bash
php artisan test
```

Pemeriksaan format pada Linux/macOS:

```bash
./vendor/bin/pint --test
```

Pemeriksaan format pada Windows:

```powershell
.\vendor\bin\pint.bat --test
```

Untuk memperbaiki format secara otomatis:

```bash
./vendor/bin/pint
```

Sebelum menyerahkan perubahan, jalankan minimal:

```bash
php artisan test
php artisan route:list --path=api --except-vendor
git diff --check
```

## Audit dan repair family tree

Audit default adalah dry-run dan tidak mengubah database:

```bash
php artisan family-tree:repair
```

Perintah ini memeriksa relasi yatim, collision ID, cycle, urutan anak,
pernikahan tidak valid, dan cache kompatibilitas.

Pada database berisi data yang sudah ada, gunakan alur berikut:

```bash
php artisan migrate --pretend
php artisan migrate
php artisan family-tree:repair
```

Repair hanya boleh diterapkan setelah:

- backup telah dibuat dan proses restore sudah diuji;
- laporan tidak mengandung structural error;
- perubahan telah ditinjau;
- target database telah dipastikan benar.

Perintah tulisnya adalah:

```bash
php artisan family-tree:repair --apply --force
```

Repair berjalan dalam transaction dan menormalkan struktur teknis. Repair tidak
menentukan kebenaran fakta keluarga. Fakta yang salah tetap harus dikoreksi
berdasarkan sumber atau keputusan kurator.

## Struktur proyek

```text
app/
|-- Console/Commands/              Command audit dan repair
|-- Http/Controllers/              Handler endpoint API
|-- Models/                        Model domain
`-- Services/                      Builder tree, pembentuk ID, importer, dan repair

database/
|-- factories/                     Fixture model untuk test
|-- migrations/                    Skema, backfill, dan database invariant
`-- seeders/                       Loader privat dan contoh payload sintetis

docs/                              Dokumentasi kontrak API
postman/                           Postman collection yang disanitasi
private-data/                      Payload lokal; di-ignore dan tidak didistribusikan
routes/api.php                     Route canonical dan kompatibilitas
tests/Feature/                     Test kontrak API, mutation, migration, dan repair
tests/Support/                     Builder fixture test
tests/Unit/                        Test aturan ID family tree
```

## Perlindungan data

Repository ini menangani data pribadi seperti nama, NIT, alamat, tahun lahir,
avatar, hubungan keluarga, dan catatan sumber. Perlakukan seluruh data tersebut
sebagai data terbatas.

Jangan commit:

- `.env` atau variasi environment lokal;
- password, token, API key, cookie, private key, atau certificate;
- SQL dump, SQLite database, backup, atau snapshot production;
- hasil export Excel/CSV;
- log aplikasi;
- file upload dan avatar;
- PDF atau dokumen sumber keluarga;
- Postman environment dan saved response nyata;
- payload `private-data/family-tree.json` atau salinannya;
- fixture, screenshot, atau contoh dokumentasi yang memakai data asli.

Gunakan data sintetis untuk test, dokumentasi, issue, dan pull request. Backup
asli harus berada di penyimpanan terbatas di luar repository dan dienkripsi
sesuai kebijakan tim.

Sebelum commit:

```bash
git status --short
git diff --check
git diff --cached
```

`.gitignore` tidak menghapus file yang sudah pernah dilacak. Jika credential
atau data keluarga terlanjur masuk Git, segera laporkan, cabut atau rotasi
credential, dan bersihkan riwayat repository melalui prosedur tim. Menghapus
file dari commit terbaru saja tidak menghapus data dari history.

## Status keamanan dan batasan saat ini

Saat ini:

- login hanya memakai NIT dan shared secret kompatibilitas;
- login belum menghasilkan token atau session;
- route belum menggunakan `auth:sanctum`;
- authorization berbasis peran belum tersedia;
- endpoint baca maupun mutation dapat dipanggil tanpa identitas;
- CORS masih menerima semua origin;
- rate limit API bukan pengganti autentikasi;
- endpoint export belum terlindungi.

Sebelum deployment publik, minimal selesaikan:

1. autentikasi token atau session yang aman;
2. password hashing per akun dan penghapusan shared credential;
3. authorization per role dan per operasi;
4. allowlist CORS;
5. TLS/HTTPS;
6. audit log tanpa membocorkan payload sensitif;
7. pembatasan serta validasi upload;
8. secret management dan rotasi credential;
9. backup, restore test, dan monitoring akses.

## Alur kerja developer

1. Gunakan branch terpisah untuk setiap perubahan.
2. Kerjakan mutation pada database lokal atau staging yang terisolasi.
3. Jangan mengubah migration yang sudah pernah diterapkan bersama; buat
   migration baru.
4. Jangan mengubah field struktural secara manual.
5. Pertahankan provenance dan status verifikasi saat mengoreksi fakta.
6. Tambahkan atau perbarui test untuk perubahan perilaku.
7. Sinkronkan dokumentasi API dan Postman bila kontrak berubah.
8. Jalankan test, Pint, dan pemeriksaan diff.
9. Pastikan tidak ada secret atau data nyata pada staged changes.
10. Mintakan review untuk perubahan migration, relasi, autentikasi, atau
    penghapusan data.

## Troubleshooting

| Masalah | Pemeriksaan |
| --- | --- |
| `No application encryption key` | Jalankan `php artisan key:generate`. |
| Perubahan `.env` belum terbaca | Jalankan `php artisan optimize:clear`. |
| Koneksi database ditolak | Periksa host, port, nama database, user, password, dan grant di `.env`. |
| `could not find driver` saat API | Aktifkan driver `pdo_mysql`. |
| `could not find driver` saat test | Aktifkan driver `pdo_sqlite`. |
| Seeder mengatakan dinonaktifkan | Atur `FAMILY_PRIVATE_SEED_ENABLED=true` hanya di `.env` lokal, lalu jalankan `optimize:clear`. |
| File private seed tidak ditemukan | Minta payload melalui jalur internal dan letakkan di path `FAMILY_PRIVATE_SEED_PATH`. |
| Seeder menolak environment | Pastikan `APP_ENV=local`; payload asli sengaja ditolak di staging/production. |
| Seeder mendeteksi konflik | Gunakan database development baru atau tinjau record manual; jangan paksa overwrite. |
| Endpoint menghasilkan 404 | Pastikan memakai prefix `/api` dan periksa `route:list`. |
| Response 422 | Periksa validasi payload dan jangan mengirim field struktural. |
| Delete menghasilkan 409 | Record masih mempunyai relasi yang harus dikoreksi lebih dahulu. |
| Repair diblokir | Tinjau structural error dan jangan memaksa apply. |
| Response 429 | Tunggu rate-limit reset dan hindari runner terlalu agresif. |
| Postman mengubah database yang salah | Hentikan workflow dan periksa `base_url` serta environment aktif. |

## Lisensi dan akses

Status lisensi serta aturan distribusi proyek ditetapkan oleh pemilik proyek.
Lisensi framework tidak otomatis menjadi lisensi data keluarga atau aplikasi
ini.

Akses ke data keluarga, backup, staging, dan production hanya diberikan melalui
jalur internal tim.
