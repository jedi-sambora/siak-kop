<?php

if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/config/bootstrap.php';

if ($argc !== 4 || !preg_match('/\A[a-zA-Z0-9._-]{3,64}\z/', $argv[1]) || trim($argv[2]) === '') {
    fwrite(STDERR, "Penggunaan: php bin/create-user.php USERNAME 'Nama Lengkap' KODE_ROLE (kata sandi dari stdin)\n");
    exit(1);
}
$role = strtoupper($argv[3]);
$roles = role_labels();
if (!isset($roles[$role])) {
    fwrite(STDERR, "Kode role tidak dikenal.\n");
    exit(1);
}
$input = fgets(STDIN);
$password = $input === false ? '' : rtrim($input, "\r\n");
if (strlen($password) < 12 || strlen($password) > 72 || strpos($password, "\0") !== false) {
    fwrite(STDERR, "Kata sandi harus berisi 12–72 byte tanpa karakter NUL.\n");
    exit(1);
}
try {
    query('INSERT INTO `user` (username, nama_user, password_hash, role) VALUES (?, ?, ?, ?)',
        array($argv[1], trim($argv[2]), password_hash($password, PASSWORD_DEFAULT), $role));
    fwrite(STDOUT, "Pengguna berhasil dibuat.\n");
} catch (Exception $error) {
    fwrite(STDERR, "Pembuatan pengguna gagal. Periksa koneksi, nama pengguna, dan kode role.\n");
    exit(1);
}
