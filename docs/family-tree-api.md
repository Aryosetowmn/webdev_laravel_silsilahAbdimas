# Kontrak API Family Tree

Dokumen ini adalah acuan kontrak HTTP backend family tree saat ini. Sumber
kebenaran route tetap [routes/api.php](../routes/api.php); verifikasi daftar
aktual dengan:

Contoh response tree lengkap yang dapat dijadikan fixture frontend tersedia di
[examples/family-tree-response.json](examples/family-tree-response.json).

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

Login menerima NIT kanonis atau alias NIT anggota keluarga inti dan shared
password dari `FAMILY_LOGIN_PASSWORD`. Alias hanya mempertahankan jalur sumber
lain untuk orang yang sama; token selalu menunjuk satu `users.user_id` kanonis.
`family_tree_id` tidak pernah diterima sebagai credential login.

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
| `family_nit_aliases.nit` | NIT sumber alternatif yang dapat dipakai login ke user kanonis yang sama. |
| `family_tree_id` | ID teknis struktural untuk frontend. Bukan credential. |
| `marriage_id` | Primary key pernikahan eksplisit. |
| `relation_id` | Primary key relasi parent-child eksplisit. |
| `marriage_order` | Urutan pernikahan seorang member. |
| `relationship_type` | Tipe relasi eksplisit: `biological` atau `adopted`. |
| `lineage_order` | Urutan keturunan langsung yang unik untuk satu parent, lintas seluruh marriage dan adopsi personal. |
| `child_order` | Urutan anak di dalam marriage tertentu; `null` untuk adopsi personal tanpa marriage. |
| `level` | Generasi eksplisit; tidak dihitung dari jumlah segmen ID. |
| `gender` | Fakta person: `male`, `female`, atau `null` bila belum diketahui. |
| `member_role` / `spouse_role` | Peran person perspektif dan pasangannya: `husband`/`wife`, atau keduanya `null` untuk legacy. |
| `is_role_classified` | `true` hanya bila kedua role marriage lengkap dan saling melengkapi. |
| `family_head_position` | `member` atau `spouse` yang ber-role `husband`; `null` untuk legacy. |
| `family_head_user_id` | `user_id` husband jika record-nya diketahui; dapat `null` untuk spouse belum diketahui. |

NIT tidak boleh berubah melalui API profil atau CRUD keluarga. Perubahan
credential harus melalui prosedur kurasi tersendiri agar token/login tidak salah
menunjuk orang.

NIT kanonis dan alias sama-sama unik secara global. Alias tidak membuat person,
profil, atau token owner baru; autentikasi melalui alias tetap menghasilkan
token milik anggota kanonis.

### Gender dan role marriage

Kolom penyimpanan tidak menentukan jenis peran. `marriages.member_id` tetap
menunjuk pemilik cabang silsilah kanonis, bukan selalu husband. Suami maupun
istri dapat berada pada sisi `member_id` atau `spouse_id`; role eksplisitlah
yang membedakannya.

Kontraknya:

- `gender` nullable. Backend tidak pernah menebaknya dari nama, NIT,
  `family_tree_id`, atau posisi dalam marriage;
- gender `male` hanya kompatibel dengan role `husband`, dan `female` dengan
  role `wife`;
- gender `null` boleh menerima role eksplisit karena role berasal dari input
  atau kurasi, bukan hasil inferensi gender;
- create runtime wajib menerima `member_role`; backend menghitung
  `spouse_role` sebagai kebalikannya. Client dilarang mengirim `spouse_role`;
- seorang wife hanya boleh terhubung ke satu husband pada seluruh marriage,
  dengan pemeriksaan di kedua sisi row;
- seorang husband boleh mempunyai beberapa wife;
- data legacy boleh menyimpan kedua role `null`. Data itu tetap readable dengan
  `is_role_classified: false`, tetapi mutation marriage baru tidak boleh
  mengandalkannya sampai diklasifikasikan eksplisit;
- `family_head_position`/`family_head_user_id` dihitung dari husband dan hanya
  metadata response. Field ini tidak mengubah pemilik token, authorization,
  connected-family scope, NIT, maupun struktur ID.

Response list/detail/tree diorientasikan dari person perspektif. Jika row yang
sama dibaca dari pihak satunya, `member_role`, `spouse_role`, dan
`family_head_position` ikut berorientasi ulang, tetapi `marriage_id` tetap sama.

### Sumber kebenaran struktur

```text
users (parent/core member)
  +-- marriages (member_id)
  |     +-- spouse (spouse_id, nullable)
  |     +-- parent_child_relations (marriage_id, biological/adopted)
  |           +-- child (child_id)
  |
  +-- parent_child_relations (marriage_id = null, adopted only)
        +-- adopted child (child_id)
```

Relasi `biological` wajib menunjuk marriage. Relasi `adopted` dapat:

