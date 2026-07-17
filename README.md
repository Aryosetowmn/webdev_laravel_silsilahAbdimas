# Silsilah Bani KH. Ibrohim Ghozali API

Backend Laravel untuk membaca dan memelihara silsilah keluarga inti berdasarkan
relasi pernikahan serta parent-child yang eksplisit. API bersifat
**credential-scoped**: setelah login, identitas pelaku selalu diambil dari
Bearer token Laravel Sanctum, bukan dari NIT, `user_id`, atau
`family_tree_id` yang dikirim ulang oleh client.

> [!IMPORTANT]
> Hanya `POST /api/users/login` yang dapat dipanggil tanpa token. Seluruh 18
> route lainnya bersifat privat dan hanya menerima credential anggota keluarga
> inti.

## Konsep autentikasi

Login memakai dua nilai:

- NIT unik milik anggota keluarga inti;
- shared password sementara dari `FAMILY_LOGIN_PASSWORD` pada environment
  backend.

Jika login berhasil, Sanctum menyimpan hubungan token dengan anggota tersebut
melalui `personal_access_tokens.tokenable_id -> users.user_id`. Token yang
diterima frontend bersifat opaque; frontend tidak perlu dan tidak boleh
menentukan sendiri pelaku melalui ID request.

Contoh: Roisah login dengan NIT `1`. Semua request berikutnya yang memakai token
tersebut diproses sebagai Roisah. `GET /api/family-tree` otomatis berakar pada
Roisah tanpa parameter ID.

### Credential pasangan

Proyek berfokus pada anggota silsilah inti. Pasangan eksternal tidak mempunyai
credential/NIT login sendiri. Suami atau istri dapat memakai NIT anggota inti
pasangannya dan memperoleh fungsi yang sama, tetapi secara teknis dan audit
seluruh tindakannya tetap tercatat sebagai anggota inti pemilik NIT tersebut.

Konsekuensinya:

- pasangan yang memakai NIT Roisah dianggap login sebagai Roisah;
- `GET /profile` menampilkan record Roisah;
- `PATCH /profile` memperbarui data/foto Roisah;
- backend tidak dapat membedakan dua orang yang berbagi credential tersebut.

Shared password dan credential pasangan ini merupakan mekanisme kompatibilitas
development saat ini, bukan autentikasi individual yang ideal untuk deployment
publik.

## Fitur utama

- Login/logout Bearer token menggunakan Laravel Sanctum.
- Profil anggota login, termasuk avatar opsional.
- Tree keturunan yang otomatis berakar pada anggota login.
- Daftar, pencarian, dan export yang dibatasi ke satu connected family.
- CRUD fakta anggota keluarga dalam family yang sama.
- Pernikahan dengan pasangan diketahui, pasangan eksternal, atau pasangan belum
  diketahui.
- Anak dikelompokkan di dalam pernikahan yang menghasilkan anak tersebut.
- Koreksi marriage asal anak melalui relasi parent-child.
- ID teknis dan level dihitung backend dari relasi eksplisit.
- Seeder sintetis aman untuk fresh clone serta importer dataset privat lokal.
- Audit dan repair graph family tree.

Kontrak request/response lengkap tersedia di
[docs/family-tree-api.md](docs/family-tree-api.md).

## Teknologi

| Komponen         | Penggunaan                                                     |
| ---------------- | -------------------------------------------------------------- |
| PHP 8.1+         | Runtime backend                                                |
| Laravel 10       | Framework HTTP, validation, database, dan command              |
| Laravel Sanctum  | Bearer token dan identitas anggota login                       |
| MySQL/MariaDB    | Database aplikasi                                              |
| SQLite in-memory | Database test otomatis                                         |
| Laravel Excel    | Export anggota keluarga ke `.xlsx`                             |
| Vite             | Asset Laravel opsional; tidak diperlukan untuk menjalankan API |

## Model domain

| Tabel                    | Fungsi                                                              |
| ------------------------ | ------------------------------------------------------------------- |
| `users`                  | Profil anggota inti dan orang yang hanya berperan sebagai pasangan. |
| `marriages`              | Member, spouse, dan urutan pernikahan.                              |
| `parent_child_relations` | Parent, child, pernikahan asal, dan urutan anak.                    |
| `personal_access_tokens` | Token Sanctum yang menunjuk pelaku melalui `tokenable_id`.          |

`marriages` dan `parent_child_relations` adalah sumber kebenaran struktur.
`family_tree_id`, `level`, serta cache relasi pada `users` merupakan hasil
proyeksi backend untuk memudahkan frontend dan kompatibilitas database.

