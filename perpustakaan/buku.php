<?php
session_start();
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: index.php");
    exit();
}

require_once 'config/database.php';

// Proses Hapus Buku
if(isset($_GET['hapus'])) {
    $id = $_GET['hapus'];
    
    // Cek apakah buku sedang dipinjam
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM loans WHERE book_id = ? AND status = 'borrowed'");
    $stmt->execute([$id]);
    $isBorrowed = $stmt->fetchColumn();
    
    if($isBorrowed > 0) {
        $error = "Buku sedang dipinjam, tidak bisa dihapus!";
    } else {
        $stmt = $pdo->prepare("DELETE FROM books WHERE id = ?");
        $stmt->execute([$id]);
        $success = "Buku berhasil dihapus!";
    }
}

// Proses Tambah/Edit Buku (via POST)
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id = $_POST['id'] ?? null;
    $title = $_POST['title'];
    $author = $_POST['author'];
    $publisher = $_POST['publisher'];
    $year = $_POST['year'];
    $isbn = $_POST['isbn'];
    $category_id = $_POST['category_id'];
    $stock = $_POST['stock'];
    $description = $_POST['description'];
    
    if($id) {
        // Update buku
        // Hitung selisih stok untuk menyesuaikan available
        $stmt = $pdo->prepare("SELECT stock FROM books WHERE id = ?");
        $stmt->execute([$id]);
        $oldStock = $stmt->fetchColumn();
        $stockDiff = $stock - $oldStock;
        
        $stmt = $pdo->prepare("
            UPDATE books 
            SET title = ?, author = ?, publisher = ?, year = ?, isbn = ?, 
                category_id = ?, stock = ?, available = available + ?, description = ?
            WHERE id = ?
        ");
        $stmt->execute([$title, $author, $publisher, $year, $isbn, $category_id, $stock, $stockDiff, $description, $id]);
        $success = "Buku berhasil diupdate!";
    } else {
        // Tambah buku baru
        $stmt = $pdo->prepare("
            INSERT INTO books (title, author, publisher, year, isbn, category_id, stock, available, description) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$title, $author, $publisher, $year, $isbn, $category_id, $stock, $stock, $description]);
        $success = "Buku berhasil ditambahkan!";
    }
}

