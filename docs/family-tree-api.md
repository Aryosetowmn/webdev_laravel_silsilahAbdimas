# Kontrak API Family Tree

Dokumen ini adalah acuan kontrak HTTP backend family tree saat ini. Sumber
kebenaran route tetap [routes/api.php](../routes/api.php); verifikasi daftar
aktual dengan:

```bash
php artisan route:list --path=api --except-vendor
```

Route canonical berjumlah **19**. Hanya login yang publik. Tidak ada endpoint
legacy, runtime root creation, tree berdasarkan ID/NIT, atau search global.

## Prinsip credential-scoped

Setelah login, backend memperoleh pelaku dari Bearer token Sanctum:

```text
access token
    -> personal_access_tokens.tokenable_id
    -> users.user_id
    -> authenticated core family member
```

Client tidak mengirim ulang `actor_id`, NIT, atau `family_tree_id` untuk
menentukan pelaku. `request()->user()` menjadi sumber identitas pada seluruh
endpoint privat.

ID yang tetap muncul pada path seperti `/family-members/{id}` hanya menunjuk
resource target. Backend tetap memeriksa bahwa target tersebut berada pada
connected family pelaku.

### Tiga cakupan data

| Istilah | Definisi |
| --- | --- |
| Authenticated member / actor | Anggota inti yang ditunjuk token. |
| Actor subtree | Actor dan seluruh keturunannya. Digunakan oleh tree dan count. |
| Connected family | Root teratas actor dan seluruh keturunannya. Digunakan oleh list, CRUD, marriage, relation, dan export. |

Contoh: seorang child login. `/family-tree` hanya berakar pada child tersebut,
sedangkan `/family-members` tetap dapat memuat parent dan sibling selama mereka
berasal dari root parent-child yang sama.

Keterhubungan dihitung dari `parent_child_relations`, bukan dari prefix NIT atau
hasil `family_tree_id.split('.')`.

## Login dan credential pasangan

Login menerima NIT anggota keluarga inti dan shared password dari
`FAMILY_LOGIN_PASSWORD`. NIT merupakan username; `family_tree_id` tidak diterima
sebagai alias login.

Pasangan eksternal tidak mempunyai NIT login sendiri. Suami atau istri dapat
memakai NIT anggota inti pasangannya, tetapi token tetap menunjuk record anggota
inti pemilik NIT.

Misalnya K. Iskandar memakai NIT Roisah:

- actor request adalah Roisah;
- `/profile` membaca/mengubah profil Roisah;
- `/family-tree` berakar pada Roisah;
- mutation tercatat sebagai tindakan Roisah;
- backend tidak dapat membedakan siapa dari keduanya yang memakai credential.

Karena itu credential bersama tidak boleh digambarkan sebagai autentikasi
individual pasangan. Jika audit per orang dibutuhkan, model account terpisah
harus dirancang pada fase berikutnya.

## Keamanan request

Hanya endpoint berikut yang tidak membutuhkan token:

```http
POST /api/users/login
```

Seluruh route lain membutuhkan:

```http
Authorization: Bearer <access_token>
Accept: application/json
```

Token login membawa abilities:

- `profile:self`;
- `family:read`;
- `family:manage`.

Semua route privat juga memakai middleware `core.family.member`. Token yang
menunjuk record pasangan eksternal/non-core ditolak walaupun token tersebut
valid.

Masa berlaku token dikendalikan oleh `SANCTUM_EXPIRATION` dalam menit. Logout
hanya mencabut token yang sedang dipakai; token device lain tidak ikut dicabut.
Scheduler proyek menjalankan `sanctum:prune-expired --hours=24` setiap hari;
deployment harus menjalankan `php artisan schedule:run` setiap menit agar token
kedaluwarsa tidak menumpuk di database.

Shared password harus berada di `.env` lokal atau secret manager. Jangan
menulis password, token, cookie, NIT privat, atau saved response ke source code,
dokumentasi, collection Postman, maupun log publik.

Browser hanya diizinkan melalui origin yang tercantum pada
`CORS_ALLOWED_ORIGINS`. Isi dengan daftar origin frontend yang tepat dan
dipisahkan koma; deployment wajib memakai origin HTTPS production, bukan
wildcard.

Seluruh response `/api/*` mengirim `Cache-Control: no-store, private` dan
`Pragma: no-cache` karena response dapat memuat token atau data keluarga.

### Status umum