Identifier yang tidak boleh tertukar:

| Field                           | Arti                                                         |
| ------------------------------- | ------------------------------------------------------------ |
| `user_id`                       | Primary key internal dan nilai yang ditunjuk token Sanctum.  |
| `nit` / `legacy_family_tree_id` | Identitas sumber lama sekaligus username login anggota inti. |
| `family_tree_id`                | ID struktural untuk tampilan frontend; bukan credential.     |
| `marriage_id`                   | ID pernikahan eksplisit.                                     |
| `relation_id`                   | ID relasi parent-child eksplisit.                            |

## Prasyarat

- PHP 8.1 atau lebih baru.
- Composer 2.
- MySQL atau MariaDB beserta extension `pdo_mysql`.
- Extension PHP yang diperlukan Composer, termasuk XML, ZIP, GD, cURL, dan
  Fileinfo.
- Driver `pdo_sqlite` untuk menjalankan test.
- Git.
- Node.js/npm hanya jika asset Vite akan dikembangkan.
- Postman opsional untuk mencoba API.

Periksa platform PHP:

```bash
composer check-platform-reqs
```

## Instalasi fresh clone

### 1. Install source dan dependensi

```bash
git clone <repository-url>
cd <nama-folder-proyek>
composer install
```

### 2. Buat konfigurasi lokal

Windows PowerShell:

```powershell
Copy-Item .env.example .env
php artisan key:generate
```

Linux/macOS:

```bash
cp .env.example .env
php artisan key:generate
```

Isi koneksi `DB_*` dan buat nilai acak sendiri untuk
`FAMILY_LOGIN_PASSWORD`. Password nyata hanya boleh berada di `.env` lokal atau
secret manager deployment. Seeder tidak pernah menyimpan password.

### 3. Siapkan database

Contoh MySQL/MariaDB; ganti seluruh placeholder secara lokal:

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

Masukkan nama database, username, dan password tersebut hanya ke `.env`.

### 4. Pilih mode seed

`FAMILY_SEED_MODE` wajib memakai salah satu nilai berikut:

| Mode        | Kegunaan                                                                                                       |
| ----------- | -------------------------------------------------------------------------------------------------------------- |
| `synthetic` | Dataset demo tracked untuk fresh clone lokal; default `.env.example`.                                          |
| `private`   | Import dataset keluarga privat dari file ignored di `private-data/`.                                           |
| `none`      | Tidak memasukkan data apa pun; database tidak mempunyai akun login sampai data diimpor melalui jalur internal. |

#### Mode synthetic

```dotenv
FAMILY_SEED_MODE=synthetic
```

Seeder membuat data nonpribadi dengan dua NIT login:

- `DEMO-ROOT-1`
- `DEMO-CHILD-1`

Keduanya menggunakan nilai lokal `FAMILY_LOGIN_PASSWORD`; password tidak
ditanam dalam source maupun seeder. Synthetic seed hanya boleh berjalan pada
`APP_ENV=local` atau `testing`.

#### Mode private

Dataset keluarga nyata tidak disimpan di Git. Developer berwenang memperoleh
payload melalui jalur internal dan menyimpannya sebagai:

```text
private-data/family-tree.json
```

Konfigurasi lokal:

```dotenv
FAMILY_SEED_MODE=private
FAMILY_PRIVATE_SEED_PATH=private-data/family-tree.json
```

Path wajib relatif, berada di `private-data/`, berukuran paling besar 5 MB, dan
mode ini hanya dapat dijalankan pada `APP_ENV=local`. Periksa bahwa file
diabaikan Git:

```bash
git check-ignore -v private-data/family-tree.json
```

#### Mode none

```dotenv
FAMILY_SEED_MODE=none
```

Mode ini cocok ketika migrasi skema diperlukan tanpa data. Karena API tidak
menyediakan runtime root creation, login baru dapat dilakukan setelah dataset
anggota inti dimasukkan melalui seeder/importer yang berwenang.

### 5. Migrasi, seed, dan storage link

Untuk fresh clone:

```bash
php artisan optimize:clear
php artisan migrate --seed
php artisan storage:link
php artisan migrate:status
```

Jika migrasi sudah pernah dijalankan dan hanya ingin mengulangi seed:

```bash
php artisan db:seed
```

Importer bersifat idempotent terhadap dataset yang sama dan memvalidasi payload
sebelum menulis. Ia membentuk marriage, parent-child relation, ID teknis, serta
level melalui service backend. Konflik dengan graph lain dihentikan agar data
tidak tertimpa diam-diam.

Untuk membuat ulang database development:

