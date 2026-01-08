<?php
$host = 'db'; 
$user = 'user_perpus';
$pass = 'userpassword';
$db   = 'db_perpustakaan';

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die("Koneksi Gagal: " . $conn->connect_error);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <title>Perpustakaan Docker</title>
    <style>
        body { font-family: sans-serif; padding: 20px; text-align: center; }
        .status { padding: 10px; background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; display: inline-block; }
    </style>
</head>
<body>
    <h1>Selamat Datang di Perpustakaan fatih</h1>
    <p>Status Sistem:</p>
    
    <div class="status">
          anda berhasil login
    </div>

    <br><br>
    <p>buku, jurnal terbaru tersedia di website ini.</p>
</body>
</html>