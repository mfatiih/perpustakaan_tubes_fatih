<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header("Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS"); // Izinkan method DELETE
header("Content-Type: application/json");

// Handle preflight request (OPTIONS) untuk browser
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once 'config.php';

try {
    $input = json_decode(file_get_contents('php://input'), true);
    $method = $_SERVER['REQUEST_METHOD'];

    // --- AUTH: REGISTER ---
    if ($method === 'POST' && isset($input['action']) && $input['action'] === 'register') {
        $username = $input['username'] ?? '';
        $password = $input['password'] ?? '';
        $role = $input['role'] ?? 'member'; // Ambil role dari input, default member

        if (!$username || !$password) {
            echo json_encode(["status" => "error", "message" => "Username dan Password wajib diisi."]);
            exit();
        }

        // Cek username
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            echo json_encode(["status" => "error", "message" => "Username sudah terdaftar."]);
            exit();
        }

        // Simpan user
        $hashed_password = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $pdo->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
        
        if ($stmt->execute([$username, $hashed_password, $role])) {
            echo json_encode(["status" => "success", "message" => "Registrasi berhasil! Silakan login."]);
        } else {
            echo json_encode(["status" => "error", "message" => "Gagal menyimpan user."]);
        }
        exit();
    }

    // --- AUTH: LOGIN ---
    if ($method === 'POST' && isset($input['action']) && $input['action'] === 'login') {
        $username = $input['username'] ?? '';
        $password = $input['password'] ?? '';

        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Cek jika kolom role ada (untuk backward compatibility script)
            $role = isset($user['role']) ? $user['role'] : 'member';
            
            echo json_encode([
                "status" => "success", 
                "message" => "Login berhasil!",
                "token" => $user['id'], 
                "username" => $user['username'],
                "role" => $role
            ]);
        } else {
            echo json_encode(["status" => "error", "message" => "Username atau Password salah."]);
        }
        exit();
    }

    // --- 1. TAMBAH BUKU (POST) ---
    if ($method === 'POST' && isset($input['judul'])) {
        
        $judul = $input['judul'];
        $penulis = $input['penulis'];
        $tahun = $input['tahun'];
        $stok = $input['stok'] ?? 0; // Default stok 0

        $stmt = $pdo->prepare("INSERT INTO books (judul, penulis, tahun, stok) VALUES (?, ?, ?, ?)");
        
        if ($stmt->execute([$judul, $penulis, $tahun, $stok])) {
            echo json_encode(["status" => "success", "message" => "Buku berhasil ditambahkan!"]);
        } else {
            echo json_encode(["status" => "error", "message" => "Gagal menyimpan buku."]);
        }
        exit();
    }

    // --- 2. HAPUS BUKU (DELETE) ---
    if ($method === 'DELETE') {
        $id_hapus = $input['id'] ?? null;

        if ($id_hapus) {
            $stmt = $pdo->prepare("DELETE FROM books WHERE id = ?");
            
            if ($stmt->execute([$id_hapus])) {
                 echo json_encode(["status" => "success", "message" => "Buku berhasil dihapus!"]);
            } else {
                 echo json_encode(["status" => "error", "message" => "Gagal menghapus buku."]);
            }
        } else {
            echo json_encode(["status" => "error", "message" => "ID tidak ditemukan."]);
        }
        exit();
    }

    // --- 4. PEMINJAMAN (BORROW) ---
    if ($method === 'POST' && isset($input['action']) && $input['action'] === 'borrow') {
        $user_id = $input['user_id'] ?? null;
        $book_ids = $input['book_ids'] ?? [];

        if (!$user_id || empty($book_ids)) {
            echo json_encode(["status" => "error", "message" => "Data peminjaman tidak lengkap."]);
            exit();
        }

        try {
            $pdo->beginTransaction();
            
            $stmtBorrow = $pdo->prepare("INSERT INTO borrowings (user_id, book_id) VALUES (?, ?)");
            $stmtCheckStok = $pdo->prepare("SELECT stok, judul FROM books WHERE id = ?");
            $stmtUpdateStok = $pdo->prepare("UPDATE books SET stok = stok - 1 WHERE id = ?");

            foreach ($book_ids as $book_id) {
                // Cek Stok
                $stmtCheckStok->execute([$book_id]);
                $book = $stmtCheckStok->fetch();

                if ($book && $book['stok'] > 0) {
                    // Kurangi Stok
                    $stmtUpdateStok->execute([$book_id]);
                    // Catat Peminjaman
                    $stmtBorrow->execute([$user_id, $book_id]);
                } else {
                    $pdo->rollBack();
                    echo json_encode(["status" => "error", "message" => "Stok buku '" . ($book['judul'] ?? 'Unknown') . "' habis!"]);
                    exit();
                }
            }
            
            $pdo->commit();
            echo json_encode(["status" => "success", "message" => "Peminjaman berhasil!"]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(["status" => "error", "message" => "Gagal memproses peminjaman: " . $e->getMessage()]);
        }
        exit();
    }

    // --- 6. UPDATE PROFILE ---
    if ($method === 'POST' && isset($input['action']) && $input['action'] === 'update_profile') {
        $user_id = $input['user_id'] ?? null;
        $new_username = $input['username'] ?? '';
        $new_password = $input['password'] ?? '';

        if (!$user_id || !$new_username) {
            echo json_encode(["status" => "error", "message" => "ID dan Username wajib diisi."]);
            exit();
        }

        try {
            // Cek apakah username sudah dipakai orang lain
            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
            $stmt->execute([$new_username, $user_id]);
            if ($stmt->fetch()) {
                echo json_encode(["status" => "error", "message" => "Username sudah digunakan."]);
                exit();
            }

            // Update Username
            $sql = "UPDATE users SET username = ?";
            $params = [$new_username];

            // Update Password jika diisi
            if (!empty($new_password)) {
                $sql .= ", password = ?";
                $params[] = password_hash($new_password, PASSWORD_BCRYPT);
            }

            $sql .= " WHERE id = ?";
            $params[] = $user_id;

            $stmt = $pdo->prepare($sql);
            if ($stmt->execute($params)) {
                echo json_encode(["status" => "success", "message" => "Profil berhasil diperbarui!", "new_username" => $new_username]);
            } else {
                echo json_encode(["status" => "error", "message" => "Gagal memperbarui profil."]);
            }
        } catch (Exception $e) {
            echo json_encode(["status" => "error", "message" => "Error: " . $e->getMessage()]);
        }
        exit();
    }

    // --- 7. KEMBALIKAN BUKU (RETURN) ---
    if ($method === 'POST' && isset($input['action']) && $input['action'] === 'return_book') {
        $borrowing_id = $input['borrowing_id'] ?? null;

        if (!$borrowing_id) {
            echo json_encode(["status" => "error", "message" => "ID Peminjaman tidak valid."]);
            exit();
        }

        try {
            $pdo->beginTransaction();

            // Ambil book_id dari peminjaman
            $stmtGetBorrowing = $pdo->prepare("SELECT book_id FROM borrowings WHERE id = ? AND status = 'borrowed'");
            $stmtGetBorrowing->execute([$borrowing_id]);
            $borrowing = $stmtGetBorrowing->fetch(PDO::FETCH_ASSOC);

            if ($borrowing) {
                // Update status menjadi returned
                $stmtUpdateStatus = $pdo->prepare("UPDATE borrowings SET status = 'returned', return_date = NOW() WHERE id = ?");
                $stmtUpdateStatus->execute([$borrowing_id]);

                // Update Stok (Tambah 1)
                $stmtUpdateStok = $pdo->prepare("UPDATE books SET stok = stok + 1 WHERE id = ?");
                $stmtUpdateStok->execute([$borrowing['book_id']]);

                $pdo->commit();
                echo json_encode(["status" => "success", "message" => "Buku berhasil dikembalikan!"]);
            } else {
                $pdo->rollBack();
                echo json_encode(["status" => "error", "message" => "Peminjaman tidak ditemukan atau sudah dikembalikan."]);
            }
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(["status" => "error", "message" => "Error: " . $e->getMessage()]);
        }
        exit();
    }


    // --- 9. GET DASHBOARD STATS (ADMIN) ---
    if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_dashboard_stats') {
        try {
            // Total Buku
            $stmtBooks = $pdo->query("SELECT COUNT(*) as total FROM books");
            $totalBooks = $stmtBooks->fetch()['total'];

            // Buku Dipinjam (status 'borrowed')
            $stmtBorrowed = $pdo->query("SELECT COUNT(*) as total FROM borrowings WHERE status='borrowed'");
            $totalBorrowed = $stmtBorrowed->fetch()['total'];

            // Buku Tersedia (Total Stok yang ada di database, sum of stok column)
            // Stok fisik = SUM(stok). Our system decrements stock when borrowed.
            $stmtStock = $pdo->query("SELECT SUM(stok) as total FROM books");
            $availableStock = $stmtStock->fetch()['total'] ?? 0;

            // Total Members
            $stmtUsers = $pdo->query("SELECT COUNT(*) as total FROM users WHERE role='member'");
            $totalMembers = $stmtUsers->fetch()['total'];

            echo json_encode([
                "total_books" => $totalBooks, // Number of titles
                "available_stock" => $availableStock,
                "borrowed_books" => $totalBorrowed,
                "total_members" => $totalMembers
            ]);
        } catch (Exception $e) {
            echo json_encode(["error" => $e->getMessage()]);
        }
        exit();
    }

    // --- 10. GET ALL BORROWINGS (ADMIN) ---
    if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_all_borrowings') {
        $sql = "SELECT b.id, u.username, bk.judul, b.borrow_date, b.return_date, b.status 
                FROM borrowings b
                JOIN users u ON b.user_id = u.id
                JOIN books bk ON b.book_id = bk.id
                ORDER BY b.borrow_date DESC";
        $stmt = $pdo->query($sql);
        echo json_encode($stmt->fetchAll());
        exit();
    }

    // --- 11. GET ALL USERS (ADMIN) ---
    if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_users') {
        $sql = "SELECT id, username, role, created_at FROM users ORDER BY created_at DESC";
        $stmt = $pdo->query($sql);
        echo json_encode($stmt->fetchAll());
        exit();
    }

    // --- 12. EDIT BUKU (ADMIN) ---
    if ($method === 'POST' && isset($input['action']) && $input['action'] === 'edit_book') {
        $id = $input['id'];
        $judul = $input['judul'];
        $penulis = $input['penulis'];
        $tahun = $input['tahun'];
        $stok = $input['stok'];

        $stmt = $pdo->prepare("UPDATE books SET judul=?, penulis=?, tahun=?, stok=? WHERE id=?");
        if ($stmt->execute([$judul, $penulis, $tahun, $stok, $id])) {
            echo json_encode(["status" => "success", "message" => "Buku berhasil diperbarui!"]);
        } else {
            echo json_encode(["status" => "error", "message" => "Gagal memperbarui buku."]);
        }
        exit();
    }

    // --- 5. RIWAYAT (HISTORY) ---
    if ($method === 'GET') {
        $action = $_GET['action'] ?? '';
        
        // ... (Existing get_years logic) ...
        if ($action === 'get_years') {
            $stmt = $pdo->query("SELECT DISTINCT tahun FROM books ORDER BY tahun DESC");
            $yearsData = $stmt->fetchAll(PDO::FETCH_COLUMN); // Ambil kolom 'tahun' saja
            echo json_encode($yearsData);
            exit();
        }

        // NEW: Get History
        if ($action === 'history') {
            $user_id = $_GET['user_id'] ?? 0;
            $stmt = $pdo->prepare("
                SELECT bo.id, b.judul, b.penulis, bo.borrow_date, bo.status 
                FROM borrowings bo 
                JOIN books b ON bo.book_id = b.id 
                WHERE bo.user_id = ? 
                ORDER BY bo.borrow_date DESC
            ");
            $stmt->execute([$user_id]);
            $history = $stmt->fetchAll();
            echo json_encode($history);
            exit();
        }

        // B. GET BOOKS (with Filter & Search)
        $yearFilter = $_GET['year'] ?? '';
        $searchQuery = $_GET['search'] ?? '';

        $sql = "SELECT * FROM books WHERE 1=1";
        $params = [];

        if ($yearFilter && $yearFilter !== 'all') {
            $sql .= " AND tahun = ?";
            $params[] = $yearFilter;
        }

        if ($searchQuery) {
            $sql .= " AND (judul LIKE ? OR penulis LIKE ?)";
            $params[] = "%$searchQuery%";
            $params[] = "%$searchQuery%";
        }

        $sql .= " ORDER BY created_at DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        
        $books = $stmt->fetchAll();
        echo json_encode($books);
        exit();
    }
} catch (PDOException $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database Error: " . $e->getMessage() . ". Pastikan tabel 'users' dan 'books' sudah dibuat."
    ]);
    exit();
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "System Error: " . $e->getMessage()
    ]);
    exit();
}
?>