```bash
php artisan migrate:fresh --seed
```

> [!CAUTION]
> `migrate:fresh` menghapus seluruh tabel dan data pada database aktif. Gunakan
> hanya pada database lokal yang memang boleh dihapus setelah memeriksa `DB_*`.

### 6. Jalankan API

```bash
php artisan serve
```

Base URL lokal default:

```text
http://127.0.0.1:8000/api
```

API tidak memerlukan `npm run dev`. Gunakan Vite hanya jika halaman/asset bawaan
Laravel ikut dikembangkan.

## Konfigurasi environment penting

| Variabel                                                                           | Fungsi                                                                                                   |
| ---------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| `APP_ENV`, `APP_DEBUG`, `APP_URL`                                                  | Environment, mode debug, dan URL backend.                                                                |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Credential database.                                                                                     |
| `FAMILY_LOGIN_PASSWORD`                                                            | Shared password sementara; wajib untuk login.                                                            |
| `SANCTUM_EXPIRATION`                                                               | Masa berlaku token dalam menit; default contoh lokal 1440.                                               |
| `CORS_ALLOWED_ORIGINS`                                                             | Daftar origin frontend yang diizinkan, dipisahkan koma; gunakan origin HTTPS yang tepat saat deployment. |
| `FAMILY_SEED_MODE`                                                                 | `synthetic`, `private`, atau `none`.                                                                     |
| `FAMILY_PRIVATE_SEED_PATH`                                                         | Path payload privat ketika mode `private`.                                                               |
| `FILESYSTEM_DISK`                                                                  | Disk default Laravel. Avatar tetap memakai disk `public` dari konfigurasi family tree.                   |
| `FILESYSTEM_PUBLIC_URL`                                                            | Prefix URL publik untuk `avatar_url`.                                                                    |

Sesudah mengubah `.env`, bersihkan cache:

```bash
php artisan optimize:clear
```

Pada server, aktifkan Laravel scheduler agar token Sanctum yang sudah
kedaluwarsa dibersihkan otomatis:

```cron
* * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
```

Jangan menyalin `.env` developer lain dan jangan memasukkan secret, token,
cookie, payload privat, atau credential nyata ke `.env.example`.

## Penyimpanan avatar

Avatar disimpan di `storage/app/public/avatars` dan diakses melalui
`/storage/avatars/...`. Jalankan `php artisan storage:link` satu kali setelah
clone/deployment.

Format yang diterima:

- JPG/JPEG;
- PNG;
- WebP;
- maksimum 5 MB.

Hanya `PATCH /api/profile` yang dapat mengubah avatar dan targetnya selalu
anggota pemilik token. CRUD anggota, anak, dan pasangan menolak field avatar.

Contoh konfigurasi deployment nanti:

```dotenv
APP_URL=https://api.example.test
FILESYSTEM_PUBLIC_URL=https://api.example.test/storage
```

Jangan mengubah API global hanya untuk pengujian lokal.

## Daftar 19 route canonical

Verifikasi langsung dengan:

```bash
php artisan route:list --path=api --except-vendor
```

| No. | Method   | Path                                       | Fungsi                                                      |
| --: | -------- | ------------------------------------------ | ----------------------------------------------------------- |
|   1 | `POST`   | `/api/users/login`                         | Login NIT dan menerbitkan token; satu-satunya route publik. |
|   2 | `POST`   | `/api/users/logout`                        | Mencabut token request saat ini.                            |
|   3 | `GET`    | `/api/profile`                             | Profil anggota pemilik token.                               |
|   4 | `PATCH`  | `/api/profile`                             | Memperbarui data/foto anggota pemilik token.                |
|   5 | `GET`    | `/api/family-tree`                         | Tree keturunan berakar pada anggota login.                  |
|   6 | `GET`    | `/api/family/count`                        | Jumlah actor dan seluruh keturunannya.                      |
|   7 | `GET`    | `/api/family-members`                      | List/search seluruh connected family actor.                 |
|   8 | `GET`    | `/api/family-members/{id}`                 | Detail anggota dalam connected family actor.                |
|   9 | `PATCH`  | `/api/family-members/{id}`                 | Koreksi fakta anggota dalam family yang sama.               |
|  10 | `DELETE` | `/api/family-members/{id}`                 | Safe delete anggota selain actor.                           |
|  11 | `POST`   | `/api/family-members/{parentId}/children`  | Menambah anak ke marriage parent.                           |
|  12 | `GET`    | `/api/family-members/{memberId}/marriages` | Daftar marriage dan anak milik member.                      |
|  13 | `POST`   | `/api/family-members/{memberId}/marriages` | Membuat marriage untuk member.                              |
|  14 | `GET`    | `/api/marriages/{id}`                      | Detail marriage.                                            |
|  15 | `PATCH`  | `/api/marriages/{id}`                      | Melengkapi/memperbarui pasangan eksternal.                  |
|  16 | `DELETE` | `/api/marriages/{id}`                      | Menghapus marriage tanpa anak.                              |
|  17 | `GET`    | `/api/parent-child-relations/{id}`         | Detail relasi anak dan marriage asal.                       |
|  18 | `PATCH`  | `/api/parent-child-relations/{id}`         | Memindahkan anak ke marriage lain milik parent yang sama.   |
|  19 | `GET`    | `/api/export-users`                        | Export `.xlsx` connected family actor.                      |