- menunjuk marriage jika adopsi dilakukan oleh pasangan tersebut; atau
- tidak menunjuk marriage jika merupakan adopsi personal oleh parent.

Karena itu child yang terkait pasangan tetap berada di dalam
`marriages[].children[]`, sedangkan adopsi personal berada dalam
`adopted_children[]`. Bentuk lama dengan array spouse dan children sejajar tidak
dipakai karena tidak dapat menentukan konteks pasangan.

`lineage_order` dan `child_order` tidak sama. Lineage adalah urutan langsung
parent-wide dan juga dipakai untuk NIT child baru. Child order hanya urutan
lokal di satu marriage dan dapat dinormalisasi ketika child dipindahkan atau
marriage dihapus.

### Aturan ID teknis

Untuk person `P`:

- spouse pada pernikahan ke-`M`: `P.0.M`;
- child ke-`C` dari pernikahan ke-`M`: `P.M.C`;
- adopsi personal dengan lineage ke-`L`: `P.a.L`.

Aturan `P.M.C` berlaku konsisten di semua level dan semua marriage. Tidak ada
lagi shortcut pernikahan pertama `P.C`.

Contoh nonpribadi dari synthetic seed (bukan seed default development):

| Orang | ID teknis | Level |
| --- | --- | ---: |
| Demo Family Root | `9000` | 1 |
| Demo External Spouse | `9000.0.1` | 1 |
| Demo Family Child | `9000.1.1` | 2 |
| Demo Couple Adopted Child | `9000.1.2` | 2 |
| Demo Adopted Child Before Marriage | `9000.a.2` | 2 |

Aturan level:

- `level child = level parent + 1`;
- `level spouse = level member`.

ID `1.1.0.1` dapat memiliki empat segmen, tetapi spouse tersebut tetap berada
pada level yang sama dengan member `1.1`.

NIT mengikuti aturan berbeda. Untuk child yang dibuat melalui API, backend
menghasilkan `{nit_parent}.{lineage_order}`. Dataset privat mempertahankan NIT
sumber yang dikirim dan tidak membentuk credential dari `family_tree_id`.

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
      "gender": "male",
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
  "gender": "female",
  "address": "Alamat terbaru",
  "birth_year": "1980"
}
```

Field fakta bersifat opsional per field, tetapi request harus membawa minimal
satu perubahan. `gender`, `address`, dan `birth_year` boleh `null`. Gender hanya
menerima `male`/`female` dan perubahan yang bertentangan dengan role pada
marriage terklasifikasi ditolak `422`. NIT, ID teknis, level, parent, child
order, dan status core member dilarang.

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

Tidak ada parameter root. Actor token menjadi root subtree. Contoh berikut
dipersingkat untuk memperlihatkan satu child biological dan satu adopsi
personal:

```json
{
  "message": "Silsilah berdasarkan anggota yang sedang login",
  "data": {
    "user_id": 1,
    "nit": "1",
    "family_tree_id": "1",
    "level": 1,
    "full_name": "Parent",
    "gender": "male",
    "address": null,
    "birth_year": null,
    "avatar": null,
    "avatar_url": null,
    "marriages": [
      {
        "marriage_id": 10,
        "marriage_order": 1,
        "member_role": "husband",
        "spouse_role": "wife",
        "is_role_classified": true,
        "family_head_position": "member",
        "family_head_user_id": 1,
        "spouse": {
          "user_id": 2,
          "nit": null,
          "family_tree_id": "1.0.1",
          "level": 1,
          "full_name": "Pasangan Eksternal",
          "gender": "female",
          "address": null,
          "birth_year": null,
          "avatar": null,
          "avatar_url": null
        },
        "children": [
          {
            "relation_id": 21,
            "parent_id": 1,
            "child_id": 3,
            "marriage_id": 10,
            "relationship_type": "biological",
            "lineage_order": 1,
            "child_order": 1,
            "user_id": 3,
            "nit": "1.1",
            "family_tree_id": "1.1.1",
            "level": 2,
            "full_name": "Anak Kandung",
            "gender": null,
            "address": null,
            "birth_year": null,
            "avatar": null,
            "avatar_url": null,
            "marriages": [],
            "adopted_children": []
          }
        ]
      }
    ],
    "adopted_children": [
      {
        "relation_id": 22,
        "parent_id": 1,
        "child_id": 4,
        "marriage_id": null,
        "relationship_type": "adopted",
        "lineage_order": 2,
        "child_order": null,
        "user_id": 4,
        "nit": "1.2",
        "family_tree_id": "1.a.2",
        "level": 2,
        "full_name": "Anak Adopsi Personal",
        "gender": null,
        "address": null,
        "birth_year": null,
        "avatar": null,
        "avatar_url": null,
        "marriages": [],
        "adopted_children": []
      }
    ]
  },
  "meta": {
    "authenticated_member_id": 1,
    "subtree_root_id": 1
  }
}
```

Setiap person pada tree memuat NIT dan identitas ringkas, tetapi tidak memuat
provenance lengkap. Child juga memuat metadata relation agar frontend tidak
perlu menebak konteks biological/adopted, lineage, atau marriage. Gunakan
endpoint detail member ketika provenance diperlukan.

Jika spouse belum diketahui, `spouse` bernilai `null`, tetapi object marriage
dan array `children` tetap ada. `adopted_children` selalu berupa array dan hanya
memuat adopsi tanpa marriage; child adopted yang terkait pasangan tetap berada
di `marriages[].children[]` dengan `relationship_type: adopted`.

Marriage legacy tetap mempunyai kelima field role/head. Nilainya adalah
`member_role: null`, `spouse_role: null`, `is_role_classified: false`,
`family_head_position: null`, dan `family_head_user_id: null`; frontend tidak
boleh menebak role dari orientasi row.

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
| `keyword` | Opsional, maksimum 255 karakter; mencari ID teknis, NIT kanonis/alias, atau nama. |
| `per_page` | Opsional, 1-100; default 25. |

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

Response memakai proyeksi person lengkap di `data`. Untuk member non-root,
`parent_relation` memuat `relation_id`, parent, marriage nullable,
`relationship_type`, `lineage_order`, dan `child_order`; root mempunyai
`parent_relation: null`. Target family lain menghasilkan `403`.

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
  "gender": null,
  "address": "Alamat hasil koreksi",
  "birth_year": "1975"
}
```