| Status | Makna umum |
| ---: | --- |
| `200` | Read/update/delete berhasil. |
| `201` | Child atau marriage berhasil dibuat. |
| `401` | Login gagal atau Bearer token tidak valid/tidak ada. |
| `403` | Ability tidak sesuai, bukan core member, atau target berada di family lain. |
| `404` | Resource ID tidak ditemukan. |
| `409` | Operasi bertentangan dengan relasi yang masih aktif. |
| `422` | Payload atau relasi tidak lolos validasi. |
| `429` | Rate limit login/API tercapai. |
| `503` | `FAMILY_LOGIN_PASSWORD` backend belum dikonfigurasi. |

## Identitas dan relasi

### Identifier

| Field | Fungsi |
| --- | --- |
| `user_id` | Primary key internal dan target `tokenable_id` Sanctum. |
| `nit` / `legacy_family_tree_id` | NIT sumber lama dan username login core member. |
| `family_tree_id` | ID teknis struktural untuk frontend. Bukan credential. |
| `marriage_id` | Primary key pernikahan eksplisit. |
| `relation_id` | Primary key relasi parent-child eksplisit. |
| `marriage_order` | Urutan pernikahan seorang member. |
| `child_order` | Urutan anak di dalam marriage tertentu. |
| `level` | Generasi eksplisit; tidak dihitung dari jumlah segmen ID. |

NIT tidak boleh berubah melalui API profil atau CRUD keluarga. Perubahan
credential harus melalui prosedur kurasi tersendiri agar token/login tidak salah
menunjuk orang.

### Sumber kebenaran struktur

```text
users
  +-- marriages (member_id)
        +-- spouse (spouse_id, nullable)
        +-- parent_child_relations (marriage_id)
              +-- child (child_id)
```

Anak selalu berada di dalam marriage yang menghasilkannya. Bentuk lama dengan
array `spouse` dan `children` sejajar tidak dipakai karena tidak dapat
menentukan anak berasal dari pasangan keberapa.

### Aturan ID teknis

Untuk person `P`:

- spouse pada pernikahan ke-`M`: `P.0.M`;
- child ke-`C` dari root level 1 pada pernikahan pertama: `P.C`;
- child ke-`C` dari pernikahan ke-`M` pada kasus lain: `P.M.C`.

Contoh synthetic seed:

| Orang | ID teknis | Level |
| --- | --- | ---: |
| Demo Family Root | `9000` | 1 |
| Demo External Spouse | `9000.0.1` | 1 |
| Demo Family Child | `9000.1` | 2 |

Aturan level:

- `level child = level parent + 1`;
- `level spouse = level member`.

ID `1.1.0.1` dapat memiliki empat segmen, tetapi spouse tersebut tetap berada
pada level yang sama dengan member `1.1`.

## Proyeksi person

Endpoint profil/detail menggunakan bentuk person berikut:

```json
{
  "user_id": 1,
  "family_tree_id": "9000",
  "nit": "DEMO-ROOT-1",
  "level": 1,
  "full_name": "Demo Family Root",
  "address": null,
  "birth_year": null,
  "avatar": null,
  "avatar_url": null,
  "source": "development_seed",
  "source_page": "synthetic",
  "source_notes": null,
  "verification_status": "unverified"
}
```

`avatar` merupakan path relatif storage. `avatar_url` adalah URL publik lengkap
yang sebaiknya langsung digunakan frontend.

## Daftar 19 route

| No. | Ability | Method | Path |
| ---: | --- | --- | --- |
| 1 | Publik | `POST` | `/users/login` |
| 2 | Auth | `POST` | `/users/logout` |
| 3 | `profile:self` | `GET` | `/profile` |
| 4 | `profile:self` | `PATCH` | `/profile` |
| 5 | `family:read` | `GET` | `/family-tree` |
| 6 | `family:read` | `GET` | `/family/count` |
| 7 | `family:read` | `GET` | `/family-members` |
| 8 | `family:read` | `GET` | `/family-members/{id}` |
| 9 | `family:manage` | `PATCH` | `/family-members/{id}` |
| 10 | `family:manage` | `DELETE` | `/family-members/{id}` |
| 11 | `family:manage` | `POST` | `/family-members/{parentId}/children` |
| 12 | `family:read` | `GET` | `/family-members/{memberId}/marriages` |
| 13 | `family:manage` | `POST` | `/family-members/{memberId}/marriages` |
| 14 | `family:read` | `GET` | `/marriages/{id}` |
| 15 | `family:manage` | `PATCH` | `/marriages/{id}` |
| 16 | `family:manage` | `DELETE` | `/marriages/{id}` |
| 17 | `family:read` | `GET` | `/parent-child-relations/{id}` |
| 18 | `family:manage` | `PATCH` | `/parent-child-relations/{id}` |
| 19 | `family:read` | `GET` | `/export-users` |

