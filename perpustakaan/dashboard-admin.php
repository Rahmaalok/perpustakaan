<?php
session_start();
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: index.php");
    exit();
}

require_once 'config/database.php';

// Ambil statistik
// Total buku
$stmt = $pdo->query("SELECT COUNT(*) as total FROM books");
$totalBooks = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total anggota (role = member)
$stmt = $pdo->query("SELECT COUNT(*) as total FROM users WHERE role = 'member'");
$totalMembers = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total buku dipinjam
$stmt = $pdo->query("SELECT COUNT(*) as total FROM loans WHERE status = 'borrowed'");
$totalBorrowed = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total buku tersedia
$availableBooks = $totalBooks - $totalBorrowed;

// Total buku per kategori (untuk chart nanti)
$stmt = $pdo->query("
    SELECT c.name, COUNT(b.id) as total 
    FROM categories c 
    LEFT JOIN books b ON c.id = b.category_id 
    GROUP BY c.id
");
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

// PEMINJAMAN PER BULAN - YANG SUDAH DIPERBAIKI
try {
    $stmt = $pdo->query("
        SELECT 
            DATE_FORMAT(loan_date, '%M %Y') as month,
            COUNT(*) as total
        FROM loans
        WHERE loan_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
        GROUP BY YEAR(loan_date), MONTH(loan_date)
        ORDER BY loan_date DESC
    ");
    $loansPerMonth = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if(!$loansPerMonth) $loansPerMonth = [];
} catch(PDOException $e) {
    $loansPerMonth = [];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - PustakaKita</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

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

        .sidebar h2 span {
            font-weight: 300;
        }

        .sidebar .user-info {
            text-align: center;
            padding: 0 1rem 1rem 1rem;
            border-bottom: 1px solid #4a6b4c;
            margin-bottom: 1rem;
        }

        .sidebar .user-name {
            font-size: 1rem;
            font-weight: 500;
        }

        .sidebar .user-role {
            font-size: 0.75rem;
            color: #a8c8aa;
            margin-top: 0.3rem;
        }

        .nav-menu {
            list-style: none;
        }

        .nav-item {
            padding: 0.7rem 1.5rem;
            margin: 0.2rem 0;
        }

        .nav-item a {
            color: #d4e6d5;
            text-decoration: none;
            display: block;
            transition: 0.2s;
        }

        .nav-item:hover, .nav-item.active {
            background: #4a6b4c;
        }

        .nav-item:hover a, .nav-item.active a {
            color: white;
        }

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
        .main-content {
            margin-left: 250px;
            padding: 2rem;
        }

        .page-title {
            font-size: 1.6rem;
            font-weight: 400;
            margin-bottom: 2rem;
            color: #2c3e2f;
        }

        /* Stat Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.05);
            border: 1px solid #e0e0d8;
        }

        .stat-card h3 {
            font-size: 0.85rem;
            font-weight: 400;
            color: #7a9c7c;
            margin-bottom: 0.5rem;
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 500;
            color: #2c6e2f;
        }

        /* Cards for charts */
        .card {
            background: white;
            border-radius: 12px;
            border: 1px solid #e0e0d8;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .card-title {
            font-size: 1rem;
            font-weight: 500;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #e0e0d8;
        }

        .category-list {
            list-style: none;
        }

        .category-item {
            display: flex;
            justify-content: space-between;
            padding: 0.5rem 0;
            border-bottom: 1px solid #f0f0ea;
        }

        .category-name {
            color: #2c3e2f;
        }

        .category-count {
            background: #2c6e2f;
            color: white;
            padding: 0.2rem 0.6rem;
            border-radius: 20px;
            font-size: 0.75rem;
        }

        .month-list {
            list-style: none;
        }

        .month-item {
            display: flex;
            justify-content: space-between;
            padding: 0.5rem 0;
            border-bottom: 1px solid #f0f0ea;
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
            <li class="nav-item active"><a href="dashboard-admin.php">📊 Dashboard</a></li>
            <li class="nav-item"><a href="buku.php">📚 Manajemen Buku</a></li>
            <li class="nav-item"><a href="anggota.php">👥 Manajemen Anggota</a></li>
            <li class="nav-item"><a href="peminjaman.php">📥 Peminjaman</a></li>
            <li class="nav-item"><a href="pengembalian.php">🔄 Pengembalian</a></li>
            <li class="nav-item"><a href="laporan.php">📄 Laporan</a></li>
        </ul>
        <a href="logout.php" class="logout-btn">🚪 Logout</a>
    </div>

    <div class="main-content">
        <h1 class="page-title">Dashboard</h1>

        <!-- Statistik Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <h3>📚 Total Buku</h3>
                <div class="stat-number"><?= $totalBooks ?></div>
            </div>
            <div class="stat-card">
                <h3>👥 Total Anggota</h3>
                <div class="stat-number"><?= $totalMembers ?></div>
            </div>
            <div class="stat-card">
                <h3>📖 Buku Dipinjam</h3>
                <div class="stat-number"><?= $totalBorrowed ?></div>
            </div>
            <div class="stat-card">
                <h3>✅ Buku Tersedia</h3>
                <div class="stat-number"><?= $availableBooks ?></div>
            </div>
        </div>

        <!-- Grid untuk chart -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 1.5rem;">
            <!-- Buku per Kategori -->
            <div class="card">
                <div class="card-title">📂 Buku per Kategori</div>
                <ul class="category-list">
                    <?php foreach($categories as $cat): ?>
                    <li class="category-item">
                        <span class="category-name"><?= htmlspecialchars($cat['name']) ?></span>
                        <span class="category-count"><?= $cat['total'] ?> buku</span>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <!-- Peminjaman 6 Bulan Terakhir -->
            <div class="card">
                <div class="card-title">📊 Peminjaman 6 Bulan Terakhir</div>
                <ul class="month-list">
                    <?php if(count($loansPerMonth) > 0): ?>
                        <?php foreach($loansPerMonth as $loan): ?>
                        <li class="month-item">
                            <span><?= htmlspecialchars($loan['month']) ?></span>
                            <span class="category-count"><?= $loan['total'] ?> kali</span>
                        </li>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <li class="month-item">Belum ada data peminjaman</li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>

        <!-- Aktivitas Terbaru -->
        <div class="card">
            <div class="card-title">🔄 Peminjaman Terbaru</div>
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background: #f5f5f0; text-align: left;">
                        <th style="padding: 8px;">Peminjam</th>
                        <th style="padding: 8px;">Buku</th>
                        <th style="padding: 8px;">Tanggal Pinjam</th>
                        <th style="padding: 8px;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $stmt = $pdo->query("
                        SELECT l.*, u.fullname, b.title 
                        FROM loans l
                        JOIN users u ON l.user_id = u.id
                        JOIN books b ON l.book_id = b.id
                        ORDER BY l.created_at DESC
                        LIMIT 5
                    ");
                    $recentLoans = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    ?>
                    <?php if(count($recentLoans) > 0): ?>
                        <?php foreach($recentLoans as $loan): ?>
                        <tr style="border-bottom: 1px solid #eee;">
                            <td style="padding: 8px;"><?= htmlspecialchars($loan['fullname']) ?></td>
                            <td style="padding: 8px;"><?= htmlspecialchars($loan['title']) ?></td>
                            <td style="padding: 8px;"><?= $loan['loan_date'] ?></td>
                            <td style="padding: 8px;">
                                <?php if($loan['status'] == 'borrowed'): ?>
                                    <span style="color: #e6a017;">Dipinjam</span>
                                <?php else: ?>
                                    <span style="color: #2c6e2f;">Dikembalikan</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="4" style="padding: 8px; text-align: center;">Belum ada aktivitas</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>