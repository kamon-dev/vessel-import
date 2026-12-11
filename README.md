# VessTrack Import — Vessel & Material Schedule Management (Laravel)

Aplikasi web berbasis **Laravel** untuk mengelola jadwal *vessel import* material / part number dari proses awal hingga monitoring real-time:

1. **Draft / Booking Shipment Container & Vessel** — Rencana awal kapal, carrier, tipe & jumlah kontainer (`20GP`, `40GP`, `40HC`, `40RF`, `LCL`), port asal (POL) & tujuan (POD), dan perkiraan ETD.
2. **Konfirmasi Booking, Cut-Off, Free Storage & Auto-Route (ETD–ETA)** — Input nomor booking kontainer, nomor kontainer, B/L, tanggal **Doc & CY Cut-Off**, periode **Free Storage Warehouse (Start–End)**, serta **Auto-Route Generator** yang otomatis menentukan jalur pelayaran (Direct atau transshipment via hub seperti Singapore/Port Klang) dan menghitung ETD & ETA dari port awal hingga port akhir.
3. **Konfirmasi Part List Shipment** — Master data Part Number/Material (HS Code, supplier, satuan, berat) serta penyusunan & konfirmasi manifest part list per shipment lengkap dengan PO, Invoice, Qty, Kemasan, Berat, dan CBM.
4. **Update Status Shipment (Manual & Auto-Update)** — Update status manual maupun otomatis (`Part Confirmed → Departed (ATD) → In Transit → Transshipment → Arrived POD`) via Laravel Scheduler (`php artisan shipments:sync-status` tiap 15 menit) atau tombol **Auto-Sync Status**.
5. **Log Histori Perjalanan Shipment** — Seluruh perubahan draft, konfirmasi booking, part list, revisi jadwal ETD/ATD/ETA/ATA, update leg transit, dan deteksi delay tercatat permanen di `shipment_logs`.
6. **Notifikasi & Alert Ketidaksesuaian Jadwal** — Deteksi otomatis **ETD Delay**, **ETA/Revised ETA Delay**, **Transshipment Delay**, **Cut-Off Mendekat/Terlewat**, dan **Free Storage Hampir Habis / Expired** lengkap dengan Acknowledge & Resolve.
7. **Display Monitoring Vessel (`/monitoring`)** — Mode layar monitoring / Control Tower (TV Display) beresolusi tinggi dengan auto-refresh 30 detik, **Peta Jalur Pelayaran SVG Asia–Indonesia interaktif**, **Live Vessel Schedule Board**, **Inspeksi Vessel Terpilih**, dan **Running Alert Ticker**.

## Persyaratan Sistem

- PHP 8.3+ (ekstensi `pdo_sqlite` / `pdo_mysql`, `mbstring`, `openssl`, `curl`, `xml`, `zip`)
- Composer 2+

## Cara Menjalankan di Komputer Lokal

```bash
git clone https://github.com/kamon-dev/vessel-import.git
cd vessel-import

composer install
cp .env.example .env
php artisan key:generate
```

Secara default aplikasi sudah siap menggunakan SQLite (atau ubah konfigurasi `DB_*` di `.env` untuk MySQL/PostgreSQL):

```bash
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

> Catatan: `php artisan migrate --seed` hanya mengisi **Master Data** (Port, Vessel, Route Template, dan Part Number). Seluruh tabel operasional shipment dimulai dalam kondisi **kosong (0 data dummy)** agar siap untuk produksi/deploy.

Buka di browser:
- **Dashboard & Operasional**: `http://localhost:8000`
- **Display Monitoring Vessel (TV Mode)**: `http://localhost:8000/monitoring`

## Menjalankan Auto-Update Status & Alert Scheduler

Untuk menjalankan pembaruan status otomatis dan pemindaian delay secara berkala:

```bash
# Jalankan manual sekali
php artisan shipments:sync-status

# Atau jalankan Laravel Scheduler (tiap 15 menit)
php artisan schedule:work
```

## Menjalankan Automated Tests

```bash
php artisan test
```