Semua path pada tabel memakai prefix `/api`.

## 1. Autentikasi

### Login

```http
POST /api/users/login
Accept: application/json
Content-Type: application/json
```

```json
{
  "nit": "DEMO-ROOT-1",
  "password": "<nilai FAMILY_LOGIN_PASSWORD lokal>",
  "device_name": "frontend-web"
}
```

`device_name` opsional dan maksimum 100 karakter. Response sukses:

```json
{
  "message": "Login berhasil.",
  "data": {
    "authenticated_member": {
      "user_id": 1,
      "family_tree_id": "9000",
      "nit": "DEMO-ROOT-1",
      "level": 1,
      "full_name": "Demo Family Root",
      "address": null,
      "birth_year": null,
      "avatar": null,
      "avatar_url": null,
      "source": "development_seed",
      "source_page": "synthetic",
      "source_notes": null,
      "verification_status": "unverified"
    }
  },
  "token_type": "Bearer",
  "access_token": "<opaque-sanctum-token>"
}
```

NIT yang tidak ditemukan dan password salah sama-sama menghasilkan `401`
dengan pesan gabungan agar keberadaan NIT tidak mudah ditebak. Konfigurasi
password kosong menghasilkan `503`.

### Logout

```http
POST /api/users/logout
Authorization: Bearer <access_token>
Accept: application/json
```

Response:

```json
{
  "message": "Logout berhasil."
}
```

Hapus token dari client setelah response sukses.

## 2. Profil anggota login

### Lihat profil

```http
GET /api/profile
Authorization: Bearer <access_token>
Accept: application/json
```

Response `data` selalu merupakan anggota yang ditunjuk token. Tidak ada ID
target pada URL maupun query.

### Perbarui data profil JSON

```http
PATCH /api/profile
Authorization: Bearer <access_token>
Accept: application/json
Content-Type: application/json
```

```json
{
  "full_name": "Nama terbaru",
  "address": "Alamat terbaru",
  "birth_year": "1980"
}
```

Field fakta bersifat opsional per field, tetapi request harus membawa minimal
satu perubahan. `address` dan `birth_year` boleh `null`. NIT, ID teknis, level,
parent, child order, dan status core member dilarang.

Perubahan fakta menetapkan `source: user_input` dan
`verification_status: unverified` tanpa menghapus provenance lama.

### Upload/ganti avatar

Karena multipart `PATCH` tidak selalu diproses konsisten oleh PHP, client dapat
mengirim method spoofing:

```http
POST /api/profile
Authorization: Bearer <access_token>
Accept: application/json
Content-Type: multipart/form-data
```

```text
_method    = PATCH
full_name  = Nama terbaru       # opsional
address    = Alamat terbaru     # opsional
birth_year = 1980               # opsional
avatar     = <file>             # opsional
```

Request aktual tersebut tetap diarahkan ke route `PATCH /profile`; ia bukan
route API tambahan.

Avatar menerima JPG/JPEG/PNG/WebP maksimum 5 MB:

- key `avatar` tidak dikirim: foto lama dipertahankan;
- `avatar` berisi file: file baru disimpan, record diperbarui, lalu file lama
  dibersihkan;
- JSON `{"avatar": null}`: foto lama dihapus;
- file gagal disimpan atau database gagal update: perubahan dibatalkan sejauh
  memungkinkan.

Avatar hanya dapat diubah pada `/profile`. Endpoint anggota, child, dan
marriage menolak field avatar, termasuk nilai `null`.

## 3. Tree dan count actor

### Tree actor

```http
GET /api/family-tree
Authorization: Bearer <access_token>
Accept: application/json
```

Tidak ada parameter root. Actor token menjadi root subtree:

```json
{
  "message": "Silsilah berdasarkan anggota yang sedang login",
  "data": {
    "user_id": 1,
    "family_tree_id": "9000",
    "level": 1,
    "full_name": "Demo Family Root",
    "address": null,
    "birth_year": null,
    "avatar": null,
    "avatar_url": null,
    "marriages": [
      {
        "marriage_id": 1,
        "marriage_order": 1,
        "spouse": {
          "user_id": 2,
          "family_tree_id": "9000.0.1",
          "level": 1,
          "full_name": "Demo External Spouse",
          "address": null,
          "birth_year": null,
          "avatar": null,
          "avatar_url": null
        },
        "children": [
          {
            "user_id": 3,
            "family_tree_id": "9000.1",
            "level": 2,
            "child_order": 1,
            "full_name": "Demo Family Child",
            "address": null,
            "birth_year": null,
            "avatar": null,
            "avatar_url": null,
            "marriages": []
          }
        ]
      }
    ]
  },
  "meta": {
    "authenticated_member_id": 1,
    "subtree_root_id": 1
  }
}
```

