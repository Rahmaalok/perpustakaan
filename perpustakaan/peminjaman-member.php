<?php
session_start();
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'member') {
    header("Location: index.php");
    exit();
}

require_once 'config/database.php';

$user_id = $_SESSION['user_id'];
$book_id = $_POST['book_id'] ?? null;

if(!$book_id) {
    header("Location: dashboard-member.php");
    exit();
}

// Cek apakah buku tersedia
$stmt = $pdo->prepare("SELECT available, title, author FROM books WHERE id = ?");
$stmt->execute([$book_id]);
$book = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$book) {
    $_SESSION['error'] = "Buku tidak ditemukan!";
    header("Location: dashboard-member.php");
    exit();
}

if($book['available'] <= 0) {
    $_SESSION['error'] = "Stok buku '{$book['title']}' sedang habis!";
    header("Location: dashboard-member.php");
    exit();
}

// Cek apakah anggota sedang meminjam lebih dari 3 buku
$stmt = $pdo->prepare("SELECT COUNT(*) FROM loans WHERE user_id = ? AND status = 'borrowed'");
$stmt->execute([$user_id]);
$activeLoans = $stmt->fetchColumn();

if($activeLoans >= 3) {
    $_SESSION['error'] = "Anda sudah meminjam 3 buku. Kembalikan dulu sebelum meminjam lagi.";
    header("Location: dashboard-member.php");
    exit();
}

// Cek apakah anggota pernah meminjam buku yang sama dan belum dikembalikan
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM loans 
    WHERE user_id = ? AND book_id = ? AND status = 'borrowed'
");
$stmt->execute([$user_id, $book_id]);
$alreadyBorrowed = $stmt->fetchColumn();

if($alreadyBorrowed > 0) {
    $_SESSION['error'] = "Anda sedang meminjam buku '{$book['title']}'! Kembalikan dulu sebelum meminjam lagi.";
    header("Location: dashboard-member.php");
    exit();
}

// Proses peminjaman
$pdo->beginTransaction();
try {
    // Kurangi stok available
    $stmt = $pdo->prepare("UPDATE books SET available = available - 1 WHERE id = ?");
    $stmt->execute([$book_id]);
    
    // Catat peminjaman
    $loan_date = date('Y-m-d');
    $due_date = date('Y-m-d', strtotime('+7 days'));
    
    $stmt = $pdo->prepare("
        INSERT INTO loans (user_id, book_id, loan_date, due_date, status) 
        VALUES (?, ?, ?, ?, 'borrowed')
    ");
    $stmt->execute([$user_id, $book_id, $loan_date, $due_date]);
    
    $pdo->commit();
    $_SESSION['success'] = "Buku '{$book['title']}' berhasil dipinjam! Harap dikembalikan sebelum {$due_date}.";
    
} catch(Exception $e) {
    $pdo->rollBack();
    $_SESSION['error'] = "Gagal meminjam buku: " . $e->getMessage();
}

header("Location: dashboard-member.php");
exit();
?>