<?php
session_start();
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: index.php");
    exit();
}

require_once 'config/database.php';

// Filter tanggal
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-d');

// Ambil laporan peminjaman berdasarkan filter tanggal
$stmt = $pdo->prepare("
    SELECT l.*, u.fullname as borrower_name, u.username, b.title as book_title, b.author
    FROM loans l
    JOIN users u ON l.user_id = u.id
    JOIN books b ON l.book_id = b.id
    WHERE l.loan_date BETWEEN ? AND ?
    ORDER BY l.loan_date DESC
");
$stmt->execute([$start_date, $end_date]);
$loans = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Statistik laporan
$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_loans,
        SUM(CASE WHEN status = 'borrowed' THEN 1 ELSE 0 END) as total_borrowed,
        SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) as total_returned,
        SUM(CASE WHEN status = 'borrowed' AND due_date < CURDATE() THEN 1 ELSE 0 END) as total_overdue
    FROM loans
    WHERE loan_date BETWEEN ? AND ?
");
$stmt->execute([$start_date, $end_date]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Buku paling populer
$stmt = $pdo->prepare("
    SELECT b.title, b.author, COUNT(l.id) as total_borrowed
    FROM loans l
    JOIN books b ON l.book_id = b.id
    WHERE l.loan_date BETWEEN ? AND ?
    GROUP BY l.book_id
    ORDER BY total_borrowed DESC
    LIMIT 5
");
$stmt->execute([$start_date, $end_date]);
$popularBooks = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Anggota paling aktif
$stmt = $pdo->prepare("
    SELECT u.fullname, u.username, COUNT(l.id) as total_loans
    FROM loans l
    JOIN users u ON l.user_id = u.id
    WHERE l.loan_date BETWEEN ? AND ?
    GROUP BY l.user_id
    ORDER BY total_loans DESC
    LIMIT 5
");
$stmt->execute([$start_date, $end_date]);
$activeMembers = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan - PustakaKita</title>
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

        /* Filter Box */
        .filter-box {
            background: white;
            border-radius: 12px;
            border: 1px solid #e0e0d8;
            padding: 1.5rem;
            margin-bottom: 2rem;
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            align-items: flex-end;
        }
        .filter-group label {
            display: block;
            font-size: 0.75rem;
            color: #7a9c7c;
            margin-bottom: 0.3rem;
        }
        .filter-group input {
            padding: 0.5rem;
            border: 1px solid #ccc;
            border-radius: 4px;
        }
        .btn-filter {
            background: #2c6e2f;
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 4px;
            cursor: pointer;
        }
        .btn-export {
            background: #e6a017;
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }
        .btn-export-excel { background: #2c6e2f; }
        .btn-export-pdf { background: #b85c5c; }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }
        .stat-card {
            background: white;
            padding: 1rem;
            border-radius: 10px;
            border: 1px solid #e0e0d8;
            text-align: center;
        }
        .stat-card .number {
            font-size: 2rem;
            font-weight: 600;
            color: #2c6e2f;
        }
        .stat-card .label {
            font-size: 0.75rem;
            color: #7a9c7c;
        }
        .stat-card.overdue .number { color: #b85c5c; }

        /* Tabel */
        .data-table {
            width: 100%;
            background: white;
            border-radius: 12px;
            border: 1px solid #e0e0d8;
            border-collapse: collapse;
            overflow: hidden;
            margin-bottom: 2rem;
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
        .status-returned { background: #2c6e2f; color: white; }

        /* Grid 2 kolom */
        .two-columns {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        .card {
            background: white;
            border-radius: 12px;
            border: 1px solid #e0e0d8;
            padding: 1.2rem;
        }
        .card h3 {
            font-size: 1rem;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #e0e0d8;
        }
        .rank-list {
            list-style: none;
        }
        .rank-item {
            display: flex;
            justify-content: space-between;
            padding: 0.5rem 0;
            border-bottom: 1px solid #f0f0ea;
        }
        .rank-number {
            background: #2c6e2f;
            color: white;
            border-radius: 50%;
            width: 22px;
            height: 22px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.7rem;
            margin-right: 0.5rem;
        }

        @media print {
            .sidebar, .filter-box, .logout-btn, .nav-menu, .btn-export {
                display: none;
            }
            .main-content {
                margin-left: 0;
                padding: 0;
            }
            .data-table {
                border: 1px solid #000;
            }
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
            <li class="nav-item"><a href="pengembalian.php">🔄 Pengembalian</a></li>
            <li class="nav-item active"><a href="laporan.php">📄 Laporan</a></li>
        </ul>
        <a href="logout.php" class="logout-btn">🚪 Logout</a>
    </div>

    <div class="main-content">
        <h1 class="page-title">📄 Laporan Perpustakaan</h1>

        <!-- Filter Tanggal -->
        <form method="GET" class="filter-box">
            <div class="filter-group">
                <label>Tanggal Awal</label>
                <input type="date" name="start_date" value="<?= $start_date ?>">
            </div>
            <div class="filter-group">
                <label>Tanggal Akhir</label>
                <input type="date" name="end_date" value="<?= $end_date ?>">
            </div>
            <button type="submit" class="btn-filter">📊 Tampilkan</button>
            <a href="export_excel.php?start_date=<?= $start_date ?>&end_date=<?= $end_date ?>" class="btn-export btn-export-excel">📎 Export Excel</a>
            <button onclick="window.print()" class="btn-export btn-export-pdf">🖨️ Cetak / PDF</button>
        </form>

        <!-- Statistik -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="number"><?= $stats['total_loans'] ?? 0 ?></div>
                <div class="label">Total Transaksi</div>
            </div>
            <div class="stat-card">
                <div class="number"><?= $stats['total_borrowed'] ?? 0 ?></div>
                <div class="label">Sedang Dipinjam</div>
            </div>
            <div class="stat-card">
                <div class="number"><?= $stats['total_returned'] ?? 0 ?></div>
                <div class="label">Sudah Dikembalikan</div>
            </div>
            <div class="stat-card overdue">
                <div class="number"><?= $stats['total_overdue'] ?? 0 ?></div>
                <div class="label">Terlambat</div>
            </div>
        </div>

        <!-- Grafik Sederhana: Buku Populer & Anggota Aktif -->
        <div class="two-columns">
            <div class="card">
                <h3>📚 Buku Paling Populer</h3>
                <?php if(count($popularBooks) > 0): ?>
                    <ul class="rank-list">
                        <?php $rank = 1; foreach($popularBooks as $book): ?>
                        <li class="rank-item">
                            <span>
                                <span class="rank-number"><?= $rank++ ?></span>
                                <?= htmlspecialchars($book['title']) ?>
                            </span>
                            <span class="category-count"><?= $book['total_borrowed'] ?> kali</span>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p style="color: #8ba08d;">Belum ada data peminjaman</p>
                <?php endif; ?>
            </div>

            <div class="card">
                <h3>👥 Anggota Paling Aktif</h3>
                <?php if(count($activeMembers) > 0): ?>
                    <ul class="rank-list">
                        <?php $rank = 1; foreach($activeMembers as $member): ?>
                        <li class="rank-item">
                            <span>
                                <span class="rank-number"><?= $rank++ ?></span>
                                <?= htmlspecialchars($member['fullname']) ?>
                            </span>
                            <span class="category-count"><?= $member['total_loans'] ?> kali</span>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p style="color: #8ba08d;">Belum ada data peminjaman</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Tabel Detail Peminjaman -->
        <h3 style="margin-bottom: 1rem;">📋 Detail Peminjaman (<?= date('d M Y', strtotime($start_date)) ?> - <?= date('d M Y', strtotime($end_date)) ?>)</h3>
        
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Peminjam</th>
                    <th>Buku</th>
                    <th>Penulis</th>
                    <th>Tgl Pinjam</th>
                    <th>Tgl Kembali</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if(count($loans) > 0): ?>
                    <?php foreach($loans as $loan): ?>
                        <tr>
                            <td><?= $loan['id'] ?></td>
                            <td><?= htmlspecialchars($loan['borrower_name']) ?></td>
                            <td><?= htmlspecialchars($loan['book_title']) ?></td>
                            <td><?= htmlspecialchars($loan['author']) ?></td>
                            <td><?= $loan['loan_date'] ?></td>
                            <td><?= $loan['return_date'] ?? '-' ?></td>
                            <td>
                                <span class="status-badge <?= $loan['status'] == 'borrowed' ? 'status-borrowed' : 'status-returned' ?>">
                                    <?= $loan['status'] == 'borrowed' ? 'Dipinjam' : 'Dikembalikan' ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" style="text-align: center;">Tidak ada data peminjaman pada periode ini</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</body>
</html>