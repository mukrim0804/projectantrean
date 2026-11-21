# Karta & Co. Barbershop — Sistem Booking Antrean Anti-Double-Booking (Laravel 13)

Aplikasi **Sistem Booking Antrean Barbershop** berbasis **Laravel 13** yang dirancang sebagai live demo portofolio interaktif untuk membuktikan kemampuan **menjaga konsistensi jadwal dan mencegah *double booking* (race condition)** bukan hanya melalui penonaktifan tombol di sisi tampilan (*frontend*), melainkan **dikunci hingga level backend dan database engine** melalui **Composite Unique Index**.

Mengusung tema **Heritage Grooming Ledger & Enamel Station Board** (Hunter Green `#1B3B2B`, Parchment Cream `#FAF7F2`, Antique Brass `#B45309`, Maroon `#991B1B`, tipografi `Fraunces` + `DM Sans` + `IBM Plex Mono`) yang konsisten di **Desktop maupun Mobile**.

---

## Prinsip Demo Portofolio (Zero-Auth Sandbox)

1. **Akses Instan Tanpa Login (`Zero-Auth Sandbox`)**:
   - Pengunjung/HR otomatis mendapatkan *guest sandbox token* terisolasi via Laravel Session (misal `SBX-7K2M9A`) tanpa perlu registrasi atau login.
2. **Pre-Seeded Data + Reset Demo 1 Klik**:
   - Saat halaman pertama kali dibuka, `BookingSandboxService` otomatis mengisi **3 kapster** (`CHAIR 01 Andi Pratama`, `CHAIR 02 Budi Santoso`, `CHAIR 03 Rama Wijaya`), **4 layanan**, dan jadwal awal realistis sambil menjaga slot **Andi · 14:00 tetap kosong (Tersedia)** agar skenario uji 40 detik langsung siap dijalankan.
   - Tombol **Reset Demo** mengembalikan seluruh jadwal ke kondisi awal dalam 1 klik.
3. **Bukti Teknis Eksplisit (Mini API Inspector + System Log)**:
   - **Stempel Status HTTP (Mini API Response Inspector)** tepat di bawah form booking mencetak kode status server nyata layaknya stempel tinta: **`201 CREATED`** (hijau) vs **`409 CONFLICT`** (merah) lengkap dengan latensi (`ms`), `SQLSTATE 23000`, nama indeks unik database, serta payload JSON mentah.
   - **System Log / Proof Indicator** di sudut layar merekam jejak eksekusi backend secara *real-time*.

---

## Skema Database & Composite Unique Index (Anti-Double-Booking)

Sistem menggunakan 3 entitas relasional utama (`barbers`, `services`, dan `bookings`) dengan relasi *many-to-one* dari `bookings` ke `barbers` dan `services`:

| Tabel | Kolom Utama | Peran |
| :--- | :--- | :--- |
| `barbers` | `id`, `sandbox_token`, `chair_code`, `name`, `specialty` | Daftar kapster beserta nomor kursi & keahlian |
| `services` | `id`, `sandbox_token`, `name`, `duration_mins`, `price` | Jenis layanan potong/perawatan, durasi (menit), & tarif |
| `bookings` | `id`, `sandbox_token`, `booking_code`, `barber_id`, `service_id`, `customer_name`, `booking_date`, `time_slot`, `status` | Transaksi reservasi aktif dengan kunci unik jadwal |

### Potongan Skema Composite Unique Index (Laravel Migration)

```php
Schema::create('bookings', function (Blueprint $table): void {
    $table->id();
    $table->string('sandbox_token', 40)->index();
    $table->string('booking_code', 20);
    $table->foreignId('barber_id')->constrained('barbers')->cascadeOnDelete();
    $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
    $table->string('customer_name', 80);
    $table->date('booking_date');
    $table->string('time_slot', 5);
    $table->string('status', 20)->default('confirmed');
    $table->timestamps();

    // Composite Unique Index: menolak entri ganda pada (kapster, tanggal, jam)
    // meskipun 2 request paralel masuk di milidetik yang sama.
    $table->unique(
        ['barber_id', 'booking_date', 'time_slot'],
        'bookings_barber_date_slot_unique'
    );
});
```

### Penanganan Error Terstruktur (`SQLSTATE 23000` → `HTTP 409 Conflict`)

Pada `App\Services\BookingService::createBooking()`, sistem melakukan `INSERT` langsung di dalam `DB::transaction()` dan menangkap `UniqueConstraintViolationException` / `QueryException` (`SQLSTATE 23000`) untuk mengembalikan respons JSON **`HTTP 409 Conflict`** yang terstruktur (bukan error 500 mentah):

```json
{
  "success": false,
  "http_status": 409,
  "status_label": "CONFLICT · SLOT SUDAH TERISI",
  "error_code": "SLOT_ALREADY_BOOKED",
  "conflict_source": "DB_COMPOSITE_UNIQUE_INDEX",
  "constraint_name": "bookings_barber_date_slot_unique",
  "sqlstate": "23000",
  "message": "Bentrok jadwal ditolak database! Slot Andi Pratama pada 2026-11-22 jam 14:00 sudah terisi oleh Guest HR (BRB-8X2K)."
}
```

---

## Skenario Uji Cepat HR (40 Detik)

1. Buka halaman utama `/` — tanpa login, papan kursi kapster dan nama pelanggan **`Guest HR`** (auto-fill) langsung siap.
2. Pilih kapster **Andi Pratama (`CHAIR 01`)**, klik slot jam **`14:00`** yang berstatus **Tersedia**, lalu klik **Konfirmasi Booking**.
3. Status slot **`14:00`** langsung berubah menjadi **TERISI (`Guest HR`)** dan inspektor API mencetak stempel tinta **`201 CREATED`**.
4. Klik tombol **Simulasi Double Booking pada 14:00** (atau klik pada slot kosong mana pun untuk menembakkan 2 request `POST` paralel sekaligus lewat `Promise.all`) dan amati stempel **`409 CONFLICT`** beserta alasan penolakan `bookings_barber_date_slot_unique` dari database.
5. *(Opsional)* Uji validasi jam lewat lewat tombol **Uji Validasi Jam Lewat (`HTTP 422`)**, lihat **Matriks 3 Kursi**, atau klik **Reset Demo**.

---

## Proteksi Anti-Spam Sandbox Publik

Untuk menjaga keamanan database saat dipasang pada hosting publik:
- **Named Rate Limiters** (`throttle:booking-create`, `throttle:booking-reset`, `throttle:booking-state`, `throttle:booking-api-write`) dengan respons JSON `HTTP 429`.
- **Reset Cooldown Guard** (jeda minimal antar klik Reset Demo pada sandbox yang sama).
- **IP Sandbox Cap** (membatasi jumlah sandbox baru per IP agar *cookie-less bot* Python/cURL tidak membanjiri tabel).
- **Cross-Sandbox IDOR Guard** (validasi kepemilikan `barber_id` & `service_id` terhadap `sandbox_token` aktif).
- **Opportunistic TTL Pruning** + Artisan command `php artisan booking:prune-sandboxes`.

---

## Cara Menjalankan Lokal

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve --port=8003
```

Buka di browser: `http://127.0.0.1:8003`

## Menjalankan Automated Tests

```bash
php artisan test
```