Tree sengaja tidak mencampurkan NIT dan provenance pada setiap node. Gunakan
endpoint detail member ketika metadata tersebut diperlukan.

Jika spouse belum diketahui, `spouse` bernilai `null`, tetapi object marriage
dan array `children` tetap ada.

### Count actor subtree

```http
GET /api/family/count
Authorization: Bearer <access_token>
Accept: application/json
```

```json
{
  "message": "Jumlah anggota pada subtree pengguna yang sedang login",
  "data": {
    "root": {
      "user_id": 1,
      "family_tree_id": "9000",
      "nit": "DEMO-ROOT-1",
      "level": 1,
      "full_name": "Demo Family Root"
    },
    "total_members": 2
  }
}
```

`total_members` mencakup actor sendiri dan seluruh descendant; external spouse
tidak dihitung sebagai core member subtree.

## 4. Anggota keluarga

### List dan pencarian connected family

```http
GET /api/family-members?keyword=demo&per_page=25
Authorization: Bearer <access_token>
Accept: application/json
```

Parameter:

| Parameter | Aturan |
| --- | --- |
| `keyword` | Opsional, maksimum 255 karakter; mencari ID teknis, NIT, atau nama. |
| `per_page` | Opsional, 1–100; default 25. |

Query selalu dibatasi ke seluruh core member dengan root parent-child yang sama
dengan actor. Tidak ada pencarian global lintas keluarga.

```json
{
  "message": "Daftar anggota pada keluarga pengguna yang sedang login",
  "data": [],
  "meta": {
    "authenticated_member_id": 3,
    "family_root_id": 1,
    "current_page": 1,
    "per_page": 25,
    "last_page": 1,
    "total": 0
  }
}
```

### Detail member

```http
GET /api/family-members/{id}
Authorization: Bearer <access_token>
Accept: application/json
```

Response memakai proyeksi person lengkap di `data`. Target family lain
menghasilkan `403`.

### Update fakta member

```http
PATCH /api/family-members/{id}
Authorization: Bearer <access_token>
Accept: application/json
Content-Type: application/json
```

```json
{
  "full_name": "Nama hasil koreksi",
  "address": "Alamat hasil koreksi",
  "birth_year": "1975"
}
```

Endpoint ini digunakan untuk mengoreksi fakta parent, child, sibling, atau
member lain dalam connected family. Ia bukan endpoint profil foto.

Field yang diterima hanya `full_name`, `address`, dan `birth_year`. NIT,
`avatar`, serta field struktural dilarang. Perubahan menandai data sebagai
`user_input` dan `unverified`.

### Safe delete member

```http
DELETE /api/family-members/{id}?confirm=true
Authorization: Bearer <access_token>
Accept: application/json
```

Aturan:

- `confirm=true` wajib;
- actor tidak dapat menghapus dirinya sendiri (`409`);
- target yang masih mempunyai marriage/descendant ditolak (`409`);
- target yang masih dipakai sebagai spouse ditolak (`409`);
- relation parent-child target dibersihkan dan ID/order cabang dinormalisasi;
- avatar target dibersihkan setelah penghapusan berhasil.

### Tambah child

```http
POST /api/family-members/{parentId}/children
Authorization: Bearer <access_token>
Accept: application/json
Content-Type: application/json
```

```json
{
  "marriage_id": 10,
  "nit": "NIT-ANAK-DARI-SUMBER",
  "full_name": "Nama Anak",
  "address": null,
  "birth_year": null
}
```

Aturan:

- `parentId` wajib menunjuk core member dalam connected family actor;
- `nit` wajib unik;
- `full_name` wajib;
- `marriage_id` boleh tidak dikirim hanya ketika parent tepat mempunyai satu
  marriage;
- jika parent mempunyai nol atau lebih dari satu marriage, konteks yang valid
  wajib dipilih;
- backend menghasilkan `family_tree_id`, `level`, `child_order`, relation, dan
  compatibility cache;
- avatar dan field struktural dari client dilarang.

