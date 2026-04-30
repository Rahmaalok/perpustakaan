<?php
session_start();
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: index.php");
    exit();
}

require_once 'config/database.php';

$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-d');

$stmt = $pdo->prepare("
    SELECT 
        l.id,
        u.fullname as peminjam,
        b.title as judul_buku,
        b.author as penulis,
        l.loan_date as tgl_pinjam,
        l.due_date as jatuh_tempo,
        l.return_date as tgl_kembali,
        l.status
    FROM loans l
    JOIN users u ON l.user_id = u.id
    JOIN books b ON l.book_id = b.id
    WHERE l.loan_date BETWEEN ? AND ?
    ORDER BY l.loan_date DESC
");
$stmt->execute([$start_date, $end_date]);
$loans = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Set header untuk export Excel
header("Content-Type: application/vnd.ms-excel");
header("Content-Disposition: attachment; filename=laporan_perpustakaan_" . date('Y-m-d') . ".xls");

echo "<table border='1'>";
echo "<tr>
        <th>ID</th>
        <th>Peminjam</th>
        <th>Judul Buku</th>
        <th>Penulis</th>
        <th>Tgl Pinjam</th>
        <th>Jatuh Tempo</th>
        <th>Tgl Kembali</th>
        <th>Status</th>
      </tr>";

foreach($loans as $loan) {
    $status = $loan['status'] == 'borrowed' ? 'Dipinjam' : 'Dikembalikan';
    echo "<tr>
            <td>{$loan['id']}</td>
            <td>{$loan['peminjam']}</td>
            <td>{$loan['judul_buku']}</td>
            <td>{$loan['penulis']}</td>
            <td>{$loan['tgl_pinjam']}</td>
            <td>{$loan['jatuh_tempo']}</td>
            <td>{$loan['tgl_kembali']}</td>
            <td>{$status}</td>
          </tr>";
}
echo "</table>";
?>