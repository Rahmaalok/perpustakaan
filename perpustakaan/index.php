<?php
session_start();
// Jika sudah login, redirect ke dashboard masing-masing
if(isset($_SESSION['user_id'])) {
    if($_SESSION['role'] == 'admin') {
        header("Location: dashboard-admin.php");
    } else {
        header("Location: dashboard-member.php");
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - PustakaKita</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #e8f0e5;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .login-container {
            background: white;
            padding: 2rem;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            width: 100%;
            max-width: 400px;
        }

        .logo {
            text-align: center;
            margin-bottom: 2rem;
        }

        .logo h1 {
            font-size: 1.8rem;
            font-weight: 400;
            color: #2c6e2f;
        }

        .logo h1 span {
            font-weight: 300;
            color: #5a8f5c;
        }

        .logo p {
            color: #7a9c7c;
            font-size: 0.8rem;
            margin-top: 0.3rem;
        }

        .form-group {
            margin-bottom: 1.2rem;
        }

        label {
            display: block;
            margin-bottom: 0.4rem;
            color: #2c3e2f;
            font-size: 0.85rem;
        }

        input, select {
            width: 100%;
            padding: 0.7rem;
            border: 1px solid #ccc;
            border-radius: 6px;
            font-size: 0.9rem;
        }

        input:focus, select:focus {
            outline: none;
            border-color: #2c6e2f;
        }

        .btn-login {
            width: 100%;
            background: #2c6e2f;
            color: white;
            border: none;
            padding: 0.7rem;
            border-radius: 6px;
            font-size: 1rem;
            cursor: pointer;
            margin-top: 0.5rem;
        }

        .btn-login:hover {
            background: #1e5220;
        }

        .alert {
            padding: 0.7rem;
            border-radius: 6px;
            margin-bottom: 1rem;
            font-size: 0.85rem;
        }

        .alert-error {
            background: #fde2e2;
            color: #b85c5c;
            border: 1px solid #f5c6c6;
        }

        .alert-success {
            background: #e2fae2;
            color: #2c6e2f;
            border: 1px solid #b8dfb8;
        }

        .info-text {
            text-align: center;
            margin-top: 1rem;
            font-size: 0.75rem;
            color: #8ba08d;
        }

        hr {
            margin: 1rem 0;
            border: none;
            border-top: 1px solid #e0e0d8;
        }

        .demo-credentials {
            background: #f5f5f0;
            padding: 0.8rem;
            border-radius: 6px;
            font-size: 0.75rem;
            margin-top: 1rem;
        }

        .demo-credentials p {
            margin: 0.2rem 0;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="logo">
            <h1>Pustaka<span>Kita</span></h1>
            <p>Sistem Informasi Perpustakaan</p>
        </div>

        <?php if(isset($_GET['error'])): ?>
            <div class="alert alert-error">
                <?php 
                    switch($_GET['error']) {
                        case 'invalid':
                            echo '❌ Username atau password salah!';
                            break;
                        case 'inactive':
                            echo '⚠️ Akun Anda nonaktif. Silakan hubungi admin.';
                            break;
                        default:
                            echo '❌ Login gagal!';
                    }
                ?>
            </div>
        <?php endif; ?>

        <?php if(isset($_GET['logout'])): ?>
            <div class="alert alert-success">
                ✅ Anda berhasil logout.
            </div>
        <?php endif; ?>

        <form method="POST" action="api.php?action=login">
            <div class="form-group">
                <label>Username</label>
                <input type="text" name="username" required placeholder="Masukkan username">
            </div>
            <div class="form-group">
                <label>Password</label>
                <input type="password" name="password" required placeholder="Masukkan password">
            </div>
            <button type="submit" class="btn-login">Login</button>
        </form>

        <div class="info-text">
            PustakaKita — Buku adalah jendela dunia
        </div>
    </div>
</body>
</html>