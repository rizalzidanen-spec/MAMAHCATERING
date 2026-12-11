MAMAH CATERING - FRONTEND (HTML, CSS, JS terpisah)
=====================================================

ISI FOLDER
----------
- index.html   -> halaman utama website
- style.css    -> semua styling (tema oranye khas MAMAH CATERING)
- script.js    -> logika Keranjang Pemesanan & form login
- login.html   -> tampilan halaman Login Admin (baru frontend, belum
                  terhubung ke database/backend)

NAVBAR
------
Beranda | Kategori Produk | Promo | Tentang Kami | Keranjang Pemesanan
+ tombol "Login Admin" di kanan navbar.

KATEGORI PRODUK
----------------
Makanan Berat, Makanan Ringan, Snack, Makanan Manis, Minuman
(masing-masing 4 menu contoh, siap ditambah/diedit).

KERANJANG PEMESANAN
--------------------
- Klik ikon keranjang di tiap produk -> otomatis masuk ke Keranjang
  Pemesanan (popup), badge angka di navbar ikut ter-update.
- Di dalam keranjang bisa tambah/kurangi jumlah (qty) atau hapus item.
- Di bawah total, ada form "Data Pemesan & Alamat Kirim": Nama Pembeli,
  Nomor Telepon, Kecamatan, Kelurahan, Kode Pos (wajib diisi), dan
  Detail Alamat (opsional). Kalau ada yang kosong saat menekan tombol
  pesan, field yang kurang akan ditandai merah dan muncul pesan
  peringatan.
- Tombol "Pesan via WhatsApp" akan membuka WhatsApp dengan rincian
  pesanan + data pemesan otomatis terisi. GANTI nomor WhatsApp di
  file script.js, baris:
        const NOMOR_WHATSAPP = "62812xxxxxxxx";
  dengan nomor WhatsApp toko/admin kamu (format 62 tanpa tanda +).

LOGIN ADMIN
-----------
login.html baru berupa TAMPILAN saja. Saat form disubmit, hanya
menampilkan pesan validasi sederhana (belum benar-benar login ke
database). Nanti tinggal dihubungkan ke backend PHP kamu (misalnya
proses login yang sudah ada di project CRUD sebelumnya).

GAMBAR KATEGORI
----------------
Kategori memakai file lokal (mknberat.jpeg, mknringan.jpeg, snack.jpeg,
mknmanis.jpeg, minuman.jpeg) sama seperti file asli kamu. Kalau file
gambar itu belum ada di folder ini, index.html otomatis menampilkan
gambar cadangan dari internet (fallback) supaya tetap terlihat rapi -
tinggal taruh file gambar aslinya di folder yang sama untuk hasil
terbaik.

CARA MEMBUKA
-------------
Cukup buka file index.html langsung di browser (double click), atau
taruh folder ini di htdocs/www kalau nanti mau disambungkan ke PHP.
