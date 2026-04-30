<?php
require_once 'config/database.php';
session_start();

// ========== HANDLE LOGIN ==========
if ($_GET['action'] === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'];
    $password = md5($_POST['password']); // MD5 sederhana (bisa ganti dengan password_hash nanti)
    
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND password = ?");
    $stmt->execute([$username, $password]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user) {
        if ($user['status'] == 'inactive') {
            header("Location: index.php?error=inactive");
            exit();
        }
        
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['fullname'] = $user['fullname'];
        $_SESSION['role'] = $user['role'];
        
        if ($user['role'] == 'admin') {
            header("Location: dashboard-admin.php");
        } else {
            header("Location: dashboard-member.php");
        }
    } else {
        header("Location: index.php?error=invalid");
    }
    exit();
}

// ========== HANDLE LOGOUT ==========
if ($_GET['action'] === 'logout') {
    session_destroy();
    header("Location: index.php?logout=1");
    exit();
}

// File untuk menyimpan data
$bookFile = 'books.json';
$loanFile = 'loans.json';

// Inisialisasi data awal jika file belum ada
if (!file_exists($bookFile)) {
    $defaultBooks = [
        ['id' => 1, 'title' => 'Pulang', 'author' => 'Tere Liye', 'stock' => 3],
        ['id' => 2, 'title' => 'Laskar Pelangi', 'author' => 'Andrea Hirata', 'stock' => 2],
        ['id' => 3, 'title' => 'Bumi Manusia', 'author' => 'Pramoedya Ananta Toer', 'stock' => 1],
        ['id' => 4, 'title' => 'Filosofi Teras', 'author' => 'Henry Manampiring', 'stock' => 4],
        ['id' => 5, 'title' => 'Atomic Habits', 'author' => 'James Clear', 'stock' => 2],
        ['id' => 6, 'title' => 'Sapiens', 'author' => 'Yuval Noah Harari', 'stock' => 1]
    ];
    file_put_contents($bookFile, json_encode($defaultBooks, JSON_PRETTY_PRINT));
}

if (!file_exists($loanFile)) {
    file_put_contents($loanFile, json_encode([], JSON_PRETTY_PRINT));
}

// Baca data
function getBooks() {
    global $bookFile;
    $data = file_get_contents($bookFile);
    return json_decode($data, true);
}

function getLoans() {
    global $loanFile;
    $data = file_get_contents($loanFile);
    return json_decode($data, true);
}

function saveBooks($books) {
    global $bookFile;
    file_put_contents($bookFile, json_encode($books, JSON_PRETTY_PRINT));
}

function saveLoans($loans) {
    global $loanFile;
    file_put_contents($loanFile, json_encode($loans, JSON_PRETTY_PRINT));
}

// Ambil action dari request
$action = $_GET['action'] ?? '';

header('Content-Type: application/json');

if ($action === 'getBooks') {
    echo json_encode(getBooks());
    exit;
}

if ($action === 'getLoans') {
    $loans = getLoans();
    // Tambahkan judul buku untuk setiap peminjaman
    $books = getBooks();
    $booksById = [];
    foreach ($books as $book) {
        $booksById[$book['id']] = $book['title'];
    }
    foreach ($loans as &$loan) {
        $loan['bookTitle'] = $booksById[$loan['book_id']] ?? 'Buku tidak ditemukan';
    }
    echo json_encode($loans);
    exit;
}

if ($action === 'borrowBook') {
    $input = json_decode(file_get_contents('php://input'), true);
    $bookId = $input['book_id'];
    $borrower = trim($input['borrower']);
    
    if (empty($borrower)) {
        echo json_encode(['error' => 'Nama peminjam tidak boleh kosong']);
        exit;
    }
    
    $books = getBooks();
    $found = false;
    foreach ($books as &$book) {
        if ($book['id'] == $bookId) {
            if ($book['stock'] > 0) {
                $book['stock']--;
                $found = true;
                
                // Catat peminjaman
                $loans = getLoans();
                $newId = count($loans) > 0 ? max(array_column($loans, 'id')) + 1 : 1;
                $loans[] = [
                    'id' => $newId,
                    'book_id' => $bookId,
                    'borrower' => $borrower,
                    'date' => date('Y-m-d'),
                    'status' => 'dipinjam'
                ];
                saveLoans($loans);
                break;
            } else {
                echo json_encode(['error' => 'Stok buku habis']);
                exit;
            }
        }
    }
    if ($found) {
        saveBooks($books);
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'Buku tidak ditemukan']);
    }
    exit;
}

if ($action === 'returnBook') {
    $input = json_decode(file_get_contents('php://input'), true);
    $loanId = $input['loan_id'];
    
    $loans = getLoans();
    $found = false;
    $bookId = null;
    foreach ($loans as $key => $loan) {
        if ($loan['id'] == $loanId && $loan['status'] == 'dipinjam') {
            $bookId = $loan['book_id'];
            unset($loans[$key]); // hapus dari daftar peminjaman
            $found = true;
            break;
        }
    }
    
    if ($found) {
        // Urutkan ulang array setelah dihapus
        $loans = array_values($loans);
        saveLoans($loans);
        
        // Tambah stok buku
        $books = getBooks();
        foreach ($books as &$book) {
            if ($book['id'] == $bookId) {
                $book['stock']++;
                break;
            }
        }
        saveBooks($books);
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'Peminjaman tidak ditemukan']);
    }
    exit;
}

// Jika action tidak dikenal
echo json_encode(['error' => 'Action tidak dikenal']);