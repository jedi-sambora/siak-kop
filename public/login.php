<?php
require dirname(__DIR__) . '/config/bootstrap.php';
web_session();
$message = '';
try {
    if (current_user()) {
        header('Location: index.php', true, 303);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        if (!csrf_valid()) {
            http_response_code(403);
            $message = 'Sesi formulir kedaluwarsa. Silakan masuk kembali.';
        } elseif (!preg_match('/\A[a-zA-Z0-9._-]{3,64}\z/', $username) || strlen($password) > 72 || strpos($password, "\0") !== false) {
            $message = 'Nama pengguna atau kata sandi salah.';
        } else {
            $profile = access_schema_ready() ? ' LEFT JOIN user_access_profiles p ON p.user_id = u.id_user' : '';
            $active = $profile !== '' ? ' AND COALESCE(p.active, 1) = 1' : '';
            $row = query('SELECT u.id_user AS id, u.password_hash FROM `user` u' . $profile . ' WHERE u.username = ?' . $active,
                array($username))->fields;
            $hash = $row ? $row['password_hash'] : '$2y$10$KC4UG7l5.B1fuwgHehKtcOrKDZkNkqT68XFQYuLHQbL1xkjtkZLpe';
            if (password_verify($password, $hash) && $row) {
                audit($row['id'], 'LOGIN', (string) $row['id']);
                session_regenerate_id(true);
                unset($_SESSION['csrf']);
                $_SESSION['user_id'] = $row['id'];
                header('Location: index.php', true, 303);
                exit;
            }
            $message = 'Nama pengguna atau kata sandi salah.';
        }
    }
} catch (Exception $error) {
    http_response_code(503);
    $message = 'Layanan masuk sedang tidak tersedia. Hubungi administrator.';
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Masuk · SIAK-KOP</title>
    <link rel="icon" type="image/png" sizes="64x64" href="favicon.png">
    <link rel="stylesheet" href="asset.php/fa/css/all.min.css">
    <link rel="stylesheet" href="app.css?v=<?= (int) filemtime(__DIR__ . '/app.css') ?>">
    <script src="login.js" defer></script>
</head>
<body class="login-page">
    <main class="login-layout">
        <section class="login-brand">
            <div class="brand"><span class="brand-icon"><i class="fa-solid fa-building-columns" aria-hidden="true"></i></span><span>SIAK-KOP</span></div>
            <div class="login-intro">
                <p>KOPKAR DOMUSINDO PERDANA</p>
                <h1>Sistem Informasi<br>Akuntansi Koperasi</h1>
                <div class="brand-rule"></div>
            </div>
            <span class="network"><i class="fa-solid fa-network-wired" aria-hidden="true"></i> Jaringan internal koperasi</span>
        </section>
        <section class="login-content" aria-labelledby="login-title">
            <form method="post" class="login-form">
                <h2 id="login-title">Masuk ke SIAK-KOP</h2>
                <p class="muted">Gunakan akun yang diberikan administrator.</p>
                <?php if ($message !== ''): ?><p class="error" role="alert"><?= e($message) ?></p><?php endif; ?>
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <label for="username">Nama pengguna</label>
                <input id="username" name="username" autocomplete="username" maxlength="64" required>
                <label for="password">Kata sandi</label>
                <div class="password-field">
                    <input id="password" name="password" type="password" autocomplete="current-password" required>
                    <button type="button" id="password-toggle" aria-controls="password" aria-label="Tampilkan kata sandi" title="Tampilkan kata sandi" hidden>
                        <i class="fa-solid fa-eye" aria-hidden="true"></i>
                    </button>
                </div>
                <button type="submit" class="primary">Masuk</button>
            </form>
        </section>
    </main>
</body>
</html>
