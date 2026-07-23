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

- NIT kanonis atau alias NIT terverifikasi milik anggota keluarga inti;
- shared password sementara dari `FAMILY_LOGIN_PASSWORD` pada environment
  backend.

Jika login berhasil, Sanctum menyimpan hubungan token dengan anggota tersebut
melalui `personal_access_tokens.tokenable_id -> users.user_id`. Token yang
diterima frontend bersifat opaque; frontend tidak perlu dan tidak boleh
menentukan sendiri pelaku melalui ID request.

Alias NIT hanya mempertahankan jalur sumber PDF ketika orang yang sama dicetak
ulang pada cabang lain. Login melalui alias tetap menghasilkan token untuk satu
record `users` kanonis yang sama; alias tidak membuat akun atau orang baru.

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
- Gender person yang eksplisit (`male`, `female`, atau `null`) tanpa tebakan dari
  nama, posisi NIT, maupun sisi penyimpanan marriage.
- Peran marriage yang eksplisit (`husband`/`wife`), termasuk pembacaan data
  legacy yang perannya belum diklasifikasikan.
- Relasi anak membedakan `biological` dan `adopted` secara eksplisit.
- Anak yang terkait pasangan dikelompokkan di dalam marriage asalnya; adopsi
  personal dapat berdiri langsung di bawah parent tanpa marriage.
- Koreksi marriage asal anak biological melalui relasi parent-child.
- ID teknis dan level dihitung backend dari relasi eksplisit.
- Seeder privat menjadi alur reset lokal utama; dataset sintetis tetap tersedia
  khusus demo/test nonpribadi.
- Audit dan repair graph family tree.

Kontrak request/response lengkap tersedia di
[docs/family-tree-api.md](docs/family-tree-api.md).
Contoh response tree lengkap tersedia di
[docs/examples/family-tree-response.json](docs/examples/family-tree-response.json).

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

| Tabel                    | Fungsi                                                                               |
| ------------------------ | ------------------------------------------------------------------------------------ |
| `users`                  | Profil anggota inti dan pasangan, termasuk `gender` nullable.                        |
| `family_nit_aliases`     | Jalur NIT sumber alternatif yang tetap menunjuk satu anggota inti kanonis.           |
| `marriages`              | Dua partisipan, urutan, serta peran husband/wife yang nullable untuk legacy.         |
| `parent_child_relations` | Parent, child, tipe relasi, lineage parent-wide, marriage opsional, dan urutan anak. |
| `personal_access_tokens` | Token Sanctum yang menunjuk pelaku melalui `tokenable_id`.                           |

`marriages` dan `parent_child_relations` adalah sumber kebenaran struktur.
`family_tree_id`, `level`, serta cache relasi pada `users` merupakan hasil
proyeksi backend untuk memudahkan frontend dan kompatibilitas database.

Identifier yang tidak boleh tertukar:

| Field                           | Arti                                                                                                  |
| ------------------------------- | ----------------------------------------------------------------------------------------------------- |
| `user_id`                       | Primary key internal dan nilai yang ditunjuk token Sanctum.                                           |
| `nit` / `legacy_family_tree_id` | Credential sumber kanonis anggota inti; tidak dinormalisasi repair.                                   |
| `family_nit_aliases.nit`        | Credential sumber alternatif untuk orang yang sama; unik secara global.                               |
| `family_tree_id`                | ID struktural turunan untuk frontend; dapat berubah saat struktur dinormalisasi dan bukan credential. |
| `marriage_id`                   | ID pernikahan eksplisit.                                                                              |
| `relation_id`                   | ID relasi parent-child eksplisit.                                                                     |
| `relationship_type`             | Makna relasi: `biological` atau `adopted`.                                                            |
| `lineage_order`                 | Urutan keturunan langsung yang unik untuk satu parent, lintas seluruh marriage dan adopsi personal.   |
| `child_order`                   | Urutan anak di dalam satu marriage; `null` untuk adopsi personal tanpa marriage.                      |
| `gender`                        | Fakta person: `male`, `female`, atau `null` bila sumber belum memastikan.                             |
| `member_role` / `spouse_role`   | Peran kedua sisi marriage; harus husband/wife yang saling melengkapi atau keduanya `null`.            |

### Gender, peran marriage, dan kepala keluarga

