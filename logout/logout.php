<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Cache-Control: no-store');

if (empty($_SESSION['login'])) {
    header('Location: /payroll/login/login.html');
    exit;
}

if (empty($_SESSION['csrf_logout'])) {
    $_SESSION['csrf_logout'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_logout'], $token)
    ) {
        http_response_code(403);
        exit('Sesi tidak valid. Muat ulang halaman logout.');
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $parameterCookie = session_get_cookie_params();

        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $parameterCookie['path'],
            'domain' => $parameterCookie['domain'],
            'secure' => $parameterCookie['secure'],
            'httponly' => $parameterCookie['httponly'],
            'samesite' => $parameterCookie['samesite'] ?? 'Lax'
        ]);
    }

    session_destroy();

    header('Location: /payroll/login/login.html');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    exit('Metode tidak didukung.');
}

$tokenHtml = htmlspecialchars(
    $_SESSION['csrf_logout'],
    ENT_QUOTES,
    'UTF-8'
);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Logout Payroll System</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #edf5f2;
            color: #20352e;
            display: grid;
            place-items: center;
            min-height: 100vh;
            margin: 0;
        }
        main {
            background: white;
            padding: 32px;
            border-radius: 20px;
            box-shadow: 0 8px 28px #0001;
            max-width: 360px;
        }
        button, a {
            display: inline-block;
            padding: 12px 18px;
            border-radius: 8px;
            border: 0;
            font-size: 16px;
            cursor: pointer;
            text-decoration: none;
        }
        button {
            background: #12695b;
            color: white;
        }
        a {
            background: #e5e7eb;
            color: #20352e;
        }
    </style>
</head>
<body>
    <main>
        <h2>Keluar dari akun?</h2>
        <p>Sesi Payroll System kamu akan diakhiri.</p>

        <form method="post">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= $tokenHtml ?>"
            >
            <button type="submit">Ya, keluar</button>
            <a href="/payroll/dashboard/dashboard.html">Batal</a>
        </form>
    </main>
</body>
</html>