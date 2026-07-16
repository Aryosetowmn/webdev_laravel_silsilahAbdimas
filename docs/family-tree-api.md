# Kontrak API Family Tree

Dokumen ini menjelaskan kontrak family tree yang dipakai backend saat ini. Sumber relasi utama adalah tabel `marriages` dan `parent_child_relations`; kolom ID teknis pada `users` hanya hasil proyeksi untuk memudahkan frontend.

## Keamanan dan lingkungan

Login saat ini hanya memeriksa NIT dan password kompatibilitas; endpoint tersebut **belum menerbitkan token atau session**. Route tulis juga **belum dilindungi middleware autentikasi**. Karena itu API belum boleh diekspos ke internet/public network sebelum fase autentikasi dan otorisasi selesai.

Shared password sementara dibaca dari `FAMILY_LOGIN_PASSWORD`. Nilai wajib disimpan hanya di `.env` lokal atau secret manager deployment, tidak boleh ditulis di source code, dokumentasi, Postman collection, atau fixture. Jika konfigurasi kosong, endpoint login mengembalikan `503`. Postman harus mengambil `login_password` dari environment lokal bertipe secret.

Request `POST`, `PATCH`, `PUT`, dan `DELETE` di dokumentasi maupun koleksi Postman adalah operasi CRUD nyata, bukan template: semuanya menulis ke database yang terhubung oleh aplikasi pada `base_url`. Gunakan hanya pada local/private staging yang benar, buat backup sebelum koreksi struktural, dan periksa kembali target ID sebelum menjalankan delete atau pemindahan relasi.

## Identitas yang tidak boleh tertukar

| Field | Fungsi |
| --- | --- |
| `user_id` | Primary key internal database. Tidak menentukan level, pasangan, atau urutan anak. |
| `legacy_family_tree_id` / `nit` | NIT lama dari PDF dan identitas login. Nilai ini dipertahankan walaupun format ID teknis berubah. |
| `family_tree_id` | ID teknis untuk menampilkan posisi seseorang dalam tree. Nilainya dibentuk dari relasi eksplisit. |
| `level` | Level generasi yang disimpan dan dikirim sebagai angka eksplisit. Jangan dihitung dengan `split('.')`. |

Endpoint tree membedakan kedua identifier secara tegas:

- `GET /api/family-tree/{identifier}` mencari **`family_tree_id` teknis**.
- `GET /api/users/tree/{identifier}` adalah alias kompatibilitas yang mencari **NIT** (`legacy_family_tree_id`).
- `POST /api/users/login` selalu menganggap `nit` sebagai identitas login. Field lama `family_tree_id` masih diterima dalam payload login, tetapi untuk endpoint ini nilainya tetap ditafsirkan sebagai **NIT**, bukan ID teknis.

Jangan memakai NIT untuk membentuk relasi baru dan jangan mengubah NIT ketika `family_tree_id` diperbaiki.

## Sumber relasi

Relasi yang menjadi sumber kebenaran adalah:

1. `users`: data orang, termasuk anggota inti dan orang yang hanya berperan sebagai pasangan.
2. `marriages`: satu baris per pernikahan, dengan `member_id`, `spouse_id`, dan `marriage_order`.
3. `parent_child_relations`: menghubungkan `parent_id` dan `child_id` melalui `marriage_id`, serta menyimpan `child_order`.

Kolom kompatibilitas `users.parent_id`, `users.parent_marriage_id`, dan `users.child_order` tetap disinkronkan, tetapi bukan sumber relasi utama. Anak harus selalu dibaca dari `parent_child_relations` berdasarkan `marriage_id`.

Konsekuensinya, bentuk response adalah:

```text
person
+-- marriages[]
    +-- spouse
    +-- children[]
        +-- marriages[]
```

Tidak ada lagi array `spouse` dan `children` yang sejajar pada person karena bentuk tersebut tidak bisa menjelaskan anak berasal dari pernikahan yang mana.

