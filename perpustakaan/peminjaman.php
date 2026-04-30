<?php
session_start();
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: index.php");
    exit();
}

require_once 'config/database.php';

// Proses Peminjaman
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['pinjam'])) {
    $user_id = $_POST['user_id'];
    $book_id = $_POST['book_id'];
    $loan_date = $_POST['loan_date'];
    $due_date = $_POST['due_date'];
    
    // Cek apakah buku tersedia
    $stmt = $pdo->prepare("SELECT available, title FROM books WHERE id = ?");
    $stmt->execute([$book_id]);
    $book = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if($book['available'] <= 0) {
        $error = "Stok buku '{$book['title']}' habis!";
    } else {
        // Mulai transaksi
        $pdo->beginTransaction();
        try {
            // Kurangi stok available
            $stmt = $pdo->prepare("UPDATE books SET available = available - 1 WHERE id = ?");
            $stmt->execute([$book_id]);
            
            // Catat peminjaman
            $stmt = $pdo->prepare("
                INSERT INTO loans (user_id, book_id, loan_date, due_date, status) 
                VALUES (?, ?, ?, ?, 'borrowed')
            ");
            $stmt->execute([$user_id, $book_id, $loan_date, $due_date]);
            
            $pdo->commit();
            $success = "Buku berhasil dipinjamkan!";
        } catch(Exception $e) {
            $pdo->rollBack();
            $error = "Gagal memproses peminjaman: " . $e->getMessage();
        }
    }
}

// Ambil daftar anggota (hanya yang aktif)
$stmt = $pdo->query("SELECT id, username, fullname FROM users WHERE role = 'member' AND status = 'active' ORDER BY fullname");
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Ambil daftar buku yang tersedia (available > 0)
$stmt = $pdo->query("
    SELECT b.id, b.title, b.author, b.available, c.name as category_name 
    FROM books b 
    LEFT JOIN categories c ON b.category_id = c.id
    WHERE b.available > 0 
    ORDER BY b.title
");
$books = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Ambil daftar peminjaman aktif (belum dikembalikan)
$stmt = $pdo->query("
    SELECT l.*, u.fullname as borrower_name, b.title as book_title 
    FROM loans l
    JOIN users u ON l.user_id = u.id
    JOIN books b ON l.book_id = b.id
    WHERE l.status = 'borrowed'
    ORDER BY l.loan_date DESC
");
$activeLoans = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Peminjaman Buku - PustakaKita</title>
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

        /* Button */
        .btn-primary {
            background: #2c6e2f;
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 6px;
            cursor: pointer;
        }
        .btn-primary:hover { background: #1e5220; }

        /* Form */
        .form-card {
            background: white;
            border-radius: 12px;
            border: 1px solid #e0e0d8;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
        }
        .form-group label {
            display: block;
            margin-bottom: 0.3rem;
            font-size: 0.8rem;
            color: #2c3e2f;
        }
        .form-group select, .form-group input {
            width: 100%;
            padding: 0.5rem;
            border: 1px solid #ccc;
            border-radius: 4px;
        }
        .form-group select:focus, .form-group input:focus { outline: none; border-color: #2c6e2f; }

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
            background: #e6a017;
            color: white;
        }
        
        .due-soon {
            color: #e6a017;
            font-weight: 500;
        }
        .due-overdue {
            color: #b85c5c;
            font-weight: 500;
        }

        .info-box {
            background: #e8f0e5;
            padding: 0.8rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            font-size: 0.85rem;
            color: #2c3e2f;
        }
        
        .info-box ul {
            margin-left: 1.5rem;
            margin-top: 0.3rem;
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
            <li class="nav-item active"><a href="peminjaman.php">📥 Peminjaman</a></li>
            <li class="nav-item"><a href="pengembalian.php">🔄 Pengembalian</a></li>
            <li class="nav-item"><a href="laporan.php">📄 Laporan</a></li>
        </ul>
        <a href="logout.php" class="logout-btn">🚪 Logout</a>
    </div>

    <div class="main-content">
        <h1 class="page-title">📥 Peminjaman Buku</h1>

        <?php if(isset($success)): ?>
            <div class="alert alert-success">✅ <?= $success ?></div>
        <?php endif; ?>
        <?php if(isset($error)): ?>
            <div class="alert alert-error">❌ <?= $error ?></div>
        <?php endif; ?>

        <!-- Form Peminjaman -->
        <div class="form-card">
            <h3 style="margin-bottom: 1rem;">📖 Form Peminjaman Buku</h3>
            <form method="POST">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Pilih Anggota *</label>
                        <select name="user_id" required>
                            <option value="">-- Pilih Anggota --</option>
                            <?php foreach($members as $member): ?>
                                <option value="<?= $member['id'] ?>"><?= htmlspecialchars($member['fullname']) ?> (<?= $member['username'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Pilih Buku *</label>
                        <select name="book_id" required>
                            <option value="">-- Pilih Buku --</option>
                            <?php foreach($books as $book): ?>
                                <option value="<?= $book['id'] ?>">
                                    <?= htmlspecialchars($book['title']) ?> - <?= $book['author'] ?> (Stok: <?= $book['available'] ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Tanggal Pinjam *</label>
                        <input type="date" name="loan_date" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Tanggal Jatuh Tempo *</label>
                        <input type="date" name="due_date" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required>
                    </div>
                </div>
                <div style="margin-top: 1rem;">
                    <button type="submit" name="pinjam" class="btn-primary">📥 Proses Peminjaman</button>
                </div>
            </form>
        </div>

        <!-- Daftar Peminjaman Aktif -->
        <h3 style="margin-bottom: 1rem;">📋 Daftar Peminjaman Aktif</h3>
        
        <?php if(count($activeLoans) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Peminjam</th>
                        <th>Buku</th>
                        <th>Tanggal Pinjam</th>
                        <th>Jatuh Tempo</th>
                        <th>Sisa Hari</th>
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
                            <td><?= $loan['id'] ?></td>
                            <td><?= htmlspecialchars($loan['borrower_name']) ?></td>
                            <td><?= htmlspecialchars($loan['book_title']) ?></td>
                            <td><?= $loan['loan_date'] ?></td>
                            <td class="<?= $isOverdue ? 'due-overdue' : ($daysLeft <= 3 ? 'due-soon' : '') ?>">
                                <?= $loan['due_date'] ?>
                            </td>
                            <td class="<?= $isOverdue ? 'due-overdue' : ($daysLeft <= 3 ? 'due-soon' : '') ?>">
                                <?php if($isOverdue): ?>
                                    ⚠️ Terlambat <?= $daysLeft ?> hari
                                <?php elseif($daysLeft == 0): ?>
                                    ⚠️ Jatuh tempo hari ini
                                <?php else: ?>
                                    <?= $daysLeft ?> hari lagi
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="status-badge">Dipinjam</span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div class="info-box">
                📭 Belum ada peminjaman aktif.
            </div>
        <?php endif; ?>

        <!-- Informasi -->
        <div class="info-box" style="margin-top: 1rem;">
            <strong>ℹ️ Informasi:</strong>
            <ul>
                <li>Jatuh tempo default adalah 7 hari dari tanggal pinjam</li>
                <li>Stok buku akan berkurang otomatis saat dipinjam</li>
                <li>Buku yang sedang dipinjam tidak bisa dipinjam oleh anggota lain</li>
                <li>Untuk mengembalikan buku, buka menu <strong>Pengembalian</strong></li>
            </ul>
        </div>
    </div>
</body>
</html>