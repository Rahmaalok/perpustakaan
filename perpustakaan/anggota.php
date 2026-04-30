<?php
session_start();
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: index.php");
    exit();
}

require_once 'config/database.php';

// Proses Hapus Anggota
if(isset($_GET['hapus'])) {
    $id = $_GET['hapus'];
    
    // Cek apakah anggota sedang meminjam buku
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM loans WHERE user_id = ? AND status = 'borrowed'");
    $stmt->execute([$id]);
    $hasLoan = $stmt->fetchColumn();
    
    if($hasLoan > 0) {
        $error = "Anggota sedang meminjam buku, tidak bisa dihapus!";
    } else {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'member'");
        $stmt->execute([$id]);
        $success = "Anggota berhasil dihapus!";
    }
}

// Proses Tambah/Edit Anggota
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id = $_POST['id'] ?? null;
    $username = $_POST['username'];
    $fullname = $_POST['fullname'];
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $address = $_POST['address'];
    $status = $_POST['status'];
    $password = $_POST['password'];
    
    if($id) {
        // Update anggota
        if(!empty($password)) {
            $stmt = $pdo->prepare("
                UPDATE users 
                SET username = ?, fullname = ?, email = ?, phone = ?, address = ?, status = ?, password = MD5(?)
                WHERE id = ? AND role = 'member'
            ");
            $stmt->execute([$username, $fullname, $email, $phone, $address, $status, $password, $id]);
        } else {
            $stmt = $pdo->prepare("
                UPDATE users 
                SET username = ?, fullname = ?, email = ?, phone = ?, address = ?, status = ?
                WHERE id = ? AND role = 'member'
            ");
            $stmt->execute([$username, $fullname, $email, $phone, $address, $status, $id]);
        }
        $success = "Anggota berhasil diupdate!";
    } else {
        // Tambah anggota baru
        // Cek username sudah ada atau belum
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if($stmt->fetchColumn() > 0) {
            $error = "Username sudah digunakan!";
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO users (username, password, fullname, email, phone, address, role, status) 
                VALUES (?, MD5(?), ?, ?, ?, ?, 'member', ?)
            ");
            $stmt->execute([$username, $password, $fullname, $email, $phone, $address, $status]);
            $success = "Anggota berhasil ditambahkan! Password default: " . $password;
        }
    }
}

// Proses Aktivasi/Nonaktif (toggle)
if(isset($_GET['toggle'])) {
    $id = $_GET['toggle'];
    $stmt = $pdo->prepare("
        UPDATE users 
        SET status = IF(status = 'active', 'inactive', 'active')
        WHERE id = ? AND role = 'member'
    ");
    $stmt->execute([$id]);
    $success = "Status anggota berhasil diubah!";
}

// Ambil data anggota untuk diedit
$editMember = null;
if(isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'member'");
    $stmt->execute([$_GET['edit']]);
    $editMember = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Ambil semua anggota (role = member)
$search = $_GET['search'] ?? '';
if($search) {
    $stmt = $pdo->prepare("
        SELECT * FROM users 
        WHERE role = 'member' 
        AND (username LIKE ? OR fullname LIKE ? OR email LIKE ?)
        ORDER BY id DESC
    ");
    $stmt->execute(["%$search%", "%$search%", "%$search%"]);
} else {
    $stmt = $pdo->query("
        SELECT * FROM users 
        WHERE role = 'member' 
        ORDER BY id DESC
    ");
}
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Statistik anggota
$stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'member' AND status = 'active'");
$activeMembers = $stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'member' AND status = 'inactive'");
$inactiveMembers = $stmt->fetchColumn();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Anggota - PustakaKita</title>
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
        .alert-info { background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }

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
        .btn-toggle {
            background: #6c757d;
            color: white;
            padding: 0.3rem 0.7rem;
            border-radius: 4px;
            text-decoration: none;
            font-size: 0.8rem;
        }
        .btn-edit:hover, .btn-delete:hover, .btn-toggle:hover { opacity: 0.9; }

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

        .status-badge {
            padding: 0.2rem 0.5rem;
            border-radius: 20px;
            font-size: 0.7rem;
        }
        .status-active { background: #d4edda; color: #155724; }
        .status-inactive { background: #f8d7da; color: #721c24; }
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
            <li class="nav-item active"><a href="anggota.php">👥 Manajemen Anggota</a></li>
            <li class="nav-item"><a href="peminjaman.php">📥 Peminjaman</a></li>
            <li class="nav-item"><a href="pengembalian.php">🔄 Pengembalian</a></li>
            <li class="nav-item"><a href="laporan.php">📄 Laporan</a></li>
        </ul>
        <a href="logout.php" class="logout-btn">🚪 Logout</a>
    </div>

    <div class="main-content">
        <h1 class="page-title">👥 Manajemen Anggota</h1>

        <?php if(isset($success)): ?>
            <div class="alert alert-success">✅ <?= $success ?></div>
        <?php endif; ?>
        <?php if(isset($error)): ?>
            <div class="alert alert-error">❌ <?= $error ?></div>
        <?php endif; ?>

        <!-- Statistik Mini -->
        <div class="stats-mini">
            <div class="stat-mini-card">
                <div class="label">Total Anggota</div>
                <div class="value"><?= count($members) ?></div>
            </div>
            <div class="stat-mini-card">
                <div class="label">✅ Aktif</div>
                <div class="value"><?= $activeMembers ?></div>
            </div>
            <div class="stat-mini-card">
                <div class="label">❌ Nonaktif</div>
                <div class="value"><?= $inactiveMembers ?></div>
            </div>
        </div>

        <!-- Form Tambah/Edit Anggota -->
        <div class="form-card">
            <h3 style="margin-bottom: 1rem;"><?= $editMember ? '✏️ Edit Anggota' : '👤 Tambah Anggota Baru' ?></h3>
            <form method="POST">
                <input type="hidden" name="id" value="<?= $editMember['id'] ?? '' ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Username *</label>
                        <input type="text" name="username" required value="<?= htmlspecialchars($editMember['username'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Password <?= $editMember ? '(kosongkan jika tidak diubah)' : '*' ?></label>
                        <input type="password" name="password" <?= $editMember ? '' : 'required' ?>>
                    </div>
                    <div class="form-group">
                        <label>Nama Lengkap *</label>
                        <input type="text" name="fullname" required value="<?= htmlspecialchars($editMember['fullname'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" value="<?= htmlspecialchars($editMember['email'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>No. Telepon</label>
                        <input type="text" name="phone" value="<?= htmlspecialchars($editMember['phone'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Alamat</label>
                        <textarea name="address" rows="2"><?= htmlspecialchars($editMember['address'] ?? '') ?></textarea>
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status">
                            <option value="active" <?= (($editMember['status'] ?? 'active') == 'active') ? 'selected' : '' ?>>Aktif</option>
                            <option value="inactive" <?= (($editMember['status'] ?? '') == 'inactive') ? 'selected' : '' ?>>Nonaktif</option>
                        </select>
                    </div>
                </div>
                <div style="margin-top: 1rem; display: flex; gap: 0.5rem;">
                    <button type="submit" class="btn-primary"><?= $editMember ? 'Update Anggota' : 'Simpan Anggota' ?></button>
                    <?php if($editMember): ?>
                        <a href="anggota.php" class="btn-edit" style="background: #6c757d;">Batal</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Daftar Anggota -->
        <div class="search-bar">
            <form method="GET" style="display: flex; gap: 0.5rem;">
                <input type="text" name="search" placeholder="Cari username, nama, atau email..." value="<?= htmlspecialchars($search) ?>">
                <button type="submit" class="btn-primary">🔍 Cari</button>
                <?php if($search): ?>
                    <a href="anggota.php" class="btn-edit" style="background: #6c757d;">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th><th>Username</th><th>Nama Lengkap</th><th>Email</th><th>No. Telepon</th><th>Status</th><th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if(count($members) > 0): ?>
                    <?php foreach($members as $member): ?>
                        <tr>
                            <td><?= $member['id'] ?></td>
                            <td><?= htmlspecialchars($member['username']) ?></td>
                            <td><strong><?= htmlspecialchars($member['fullname']) ?></strong></td>
                            <td><?= htmlspecialchars($member['email'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($member['phone'] ?? '-') ?></td>
                            <td>
                                <span class="status-badge <?= $member['status'] == 'active' ? 'status-active' : 'status-inactive' ?>">
                                    <?= $member['status'] == 'active' ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                             </td>
                            <td>
                                <a href="?edit=<?= $member['id'] ?>" class="btn-edit">✏️ Edit</a>
                                <a href="?toggle=<?= $member['id'] ?>" class="btn-toggle" onclick="return confirm('Ubah status anggota ini?')">
                                    <?= $member['status'] == 'active' ? '🔒 Nonaktifkan' : '✅ Aktifkan' ?>
                                </a>
                                <a href="?hapus=<?= $member['id'] ?>" class="btn-delete" onclick="return confirm('Yakin hapus anggota ini?')">🗑️ Hapus</a>
                             </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="7" style="text-align: center;">Belum ada data anggota</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</body>
</html>