## Aturan ID teknis dan level

Untuk anggota dengan ID `P`:

- pasangan pada pernikahan ke-`M`: `P.0.M`;
- anak ke-`C` dari root level 1 pada pernikahan pertama: `P.C`;
- anak ke-`C` dari pernikahan ke-`M` pada anggota selain kasus root di atas: `P.M.C`.

Contoh:

| Orang | ID teknis | Level |
| --- | --- | --- |
| Fixture Root | `1` | 1 |
| Fixture Root Spouse, pasangan pertama Fixture Root | `1.0.1` | 1 |
| Fixture First Child, anak pertama Fixture Root | `1.1` | 2 |
| Fixture Child Spouse, pasangan pertama Fixture First Child | `1.1.0.1` | 2 |
| Anak pertama Fixture First Child dari pernikahan pertama | `1.1.1.1` | 3 |
| Pasangan kedua Fixture First Child | `1.1.0.2` | 2 |
| Anak pertama Fixture First Child dari pernikahan kedua | `1.1.2.1` | 3 |

Aturan level selalu:

- level anak = level parent + 1;
- level pasangan = level member yang menikahinya.

Karena itu `1.1.0.1` tetap level 2 walaupun mempunyai empat segmen.

## Response tree

Tree dikirim langsung sebagai objek person tanpa wrapper `data`. Setiap child kembali memakai bentuk person yang sama secara rekursif. `child_order` hanya muncul ketika person tersebut diproyeksikan sebagai anak suatu pernikahan.

Proyeksi tree berisi `user_id`, `family_tree_id`, `level`, `full_name`, `address`, `birth_year`, dan `marriages`; proyeksi child juga berisi `child_order`. NIT dan metadata verifikasi tidak dicampurkan ke proyeksi tree. Jika pasangan memang tidak diketahui, nilai `spouse` adalah `null`, tetapi objek marriage dan array anaknya tetap ada.

Contoh satu pasangan:

```json
{
  "user_id": 1,
  "family_tree_id": "1",
  "level": 1,
  "full_name": "Fixture Root",
  "address": null,
  "birth_year": null,
  "marriages": [
    {
      "marriage_id": 10,
      "marriage_order": 1,
      "spouse": {
        "user_id": 2,
        "family_tree_id": "1.0.1",
        "level": 1,
        "full_name": "Fixture Root Spouse",
        "address": null,
        "birth_year": null
      },
      "children": [
        {
          "user_id": 3,
          "family_tree_id": "1.1",
          "level": 2,
          "child_order": 1,
          "full_name": "Fixture First Child",
          "address": null,
          "birth_year": null,
          "marriages": []
        }
      ]
    }
  ]
}
```

Contoh bagian penting ketika seorang member memiliki dua pasangan:

```json
{
  "family_tree_id": "1.1",
  "level": 2,
  "full_name": "Fixture First Child",
  "marriages": [
    {
      "marriage_id": 21,
      "marriage_order": 1,
      "spouse": {
        "family_tree_id": "1.1.0.1",
        "level": 2,
        "full_name": "Pasangan Pertama"
      },
      "children": [
        {
          "family_tree_id": "1.1.1.1",
          "level": 3,
          "child_order": 1,
          "marriages": []
        }
      ]
    },
    {
      "marriage_id": 22,
      "marriage_order": 2,
      "spouse": {
        "family_tree_id": "1.1.0.2",
        "level": 2,
        "full_name": "Pasangan Kedua"
      },
      "children": [
        {
          "family_tree_id": "1.1.2.1",
          "level": 3,
          "child_order": 1,
          "marriages": []
        }
      ]
    }
  ]
}
```

Nilai `spouse.family_tree_id` pada response adalah ID kontekstual terhadap member dan `marriage_order`. Frontend tidak perlu menurunkannya sendiri.

## Endpoint canonical