`member_id` pada tabel `marriages` tetap berarti pemilik cabang silsilah
kanonis. Field itu **bukan** penanda suami. Suami maupun istri dapat berada di
kolom `member_id` atau `spouse_id`; makna keduanya disimpan terpisah melalui
`member_role` dan `spouse_role`.

Aturan domainnya:

- `users.gender` hanya menerima `male`, `female`, atau `null`. Nilai `null`
  berarti belum diketahui, bukan gender ketiga;
- backend tidak menebak gender dari nama, NIT, bentuk `family_tree_id`, atau
  posisi orang pada row marriage;
- create marriage melalui API wajib mengirim `member_role` (`husband` atau
  `wife`). `spouse_role` selalu dihitung backend sebagai kebalikannya dan akan
  ditolak bila dikirim client;
- gender yang sudah diketahui harus sesuai dengan role. Gender `null` tetap
  boleh diberi role eksplisit;
- satu wife hanya boleh mempunyai satu husband pada seluruh row marriage,
  termasuk ketika ia tersimpan di sisi `member_id` maupun `spouse_id`;
- satu husband boleh mempunyai lebih dari satu wife;
- data legacy dengan kedua role `null` tetap dapat dibaca dengan
  `is_role_classified: false`. Kurator mengklasifikasikannya melalui
  `PATCH /api/marriages/{id}` dengan `member_role`, tanpa mengubah NIT, ID
  visual, urutan, atau relasi anak;
- `family_head_position` dan `family_head_user_id` diturunkan dari partisipan
  ber-role `husband`. Keduanya hanya metadata presentasi/audit, bukan sumber
  autentikasi atau izin CRUD.

Respons marriage selalu diorientasikan dari person yang sedang dilihat:
`member_role` adalah peran person perspektif dan `spouse_role` adalah peran
pihak lainnya. Karena itu nilainya dapat tampak tertukar ketika row yang sama
dibaca dari perspektif pasangan, tanpa membuat row marriage baru.

### NIT dan ID struktural

NIT dan `family_tree_id` sengaja dipisahkan:

- NIT adalah credential anggota inti. Dataset privat mempertahankan NIT sumber
  apa adanya; API membuat NIT child baru sebagai
  `{nit_parent}.{lineage_order}`.
- Alias NIT dipakai hanya saat PDF mencetak orang yang sama pada lebih dari satu
  jalur. Canonical NIT dan seluruh alias tetap menunjuk `user_id` yang sama.
- `family_tree_id` adalah proyeksi visual yang dihitung backend dari relasi.
  Frontend tidak boleh membentuk atau menggunakannya untuk login.
- `lineage_order` bersifat parent-wide, sedangkan `child_order` hanya berlaku
  dalam satu marriage. Memindahkan child biological ke marriage lain tidak
  mengubah NIT maupun `lineage_order`, tetapi dapat mengubah `child_order` dan
  `family_tree_id`.

Format canonical `family_tree_id`:

| Peran                                        | Format                                       |
| -------------------------------------------- | -------------------------------------------- |
| Root                                         | ID root dari dataset berwenang, misalnya `1` |
| Spouse pernikahan ke-`M` dari `P`            | `P.0.M`                                      |
| Child dalam pernikahan ke-`M`, urutan ke-`C` | `P.M.C`                                      |
| Adopsi personal parent `P`, lineage ke-`L`   | `P.a.L`                                      |

Tidak ada lagi shortcut khusus child pernikahan pertama. Contoh child pertama
dari pernikahan pertama root `1` adalah `1.1.1`, bukan `1.1`. Level selalu
eksplisit: child berada pada `level parent + 1`, sementara spouse berada pada
level member yang dinikahi.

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

### 4. Siapkan seed privat default

`.env.example` memilih mode `private` sebagai alur development proyek. Pilihan
yang tersedia tetap eksplisit:

| Mode        | Kegunaan                                                                                                       |
| ----------- | -------------------------------------------------------------------------------------------------------------- |
| `private`   | Default lokal; mengimpor dataset keluarga privat dari file yang diabaikan Git.                                 |
| `synthetic` | Opt-in untuk demo/test nonpribadi; bukan data kerja utama proyek.                                              |
| `none`      | Tidak memasukkan data apa pun; database tidak mempunyai akun login sampai data diimpor melalui jalur internal. |

Walaupun `.env.example` memilih `private` untuk development, fallback internal
konfigurasi tetap `none` ketika `FAMILY_SEED_MODE` tidak tersedia. Dengan begitu
server yang tidak dikonfigurasi tidak mengimpor data secara diam-diam; mode
private sendiri tetap menolak semua environment selain `local`.