Tidak ada endpoint runtime untuk membuat root baru, endpoint tree berdasarkan
ID/NIT, endpoint search terpisah, atau alias API lama. ID pada route CRUD hanya
menentukan resource target; identitas pelaku tetap berasal dari token.

`POST /api/profile` dengan form-data `_method=PATCH` dapat digunakan sebagai
workaround upload multipart PHP. Ini tetap dipetakan ke route `PATCH /profile`
dan bukan route ke-20.

## Alur penggunaan singkat

### 1. Login

```http
POST /api/users/login
Accept: application/json
Content-Type: application/json
```

```json
{
    "nit": "DEMO-ROOT-1",
    "password": "<nilai FAMILY_LOGIN_PASSWORD lokal>",
    "device_name": "postman-local"
}
```

Simpan `access_token` dari response hanya pada memory/session client atau
Postman environment lokal.

### 2. Panggil endpoint privat

```http
GET /api/profile
Authorization: Bearer <access_token>
Accept: application/json
```

Client tidak perlu mengirim NIT/member ID lagi untuk mengetahui siapa yang
login. Gunakan `/profile` sebagai sumber data session, `/family-tree` untuk
subtree actor, dan `/family-members` untuk seluruh connected family yang boleh
dikelola.

### 3. Logout

```http
POST /api/users/logout
Authorization: Bearer <access_token>
Accept: application/json
```

Logout hanya mencabut token yang digunakan pada request tersebut.

## Postman

Import:

```text
postman/Darel_Silsilah_API.postman_collection.json
```

Buat environment lokal dan jangan commit/export secret. Minimal sediakan:

| Variabel                                                  | Nilai                                               |
| --------------------------------------------------------- | --------------------------------------------------- |
| `base_url`                                                | `http://127.0.0.1:8000/api`                         |
| `login_password`                                          | Nilai lokal `FAMILY_LOGIN_PASSWORD`, bertipe secret |
| `login_nit`                                               | Misalnya `DEMO-ROOT-1` untuk synthetic seed         |
| `access_token`                                            | Kosong sebelum login, bertipe secret                |
| `authenticated_member_id`, `family_member_id`             | Ditangkap script dari response login/list.          |
| `source_marriage_id`, `target_marriage_id`, `relation_id` | Ditangkap workflow mutation dari response target.   |

Jalankan login terlebih dahulu. Script collection menyimpan token ke environment
lokal. Jangan menggunakan ID contoh secara membabi buta pada database privat;
ambil ID dari response list/detail yang sudah ter-scope.

## Test dan quality check

PHPUnit memakai SQLite in-memory dan tidak menggunakan database MySQL dari
`.env`:

```bash
php artisan test
```

Quality checks:

```bash
vendor/bin/pint --test
php artisan route:list --path=api --except-vendor
```

Jangan menjalankan `migrate:fresh`, seed privat, atau workflow CRUD terhadap
database global/production untuk sekadar testing.

## Audit dan repair family tree

Dry-run:

```bash
php artisan family-tree:repair
```

Apply hanya setelah backup dan pemeriksaan laporan:

```bash
php artisan family-tree:repair --apply --force
php artisan family-tree:repair
```

Repair memeriksa graph seperti orphan relation, mismatch parent-marriage,
cycle, pasangan diri sendiri, saudara sebagai pasangan, collision ID, urutan
anak, dan source testing. Jangan memakai ID teknis sebagai pengganti relasi
eksplisit.

## Struktur proyek

```text
app/Http/Controllers/              Auth, profile, tree, member, marriage, relation
app/Http/Middleware/               Validasi actor anggota inti
app/Models/                        Model User, Marriage, ParentChildRelation
app/Services/                      Builder, access scope, ID, avatar, importer, repair
app/Support/PersonResponse.php     Proyeksi response profil orang
config/family_tree.php             Login, avatar, dan mode seed
database/migrations/               Skema dan constraint database
database/seeders/                  Seeder synthetic/private
docs/family-tree-api.md            Kontrak API rinci
postman/                            Collection API yang disanitasi
routes/api.php                     Sumber kebenaran route HTTP
tests/                             Unit dan feature test
```