Semua path berikut menggunakan prefix `/api`. Gunakan endpoint canonical ini untuk frontend atau integrasi baru.

### Anggota keluarga

| Method | Path | Keterangan |
| --- | --- | --- |
| `GET` | `/family-members` | Daftar anggota inti dengan filter `keyword` dan pagination `per_page`. |
| `POST` | `/family-members` | Membuat root keluarga baru. |
| `GET` | `/family-members/{id}` | Detail profil beserta NIT dan provenance. |
| `PATCH` | `/family-members/{id}` | Memperbarui fakta profil; tidak boleh mengubah field struktural. |
| `DELETE` | `/family-members/{id}?confirm=true` | Menghapus anggota yang sudah tidak mempunyai relasi. |
| `POST` | `/family-members/{parent_id}/children` | Membuat anak pada pernikahan milik parent. |
| `GET` | `/family-members/{id}/marriages` | Daftar pernikahan dan anak milik anggota. |

Daftar anggota:

```http
GET /api/family-members?keyword=Fixture%20Root&per_page=25
```

Response `200` memakai wrapper `data` dan metadata pagination:

```json
{
  "message": "Daftar anggota keluarga",
  "data": [],
  "meta": {
    "current_page": 1,
    "per_page": 25,
    "last_page": 1,
    "total": 0
  }
}
```

Membuat root:

```http
POST /api/family-members
Content-Type: application/json
```

```json
{
  "family_tree_id": "7",
  "nit": "NIT-ROOT-7",
  "full_name": "Nama Root",
  "address": null,
  "birth_year": null
}
```

`family_tree_id` root wajib berupa satu bilangan sederhana seperti `7`, bukan ID turunan seperti `1.1` atau ID pasangan seperti `1.0.1`. NIT dan ID teknis wajib dikirim terpisah. Backend menghasilkan `user_id`, menetapkan `level: 1`, `source: user_input`, dan `verification_status: unverified`. Success menghasilkan `201`; ID/NIT duplikat atau format root tidak valid menghasilkan `422`.

Update profil menerima `nit`, `full_name`, `address`, `birth_year`, dan avatar. Field `family_tree_id`, `level`, `parent_id`, `parent_marriage_id`, `child_order`, dan `is_family_member` dilarang karena merupakan struktur graph.

```http
PATCH /api/family-members/123
Content-Type: application/json
```

```json
{
  "full_name": "Nama Sesuai Hasil Pemeriksaan",
  "address": "Alamat terbaru",
  "birth_year": null
}
```

Perubahan fakta menghasilkan `200` dan otomatis menandai `source: user_input` serta `verification_status: unverified`. ID tidak ditemukan menghasilkan `404`; payload tidak valid menghasilkan `422`.

Delete harus menyertakan konfirmasi eksplisit:

```http
DELETE /api/family-members/123?confirm=true
```

Success menghasilkan `200`. Backend menghasilkan ulang ID teknis/level cabang terdampak. Anggota yang masih mempunyai pernikahan, keturunan, atau masih dipakai sebagai pasangan tidak dihapus dan menghasilkan `409`. Tanpa `confirm=true` menghasilkan `422`.

### Pernikahan

| Method | Path | Keterangan |
| --- | --- | --- |
| `POST` | `/marriages` | Membuat pernikahan baru. |
| `GET` | `/marriages/{id}` | Detail satu pernikahan, pasangan, dan anaknya. |
| `PATCH` | `/marriages/{id}` | Melengkapi pasangan yang belum diketahui atau memperbarui profil pasangan eksternal. |
| `DELETE` | `/marriages/{id}` | Menghapus pernikahan yang tidak mempunyai anak. |

Backend menentukan `marriage_order` secara atomik. Client tidak mengirim `marriage_order` saat membuat pernikahan.

Membuat pasangan baru sekaligus:

```json
{
  "member_id": 3,
  "spouse": {
    "full_name": "Fixture Child Spouse",
    "address": null,
    "birth_year": null
  }
}
```

Memakai calon pasangan eksternal yang sudah tersimpan:

```json
{
  "member_id": 3,
  "spouse_id": 99
}
```

Pasangan tidak diketahui:

```json
{
  "member_id": 3,
  "spouse_unknown": true
}
```

Gunakan tepat satu sumber pasangan: objek `spouse`, `spouse_id`, atau `spouse_unknown`. Backend menghasilkan `marriage_id`, `marriage_order`, ID teknis pasangan, dan level pasangan. Create menghasilkan `201`; pasangan diri sendiri, anggota inti, saudara, leluhur/keturunan, spouse yang sudah dipakai, atau marriage duplikat menghasilkan `422`.

`PATCH /marriages/{id}` menerima tepat satu dari `spouse_id` atau objek `spouse`. Objek `spouse` memperbarui profil pasangan eksternal yang sudah ada, atau melengkapi marriage yang sebelumnya mempunyai `spouse: null`. Jika pasangan sudah terhubung, endpoint umum tidak boleh menggantinya dengan user lain; hapus marriage kosong atau gunakan proses kurasi relasi. `member_id` dan `marriage_order` dilarang pada update. Success menghasilkan `200`; request yang mencoba mengganti pasangan terhubung atau memakai pasangan yang tidak eligible menghasilkan `422`.

Delete pernikahan kosong menghasilkan `200`. Pernikahan yang masih direferensikan anak tidak dihapus dan menghasilkan `409`.

### Anak dan relasi parent-child

| Method | Path | Keterangan |
| --- | --- | --- |
| `POST` | `/family-members/{parent_id}/children` | Membuat data anak dan relasi eksplisitnya. |
| `GET` | `/parent-child-relations/{id}` | Melihat satu relasi beserta profil child. |
| `PATCH` | `/parent-child-relations/{id}` | Memindahkan child ke marriage lain milik parent yang sama. |

Tambah anak:

```http
POST /api/family-members/3/children
Content-Type: application/json
```

```json
{
  "marriage_id": 21,
  "nit": "NIT-ANAK-DARI-SUMBER",
  "full_name": "Anak Pertama",
  "address": null,
  "birth_year": null
}
```

`parent_id` berasal dari path. Selalu kirim `marriage_id` agar asal pernikahan eksplisit. Backend menghasilkan record relasi, `user_id`, `child_order`, `family_tree_id`, dan `level`; response create berisi profil child. Ambil `relation_id` dari daftar/detail marriage setelah child dibuat. Urutan anak dimulai dari 1 **di dalam masing-masing pernikahan**. Create menghasilkan `201`; marriage yang bukan milik parent atau payload tidak valid menghasilkan `422`.

Detail relasi menghasilkan bentuk berikut:

```json
{
  "data": {
    "relation_id": 31,
    "parent_id": 3,
    "child_id": 4,
    "marriage_id": 21,
    "child_order": 1,
    "child": {
      "user_id": 4,
      "family_tree_id": "1.1.1.1",
      "nit": "NIT-ANAK-DARI-SUMBER",
      "level": 3,
      "full_name": "Anak Pertama",
      "address": null,
      "birth_year": null,
      "avatar": null,
      "source": "user_input",
      "source_page": null,
      "source_notes": null,
      "verification_status": "unverified"
    }
  }
}
```

Koreksi asal pernikahan hanya menerima `marriage_id`:

```http
PATCH /api/parent-child-relations/31
Content-Type: application/json
```

```json
{
  "marriage_id": 22
}
```

Target marriage wajib dimiliki parent yang sama. Backend menormalkan ulang `child_order`, ID teknis, level, serta cache relasi dalam satu transaction. Request idempotent ke marriage yang sama menghasilkan `200`; marriage dari parent lain atau graph yang tidak dapat dinormalisasi menghasilkan `422`; relasi tidak ditemukan menghasilkan `404`.