Endpoint ini digunakan untuk mengoreksi fakta parent, child, sibling, atau
member lain dalam connected family. Ia bukan endpoint profil foto.

Field yang diterima hanya `full_name`, `gender`, `address`, dan `birth_year`.
`gender` boleh `male`, `female`, atau `null`; nilai baru tetap harus kompatibel
dengan seluruh role marriage person yang sudah terklasifikasi. NIT, `avatar`,
serta field struktural dilarang. Perubahan menandai data sebagai `user_input`
dan `unverified`.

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

Pilih salah satu konteks berikut.

#### A. Child biological

```json
{
  "relationship_type": "biological",
  "marriage_id": 10,
  "full_name": "Nama Anak Kandung",
  "gender": null,
  "address": null,
  "birth_year": null
}
```

`marriage_id` wajib dan marriage tersebut harus dimiliki `parentId`.

#### B. Adopsi personal tanpa marriage

```json
{
  "relationship_type": "adopted",
  "full_name": "Nama Anak Adopsi",
  "gender": null,
  "address": null,
  "birth_year": null
}
```

Tanpa `marriage_id`, relasi disimpan langsung pada parent. Response tree akan
menempatkannya di `adopted_children`.

#### C. Child adopted yang terkait pasangan

```json
{
  "relationship_type": "adopted",
  "marriage_id": 10,
  "full_name": "Nama Anak Adopsi Pasangan",
  "gender": null,
  "address": null,
  "birth_year": null
}
```

Child ini muncul di `marriages[].children[]`, bukan `adopted_children`.

Aturan seluruh bentuk:

- `parentId` wajib menunjuk core member dalam connected family actor;
- `relationship_type` wajib tepat `biological` atau `adopted`;
- `full_name` wajib; `gender`, `address`, dan `birth_year` opsional/nullable;
- `gender` hanya `male`, `female`, atau `null` dan tidak memengaruhi NIT/ID;
- client dilarang mengirim NIT, `family_tree_id`, `lineage_order`,
  `child_order`, `level`, parent cache, ID actor, dan avatar;
- backend mengambil `lineage_order` berikutnya dari seluruh child langsung
  parent, bukan hanya dari satu marriage;
- backend menghasilkan NIT `{nit_parent}.{lineage_order}`;
- child yang mempunyai marriage memperoleh `child_order` berikutnya pada
  marriage dan ID `P.M.C`;
- adopsi tanpa marriage memperoleh `child_order: null` dan ID `P.a.L`.

Contoh response `201` untuk adopsi personal pertama dari parent dengan NIT dan
ID `1`:

```json
{
  "message": "Anak adopsi berhasil ditambahkan",
  "data": {
    "relation_id": 31,
    "parent_id": 1,
    "child_id": 8,
    "marriage_id": null,
    "relationship_type": "adopted",
    "lineage_order": 1,
    "child_order": null,
    "user_id": 8,
    "nit": "1.1",
    "family_tree_id": "1.a.1",
    "level": 2,
    "full_name": "Nama Anak Adopsi",
    "address": null,
    "birth_year": null,
    "avatar": null,
    "avatar_url": null,
    "source": "user_input",
    "source_page": null,
    "source_notes": null,
    "verification_status": "unverified"
  }
}
```

`child_id` dan `user_id` menunjuk record child yang sama; keduanya muncul
karena response ini meratakan metadata relation dan proyeksi person.

Tidak ada `POST /family-members` untuk membuat root. Root awal hanya berasal
dari seed/import yang berwenang.

