<?php
session_start();
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: index.php");
    exit();
}

require_once 'config/database.php';

// Proses Pengembalian
if(isset($_GET['kembalikan'])) {
    $loan_id = $_GET['kembalikan'];
    
    // Mulai transaksi
    $pdo->beginTransaction();
    try {
        // Ambil data peminjaman
        $stmt = $pdo->prepare("SELECT * FROM loans WHERE id = ? AND status = 'borrowed'");
        $stmt->execute([$loan_id]);
        $loan = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if($loan) {
            // Update status peminjaman menjadi returned
            $stmt = $pdo->prepare("
                UPDATE loans 
                SET status = 'returned', return_date = CURDATE() 
                WHERE id = ?
            ");
            $stmt->execute([$loan_id]);
            
            // Tambah stok available buku
            $stmt = $pdo->prepare("UPDATE books SET available = available + 1 WHERE id = ?");
            $stmt->execute([$loan['book_id']]);
            
            $pdo->commit();
            $success = "Buku berhasil dikembalikan!";
        } else {
            throw new Exception("Data peminjaman tidak ditemukan atau sudah dikembalikan");
        }
    } catch(Exception $e) {
        $pdo->rollBack();
        $error = "Gagal memproses pengembalian: " . $e->getMessage();
    }
}

// Ambil daftar peminjaman aktif (belum dikembalikan)
$search = $_GET['search'] ?? '';
if($search) {
    $stmt = $pdo->prepare("
        SELECT l.*, u.fullname as borrower_name, u.username, b.title as book_title, b.author
        FROM loans l
        JOIN users u ON l.user_id = u.id
        JOIN books b ON l.book_id = b.id
        WHERE l.status = 'borrowed' 
        AND (u.fullname LIKE ? OR u.username LIKE ? OR b.title LIKE ?)
        ORDER BY l.due_date ASC
    ");
    $stmt->execute(["%$search%", "%$search%", "%$search%"]);
} else {
    $stmt = $pdo->query("
        SELECT l.*, u.fullname as borrower_name, u.username, b.title as book_title, b.author
        FROM loans l
        JOIN users u ON l.user_id = u.id
        JOIN books b ON l.book_id = b.id
        WHERE l.status = 'borrowed'
        ORDER BY l.due_date ASC
    ");
}
$activeLoans = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Hitung statistik
$stmt = $pdo->query("SELECT COUNT(*) FROM loans WHERE status = 'borrowed'");
$totalBorrowed = $stmt->fetchColumn();

$stmt = $pdo->query("
    SELECT COUNT(*) FROM loans 
    WHERE status = 'borrowed' AND due_date < CURDATE()
");
$totalOverdue = $stmt->fetchColumn();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengembalian Buku - PustakaKita</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f0f2ef;
        }

        /* Sidebar */
        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            width: 250px;
            height: 100%;
            background: #2c3e2f;
            color: white;
            padding: 1.5rem 0;
        }

        .sidebar h2 {
            text-align: center;
            padding-bottom: 1rem;
            border-bottom: 1px solid #4a6b4c;
            margin-bottom: 1.5rem;
            font-weight: 400;
        }

        .sidebar h2 span { font-weight: 300; }

        .sidebar .user-info {
            text-align: center;
            padding: 0 1rem 1rem 1rem;
            border-bottom: 1px solid #4a6b4c;
            margin-bottom: 1rem;
        }

        .sidebar .user-name { font-size: 1rem; font-weight: 500; }
        .sidebar .user-role { font-size: 0.75rem; color: #a8c8aa; margin-top: 0.3rem; }

        .nav-menu { list-style: none; }
        .nav-item { padding: 0.7rem 1.5rem; margin: 0.2rem 0; }
        .nav-item a { color: #d4e6d5; text-decoration: none; display: block; transition: 0.2s; }
        .nav-item:hover, .nav-item.active { background: #4a6b4c; }
        .nav-item:hover a, .nav-item.active a { color: white; }

        .logout-btn {
            position: absolute;
            bottom: 1rem;
            left: 1rem;
            right: 1rem;
            background: #b85c5c;
            color: white;
            text-align: center;
            padding: 0.7rem;
            border-radius: 6px;
            text-decoration: none;
        }

        /* Main Content */
        .main-content { margin-left: 250px; padding: 2rem; }
        .page-title { font-size: 1.6rem; font-weight: 400; margin-bottom: 2rem; color: #2c3e2f; }

        /* Alert */
        .alert {
            padding: 0.8rem;
            border-radius: 6px;
            margin-bottom: 1rem;
        }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }

        /* Stats Mini */
        .stats-mini {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        .stat-mini-card {
            background: white;
            padding: 0.8rem 1.2rem;
            border-radius: 8px;
            border: 1px solid #e0e0d8;
        }
        .stat-mini-card .label { font-size: 0.7rem; color: #7a9c7c; }
        .stat-mini-card .value { font-size: 1.5rem; font-weight: 500; color: #2c6e2f; }
        .stat-mini-card .value.overdue { color: #b85c5c; }

        /* Button */
        .btn-return {
            background: #2c6e2f;
            color: white;
            border: none;
            padding: 0.4rem 1rem;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            font-size: 0.8rem;
        }
        .btn-return:hover { background: #1e5220; }

        /* Table */
        .data-table {
            width: 100%;
            background: white;
            border-radius: 12px;
            border: 1px solid #e0e0d8;
            border-collapse: collapse;
            overflow: hidden;
        }
        .data-table th, .data-table td {
            padding: 0.8rem;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        .data-table th { background: #f5f5f0; font-weight: 500; }
        .data-table tr:hover { background: #fafaf7; }

        .status-badge {
            padding: 0.2rem 0.5rem;
            border-radius: 20px;
            font-size: 0.7rem;
        }
        .status-borrowed { background: #e6a017; color: white; }
        .status-overdue { background: #b85c5c; color: white; }
        
        .due-soon {
            color: #e6a017;
            font-weight: 500;
        }
        .due-overdue {
            color: #b85c5c;
            font-weight: 500;
            background: #f8d7da;
            padding: 0.2rem 0.5rem;
            border-radius: 4px;
        }

        .search-bar {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1rem;
            justify-content: flex-end;
        }
        .search-bar input {
            padding: 0.5rem;
            border: 1px solid #ccc;
            border-radius: 4px;
            width: 250px;
        }
        .btn-search {
            background: #2c6e2f;
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 4px;
            cursor: pointer;
        }

        .info-box {
            background: #e8f0e5;
            padding: 0.8rem;
            border-radius: 8px;
            margin-top: 1rem;
            font-size: 0.85rem;
            color: #2c3e2f;
        }
        
        .empty-row td {
            text-align: center;
            padding: 2rem;
            color: #8ba08d;
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <h2>Pustaka<span>Kita</span></h2>
        <div class="user-info">
            <div class="user-name"><?= htmlspecialchars($_SESSION['fullname']) ?></div>
            <div class="user-role">Administrator</div>
        </div>
        <ul class="nav-menu">
            <li class="nav-item"><a href="dashboard-admin.php">📊 Dashboard</a></li>
            <li class="nav-item"><a href="buku.php">📚 Manajemen Buku</a></li>
            <li class="nav-item"><a href="anggota.php">👥 Manajemen Anggota</a></li>
            <li class="nav-item"><a href="peminjaman.php">📥 Peminjaman</a></li>
            <li class="nav-item active"><a href="pengembalian.php">🔄 Pengembalian</a></li>
            <li class="nav-item"><a href="laporan.php">📄 Laporan</a></li>
        </ul>
        <a href="logout.php" class="logout-btn">🚪 Logout</a>
    </div>

    <div class="main-content">
        <h1 class="page-title">🔄 Pengembalian Buku</h1>

        <?php if(isset($success)): ?>
            <div class="alert alert-success">✅ <?= $success ?></div>
        <?php endif; ?>
        <?php if(isset($error)): ?>
            <div class="alert alert-error">❌ <?= $error ?></div>
        <?php endif; ?>

        <!-- Statistik -->
        <div class="stats-mini">
            <div class="stat-mini-card">
                <div class="label">📖 Sedang Dipinjam</div>
                <div class="value"><?= $totalBorrowed ?></div>
            </div>
            <div class="stat-mini-card">
                <div class="label">⚠️ Terlambat</div>
                <div class="value <?= $totalOverdue > 0 ? 'overdue' : '' ?>"><?= $totalOverdue ?></div>
            </div>
        </div>

        <!-- Search Bar -->
        <div class="search-bar">
            <form method="GET" style="display: flex; gap: 0.5rem;">
                <input type="text" name="search" placeholder="Cari peminjam atau judul buku..." value="<?= htmlspecialchars($search) ?>">
                <button type="submit" class="btn-search">🔍 Cari</button>
                <?php if($search): ?>
                    <a href="pengembalian.php" style="background: #6c757d; color: white; padding: 0.5rem 1rem; border-radius: 4px; text-decoration: none;">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Daftar Peminjaman Aktif -->
        <?php if(count($activeLoans) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Peminjam</th>
                        <th>Judul Buku</th>
                        <th>Penulis</th>
                        <th>Tanggal Pinjam</th>
                        <th>Jatuh Tempo</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($activeLoans as $loan): 
                        $today = new DateTime();
                        $due = new DateTime($loan['due_date']);
                        $diff = $today->diff($due);
                        $daysLeft = $due > $today ? $diff->days : -$diff->days;
                        $isOverdue = $due < $today;
                    ?>
                        <tr>
                            <td><?= $loan['id'] ?></td>
                            <td>
                                <strong><?= htmlspecialchars($loan['borrower_name']) ?></strong><br>
                                <small style="color: #7a9c7c;"><?= htmlspecialchars($loan['username']) ?></small>
                            </td>
                            <td><strong><?= htmlspecialchars($loan['book_title']) ?></strong></td>
                            <td><?= htmlspecialchars($loan['author']) ?></td>
                            <td><?= $loan['loan_date'] ?></td>
                            <td class="<?= $isOverdue ? 'due-overdue' : ($daysLeft <= 3 ? 'due-soon' : '') ?>">
                                <?= $loan['due_date'] ?>
                                <br>
                                <small>
                                    <?php if($isOverdue): ?>
                                        ⚠️ Terlambat <?= $daysLeft ?> hari
                                    <?php elseif($daysLeft == 0): ?>
                                        ⚠️ Jatuh tempo hari ini
                                    <?php else: ?>
                                        <?= $daysLeft ?> hari lagi
                                    <?php endif; ?>
                                </small>
                            </td>
                            <td>
                                <span class="status-badge <?= $isOverdue ? 'status-overdue' : 'status-borrowed' ?>">
                                    <?= $isOverdue ? 'Terlambat' : 'Dipinjam' ?>
                                </span>
                            </td>
                            <td>
                                <a href="?kembalikan=<?= $loan['id'] ?>" class="btn-return" onclick="return confirm('Kembalikan buku <?= htmlspecialchars($loan['book_title']) ?> yang dipinjam oleh <?= htmlspecialchars($loan['borrower_name']) ?>?')">
                                    ✅ Kembalikan
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div class="info-box">
                📭 Tidak ada buku yang sedang dipinjam.
                <?php if($search): ?>
                    <br><br>
                    <a href="pengembalian.php" style="color: #2c6e2f;">← Kembali ke daftar semua peminjaman</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Informasi -->
        <div class="info-box">
            <strong>ℹ️ Informasi Pengembalian:</strong>
            <ul style="margin-left: 1.5rem; margin-top: 0.3rem;">
                <li>Klik tombol <strong>Kembalikan</strong> untuk memproses pengembalian buku</li>
                <li>Stok buku akan bertambah otomatis setelah dikembalikan</li>
                <li>Status peminjaman akan berubah menjadi "Dikembalikan"</li>
                <li>Data pengembalian akan tercatat di laporan</li>
            </ul>
        </div>
    </div>
</body>
</html>