<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/app/db.php';

try {
    $db = fleetpass_db();
    $email = strtolower(trim((string)(getenv('FLEETPASS_ADMIN_EMAIL') ?: 'admin@fleetpass.local')));
    $configuredPassword = getenv('FLEETPASS_ADMIN_PASSWORD');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('FLEETPASS_ADMIN_EMAIL bukan alamat email yang valid.');
    }

    if ($configuredPassword !== false && strlen($configuredPassword) < 16) {
        throw new RuntimeException('FLEETPASS_ADMIN_PASSWORD harus memiliki minimal 16 karakter.');
    }

    $db->beginTransaction();
    $existing = $db->query('SELECT id, email, role FROM users FOR UPDATE')->fetchAll();
    if ($existing) {
        $admin = array_filter($existing, static function (array $user) use ($email): bool {
            return $user['role'] === 'admin' && strtolower((string)$user['email']) === $email;
        });
        if ($admin) {
            $db->commit();
            fwrite(STDOUT, "Akun Super Admin sudah tersedia: {$email}" . PHP_EOL);
            exit(0);
        }
        throw new RuntimeException('Tabel pengguna tidak kosong. Bersihkan data terlebih dahulu sebelum membuat akun awal.');
    }

    $password = $configuredPassword === false ? bin2hex(random_bytes(16)) : $configuredPassword;
    $statement = $db->prepare(
        "INSERT INTO users (full_name, email, password_hash, role, status)
         VALUES ('Super Admin', ?, ?, 'admin', 'active')"
    );
    $statement->execute([$email, password_hash($password, PASSWORD_DEFAULT)]);
    $db->commit();

    fwrite(STDOUT, "Akun Super Admin: {$email}" . PHP_EOL);
    if ($configuredPassword === false) {
        fwrite(STDOUT, "Kata sandi awal (simpan sekarang): {$password}" . PHP_EOL);
    } else {
        fwrite(STDOUT, 'Kata sandi awal memakai nilai FLEETPASS_ADMIN_PASSWORD.' . PHP_EOL);
    }
} catch (Throwable $error) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, 'Gagal membuat akun Super Admin: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