### Tree, pencarian, login, dan export

| Method | Path | Keterangan |
| --- | --- | --- |
| `GET` | `/family-tree/{family_tree_id}` | Tree rekursif berdasarkan ID teknis. |
| `GET` | `/search?keyword=...` | Mencari ID teknis, NIT, atau nama; hasil berupa tree. |
| `GET` | `/family/count/{identifier}` | Menghitung root dan keturunannya dari relasi eksplisit. |
| `POST` | `/users/login` | Login kompatibilitas berdasarkan NIT dan `FAMILY_LOGIN_PASSWORD`; belum membuat token/session. |
| `GET` | `/export-users` | Mengunduh data anggota beserta provenance sebagai Excel. |

`GET /family/count/{identifier}` mencoba ID teknis dan NIT. Jika nilainya cocok dengan dua user berbeda, gunakan endpoint tree teknis atau endpoint kompatibilitas NIT secara tegas.

### 90 - Kompatibilitas lama

Endpoint berikut tetap tersedia untuk client lama, tetapi integrasi baru harus memakai endpoint canonical:

| Method | Path lama | Gunakan |
| --- | --- | --- |
| `GET` | `/users` | `GET /family-members` |
| `POST` | `/users` | `POST /family-members` |
| `POST` | `/users/no-tree` | Buat calon pasangan eksternal sebelum `POST /marriages` dengan `spouse_id`. |
| `GET` | `/user/{id}` | `GET /family-members/{id}` |
| `POST` | `/user/update/{id}` | `PATCH /family-members/{id}` |
| `POST` | `/users/add-child` | `POST /family-members/{parent_id}/children` |
| `GET` | `/users/{id}/marriages` | `GET /family-members/{id}/marriages` |
| `POST` | `/spouse` | `POST /marriages` |
| `GET` | `/users/tree/{nit}` | Tree berdasarkan NIT untuk client lama. |
| `GET` | `/user/find?keyword=...` | `GET /family-members?keyword=...` atau `/search`. |
| `PUT` | `/family/update-profile` | `PATCH /family-members/{id}` jika otorisasi credential lama tidak dibutuhkan. |
| `PUT` | `/family/update-children` | `PATCH /family-members/{id}` per child atau koreksi relasinya. |

Alias payload `legacy_family_tree_id`, `person_user_id`, `primary_child_id`, `spouse_user_id`, dan `related_user_id` hanya untuk kompatibilitas. Payload canonical memakai `nit`, `member_id`, dan `spouse_id`.

## Workflow operasional

### Satu pasangan

1. `POST /family-members` dan simpan `data.user_id` sebagai `member_id`.
2. `POST /marriages` dengan objek `spouse`; simpan `data.marriage_id`.
3. `POST /family-members/{member_id}/children` dengan `marriage_id` tersebut.
4. `GET /family-tree/{family_tree_id}` dan pastikan anak berada pada `marriages[0].children`.

### Beberapa pasangan

1. Buat marriage pertama dan simpan `marriage_id_1`.
2. Tambahkan anak ke `marriage_id_1`.
3. Buat marriage kedua dan simpan `marriage_id_2`.
4. Tambahkan anak ke `marriage_id_2`.
5. Ambil tree. Anak pertama di masing-masing marriage sama-sama dapat mempunyai `child_order: 1`, tetapi ID teknisnya memakai nomor marriage berbeda.

### Koreksi anak yang masuk ke pasangan keliru

1. `GET /family-members/{parent_id}/marriages` untuk memastikan marriage tujuan.
2. Ambil `relation_id` dari data marriage/child atau `GET /parent-child-relations/{id}`.
3. `PATCH /parent-child-relations/{relation_id}` dengan `marriage_id` yang benar.
4. Ambil ulang tree dan periksa cabang asal maupun tujuan.
5. Jangan mengubah `family_tree_id`, `level`, atau `child_order` secara manual; backend menghitung ulang semuanya.

