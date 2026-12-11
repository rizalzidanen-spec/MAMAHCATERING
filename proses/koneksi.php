<?php
$host     = "sql112.infinityfree.com";
$username = "if0_43529746";
$password = "njMasMEK8zhQ";
$database = "if0_43529746_db_catering";

// Membuat koneksi ke database
$koneksi = mysqli_connect($host, $username, $password, $database);

// Cek apakah koneksi berhasil
if (!$koneksi) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}
?>