## Perlindungan data

Repository menangani data pribadi seperti nama, NIT, alamat, tahun lahir, relasi
keluarga, dan foto. Jangan commit:

- `.env` atau varian environment lokal;
- password, access token, cookie, API key, private key, atau certificate;
- `private-data/` dan salinan payload keluarga nyata;
- isi database, backup SQL, SQLite, dump, atau export Excel/CSV;
- avatar/file upload pada storage runtime;
- log, cache, session, queue payload, atau saved response yang berisi data nyata;
- Postman environment dengan secret atau credential keluarga.

Jika credential pernah muncul di commit, log, screenshot, issue, atau
percakapan publik, segera cabut/rotasi dan ikuti prosedur pembersihan history
repository tim. Menghapus file pada commit terbaru tidak menghapusnya dari
history Git.

## Status keamanan dan batasan

Yang sudah diterapkan:

- hanya login yang publik;
- seluruh data baca, mutation, dan export membutuhkan token Sanctum;
- seluruh response API memakai `Cache-Control: no-store` agar profil, relasi,
  export, dan token tidak disimpan cache browser/proxy;
- token menunjuk core member melalui `tokenable_id`;
- target family CRUD wajib berada pada connected family actor;
- tree/count otomatis berakar pada actor;
- avatar hanya dapat diubah melalui profil actor;
- runtime root creation dan alias legacy sudah dihapus;
- login memakai pesan error gabungan untuk NIT/password dan throttle khusus.

Batasan sebelum deployment publik:

- semua anggota masih memakai satu shared password environment;
- NIT yang diketahui bersama shared password memungkinkan impersonasi;
- dua pasangan yang berbagi NIT tidak dapat dibedakan dalam audit;
- authorization berbasis role/kurator belum tersedia;
- HTTPS, audit log, backup/restore, monitoring, dan secret rotation tetap harus
  dikonfigurasi sesuai deployment; `CORS_ALLOWED_ORIGINS` wajib diganti dari
  origin lokal ke origin frontend production yang tepat;
- avatar berada pada storage publik sehingga jangan gunakan foto yang tidak
  memang diizinkan untuk ditampilkan.

## Troubleshooting

| Masalah                       | Penyelesaian                                                                                             |
| ----------------------------- | -------------------------------------------------------------------------------------------------------- |
| Login `401`                   | Pastikan NIT milik core member, password sama dengan `FAMILY_LOGIN_PASSWORD`, dan seed sudah dijalankan. |
| Login `503`                   | Isi `FAMILY_LOGIN_PASSWORD`, lalu jalankan `php artisan optimize:clear`.                                 |
| Login `429`                   | Tunggu rate-limit login selesai; jangan mengirim request berulang otomatis.                              |
| Endpoint privat `401`         | Login ulang dan kirim `Authorization: Bearer <access_token>`.                                            |
| Endpoint `403`                | Token bukan core member, ability tidak sesuai, atau target berada di family lain.                        |
| Endpoint `404`                | Periksa resource ID dari response family yang sedang login.                                              |
| Validation `422`              | Periksa payload canonical; jangan kirim NIT, avatar, atau field struktural pada update keluarga.         |
| Database kosong setelah seed  | Periksa `FAMILY_SEED_MODE`; mode `none` memang tidak membuat data.                                       |
| Synthetic seed ditolak        | Gunakan `APP_ENV=local` atau `testing` dan `FAMILY_SEED_MODE=synthetic`.                                 |
| Private seed tidak ditemukan  | Pastikan path relatif berada di `private-data/`, file ignored Git, dan mode `private`.                   |
| Foto URL `404`                | Jalankan `php artisan storage:link` dan periksa `APP_URL`/`FILESYSTEM_PUBLIC_URL`.                       |
| Upload avatar `422`           | Gunakan JPG/JPEG/PNG/WebP maksimum 5 MB pada `/profile`.                                                 |
| Multipart PATCH tidak terbaca | Kirim POST form-data dengan `_method=PATCH`; backend tetap memakai route PATCH yang sama.                |
| Config lama masih aktif       | Jalankan `php artisan optimize:clear`.                                                                   |

## Lisensi dan akses

Pastikan penggunaan source code dan dataset mengikuti izin pemilik repository
serta kebijakan perlindungan data keluarga yang berlaku.