#### Mode private (default lokal)

Dataset keluarga nyata tidak disimpan di repository. Developer berwenang harus
memperoleh payload terbaru melalui jalur internal tim dan menaruhnya tepat di:

```text
private-data/data-keseluruhan.json
```

Konfigurasi `.env` lokal:

```dotenv
FAMILY_SEED_MODE=private
FAMILY_PRIVATE_SEED_PATH=private-data/data-keseluruhan.json
```

Path wajib relatif, berada di `private-data/`, berukuran paling besar 5 MB, dan
mode ini hanya dapat dijalankan pada `APP_ENV=local`. Seed berhenti tanpa
menulis data jika payload belum tersedia atau tidak valid. Sebelum reset,
periksa file dan aturan Git:

```powershell
Test-Path private-data/data-keseluruhan.json
git check-ignore -v private-data/data-keseluruhan.json
```

Payload privat proyek saat ini wajib memakai `schema_version: 3`. Schema ini
menambahkan `nit_aliases` dan `spouse_nit` untuk mencegah duplikasi orang pada
pernikahan antarcabang. Schema version 2 masih diterima untuk dataset yang tidak
memerlukan kedua fitur tersebut. Pada setiap child, isi
`relationship_type` dan sebaiknya isi `lineage_order` secara eksplisit. Gunakan:

- `marriages[].children[]` untuk child `biological` atau `adopted` yang memang
  terkait marriage tersebut; `child_order` wajib dan lokal terhadap marriage;
- `adopted_children[]` untuk adopsi personal tanpa marriage;
  `relationship_type` wajib `adopted` dan `child_order` tidak digunakan.
- `nit_aliases[]` untuk jalur NIT lain milik orang yang sama; alias bersifat
  unik dan dapat dipakai login, tetapi token tetap menunjuk user kanonis;
- `marriages[].spouse_nit` untuk pasangan yang juga anggota inti dalam payload.
  Jangan kirim bersamaan dengan `spouse`; marriage antaranggota inti harus
  berstatus `verified` berdasarkan kurasi sumber.
- `gender` pada person/spouse hanya ketika sumber memang memastikan `male` atau
  `female`; gunakan `null` bila tidak diketahui dan jangan menebaknya dari nama;
- `member_role` dan `spouse_role` pada marriage harus saling melengkapi. Untuk
  data PDF yang belum membuktikan perannya, keduanya tetap `null` agar dapat
  dikurasi kemudian tanpa memalsukan fakta sumber.

NIT pada payload adalah NIT sumber dan dipertahankan sebagai credential. Hanya
root yang menyediakan `family_tree_id`; ID struktural descendant dan spouse
dihasilkan backend. Template aman tersedia di
`database/seeders/examples/private-family-tree.example.json`. Schema versi 1
ditolak sebelum proses tulis karena tidak memiliki klasifikasi relasi yang
dapat dipertanggungjawabkan.

> [!WARNING]
> Schema versi 1 tidak mempunyai klasifikasi relasi sehingga importer tidak
> akan menebak status `biological` atau `adopted`. Konversikan payload lama ke
> schema versi 2 atau 3 dan tulis klasifikasi berdasarkan sumber yang sudah
> dikurasi.

Payload privat adalah bagian kontrak development walaupun sengaja tidak
terlacak Git. Setiap perubahan field, relasi, migration, atau kontrak API yang
memengaruhi bootstrap data harus diikuti pembaruan payload internal, template
tracked, dokumentasi, dan test terkait. Pemilik data kemudian mendistribusikan
versi payload terbaru melalui kanal internal; Git tidak dapat menyinkronkan file
ini secara otomatis.

Dataset internal saat ini mencakup enam NIT akar `1`-`6`; cabang Roisah (NIT
`1`) dibatasi sampai generasi ke-4. KH. Ibrohim Ghozali dihitung sebagai
generasi 1, sehingga batas terakhir adalah NIT lama tiga segmen `x.y.z`.
Cakupan sumbernya 220 jalur NIT, disimpan sebagai 216
anggota inti kanonis dan 4 alias untuk baris yang PDF nyatakan sebagai data yang
sama. Seed privat tetap menjadi default development. Gender dan role marriage
yang tidak dinyatakan pasti oleh sumber disimpan `null`, bukan diinferensikan.
Seluruh konflik nama/tahun/pasangan tetap diberi `verification_status:
needs_review`.

