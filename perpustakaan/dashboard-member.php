<?php
session_start();
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'member') {
    header("Location: index.php");
    exit();
}

require_once 'config/database.php';

$user_id = $_SESSION['user_id'];

// Ambil notifikasi
$success = $_SESSION['success'] ?? null;
$error = $_SESSION['error'] ?? null;
unset($_SESSION['success'], $_SESSION['error']);

// Ambil data anggota
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$member = $stmt->fetch(PDO::FETCH_ASSOC);

// Ambil daftar buku (hanya yang tersedia)
$search = $_GET['search'] ?? '';
$category_filter = $_GET['category'] ?? '';

$sql = "
    SELECT b.*, c.name as category_name 
    FROM books b 
    LEFT JOIN categories c ON b.category_id = c.id
    WHERE b.available > 0
";
$params = [];

if($search) {
    $sql .= " AND (b.title LIKE ? OR b.author LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if($category_filter) {
    $sql .= " AND c.id = ?";
    $params[] = $category_filter;
}
$sql .= " ORDER BY b.title ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$books = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Ambil peminjaman aktif anggota
$stmt = $pdo->prepare("
    SELECT l.*, b.title as book_title, b.author 
    FROM loans l
    JOIN books b ON l.book_id = b.id
    WHERE l.user_id = ? AND l.status = 'borrowed'
    ORDER BY l.due_date ASC
");
$stmt->execute([$user_id]);
$activeLoans = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Ambil riwayat peminjaman anggota
$stmt = $pdo->prepare("
    SELECT l.*, b.title as book_title, b.author 
    FROM loans l
    JOIN books b ON l.book_id = b.id
    WHERE l.user_id = ?
    ORDER BY l.loan_date DESC
");
$stmt->execute([$user_id]);
$loanHistory = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Ambil kategori untuk filter
$stmt = $pdo->query("SELECT * FROM categories ORDER BY name");
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Statistik
$totalBorrowed = count($loanHistory);
$totalActive = count($activeLoans);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Anggota - PustakaKita</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f0f2ef;
        }

        /* Top Bar */
        .top-bar {
            background: #2c3e2f;
            color: white;
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
        }
        .logo h2 {
            font-weight: 400;
        }
        .logo span {
            font-weight: 300;
        }
        .user-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        .user-name {
            font-size: 0.9rem;
        }
        .logout-btn {
            background: #b85c5c;
            color: white;
            padding: 0.4rem 1rem;
            border-radius: 4px;
            text-decoration: none;
            font-size: 0.8rem;
        }
        .logout-btn:hover {
            background: #9e4a4a;
        }

        /* Main Content */
        .main-content {
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem;
        }

        /* Alert */
        .alert {
            padding: 0.8rem;
            border-radius: 6px;
            margin-bottom: 1rem;
        }
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        /* Profile Card */
        .profile-card {
            background: white;
            border-radius: 12px;
            border: 1px solid #e0e0d8;
            padding: 1.2rem;
            margin-bottom: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
        }
        .profile-info h3 {
            font-size: 1.2rem;
            margin-bottom: 0.3rem;
            color: #2c3e2f;
        }
        .profile-info p {
            color: #7a9c7c;
            font-size: 0.8rem;
        }
        .stats-badge {
            display: flex;
            gap: 1.5rem;
        }
        .stat-item {
            text-align: center;
        }
        .stat-number {
            font-size: 1.5rem;
            font-weight: 600;
            color: #2c6e2f;
        }
        .stat-label {
            font-size: 0.7rem;
            color: #7a9c7c;
        }

        /* Section Title */
        .section-title {
            font-size: 1.1rem;
            font-weight: 500;
            margin: 1.5rem 0 1rem 0;
            padding-left: 0.5rem;
            border-left: 4px solid #2c6e2f;
        }

        /* Search Section */
        .search-section {
            background: white;
            border-radius: 12px;
            border: 1px solid #e0e0d8;
            padding: 1rem;
            margin-bottom: 1.5rem;
        }
        .search-form {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }
        .search-input {
            flex: 1;
            padding: 0.5rem;
            border: 1px solid #ccc;
            border-radius: 4px;
            min-width: 200px;
        }
        .category-select {
            padding: 0.5rem;
            border: 1px solid #ccc;
            border-radius: 4px;
            min-width: 150px;
        }
        .btn-search {
            background: #2c6e2f;
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 4px;
            cursor: pointer;
        }
        .btn-reset {
            background: #6c757d;
            color: white;
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 4px;
            display: inline-block;
        }
        .btn-search:hover, .btn-reset:hover {
            opacity: 0.9;
        }

        /* Book Grid */
        .book-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 1.2rem;
            margin-bottom: 2rem;
        }
        .book-card {
            background: white;
            padding: 1rem;
            border-radius: 10px;
            border: 1px solid #e0e0d8;
            transition: all 0.2s;
        }
        .book-card:hover {
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            transform: translateY(-2px);
        }
        .book-title {
            font-size: 1rem;
            font-weight: 600;
            color: #2c3e2f;
            margin-bottom: 0.3rem;
        }
        .book-author {
            font-size: 0.8rem;
            color: #7a9c7c;
            margin-bottom: 0.5rem;
        }
        .book-category {
            font-size: 0.7rem;
            background: #f0f2ef;
            display: inline-block;
            padding: 0.2rem 0.5rem;
            border-radius: 4px;
            margin-bottom: 0.5rem;
        }
        .book-stock {
            font-size: 0.8rem;
            margin: 0.5rem 0;
        }
        .stock-available {
            color: #2c6e2f;
            font-weight: 500;
        }
        .btn-borrow {
            background: #2c6e2f;
            color: white;
            border: none;
            padding: 0.4rem;
            border-radius: 4px;
            cursor: pointer;
            width: 100%;
            font-size: 0.8rem;
        }
        .btn-borrow:hover {
            background: #1e5220;
        }
        .btn-borrow:disabled {
            background: #b0c0b1;
            cursor: not-allowed;
        }

        /* Table */
        .loan-table {
            width: 100%;
            background: white;
            border-radius: 12px;
            border: 1px solid #e0e0d8;
            border-collapse: collapse;
            overflow: hidden;
        }
        .loan-table th, .loan-table td {
            padding: 0.8rem;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        .loan-table th {
            background: #f5f5f0;
            font-weight: 500;
        }
        .loan-table tr:hover {
            background: #fafaf7;
        }

        .status-borrowed {
            background: #e6a017;
            color: white;
            padding: 0.2rem 0.5rem;
            border-radius: 20px;
            font-size: 0.7rem;
            display: inline-block;
        }
        .status-returned {
            background: #2c6e2f;
            color: white;
            padding: 0.2rem 0.5rem;
            border-radius: 20px;
            font-size: 0.7rem;
            display: inline-block;
        }
        
        .due-soon {
            color: #e6a017;
            font-weight: 500;
        }
        .due-overdue {
            color: #b85c5c;
            font-weight: 500;
        }

        .empty-message {
            text-align: center;
            padding: 2rem;
            color: #8ba08d;
            background: white;
            border-radius: 12px;
            border: 1px solid #e0e0d8;
        }

        footer {
            text-align: center;
            margin-top: 3rem;
            padding-top: 1.5rem;
            border-top: 1px solid #e0e0d8;
            color: #8ba08d;
            font-size: 0.75rem;
        }
    </style>
</head>
<body>
    <div class="top-bar">
        <div class="logo">
            <h2>Pustaka<span>Kita</span></h2>
        </div>
        <div class="user-info">
            <span class="user-name">👋 Hallo, <?= htmlspecialchars($_SESSION['fullname']) ?></span>
            <a href="logout.php" class="logout-btn">🚪 Logout</a>
        </div>
    </div>

    <div class="main-content">
        <!-- Notifikasi -->
        <?php if($success): ?>
            <div class="alert alert-success">✅ <?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        <?php if($error): ?>
            <div class="alert alert-error">❌ <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <!-- Profile & Statistik -->
        <div class="profile-card">
            <div class="profile-info">
                <h3><?= htmlspecialchars($member['fullname']) ?></h3>
                <p>📧 <?= htmlspecialchars($member['email'] ?? 'Email belum diisi') ?> | 📞 <?= htmlspecialchars($member['phone'] ?? 'No telepon belum diisi') ?></p>
            </div>
            <div class="stats-badge">
                <div class="stat-item">
                    <div class="stat-number"><?= $totalBorrowed ?></div>
                    <div class="stat-label">Total Pinjaman</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?= $totalActive ?></div>
                    <div class="stat-label">Sedang Dipinjam</div>
                </div>
            </div>
        </div>

        <!-- Peminjaman Aktif -->
        <?php if(count($activeLoans) > 0): ?>
            <div class="section-title">📖 Buku yang Sedang Dipinjam</div>
            <table class="loan-table">
                <thead>
                    <tr>
                        <th>Judul Buku</th>
                        <th>Penulis</th>
                        <th>Tanggal Pinjam</th>
                        <th>Jatuh Tempo</th>
                        <th>Status</th>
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
                        <td><strong><?= htmlspecialchars($loan['book_title']) ?></strong></td>
                        <td><?= htmlspecialchars($loan['author']) ?></td>
                        <td><?= $loan['loan_date'] ?></td>
                        <td class="<?= $isOverdue ? 'due-overdue' : ($daysLeft <= 3 ? 'due-soon' : '') ?>">
                            <?= $loan['due_date'] ?>
                            <?php if($isOverdue): ?>
                                <br><small>⚠️ Terlambat <?= $daysLeft ?> hari</small>
                            <?php elseif($daysLeft <= 3): ?>
                                <br><small>⏰ <?= $daysLeft ?> hari lagi</small>
                            <?php endif; ?>
                        </td>
                        <td><span class="status-borrowed">Dipinjam</span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <!-- Daftar Buku Tersedia -->
        <div class="section-title">📚 Daftar Buku Tersedia</div>
        
        <!-- Search & Filter -->
        <div class="search-section">
            <form method="GET" class="search-form">
                <input type="text" name="search" class="search-input" placeholder="Cari judul atau penulis..." value="<?= htmlspecialchars($search) ?>">
                <select name="category" class="category-select">
                    <option value="">Semua Kategori</option>
                    <?php foreach($categories as $cat): ?>
                        <option value="<?= $cat['id'] ?>" <?= $category_filter == $cat['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn-search">🔍 Cari</button>
                <?php if($search || $category_filter): ?>
                    <a href="dashboard-member.php" class="btn-reset">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="book-grid">
            <?php if(count($books) > 0): ?>
                <?php foreach($books as $book): ?>
                    <div class="book-card">
                        <div class="book-title"><?= htmlspecialchars($book['title']) ?></div>
                        <div class="book-author">oleh <?= htmlspecialchars($book['author']) ?></div>
                        <div class="book-category">📂 <?= htmlspecialchars($book['category_name'] ?? 'Umum') ?></div>
                        <div class="book-stock">
                            📖 Tersedia: <span class="stock-available"><?= $book['available'] ?></span> dari <?= $book['stock'] ?>
                        </div>
                        <form method="POST" action="peminjaman-member.php">
                            <input type="hidden" name="book_id" value="<?= $book['id'] ?>">
                            <button type="submit" class="btn-borrow" <?= $book['available'] <= 0 ? 'disabled' : '' ?>>
                                📥 Pinjam Buku
                            </button>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-message" style="grid-column: 1/-1;">📭 Tidak ada buku yang tersedia</div>
            <?php endif; ?>
        </div>

        <!-- Riwayat Peminjaman -->
        <div class="section-title">📜 Riwayat Peminjaman</div>
        <?php if(count($loanHistory) > 0): ?>
            <table class="loan-table">
                <thead>
                    <tr>
                        <th>Judul Buku</th>
                        <th>Penulis</th>
                        <th>Tanggal Pinjam</th>
                        <th>Tanggal Kembali</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($loanHistory as $loan): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($loan['book_title']) ?></strong></td>
                        <td><?= htmlspecialchars($loan['author']) ?></td>
                        <td><?= $loan['loan_date'] ?></td>
                        <td><?= $loan['return_date'] ?? '-' ?></td>
                        <td>
                            <span class="<?= $loan['status'] == 'borrowed' ? 'status-borrowed' : 'status-returned' ?>">
                                <?= $loan['status'] == 'borrowed' ? 'Dipinjam' : 'Dikembalikan' ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div class="empty-message">📭 Belum ada riwayat peminjaman</div>
        <?php endif; ?>

        <footer>
            PustakaKita — Buku adalah jendela dunia
        </footer>
    </div>
</body>
</html>