// Ambil data buku untuk diedit (jika ada parameter edit)
$editBook = null;
if(isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM books WHERE id = ?");
    $stmt->execute([$_GET['edit']]);
    $editBook = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Ambil semua kategori untuk dropdown
$stmt = $pdo->query("SELECT * FROM categories ORDER BY name");
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Ambil semua buku untuk ditampilkan
$search = $_GET['search'] ?? '';
if($search) {
    $stmt = $pdo->prepare("
        SELECT b.*, c.name as category_name 
        FROM books b 
        LEFT JOIN categories c ON b.category_id = c.id
        WHERE b.title LIKE ? OR b.author LIKE ?
        ORDER BY b.id DESC
    ");
    $stmt->execute(["%$search%", "%$search%"]);
} else {
    $stmt = $pdo->query("
        SELECT b.*, c.name as category_name 
        FROM books b 
        LEFT JOIN categories c ON b.category_id = c.id
        ORDER BY b.id DESC
    ");
}
$books = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Buku - PustakaKita</title>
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
        
        .btn-edit {
            background: #e6a017;
            color: white;
            padding: 0.3rem 0.7rem;
            border-radius: 4px;
            text-decoration: none;
            font-size: 0.8rem;
        }
        .btn-delete {
            background: #b85c5c;
            color: white;
            padding: 0.3rem 0.7rem;
            border-radius: 4px;
            text-decoration: none;
            font-size: 0.8rem;
        }
        .btn-edit:hover, .btn-delete:hover { opacity: 0.9; }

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
        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            padding: 0.5rem;
            border: 1px solid #ccc;
            border-radius: 4px;
        }
        .form-group input:focus, .form-group select:focus { outline: none; border-color: #2c6e2f; }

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

        .stock-badge {
            background: #2c6e2f;
            color: white;
            padding: 0.2rem 0.5rem;
            border-radius: 20px;
            font-size: 0.75rem;
        }
        .stock-low { background: #e6a017; }
        .stock-out { background: #b85c5c; }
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
            <li class="nav-item active"><a href="buku.php">📚 Manajemen Buku</a></li>
            <li class="nav-item"><a href="anggota.php">👥 Manajemen Anggota</a></li>
            <li class="nav-item"><a href="peminjaman.php">📥 Peminjaman</a></li>
            <li class="nav-item"><a href="pengembalian.php">🔄 Pengembalian</a></li>
            <li class="nav-item"><a href="laporan.php">📄 Laporan</a></li>
        </ul>
        <a href="logout.php" class="logout-btn">🚪 Logout</a>
    </div>

    <div class="main-content">
        <h1 class="page-title">📚 Manajemen Buku</h1>

        <?php if(isset($success)): ?>
            <div class="alert alert-success">✅ <?= $success ?></div>
        <?php endif; ?>
        <?php if(isset($error)): ?>
            <div class="alert alert-error">❌ <?= $error ?></div>
        <?php endif; ?>

        <!-- Form Tambah/Edit Buku -->
        <div class="form-card">
            <h3 style="margin-bottom: 1rem;"><?= $editBook ? '✏️ Edit Buku' : '📖 Tambah Buku Baru' ?></h3>
            <form method="POST">
                <input type="hidden" name="id" value="<?= $editBook['id'] ?? '' ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Judul Buku *</label>
                        <input type="text" name="title" required value="<?= htmlspecialchars($editBook['title'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Penulis *</label>
                        <input type="text" name="author" required value="<?= htmlspecialchars($editBook['author'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Penerbit</label>
                        <input type="text" name="publisher" value="<?= htmlspecialchars($editBook['publisher'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Tahun Terbit</label>
                        <input type="number" name="year" value="<?= htmlspecialchars($editBook['year'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>ISBN</label>
                        <input type="text" name="isbn" value="<?= htmlspecialchars($editBook['isbn'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Kategori</label>
                        <select name="category_id">
                            <option value="">-- Pilih Kategori --</option>
                            <?php foreach($categories as $cat): ?>
                                <option value="<?= $cat['id'] ?>" <?= (($editBook['category_id'] ?? '') == $cat['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($cat['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Stok *</label>
                        <input type="number" name="stock" required min="0" value="<?= $editBook['stock'] ?? '1' ?>">
                    </div>
                    <div class="form-group">
                        <label>Deskripsi</label>
                        <textarea name="description" rows="2"><?= htmlspecialchars($editBook['description'] ?? '') ?></textarea>
                    </div>
                </div>
                <div style="margin-top: 1rem; display: flex; gap: 0.5rem;">
                    <button type="submit" class="btn-primary"><?= $editBook ? 'Update Buku' : 'Simpan Buku' ?></button>
                    <?php if($editBook): ?>
                        <a href="buku.php" class="btn-edit" style="background: #6c757d;">Batal</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Daftar Buku -->
        <div class="search-bar">
            <form method="GET" style="display: flex; gap: 0.5rem;">
                <input type="text" name="search" placeholder="Cari judul atau penulis..." value="<?= htmlspecialchars($search) ?>">
                <button type="submit" class="btn-primary">🔍 Cari</button>
                <?php if($search): ?>
                    <a href="buku.php" class="btn-edit" style="background: #6c757d;">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th><th>Judul Buku</th><th>Penulis</th><th>Kategori</th><th>Stok</th><th>Tersedia</th><th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if(count($books) > 0): ?>
                    <?php foreach($books as $book): ?>
                        <tr>
                            <td><?= $book['id'] ?></td>
                            <td><strong><?= htmlspecialchars($book['title']) ?></strong></td>
                            <td><?= htmlspecialchars($book['author']) ?></td>
                            <td><?= htmlspecialchars($book['category_name'] ?? '-') ?></td>
                            <td>
                                <span class="stock-badge <?= $book['stock'] <= 0 ? 'stock-out' : ($book['stock'] <= 2 ? 'stock-low' : '') ?>">
                                    <?= $book['stock'] ?>
                                </span>
                            </td>
                            <td><?= $book['available'] ?></td>
                            <td>
                                <a href="?edit=<?= $book['id'] ?>" class="btn-edit">✏️ Edit</a>
                                <a href="?hapus=<?= $book['id'] ?>" class="btn-delete" onclick="return confirm('Yakin hapus buku ini?')">🗑️ Hapus</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="7" style="text-align: center;">Belum ada data buku</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</body>
</html>