Response sukses `201` berisi person child pada `data`.

Tidak ada `POST /family-members` untuk membuat root. Root awal hanya berasal
dari seed/import yang berwenang.

## 5. Marriage dan pasangan

### Daftar marriage member

```http
GET /api/family-members/{memberId}/marriages
Authorization: Bearer <access_token>
Accept: application/json
```

Response `data` berupa array marriage milik member target. Setiap marriage
memuat member, spouse, dan children beserta `relation_id` serta `child_order`.

### Membuat marriage

```http
POST /api/family-members/{memberId}/marriages
Authorization: Bearer <access_token>
Accept: application/json
Content-Type: application/json
```

Pilih tepat satu dari tiga bentuk berikut.

#### A. Pasangan baru inline

```json
{
  "spouse": {
    "full_name": "Nama Pasangan",
    "address": "Alamat Pasangan",
    "birth_year": "1970"
  }
}
```

#### B. Kandidat pasangan eksternal yang sudah tersimpan

```json
{
  "spouse_id": 99
}
```

Kandidat harus merupakan record non-core yang eligible dan belum dipakai oleh
marriage lain.

#### C. Pasangan belum diketahui

```json
{
  "spouse_unknown": true
}
```

Backend menghasilkan `marriage_order` berikutnya, ID teknis spouse kontekstual,
dan level spouse. `member_id` tidak dikirim pada body karena sudah berada di
path.

Input berikut ditolak:

- lebih dari satu sumber spouse;
- member sendiri sebagai spouse;
- core family member melalui API umum;
- saudara atau pasangan leluhur-keturunan;
- spouse yang sudah dipakai atau marriage duplikat;
- NIT, ID teknis, level, atau avatar spouse dari client.

Response sukses `201`.

### Detail marriage

```http
GET /api/marriages/{id}
Authorization: Bearer <access_token>
Accept: application/json
```

Response:

```json
{
  "message": "Detail pernikahan",
  "data": {
    "marriage_id": 10,
    "member_id": 3,
    "marriage_order": 1,
    "member": {},
    "spouse": {},
    "children": [],
    "source": "user_input",
    "source_page": null,
    "verification_status": "unverified"
  }
}
```

### Update/lengkapi spouse

```http
PATCH /api/marriages/{id}
Authorization: Bearer <access_token>
Accept: application/json
Content-Type: application/json
```

Kirim tepat satu:

```json
{
  "spouse": {
    "full_name": "Nama hasil verifikasi",
    "address": "Alamat terbaru",
    "birth_year": "1970"
  }
}
```

atau:

```json
{
  "spouse_id": 99
}
```

Object `spouse` memperbarui fakta spouse eksternal yang sudah terhubung atau
membuat spouse saat marriage sebelumnya `spouse: null`. Ketika melengkapi
spouse kosong, `spouse.full_name` wajib.

Spouse yang sudah terhubung tidak dapat langsung diganti dengan orang lain.
Profil spouse yang juga merupakan core member harus diperbarui lewat endpoint
member. `member_id`, alias lama, `marriage_order`, dan avatar dilarang.

### Delete marriage

```http
DELETE /api/marriages/{id}
Authorization: Bearer <access_token>
Accept: application/json
```

Marriage yang masih mempunyai child ditolak dengan `409`. Setelah delete
berhasil, order marriage tersisa dipadatkan, ID proyeksi dinormalisasi, dan
record spouse eksternal yang tidak lagi direferensikan ikut dibersihkan.

## 6. Relasi parent-child

### Detail relation

```http
GET /api/parent-child-relations/{id}
Authorization: Bearer <access_token>
Accept: application/json
```

```json
{
  "data": {
    "relation_id": 31,
    "parent_id": 3,
    "child_id": 8,
    "marriage_id": 10,
    "child_order": 1,
    "child": {}
  }
}
```

### Pindahkan child ke marriage yang benar

```http
PATCH /api/parent-child-relations/{id}
Authorization: Bearer <access_token>
Accept: application/json
Content-Type: application/json
```

```json
{
  "marriage_id": 11
}
```

Marriage tujuan wajib dimiliki parent yang sama. Backend menempatkan child pada
urutan terakhir marriage tujuan, memperbarui cache child, menjalankan repair,
dan menandai relasi sebagai `unverified`. Pemindahan lintas parent ditolak.

## 7. Export

```http
GET /api/export-users
Authorization: Bearer <access_token>
Accept: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet
```

File bernama `silsilah-member-{actor_user_id}.xlsx` dan hanya berisi core member
dalam connected family actor. Kolom export:

- Family Tree ID;
- NIT;
- Level;
- Nama;
- Alamat;
- Tahun Lahir;
- Sumber;
- Verifikasi;
- Halaman Sumber.

Export mengandung data pribadi. Jangan commit, mengirim ke layanan publik, atau
menyimpan file tanpa kontrol akses.

## Endpoint yang sengaja tidak tersedia

Kontrak baru tidak mempunyai:

- GET tree dengan ID teknis atau NIT pada URL;
- count dengan identifier client;
- search global terpisah;
- create root melalui HTTP;
- create calon spouse lepas melalui HTTP;
- update profile berdasarkan ID URL;
- bulk update children lama;
- alias `/users`, `/user`, `/spouse`, atau `/family/update-*` lama.

Integrasi baru harus memakai 19 route canonical. Jangan menghidupkan kembali
alias hanya untuk mempermudah client lama karena hal itu dapat menciptakan jalur
authorization berbeda dan kontrak ganda.

## Fresh clone dan seed credential

`FAMILY_SEED_MODE` mempunyai tiga pilihan:

| Mode | Perilaku |
| --- | --- |
| `synthetic` | Mengimpor demo nonpribadi tracked; hanya local/testing. |
| `private` | Mengimpor payload ignored dari `private-data/`; hanya local. |
| `none` | Tidak mengimpor data. |

Fresh clone lokal default memakai `synthetic`. Setelah mengisi database dan
shared password lokal:

```bash
php artisan optimize:clear
php artisan migrate --seed
php artisan storage:link
```

NIT synthetic:

- `DEMO-ROOT-1`;
- `DEMO-CHILD-1`.

Password keduanya adalah nilai lokal `FAMILY_LOGIN_PASSWORD`; seeder tidak
menyimpan atau menghasilkan password/token. Sanctum token baru dibuat saat
login.

Mode private memakai:

```dotenv
FAMILY_SEED_MODE=private
FAMILY_PRIVATE_SEED_PATH=private-data/family-tree.json
```

Payload privat tidak boleh masuk Git. Ia wajib relatif terhadap root project,
berada di `private-data/`, maksimum 5 MB, dan diperoleh melalui jalur internal
tim.

Mode `none` menghasilkan database tanpa identitas login. Karena root tidak dapat
dibuat melalui API, dataset harus dimasukkan melalui importer/seeder berwenang
sebelum login dapat dilakukan.

Spouse dalam dataset tidak mendapat NIT. Core member pada setiap level mendapat
NIT unik sehingga dapat menjadi actor ketika login.

## Provenance dan verifikasi

Field provenance yang tersedia:

- `source`;
- `source_page`;
- `source_notes`;
- `verification_status`.

Nilai status yang lazim:

- `verified`;
- `unverified`;
- `needs_review`.

Perubahan manual pada nama, alamat, atau tahun lahir menetapkan
`source=user_input` dan `verification_status=unverified`. Halaman/catatan sumber
lama dipertahankan untuk audit.

Jika PDF mempunyai informasi yang bertentangan, jangan memilih nilai secara
diam-diam. Simpan referensi sumber dan tandai `needs_review` sampai kurator
memutuskan.

## Repair graph

Dry-run:

```bash
php artisan family-tree:repair
```

Apply setelah backup dan pemeriksaan laporan:

```bash
php artisan family-tree:repair --apply --force
php artisan family-tree:repair
```

Repair memeriksa orphan relation, mismatch parent-marriage, spouse diri sendiri,
saudara, leluhur-keturunan, inverse/duplicate marriage, collision, cycle, urutan
anak, dan source testing. Dry-run tidak menulis database.

## Checklist client frontend

1. Login satu kali dan simpan token secara aman.
2. Ambil actor melalui `/profile`; jangan menurunkan identitas dari URL.
3. Gunakan `/family-tree` tanpa ID untuk visualisasi keturunan actor.
4. Gunakan `/family-members` untuk memilih target CRUD dalam connected family.
5. Gunakan `user_id`, `marriage_id`, dan `relation_id` hanya sebagai ID target
   dari response backend.
6. Jangan membentuk `family_tree_id`, level, marriage order, atau child order di
   frontend.
7. Gunakan `avatar_url` dan placeholder ketika nilainya `null`.
8. Jangan kirim field avatar di luar `/profile`.
9. Perlakukan `401` sebagai kebutuhan login ulang dan `403` sebagai target/izin
   yang tidak sesuai.
10. Hapus token client setelah logout.