## Migrasi dan repair data

Sebelum menjalankan perubahan pada database yang berisi data asli, buat backup database. Alur yang dianjurkan:

```bash
php artisan migrate --pretend
php artisan migrate
php artisan family-tree:repair
```

Migration menambahkan skema marriage/relasi eksplisit, kolom provenance, dan melakukan backfill relasi lama yang dapat dipetakan. Tabel lama `spouses` sengaja tidak dikonversi otomatis karena isinya tidak cukup terpercaya untuk menentukan pasangan. Anak legacy yang mempunyai `parent_id` tetapi tidak mempunyai konteks pernikahan ditempatkan pada marriage khusus dengan `spouse: null`, `source: legacy_unresolved`, dan `verification_status: needs_review`; dengan begitu anak tetap terlihat tanpa backend mengarang identitas pasangan atau asal pernikahannya.

Backfill NIT dari `family_tree_id` hanya berjalan pada jalur upgrade legacy yang marriage table-nya masih kosong. Jika marriage sudah ada, nilai ID dapat merupakan ID teknis baru dan NIT dibiarkan `null` agar kedua format tidak kembali tercampur. Setelah staging selesai, database menegakkan `marriage_id` dan `child_order` sebagai `NOT NULL`, `child_order > 0`, dan melarang penghapusan marriage yang masih direferensikan anak.

`family-tree:repair` tanpa opsi adalah **dry-run**. Perintah ini memeriksa antara lain orphan relation, parent yang tidak cocok dengan marriage, pasangan diri sendiri, saudara, leluhur-keturunan, pasangan inverse/duplikat, marriage internal yang belum diverifikasi kurator, source testing, collision, cycle, dan urutan anak; dry-run tidak menulis database.

Hanya setelah laporan tidak mempunyai `errors` dan perubahan telah ditinjau, terapkan repair:

```bash
php artisan family-tree:repair --apply --force
php artisan family-tree:repair
```

Kedua opsi `--apply --force` wajib untuk menulis. Apply berjalan dalam satu transaction dan akan:

- menormalkan `child_order` per pernikahan;
- membangun ulang `family_tree_id` dan `level` dari graph eksplisit;
- menyinkronkan cache kompatibilitas pada `users`.

Repair **tidak** membenarkan fakta keluarga yang keliru. Relasi salah harus dikoreksi berdasarkan sumber terlebih dahulu, baru repair dijalankan. Jangan memasukkan data testing ke graph produksi dan jangan memakai seeder destruktif terhadap database berisi silsilah asli.

## Sumber dan status verifikasi

Data yang berasal dari PDF harus menyimpan provenance melalui field seperti `source`, `source_page`, dan `source_notes` bila tersedia. `verification_status` dipakai untuk membedakan sedikitnya:

- `verified`: sumber konsisten dan relasi sudah diperiksa;
- `unverified`: data baru/belum diperiksa;
- `needs_review`: ada konflik antarbagian sumber atau fakta belum dapat dipastikan.

Jika tabel ringkasan PDF dan halaman detail memberikan tahun lahir yang berbeda, jangan menganggap salah satunya pasti benar tanpa keputusan kurator. Simpan rujukan kedua halaman pada provenance dan set:

```json
{
  "source": "pdf",
  "verification_status": "needs_review"
}
```

Aturan yang sama berlaku untuk perbedaan nama, pasangan, atau urutan anak. Data testing harus ditandai sebagai testing dan tidak boleh ikut dalam response cabang produksi.

Endpoint detail/profile mengirim metadata provenance tersebut. Jika `full_name`, `address`, atau `birth_year` diubah lewat API, backend mengganti `source` menjadi `user_input` dan status menjadi `unverified`, sambil mempertahankan halaman/catatan sumber lama untuk kebutuhan audit.