PDF tidak menyediakan kolom tipe relasi parent-child. Baris keturunan langsung
ditempatkan sebagai `biological` berdasarkan struktur tabel silsilah, tetapi
statusnya tetap `needs_review`; koreksi adopsi harus dilakukan melalui kurasi
sumber, bukan tebakan importer.

Validasi lokal payload tanpa menyentuh database `.env` memakai SQLite in-memory:

```bash
php artisan test tests/Feature/PrivateFamilyDatasetLocalTest.php
```

#### Mode synthetic (opsional)

```dotenv
FAMILY_SEED_MODE=synthetic
```

Seeder ini membuat graph nonpribadi untuk test terisolasi. Credential demo
utamanya `DEMO-ROOT-1` dan `DEMO-CHILD-1`. Seluruh core member synthetic memakai
nilai lokal `FAMILY_LOGIN_PASSWORD`; password tidak ditanam dalam source.
Synthetic seed hanya boleh berjalan pada `APP_ENV=local` atau `testing` dan
tidak menggantikan validasi terhadap payload privat proyek. Fixture ini sengaja
memuat husband dengan dua wife, role eksplisit pada gender `null`, marriage
legacy yang belum diklasifikasikan, child biological, dan child adopted agar
alur regresi domain dapat diuji tanpa memakai data keluarga nyata.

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

Dengan konfigurasi default, perintah tersebut membutuhkan
`private-data/data-keseluruhan.json`. Kegagalan karena file belum ditemukan
berarti payload internal belum dipasang; jangan menggantinya dengan data buatan
untuk menganggap bootstrap data asli sudah berhasil.

Jika migrasi sudah pernah dijalankan dan hanya ingin mengulangi seed:

```bash
php artisan db:seed
```

Importer bersifat idempotent terhadap dataset yang sama dan memvalidasi payload
sebelum menulis. Ia membentuk marriage, parent-child relation, tipe relasi,
lineage, alias NIT, ID teknis, serta level melalui service backend tanpa
mengganti NIT sumber. Pernikahan antaranggota inti disimpan satu kali dan dapat
dibaca dari kedua pihak. Konflik dengan graph lain dihentikan agar data tidak
tertimpa diam-diam.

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
| `FAMILY_SEED_MODE`                                                                 | Default lokal `private`; `synthetic` hanya demo/test, `none` untuk schema-only.                          |
| `FAMILY_PRIVATE_SEED_PATH`                                                         | Path payload privat ignored; default `private-data/data-keseluruhan.json`, akar NIT 1-6 hingga `x.y.z`.  |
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