## 5. Marriage dan pasangan

### Daftar marriage member

```http
GET /api/family-members/{memberId}/marriages
Authorization: Bearer <access_token>
Accept: application/json
```

Response `data` berupa array marriage yang melibatkan member target, baik ia
tersimpan sebagai canonical `member_id` maupun sebagai core `spouse_id`. Satu
marriage antarcabang tetap satu row; response mengorientasikan `member` sebagai
member target dan pihak lainnya sebagai `spouse`. Setiap marriage memuat
children beserta `relation_id`,
`relationship_type`, `lineage_order`, serta `child_order`.

### Membuat marriage

```http
POST /api/family-members/{memberId}/marriages
Authorization: Bearer <access_token>
Accept: application/json
Content-Type: application/json
```

`member_role` wajib pada semua create runtime. Pilih salah satu dari dua sumber
spouse berikut. Public API sengaja tidak menerima `spouse_id`: record pasangan
lama tidak boleh diambil alih hanya dengan menebak primary key. Rekonsiliasi
record lama dilakukan lewat importer atau alat admin privat.

#### A. Pasangan baru inline

```json
{
  "member_role": "husband",
  "spouse": {
    "full_name": "Nama Pasangan",
    "gender": null,
    "address": "Alamat Pasangan",
    "birth_year": "1970"
  }
}
```

#### B. Pasangan belum diketahui

```json
{
  "member_role": "wife",
  "spouse_unknown": true
}
```

Backend menghasilkan `marriage_order` berikutnya, ID teknis spouse kontekstual,
level spouse, dan `spouse_role` yang berlawanan. `member_id` tidak dikirim pada
body karena sudah berada di path. `gender: null` sah: role eksplisit tidak
berarti backend menyimpulkan gender person.

Validasi domain dijalankan secara transaksional dan melihat kedua sisi setiap
row:

- `member_role: husband` kompatibel dengan gender member `male` atau `null`;
- `member_role: wife` kompatibel dengan gender member `female` atau `null`;
- gender spouse yang diketahui harus sesuai dengan `spouse_role` hasil hitung;
- wife yang sudah mempunyai husband tidak dapat diberi husband kedua;
- husband boleh membuat marriage lain dengan wife berbeda;
- member yang masih terlibat pada marriage legacy tanpa klasifikasi harus
  dikurasi lebih dahulu, agar validasi tidak menebak peran row lama.

Input berikut ditolak:

