# WooCommerce Manual Payment Confirmation

Plugin ini menambahkan fitur bagi pelanggan untuk melakukan konfirmasi pembayaran secara manual setelah melakukan transfer bank (BACS). Dirancang dengan fokus pada keamanan data dan kemudahan pengelolaan bagi admin toko.

## Fitur Utama

- **Penyimpanan Terproteksi**: Gambar bukti transfer disimpan dalam folder khusus yang dilindungi oleh `.htaccess` sehingga tidak bisa diakses langsung via URL publik.
- **Multisite Support**: Mendukung instalasi WordPress Multisite (tabel database unik per situs).
- **Dashboard Admin**: Menu khusus di bawah WooCommerce untuk melihat semua riwayat konfirmasi.
- **Integrasi Detail Pesanan**: Data konfirmasi tampil langsung di halaman detail pesanan admin (di bawah alamat billing) dan di sidebar.
- **Notifikasi Email**: Admin menerima email pemberitahuan setiap kali ada konfirmasi baru.
- **Tombol Otomatis**: Tombol konfirmasi muncul di halaman *Thank You* dan *Detail Pesanan* pelanggan.

## Instalasi

1. Unggah folder plugin `wc-manual-payment` ke direktori `/wp-content/plugins/`.
2. Aktifkan plugin melalui menu **Plugins** di WordPress.
3. Buat sebuah halaman baru (misal: "Konfirmasi Pembayaran") dan masukkan shortcode:
   `[wc_payment_form]`
4. Pergi ke **WooCommerce > Settings > Konfirmasi**.
5. Pilih halaman yang baru saja Anda buat pada opsi **Halaman Form**.
6. Simpan perubahan.

## Penggunaan

- **Pelanggan**: Setelah checkout, pelanggan akan melihat tombol konfirmasi. Mereka mengisi detail rekening, nominal, dan mengunggah foto bukti transfer.
- **Admin**: Buka **WooCommerce > Konfirmasi Pembayaran** untuk melihat rekap, atau cek langsung di dalam detail pesanan terkait untuk memproses verifikasi.

## Keamanan Data

File bukti transfer hanya dapat dibuka oleh:
1. Administrator toko.
2. Pelanggan yang memiliki pesanan tersebut (setelah login).

Akses langsung ke file fisik akan diblokir dengan status `403 Forbidden`.

## Lisensi
GPLv2 atau yang lebih baru.