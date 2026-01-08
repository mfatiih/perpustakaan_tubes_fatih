<?php
$host = 'host.docker.internal'; // Host khusus Docker untuk akses ke host OS
$port = 3308;
$db   = 'perpustakaan';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;port=$port;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);

    // --- AUTO MIGRATE: Buat tabel jika belum ada ---
    $sql_users = "CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    $pdo->exec($sql_users);

    $sql_books = "CREATE TABLE IF NOT EXISTS books (
        id INT AUTO_INCREMENT PRIMARY KEY,
        judul VARCHAR(255) NOT NULL,
        penulis VARCHAR(100) NOT NULL,
        tahun INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    $pdo->exec($sql_books);

    $sql_borrowings = "CREATE TABLE IF NOT EXISTS borrowings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        book_id INT NOT NULL,
        borrow_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        return_date TIMESTAMP NULL,
        status ENUM('borrowed', 'returned') DEFAULT 'borrowed',
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
    )";
    $pdo->exec($sql_borrowings);
    // -----------------------------------------------

    // --- AUTO MIGRATE: Tambah kolom 'stok' jika belum ada ---
    try {
        $pdo->query("SELECT stok FROM books LIMIT 1");
    } catch (\Exception $e) {
        $pdo->exec("ALTER TABLE books ADD COLUMN stok INT DEFAULT 0");
    }
    // -----------------------------------------------

    // --- AUTO MIGRATE: Tambah kolom 'role' pada users jika belum ada ---
    try {
        $pdo->query("SELECT role FROM users LIMIT 1");
    } catch (\Exception $e) {
        // Tambahkan kolom role
        $pdo->exec("ALTER TABLE users ADD COLUMN role ENUM('admin', 'member') DEFAULT 'member'");
        
        // Buat user admin default (jika belum ada)
        // Password default: admin123
        $passAdmin = password_hash('admin123', PASSWORD_BCRYPT);
        // Gunakan INSERT IGNORE agar tidak error jika username 'admin' sdh ada
        $pdo->exec("INSERT IGNORE INTO users (username, password, role) VALUES ('admin', '$passAdmin', 'admin')");
    }
    // -----------------------------------------------

} catch (\PDOException $e) {
    // Jika gagal, kembalikan error JSON agar frontend tahu
    header("Content-Type: application/json");
    echo json_encode(["status" => "error", "message" => "Koneksi Database Gagal: " . $e->getMessage()]);
    exit();
}
?>