- lebih dari satu sumber spouse;
- `member_role` hilang atau bukan `husband`/`wife`;
- `spouse_role` dari client, termasuk nilai yang sebenarnya benar;
- `spouse_id` atau ID user lain dari client;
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
    "member_role": "wife",
    "spouse_role": "husband",
    "is_role_classified": true,
    "family_head_position": "spouse",
    "family_head_user_id": 8,
    "member": {},
    "spouse": {},
    "children": [],
    "source": "user_input",
    "source_page": null,
    "verification_status": "unverified"
  }
}
```

Untuk marriage antardua core member, detail dapat dibaca dari token keluarga
kedua pihak. Orientasi `member`/`spouse` mengikuti pihak yang menjadi perspektif
request, sedangkan `marriage_id` dan daftar anak tetap berasal dari satu row
kanonis yang sama. Mutation struktural tetap memakai canonical owner agar tidak
tersedia dua jalur tulis terhadap marriage yang sama.

`family_head_position` menunjuk sisi husband pada response yang sudah
diorientasikan. `family_head_user_id` adalah ID husband bila person-nya sudah
diketahui. Nilai ini metadata saja dan tidak memberi permission tambahan.

Untuk marriage legacy yang belum diklasifikasi, empat field role/head bernilai
`null` kecuali `is_role_classified: false`. Endpoint baca tetap mengembalikan
row beserta spouse/children seperti biasa.

### Update spouse atau klasifikasi role legacy

```http
PATCH /api/marriages/{id}
Authorization: Bearer <access_token>
Accept: application/json
Content-Type: application/json
```

Kirim objek `spouse` untuk memperbarui fakta pasangan eksternal:

```json
{
  "spouse": {
    "full_name": "Nama hasil verifikasi",
    "gender": "female",
    "address": "Alamat terbaru",
    "birth_year": "1970"
  }
}
```

Object `spouse` memperbarui fakta spouse eksternal yang sudah terhubung atau
membuat spouse saat marriage sebelumnya `spouse: null`. Ketika melengkapi
spouse kosong, `spouse.full_name` wajib.

Untuk mengklasifikasikan row legacy yang kedua role-nya masih `null`, kirim
role person pada sisi canonical `member_id`:

```json
{
  "member_role": "husband"
}
```

Backend mengisi `spouse_role: wife`, memeriksa gender serta batas satu husband
per wife, lalu mengembalikan `is_role_classified: true`. Operasi ini tidak
mengubah NIT, `family_tree_id`, `marriage_order`, child order, parent-child
relation, maupun credential. Role yang telah diklasifikasikan tidak dapat
dibalik melalui endpoint publik; payload role yang sama boleh diperlakukan
idempotent sesuai implementasi backend.

`member_role` dapat dikirim bersama objek `spouse` ketika melengkapi pasangan
kosong pada row legacy. Jika spouse belum diketahui dan role wife/husband berada
di sisi spouse, `family_head_user_id` dapat tetap `null` sampai person spouse
dibuat.

`spouse_id` selalu ditolak. Spouse yang sudah terhubung tidak dapat langsung
diganti dengan orang lain.
Profil spouse yang juga merupakan core member harus diperbarui lewat endpoint
member. `spouse_role`, `member_id`, alias lama, `marriage_order`, field
family-head, dan avatar dilarang. Perubahan `spouse.gender` juga ditolak bila
bertentangan dengan role spouse yang sudah terklasifikasi.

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
    "relationship_type": "biological",
    "lineage_order": 4,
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

Endpoint PATCH ini hanya untuk relation `biological`. Marriage tujuan wajib
dimiliki parent yang sama. Backend menempatkan child pada urutan terakhir
marriage tujuan, mempertahankan NIT dan `lineage_order`, memperbarui cache
child, menjalankan repair, dan menandai relasi sebagai `unverified`. Pemindahan
lintas parent ditolak.

Relation `adopted`, baik yang terkait marriage maupun tidak, tidak dapat diubah
menjadi biological atau dipindahkan melalui CRUD biasa. Koreksi tipe relasi
adalah tindakan kurasi data dan harus melalui prosedur terkontrol berdasarkan
sumber yang terverifikasi.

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
- Halaman Sumber;
- Gender (`male`, `female`, atau kosong bila `null`).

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
| `private` | Default lokal; mengimpor payload ignored dari `private-data/`; hanya local. |
| `synthetic` | Opt-in demo/test nonpribadi tracked; hanya local/testing. |
| `none` | Tidak mengimpor data. |

Fallback konfigurasi tanpa `FAMILY_SEED_MODE` tetap `none`. Nilai `private`
menjadi default hanya melalui template environment lokal dan tetap ditolak jika
`APP_ENV` bukan `local`, sehingga deployment tidak mengimpor data otomatis.

Fresh clone lokal default memakai `private`. Sebelum melakukan seed, developer
berwenang wajib memperoleh payload terbaru melalui kanal internal tim dan
menyimpannya pada path yang disepakati:

```dotenv
FAMILY_SEED_MODE=private
FAMILY_PRIVATE_SEED_PATH=private-data/data-keseluruhan.json
```

File tersebut sengaja tidak ikut clone karena seluruh `private-data/` diabaikan
Git. Setelah payload tersedia, koneksi database dan shared password lokal sudah
diisi, jalankan:

```bash
php artisan optimize:clear
php artisan migrate --seed
php artisan storage:link
```

Seeder berhenti tanpa menulis data jika payload hilang/tidak valid atau jika
`APP_ENV` bukan `local`. Jadi kegagalan file-not-found pada fresh clone berarti
payload internal belum dipasang, bukan alasan untuk memasukkan data asli ke Git.

Synthetic seed tetap tersedia secara eksplisit untuk automated test atau demo
nonpribadi:

```dotenv
FAMILY_SEED_MODE=synthetic
```

Credential synthetic utama:

- `DEMO-ROOT-1`;
- `DEMO-CHILD-1`.

Seluruh core member synthetic mempunyai NIT dan secara teknis dapat login;
kedua nilai di atas adalah entry point yang didokumentasikan. Password semuanya
adalah nilai lokal `FAMILY_LOGIN_PASSWORD`; seeder tidak menyimpan atau
menghasilkan password/token. Sanctum token baru dibuat saat login. Mode ini
bukan sumber data kerja utama proyek. Fixture synthetic sengaja memuat husband
dengan dua wife, role eksplisit pada gender `null`, marriage legacy
unclassified, child biological, dan child adopted untuk regression test tanpa
memakai data keluarga nyata.

Payload privat wajib relatif terhadap root project, berada di `private-data/`,
maksimum 5 MB, dan diperoleh melalui jalur internal tim. Setiap perubahan skema,
relasi, importer, atau kontrak API yang memengaruhi bootstrap wajib disertai
pembaruan payload internal, example schema tracked, dokumentasi, dan regression
test. Karena payload diabaikan Git, versi terbarunya harus didistribusikan oleh
penanggung jawab data melalui kanal internal.

Mode `none` menghasilkan database tanpa identitas login. Karena root tidak dapat
dibuat melalui API, dataset harus dimasukkan melalui importer/seeder berwenang
sebelum login dapat dilakukan.

Pasangan eksternal dalam dataset tidak mendapat NIT. Jika pasangan juga anggota
inti dari cabang lain, importer menautkannya melalui `spouse_nit` ke record core
yang sudah mempunyai NIT sendiri. Satu marriage kemudian dapat dibaca dari
kedua pihak tanpa menggandakan user atau marriage.

Dataset internal saat ini mencakup enam akar NIT `1`-`6`; cabang Roisah (NIT
`1`) dibatasi sampai generasi ke-4. KH. Ibrohim Ghozali dihitung sebagai
generasi 1, sehingga batas terakhir memiliki NIT lama tiga segmen `x.y.z`.
Cakupan PDF menghasilkan 220 jalur sumber yang
disimpan sebagai 216 anggota kanonis dan 4 alias untuk jalur yang secara
eksplisit dinyatakan sebagai data yang sama. Konflik fakta tetap
`needs_review`.

PDF privat saat ini tidak dijadikan dasar untuk menebak gender atau role
marriage. Nilai yang belum mempunyai bukti kurasi tetap disimpan `null`; ini
sengaja berbeda dari seed synthetic yang memuat kombinasi role/gender untuk
regression test.

PDF tidak memberi label `biological` atau `adopted`. Payload menempatkan baris
keturunan langsung sebagai `biological` berdasarkan struktur tabel, dengan
status tetap `needs_review`. Jika ditemukan adopsi, curator wajib mengubah tipe
berdasarkan bukti sumber; importer tidak menyimpulkannya dari nama atau NIT.

Validasi lokal payload menggunakan SQLite in-memory dan tidak menyentuh database
pada `.env`:

```bash
php artisan test tests/Feature/PrivateFamilyDatasetLocalTest.php
```

### Kontrak importer schema version 3

Payload privat proyek memakai `schema_version: 3`. Schema version 2 tetap
didukung untuk dataset tanpa alias NIT atau pasangan core lintas cabang. Contoh
lengkap yang aman untuk disalin berada di
`database/seeders/examples/private-family-tree.example.json`.

```json
{
  "schema_version": 3,
  "source": "pdf_private_seed",
  "verification_status": "needs_review",
  "roots": [
    {
      "family_tree_id": "1",
      "nit": "NIT-SUMBER-ROOT",
      "full_name": "Root",
      "gender": null,
      "adopted_children": [
        {
          "relationship_type": "adopted",
          "lineage_order": 2,
          "nit": "NIT-SUMBER-ADOPSI",
          "full_name": "Anak Adopsi Personal",
          "adopted_children": [],
          "marriages": []
        }
      ],
      "marriages": [
        {
          "marriage_order": 1,
          "member_role": null,
          "spouse_role": null,
          "spouse": {
            "full_name": "Pasangan Eksternal",
            "gender": null
          },
          "children": [
            {
              "relationship_type": "biological",
              "lineage_order": 1,
              "child_order": 1,
              "nit": "NIT-SUMBER-CHILD",
              "nit_aliases": [
                {
                  "nit": "NIT-SUMBER-CHILD-ALIAS",
                  "verification_status": "verified"
                }
              ],
              "full_name": "Anak Kandung",
              "gender": null,
              "adopted_children": [],
              "marriages": []
            }
          ]
        }
      ]
    }
  ]
}
```

Aturan penting importer:

- NIT person pada payload dipertahankan sebagai NIT sumber; importer tidak
  menyalin `family_tree_id` menjadi NIT dan repair tidak mengubah NIT;
- `relationship_type` wajib pada setiap child schema version 2 maupun 3;
- `gender` opsional/nullable pada seluruh person dan hanya menerima `male` atau
  `female`; nilai yang hilang atau `null` tidak diinferensikan importer;
- `member_role` dan `spouse_role` pada marriage harus sama-sama `null` atau
  pasangan `husband`/`wife` yang saling melengkapi. Importer tidak mengisi role
  yang hilang dari gender maupun orientasi row;
- `lineage_order` harus unik dan positif untuk seluruh child langsung dari
  parent, termasuk semua marriage dan `adopted_children`;
- `child_order` harus unik dan positif di dalam satu marriage;
- `adopted_children[]` hanya menerima `relationship_type: adopted`, tanpa
  `child_order` dan tanpa marriage;
- `marriages[].children[]` dapat berisi `biological` atau `adopted`, tetapi
  selalu memerlukan `child_order`;
- descendant dapat mempunyai `marriages` dan `adopted_children` sendiri;
- schema version 3 menerima `nit_aliases[]`; setiap alias unik, tidak boleh sama
  dengan NIT kanonis mana pun, dan login alias tetap menunjuk user kanonis;
- schema version 3 menerima `marriages[].spouse_nit` untuk pasangan yang juga
  core member. `spouse_nit` dan objek `spouse` saling eksklusif, referensi boleh
  muncul lebih dahulu daripada target di payload, dan marriage internal harus
  berstatus `verified`;
- hanya root mengirim `family_tree_id`; ID spouse/descendant dan level dihitung
  backend;
- importer memvalidasi seluruh payload sebelum transaksi dan idempotent untuk
  dataset yang sama;
- schema version 1 ditolak sebelum proses tulis.

> **Schema version 1 ditolak:** format lama tidak mempunyai
> `relationship_type`, sehingga backend tidak akan menebak status relasi.
> Konversikan dataset lama ke schema version 2 atau 3 dan isi klasifikasi
> eksplisit berdasarkan sumber yang sudah dikurasi.

Walaupun importer dapat menurunkan lineage dari NIT berbentuk persis
`{nit_parent}.{urutan}`, dataset privat baru sebaiknya selalu menulis
`lineage_order` secara eksplisit agar maksud sumber tidak ambigu.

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

## Migrasi semantik dan repair graph

Migrasi `add_parent_child_relationship_semantics` bersifat fail-closed:

- menolak `family_tree_id` duplikat sebelum menambahkan unique index;
- menambahkan `relationship_type` sebagai nullable tanpa default karena skema
  lama tidak membuktikan biological/adopted;
- menambahkan `lineage_order`, mencoba memakai suffix NIT yang valid dan unik,
  lalu memberi fallback deterministic parent-wide untuk row lain;
- membuat `marriage_id` dan `child_order` nullable agar adopsi personal valid;
- menambahkan unique constraint `(parent_id, lineage_order)`;
- menandai relasi dengan tipe belum diketahui sebagai `needs_review`;
- tidak menyediakan destructive `down()` karena rollback tidak boleh membuang
  makna relasi yang sudah dikurasi.

Backfill lineage bukan klasifikasi tipe. Jangan menyimpulkan semua row legacy
sebagai biological hanya karena dahulu mempunyai `marriage_id`; child adopted
juga dapat terkait marriage.

Migrasi gender/role menambahkan kolom nullable `users.gender`,
`marriages.member_role`, dan `marriages.spouse_role`. Tidak ada backfill dari
nama maupun posisi `member_id`/`spouse_id`. Constraint unik lama pada satu sisi
spouse tidak cukup untuk aturan role-aware, sehingga invariant wife/husband
divalidasi terhadap kedua sisi dalam transaksi aplikasi.

### Prosedur aman pada database berisi data

Rollout ini forward-only. `migrate:rollback` bukan mekanisme pemulihan karena
`down()` sengaja tidak membuang kolom semantik. Jika rollout harus dibatalkan,
restore backup ke database baru/terkontrol.

1. Uji migration dan repair terlebih dahulu pada salinan staging MySQL/MariaDB
   yang representatif; SQLite test saja tidak cukup untuk DDL production.
2. Pastikan seluruh proses tulis dan endpoint mutation keluarga dihentikan,
   lalu periksa environment/koneksi `DB_*` yang aktif.
3. Buat backup database yang telah diuji restore. Jangan menyimpan backup
   keluarga di Git.
4. Tinjau SQL migrasi dan jalankan migrasi.
5. Jalankan repair dry-run. Jangan apply jika ada error.
6. Kurasi setiap `relationship_type: null` dan marriage role legacy dari
   PDF/sumber terverifikasi.
7. Ulangi dry-run sampai tidak ada structural error.
8. Review tabel old/new ID, lalu apply dengan dua flag eksplisit.
9. Jalankan dry-run kembali; hasil yang sehat tidak mempunyai perubahan
   tertunda.

```bash
php artisan migrate --pretend
php artisan migrate
php artisan family-tree:repair
php artisan family-tree:repair --apply --force
php artisan family-tree:repair
```

Query audit relasi unresolved:

```sql
SELECT id, parent_id, child_id, marriage_id, relationship_type,
       lineage_order, child_order, verification_status