| No. | Method   | Path                                       | Fungsi                                                                      |
| --: | -------- | ------------------------------------------ | --------------------------------------------------------------------------- |
|   1 | `POST`   | `/api/users/login`                         | Login NIT dan menerbitkan token; satu-satunya route publik.                 |
|   2 | `POST`   | `/api/users/logout`                        | Mencabut token request saat ini.                                            |
|   3 | `GET`    | `/api/profile`                             | Profil anggota pemilik token.                                               |
|   4 | `PATCH`  | `/api/profile`                             | Memperbarui data/foto anggota pemilik token.                                |
|   5 | `GET`    | `/api/family-tree`                         | Tree keturunan berakar pada anggota login.                                  |
|   6 | `GET`    | `/api/family/count`                        | Jumlah actor dan seluruh keturunannya.                                      |
|   7 | `GET`    | `/api/family-members`                      | List/search seluruh connected family actor.                                 |
|   8 | `GET`    | `/api/family-members/{id}`                 | Detail anggota dalam connected family actor.                                |
|   9 | `PATCH`  | `/api/family-members/{id}`                 | Koreksi fakta anggota dalam family yang sama.                               |
|  10 | `DELETE` | `/api/family-members/{id}`                 | Safe delete anggota selain actor.                                           |
|  11 | `POST`   | `/api/family-members/{parentId}/children`  | Menambah child biological atau adopted; marriage bergantung konteks relasi. |
|  12 | `GET`    | `/api/family-members/{memberId}/marriages` | Daftar marriage dan anak milik member.                                      |
|  13 | `POST`   | `/api/family-members/{memberId}/marriages` | Membuat marriage; `member_role` wajib.                                      |
|  14 | `GET`    | `/api/marriages/{id}`                      | Detail marriage.                                                            |
|  15 | `PATCH`  | `/api/marriages/{id}`                      | Memperbarui spouse atau mengklasifikasi role legacy.                        |
|  16 | `DELETE` | `/api/marriages/{id}`                      | Menghapus marriage tanpa anak.                                              |
|  17 | `GET`    | `/api/parent-child-relations/{id}`         | Detail relasi anak dan marriage asal.                                       |
|  18 | `PATCH`  | `/api/parent-child-relations/{id}`         | Memindahkan anak ke marriage lain milik parent yang sama.                   |
|  19 | `GET`    | `/api/export-users`                        | Export `.xlsx` connected family actor.                                      |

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
    "nit": "<NIT anggota inti dari payload privat>",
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
postman/Silsilah Bani KH Ibrohim Ghozali API - Credential Based.postman_collection.json
```

Buat environment lokal dan jangan commit/export secret. Minimal sediakan:

| Variabel                                                  | Nilai                                                          |
| --------------------------------------------------------- | -------------------------------------------------------------- |
| `base_url`                                                | `http://127.0.0.1:8000/api`                                    |
| `login_password`                                          | Nilai lokal `FAMILY_LOGIN_PASSWORD`, bertipe secret            |
| `login_nit`                                               | NIT anggota inti dari payload privat lokal                     |
| `access_token`                                            | Kosong sebelum login, bertipe secret                           |
| `authenticated_member_id`, `family_member_id`             | Ditangkap script dari response login/list.                     |
| `source_marriage_id`, `target_marriage_id`, `relation_id` | Ditangkap workflow mutation dari response target.              |
| `legacy_marriage_id`                                      | Isi manual hanya saat menguji klasifikasi role row legacy.     |
| `manual_wife_marriage_id`                                 | Ditangkap dan dibersihkan oleh workflow role synthetic manual. |

Jalankan login terlebih dahulu. Script collection menyimpan token ke environment
lokal. Jangan menggunakan ID contoh secara membabi buta pada database privat;
ambil ID dari response list/detail yang sudah ter-scope.

Folder `03A - Contoh Gender dan Role Marriage (Manual)` sengaja tidak termasuk
workflow runner utama. Ikuti prasyarat login pada setiap request; sebagian
contoh memang harus menghasilkan `422` dan satu contoh klasifikasi memerlukan
`legacy_marriage_id` hasil audit.

## Test dan quality check

PHPUnit memakai SQLite in-memory dan tidak menggunakan database MySQL dari
`.env`:

```bash
php artisan test
```

Targeted check yang paling relevan untuk kontrak relasi baru:

```bash
php artisan test tests/Feature/FamilyAdoptionApiTest.php
php artisan test tests/Feature/FamilyTreeMigrationSafetyTest.php
php artisan test tests/Feature/FamilyTreeRepairCommandTest.php
php artisan test tests/Feature/DatabaseSeederModeTest.php
php artisan test tests/Feature/MarriageRoleDomainTest.php
php artisan test tests/Feature/PersonGenderApiTest.php
```

Quality checks:

```bash
vendor/bin/pint --test
php artisan route:list --path=api --except-vendor
```

Jangan menjalankan `migrate:fresh`, seed privat, atau workflow CRUD terhadap
database global/production untuk sekadar testing.

## Audit dan repair family tree

Migrasi semantik parent-child sengaja konservatif. Ia menambahkan
`relationship_type` dan `lineage_order`, membuat `marriage_id`/`child_order`
nullable untuk adopsi personal, menambahkan constraint lineage parent-wide dan
keunikan `family_tree_id`, serta mencoba backfill lineage dari NIT. Migrasi
**tidak** menebak relasi legacy sebagai biological atau adopted; tipe yang belum
diketahui tetap `null` dan ditandai `needs_review`.

Migrasi gender/role marriage juga konservatif: kolom `users.gender`,
`marriages.member_role`, dan `marriages.spouse_role` ditambahkan sebagai
nullable. Data lama tidak diklasifikasikan otomatis. Karena constraint lama
`spouse_id` unik tidak dapat merepresentasikan seorang husband yang mempunyai
beberapa wife dari orientasi row berbeda, migrasi menggantinya dengan validasi
domain yang memeriksa kedua sisi secara transaksional.

Rollout ini forward-only: migration `down()` sengaja tidak menghapus kolom
semantik. Sebelum menyentuh database utama, wajib uji pada salinan staging
MySQL/MariaDB yang representatif, buat backup yang benar-benar dapat direstore,
dan periksa koneksi `DB_*`. Hentikan seluruh mutation keluarga, lalu jalankan:

```bash
php artisan migrate --pretend
php artisan migrate
php artisan family-tree:repair
```

Dry-run repair tidak menulis database. Laporan menampilkan NIT read-only, ID
lama dan ID canonical yang diharapkan, parent, marriage, tipe relasi,
`lineage_order`, `child_order`, serta alasan perubahan. Repair akan berhenti
jika menemukan tipe legacy yang belum dikurasi, orphan, cycle, collision, atau
invariant lain yang tidak aman.

Audit relasi yang belum mempunyai tipe:

```sql
SELECT id, parent_id, child_id, marriage_id, relationship_type,
       lineage_order, child_order, verification_status
FROM parent_child_relations
WHERE relationship_type IS NULL
ORDER BY parent_id, lineage_order, id;
```

Audit marriage yang belum mempunyai role:

```sql
SELECT marriage_id, member_id, spouse_id, member_role, spouse_role,
       verification_status
FROM marriages
WHERE member_role IS NULL OR spouse_role IS NULL
ORDER BY member_id, marriage_order, marriage_id;
```

Row dengan kedua role `null` tetap aman dibaca dan dilaporkan sebagai
`is_role_classified: false`. Klasifikasikan satu per satu lewat
`PATCH /api/marriages/{id}` dengan `member_role` berdasarkan bukti. Repair hanya
mengaudit dan melaporkan row tersebut; repair tidak menebak atau menulis role
maupun gender.

Kurator harus menentukan `biological` atau `adopted` dari sumber yang
terverifikasi. Jangan menyimpulkan bahwa semua row dengan `marriage_id` adalah
biological karena child adopted juga dapat dikaitkan dengan marriage.

Selama masih ada `relationship_type: null`, jangan menjalankan repair apply
atau membuka kembali endpoint mutation yang dapat menormalisasi struktur
(misalnya delete member/marriage dan pemindahan child). Operasi tersebut akan
ditolak repair, dan percobaan berulang hanya memperbesar risiko operasional.

Apply hanya setelah backup diuji, tipe unresolved selesai dikurasi, dan laporan
dry-run disetujui:

```bash
php artisan family-tree:repair --apply --force
php artisan family-tree:repair
```

Apply berjalan dalam satu transaksi dan tidak mengubah NIT,
`relationship_type`, atau `lineage_order`. Ia hanya menerapkan proyeksi
canonical seperti `family_tree_id`, `level`, cache relasi pada `users`, dan
normalisasi `child_order` yang aman. Dry-run kedua sesudah apply harus
menunjukkan tidak ada perubahan tertunda. Jangan memakai ID teknis sebagai
pengganti relasi eksplisit.

Jika rollout harus dibatalkan, restore backup ke database baru/terkontrol;
jangan mengandalkan `migrate:rollback` untuk membuang semantik yang sudah masuk.

## Struktur proyek

```text
app/Http/Controllers/              Auth, profile, tree, member, marriage, relation
app/Http/Middleware/               Validasi actor anggota inti
app/Enums/                         Gender, role marriage, dan tipe relasi child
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
| Synthetic seed ditolak        | Gunakan hanya untuk demo/test dengan `APP_ENV=local` atau `testing` dan mode `synthetic`.                |
| Private seed tidak ditemukan  | Minta payload terbaru lewat kanal internal dan simpan sebagai `private-data/data-keseluruhan.json`.      |
| Foto URL `404`                | Jalankan `php artisan storage:link` dan periksa `APP_URL`/`FILESYSTEM_PUBLIC_URL`.                       |
| Upload avatar `422`           | Gunakan JPG/JPEG/PNG/WebP maksimum 5 MB pada `/profile`.                                                 |
| Multipart PATCH tidak terbaca | Kirim POST form-data dengan `_method=PATCH`; backend tetap memakai route PATCH yang sama.                |
| Config lama masih aktif       | Jalankan `php artisan optimize:clear`.                                                                   |

## Lisensi dan akses

Pastikan penggunaan source code dan dataset mengikuti izin pemilik repository
serta kebijakan perlindungan data keluarga yang berlaku.