FROM parent_child_relations
WHERE relationship_type IS NULL
ORDER BY parent_id, lineage_order, id;
```

Query audit role marriage unresolved:

```sql
SELECT m.marriage_id, m.member_id, member.full_name AS member_name,
       member.gender AS member_gender, m.member_role,
       m.spouse_id, spouse.full_name AS spouse_name,
       spouse.gender AS spouse_gender, m.spouse_role,
       m.verification_status
FROM marriages AS m
JOIN users AS member ON member.user_id = m.member_id
LEFT JOIN users AS spouse ON spouse.user_id = m.spouse_id
WHERE m.member_role IS NULL OR m.spouse_role IS NULL
ORDER BY m.member_id, m.marriage_order, m.marriage_id;
```

Prosedur klasifikasi per row:

1. cocokkan kedua person dan bukti sumber; jangan memakai nama sebagai gender;
2. bila gender benar-benar diketahui, perbarui person melalui endpoint profil
   diri atau family member yang sesuai; bila tidak, biarkan `null`;
3. tentukan role sisi canonical `member_id` dari bukti;
4. kirim `PATCH /api/marriages/{id}` dengan hanya
   `{"member_role":"husband"}` atau `{"member_role":"wife"}`;
5. baca ulang detail dari kedua perspektif bila kedua pihak core member;
6. pastikan `is_role_classified: true`, role saling melengkapi, dan husband
   menjadi family head metadata;
7. ulangi repair dry-run. Jangan mengubah role langsung dengan SQL kecuali
   menjalankan prosedur kurasi administratif terkontrol yang melakukan validasi
   ekuivalen.

Jika klasifikasi ditolak karena gender conflict, periksa fakta person; jangan
mengubah gender hanya agar request lolos. Jika ditolak karena wife sudah
mempunyai husband, audit seluruh marriage yang melibatkan person tersebut pada
kedua sisi dan selesaikan duplikasi/relasi sumber terlebih dahulu.

Repair dry-run tidak menulis row. Laporan perubahan memuat `user_id`, NIT,
`family_tree_id` lama/canonical, parent, marriage/order, tipe relasi,
`lineage_order`, `child_order`, dan alasan perubahan. NIT selalu read-only.

Repair memblokir apply saat menemukan unresolved/invalid relationship type,
role invalid, gender-role mismatch, wife dengan lebih dari satu husband,
lineage collision, orphan relation, mismatch parent-marriage, spouse diri
sendiri, saudara, leluhur-keturunan, inverse/duplicate marriage, ID collision,
cycle, atau source testing. Marriage legacy yang kedua role-nya `null`
dilaporkan jelas untuk kurasi dan tetap readable; repair tidak menebak role.
Apply berjalan dalam satu database transaction dan tidak mengubah NIT,
`gender`, role marriage, `relationship_type`, maupun `lineage_order`; yang
dinormalisasi hanya proyeksi seperti `family_tree_id`, `level`, cache relasi
`users`, dan `child_order` marriage yang aman.

Selama relasi legacy `relationship_type: null` masih ada, jangan menjalankan
repair apply dan jangan membuka endpoint mutation yang dapat memicu normalisasi
struktur, termasuk delete member/marriage atau pemindahan child. Selesaikan
kurasi privat lebih dahulu, pastikan dry-run bersih, baru lanjutkan apply dan
aktifkan kembali mutation.

## Test lokal dan quality check

Test menggunakan SQLite in-memory dari `phpunit.xml`, bukan database MySQL
lokal pada `.env`:

```bash
php artisan test
```

Targeted regression check untuk kontrak ini:

```bash
php artisan test tests/Feature/FamilyAdoptionApiTest.php
php artisan test tests/Feature/FamilyTreeMigrationSafetyTest.php
php artisan test tests/Feature/FamilyTreeRepairCommandTest.php
php artisan test tests/Feature/DatabaseSeederModeTest.php
php artisan test tests/Feature/MarriageRoleDomainTest.php
php artisan test tests/Feature/PersonGenderApiTest.php
```

Quality check tambahan:

```bash
vendor/bin/pint --test
php artisan route:list --path=api --except-vendor
php artisan schedule:list
```

Jangan menjalankan `migrate:fresh`, private seed, atau mutation Postman terhadap
database global/production untuk sekadar test lokal. Jika menyalakan
`php artisan serve`, hentikan proses sesudah pengujian agar port tidak tertinggal.

## Checklist client frontend

1. Login satu kali dan simpan token secara aman.
2. Ambil actor melalui `/profile`; jangan menurunkan identitas dari URL.
3. Gunakan `/family-tree` tanpa ID untuk visualisasi keturunan actor.
4. Gunakan `/family-members` untuk memilih target CRUD dalam connected family.
5. Gunakan `user_id`, `marriage_id`, dan `relation_id` hanya sebagai ID target
   dari response backend.
6. Saat membuat child, kirim `relationship_type`; kirim `marriage_id` untuk
   biological dan hanya untuk adopted yang memang terkait pasangan.
7. Jangan membentuk atau mengirim NIT, `family_tree_id`, `lineage_order`, level,
   marriage order, atau child order dari frontend.
8. Render `marriages[].children[]` dan `adopted_children[]` sebagai cabang yang
   berbeda; jangan menebak tipe relasi dari bentuk ID.
9. Gunakan `avatar_url` dan placeholder ketika nilainya `null`.
10. Jangan kirim field avatar di luar `/profile`.
11. Render `gender: null` sebagai "belum diketahui"; jangan menebaknya dari
    nama atau role.
12. Saat create marriage, kirim `member_role` dan jangan pernah mengirim
    `spouse_role` atau field family-head.
13. Gunakan `is_role_classified` untuk menampilkan status kurasi. Jangan
    menyimpulkan bahwa sisi `member_id` selalu husband.
14. Perlakukan family-head sebagai label presentasi, bukan permission atau
    identitas login.
15. Perlakukan `401` sebagai kebutuhan login ulang dan `403` sebagai
    target/izin yang tidak sesuai.
16. Hapus token client setelah logout.
