<?php
require_once __DIR__ . '/app/db.php';
require_once __DIR__ . '/app/session.php';

ini_set('session.use_strict_mode', '1');
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params([
    'httponly' => true,
    'secure' => $isHttps,
    'samesite' => 'Lax',
]);
if (!session_set_save_handler(new FleetPassDatabaseSessionHandler(), true) || !session_start()) {
    throw new RuntimeException('Sesi pengguna tidak dapat dimulai.');
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function request_data(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return $_POST;
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        respond(400, ['error' => 'Format permintaan tidak valid.']);
    }

    return $data;
}

function current_user(): ?array
{
    return isset($_SESSION['user']) && is_array($_SESSION['user'])
        ? $_SESSION['user']
        : null;
}

function require_user(): array
{
    $user = current_user();
    if ($user === null) {
        respond(401, ['error' => 'Silakan masuk terlebih dahulu.']);
    }
    return $user;
}

function require_staff(): array
{
    $user = require_user();
    if (!in_array($user['role'], ['admin', 'station_staff'], true)) {
        respond(403, ['error' => 'Akses hanya untuk petugas FleetPass.']);
    }
    return $user;
}

function verify_csrf(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $stored = $_SESSION['csrf_token'] ?? '';
    if ($stored === '' || !hash_equals($stored, $sent)) {
        respond(403, ['error' => 'Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.']);
    }
}

function required_string(array $data, string $key, int $maxLength): string
{
    $value = trim((string)($data[$key] ?? ''));
    if ($value === '' || mb_strlen($value) > $maxLength) {
        respond(422, ['error' => 'Kolom ' . $key . ' wajib diisi dan maksimal ' . $maxLength . ' karakter.']);
    }
    return $value;
}

function parse_datetime($value, bool $required = true): ?string
{
    $value = trim((string)$value);
    if ($value === '') {
        if ($required) {
            respond(422, ['error' => 'Tanggal dan waktu sewa wajib diisi.']);
        }
        return null;
    }

    $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value)
        ?: DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value)
        ?: DateTimeImmutable::createFromFormat('Y-m-d H:i', $value);
    if (!$date) {
        respond(422, ['error' => 'Format tanggal dan waktu tidak valid.']);
    }
    return $date->format('Y-m-d H:i:s');
}

function public_user(array $user): array
{
    unset($user['password_hash']);
    return $user;
}

try {
    $db = fleetpass_db();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $action = (string)($_GET['action'] ?? '');

    if ($method === 'GET' && $action === 'session') {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        respond(200, [
            'user' => current_user(),
            'csrfToken' => $_SESSION['csrf_token'],
        ]);
    }

    if ($method === 'GET' && $action === 'vehicles') {
        $stmt = $db->query(
            "SELECT v.id, v.category_id, v.plate_number, v.make, v.model, v.trim_name, v.passenger_capacity,
                    v.daily_rate, v.status, c.name AS category
             FROM vehicles v
             JOIN vehicle_categories c ON c.id = v.category_id
             WHERE v.status <> 'inactive'
             ORDER BY v.make, v.model"
        );
        respond(200, ['vehicles' => $stmt->fetchAll()]);
    }

    if ($method === 'GET' && $action === 'availability') {
        $vehicleId = filter_var($_GET['vehicleId'] ?? null, FILTER_VALIDATE_INT);
        $startsAt = parse_datetime($_GET['startsAt'] ?? '');
        $endsAt = parse_datetime($_GET['endsAt'] ?? '');
        if (!$vehicleId || $endsAt <= $startsAt) {
            respond(422, ['error' => 'Unit atau rentang jadwal tidak valid.']);
        }
        $vehicleStmt = $db->prepare('SELECT status FROM vehicles WHERE id = ?');
        $vehicleStmt->execute([$vehicleId]);
        $vehicleStatus = $vehicleStmt->fetchColumn();
        if ($vehicleStatus === false) {
            respond(404, ['error' => 'Unit tidak ditemukan.']);
        }
        if (!in_array($vehicleStatus, ['available', 'reserved'], true)) {
            respond(200, ['conflict' => true, 'reason' => 'Unit sedang tidak tersedia untuk disewa.']);
        }
        $overlap = $db->prepare(
            "SELECT COUNT(*) FROM reservations
             WHERE vehicle_id = ?
               AND status IN ('pending_approval', 'awaiting_payment', 'confirmed', 'ongoing')
               AND starts_at < ? AND ends_at > ?"
        );
        $overlap->execute([$vehicleId, $endsAt, $startsAt]);
        $hasConflict = (int)$overlap->fetchColumn() > 0;
        respond(200, [
            'conflict' => $hasConflict,
            'reason' => $hasConflict ? 'Unit sudah memiliki reservasi aktif pada rentang waktu yang dipilih.' : '',
        ]);
    }

    if ($method === 'GET' && $action === 'categories') {
        $stmt = $db->query('SELECT id, name FROM vehicle_categories ORDER BY name');
        respond(200, ['categories' => $stmt->fetchAll()]);
    }

    if ($method === 'GET' && $action === 'reservations') {
        $user = require_user();
        if (in_array($user['role'], ['admin', 'station_staff'], true)) {
            $stmt = $db->query(
                "SELECT r.*, u.full_name AS customer_name, v.plate_number, v.make, v.model
                 FROM reservations r
                 JOIN users u ON u.id = r.customer_id
                 LEFT JOIN vehicles v ON v.id = r.vehicle_id
                 ORDER BY r.created_at DESC LIMIT 200"
            );
        } elseif ($user['role'] === 'driver') {
            $stmt = $db->prepare(
                "SELECT r.*, u.full_name AS customer_name, v.plate_number, v.make, v.model
                 FROM reservations r
                 JOIN users u ON u.id = r.customer_id
                 LEFT JOIN vehicles v ON v.id = r.vehicle_id
                 WHERE r.driver_id = :user_id
                 ORDER BY r.created_at DESC LIMIT 200"
            );
            $stmt->execute(['user_id' => $user['id']]);
        } else {
            $stmt = $db->prepare(
                "SELECT r.*, u.full_name AS customer_name, v.plate_number, v.make, v.model
                 FROM reservations r
                 JOIN users u ON u.id = r.customer_id
                 LEFT JOIN vehicles v ON v.id = r.vehicle_id
                 WHERE r.customer_id = :user_id
                 ORDER BY r.created_at DESC LIMIT 200"
            );
            $stmt->execute(['user_id' => $user['id']]);
        }
        respond(200, ['reservations' => $stmt->fetchAll()]);
    }

    if ($method === 'GET' && $action === 'approvals') {
        require_staff();
        $stmt = $db->query(
            "SELECT r.id, r.booking_code, r.starts_at, r.ends_at, r.destination, r.estimated_total,
                    r.status, u.full_name AS customer_name, u.phone, v.plate_number, v.make, v.model
             FROM reservations r
             JOIN users u ON u.id = r.customer_id
             LEFT JOIN vehicles v ON v.id = r.vehicle_id
             WHERE r.status = 'pending_approval'
             ORDER BY r.created_at ASC"
        );
        respond(200, ['approvals' => $stmt->fetchAll()]);
    }

    if ($method === 'GET' && $action === 'reschedules') {
        require_staff();
        $stmt = $db->query(
            "SELECT rr.id, rr.reservation_id, rr.proposed_starts_at, rr.proposed_ends_at,
                    rr.reason, rr.note, r.booking_code, u.full_name AS customer_name
             FROM reservation_reschedules rr
             JOIN reservations r ON r.id = rr.reservation_id
             JOIN users u ON u.id = r.customer_id
             WHERE rr.status = 'pending'
             ORDER BY rr.created_at ASC"
        );
        respond(200, ['reschedules' => $stmt->fetchAll()]);
    }

    if ($method === 'GET' && $action === 'maintenance') {
        require_staff();
        $stmt = $db->query(
            "SELECT m.*, v.plate_number, v.make, v.model, mv.name AS vendor_name
             FROM maintenance_jobs m
             JOIN vehicles v ON v.id = m.vehicle_id
             LEFT JOIN maintenance_vendors mv ON mv.id = m.vendor_id
             ORDER BY m.start_date DESC, m.id DESC LIMIT 200"
        );
        respond(200, ['maintenance' => $stmt->fetchAll()]);
    }

    if ($method === 'GET' && $action === 'maintenance_vendors') {
        require_staff();
        $stmt = $db->query(
            "SELECT id, name FROM maintenance_vendors WHERE status = 'active' ORDER BY name"
        );
        respond(200, ['vendors' => $stmt->fetchAll()]);
    }

    if ($method === 'GET' && $action === 'handovers') {
        require_staff();
        $stmt = $db->query(
            "SELECT h.*, r.booking_code, v.plate_number, v.make, v.model, u.full_name AS recorded_by_name
             FROM handover_events h
             JOIN reservations r ON r.id = h.reservation_id
             JOIN vehicles v ON v.id = h.vehicle_id
             LEFT JOIN users u ON u.id = h.recorded_by
             ORDER BY h.recorded_at DESC LIMIT 200"
        );
        respond(200, ['handovers' => $stmt->fetchAll()]);
    }

    if ($method === 'GET' && $action === 'payments') {
        $user = require_user();
        if (in_array($user['role'], ['admin', 'station_staff'], true)) {
            $stmt = $db->query(
                "SELECT p.*, r.booking_code, u.full_name AS customer_name
                 FROM payments p
                 JOIN reservations r ON r.id = p.reservation_id
                 JOIN users u ON u.id = r.customer_id
                 ORDER BY p.created_at DESC LIMIT 200"
            );
        } else {
            $stmt = $db->prepare(
                "SELECT p.*, r.booking_code, u.full_name AS customer_name
                 FROM payments p
                 JOIN reservations r ON r.id = p.reservation_id
                 JOIN users u ON u.id = r.customer_id
                 WHERE r.customer_id = ?
                 ORDER BY p.created_at DESC LIMIT 200"
            );
            $stmt->execute([$user['id']]);
        }
        respond(200, ['payments' => $stmt->fetchAll()]);
    }

    if ($method === 'GET' && $action === 'notification_count') {
        $user = require_user();
        $stmt = $db->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL');
        $stmt->execute([$user['id']]);
        respond(200, ['count' => (int)$stmt->fetchColumn()]);
    }

    if ($method === 'GET' && $action === 'dashboard') {
        require_staff();
        $stats = $db->query(
            "SELECT
               (SELECT COUNT(*) FROM vehicles WHERE status = 'available') AS available_vehicles,
               (SELECT COUNT(*) FROM vehicles WHERE status = 'maintenance') AS vehicles_in_maintenance,
               (SELECT COUNT(*) FROM reservations WHERE status = 'pending_approval') AS pending_reservations,
               (SELECT COUNT(*) FROM reservations WHERE status = 'ongoing') AS active_rentals,
               (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'paid') AS paid_total"
        )->fetch();
        respond(200, ['stats' => $stats]);
    }

    if ($method === 'GET' && $action === 'reports') {
        require_staff();
        $summary = $db->query(
            "SELECT
               COUNT(*) AS reservation_count,
               SUM(status = 'completed') AS completed_count,
               SUM(status = 'cancelled') AS cancelled_count,
               COALESCE(SUM(estimated_total), 0) AS rental_value
             FROM reservations"
        )->fetch();
        $payments = $db->query(
            "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'paid'"
        )->fetchColumn();
        $stmt = $db->query(
            "SELECT r.booking_code, r.status, r.starts_at, r.ends_at, r.destination,
                    r.estimated_total, u.full_name AS customer_name, v.plate_number,
                    v.make, v.model
             FROM reservations r
             JOIN users u ON u.id = r.customer_id
             LEFT JOIN vehicles v ON v.id = r.vehicle_id
             ORDER BY r.created_at DESC LIMIT 200"
        );
        respond(200, ['summary' => $summary, 'paid_total' => $payments, 'reservations' => $stmt->fetchAll()]);
    }

    if ($method !== 'POST') {
        respond(404, ['error' => 'Endpoint tidak ditemukan.']);
    }
    verify_csrf();
    $data = request_data();

    if ($action === 'register') {
        $name = required_string($data, 'fullName', 150);
        $email = strtolower(required_string($data, 'email', 190));
        $phone = required_string($data, 'phone', 30);
        $password = (string)($data['password'] ?? '');
        $role = (string)($data['role'] ?? 'customer');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            respond(422, ['error' => 'Alamat email tidak valid.']);
        }
        if (strlen($password) < 8) {
            respond(422, ['error' => 'Kata sandi minimal 8 karakter.']);
        }
        if (!in_array($role, ['customer', 'driver'], true)) {
            respond(422, ['error' => 'Tipe akun tidak valid.']);
        }
        if (empty($data['termsAccepted'])) {
            respond(422, ['error' => 'Persetujuan syarat dan ketentuan wajib dicentang.']);
        }
        $stmt = $db->prepare(
            "INSERT INTO users
             (full_name, email, phone, password_hash, role, city, status, terms_accepted_at)
             VALUES (:full_name, :email, :phone, :password_hash, :role, :city, 'active', NOW())"
        );
        try {
            $stmt->execute([
                'full_name' => $name,
                'email' => $email,
                'phone' => $phone,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role' => $role,
                'city' => trim((string)($data['city'] ?? '')) ?: null,
            ]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                respond(409, ['error' => 'Email atau nomor telepon sudah terdaftar.']);
            }
            throw $exception;
        }
        $stmt = $db->prepare('SELECT id, full_name, email, phone, role, status FROM users WHERE id = ?');
        $stmt->execute([(int)$db->lastInsertId()]);
        session_regenerate_id(true);
        $_SESSION['user'] = $stmt->fetch();
        respond(201, ['user' => current_user(), 'message' => 'Akun berhasil dibuat.']);
    }

    if ($action === 'login') {
        $identity = required_string($data, 'identity', 190);
        $password = (string)($data['password'] ?? '');
        $stmt = $db->prepare(
            'SELECT id, full_name, email, phone, password_hash, role, status
             FROM users WHERE email = :email OR phone = :phone LIMIT 1'
        );
        $stmt->execute(['email' => $identity, 'phone' => $identity]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            respond(401, ['error' => 'Email/nomor telepon atau kata sandi tidak sesuai.']);
        }
        if ($user['status'] !== 'active') {
            respond(403, ['error' => 'Akun belum aktif atau sedang dinonaktifkan.']);
        }
        session_regenerate_id(true);
        $_SESSION['user'] = public_user($user);
        respond(200, ['user' => current_user(), 'message' => 'Berhasil masuk.']);
    }

    if ($action === 'logout') {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        respond(200, ['message' => 'Anda sudah keluar.']);
    }

    if ($action === 'reservation_create') {
        $user = require_user();
        if ($user['role'] !== 'customer') {
            respond(403, ['error' => 'Hanya akun pelanggan yang dapat mengajukan reservasi.']);
        }
        $draft = !empty($data['draft']);
        $vehicleId = filter_var($data['vehicleId'] ?? null, FILTER_VALIDATE_INT);
        $vehicleId = $vehicleId ? (int)$vehicleId : null;
        $startsAt = parse_datetime($data['startsAt'] ?? '', !$draft);
        $endsAt = parse_datetime($data['endsAt'] ?? '', !$draft);
        if ($startsAt !== null && $endsAt !== null && $endsAt <= $startsAt) {
            respond(422, ['error' => 'Waktu kembali harus setelah waktu berangkat.']);
        }
        if (!$draft && (!$vehicleId || !$startsAt || !$endsAt)) {
            respond(422, ['error' => 'Pilih unit dan jadwal untuk mengajukan reservasi.']);
        }
        $passengerCount = filter_var($data['passengerCount'] ?? null, FILTER_VALIDATE_INT);
        if (!$draft && ($passengerCount === false || $passengerCount < 1 || $passengerCount > 99)) {
            respond(422, ['error' => 'Jumlah penumpang harus antara 1 dan 99 orang.']);
        }

        $db->beginTransaction();
        if ($vehicleId) {
            $vehicleStmt = $db->prepare(
                "SELECT id, status, daily_rate FROM vehicles WHERE id = :id FOR UPDATE"
            );
            $vehicleStmt->execute(['id' => $vehicleId]);
            $vehicle = $vehicleStmt->fetch();
            if (!$vehicle || !in_array($vehicle['status'], ['available', 'reserved'], true)) {
                $db->rollBack();
                respond(409, ['error' => 'Unit tidak tersedia untuk disewa.']);
            }
            if ($startsAt && $endsAt) {
                $overlap = $db->prepare(
                    "SELECT COUNT(*) FROM reservations
                     WHERE vehicle_id = :vehicle_id
                       AND status IN ('pending_approval', 'awaiting_payment', 'confirmed', 'ongoing')
                       AND starts_at < :ends_at AND ends_at > :starts_at"
                );
                $overlap->execute([
                    'vehicle_id' => $vehicleId,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                ]);
                if ((int)$overlap->fetchColumn() > 0) {
                    $db->rollBack();
                    respond(409, ['error' => 'Jadwal unit bertabrakan dengan reservasi lain.']);
                }
            }
        }

        $bookingCode = 'FP-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $status = $draft ? 'draft' : 'pending_approval';
        $passengers = $passengerCount === false ? 1 : max(1, min(99, $passengerCount));
        $estimatedTotal = 0;
        if (!$draft && $vehicleId && $startsAt && $endsAt) {
            $hours = (strtotime($endsAt) - strtotime($startsAt)) / 3600;
            $estimatedTotal = ceil($hours / 24) * (float)$vehicle['daily_rate'];
        }
        $insert = $db->prepare(
            "INSERT INTO reservations
             (booking_code, customer_id, vehicle_id, contact_whatsapp, rental_category,
              starts_at, ends_at, destination, purpose, reference_note, passenger_count,
              requires_driver, status, estimated_total)
             VALUES
             (:booking_code, :customer_id, :vehicle_id, :contact_whatsapp, :rental_category,
              :starts_at, :ends_at, :destination, :purpose, :reference_note, :passenger_count,
              :requires_driver, :status, :estimated_total)"
        );
        $insert->execute([
            'booking_code' => $bookingCode,
            'customer_id' => $user['id'],
            'vehicle_id' => $vehicleId,
            'contact_whatsapp' => trim((string)($data['contactWhatsapp'] ?? '')) ?: null,
            'rental_category' => in_array(($data['category'] ?? ''), ['personal', 'business', 'event', 'intercity', 'long_term'], true)
                ? $data['category'] : 'personal',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'destination' => trim((string)($data['destination'] ?? '')) ?: null,
            'purpose' => trim((string)($data['purpose'] ?? '')) ?: null,
            'reference_note' => trim((string)($data['referenceNote'] ?? '')) ?: null,
            'passenger_count' => $passengers,
            'requires_driver' => !empty($data['requiresDriver']) ? 1 : 0,
            'status' => $status,
            'estimated_total' => $estimatedTotal,
        ]);
        $reservationId = (int)$db->lastInsertId();

        $history = $db->prepare(
            'INSERT INTO reservation_status_history (reservation_id, new_status, changed_by)
             VALUES (?, ?, ?)'
        );
        $history->execute([$reservationId, $status, $user['id']]);

        foreach (array_slice((array)($data['addons'] ?? []), 0, 10) as $addon) {
            $addon = trim((string)$addon);
            if ($addon !== '') {
                $add = $db->prepare(
                    'INSERT INTO reservation_addons (reservation_id, name) VALUES (?, ?)'
                );
                $add->execute([$reservationId, mb_substr($addon, 0, 120)]);
            }
        }
        $db->commit();
        respond(201, ['id' => $reservationId, 'bookingCode' => $bookingCode, 'status' => $status]);
    }

    if ($action === 'reservation_cancel') {
        $user = require_user();
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) {
            respond(422, ['error' => 'Nomor reservasi tidak valid.']);
        }
        $db->beginTransaction();
        $current = $db->prepare(
            "SELECT status FROM reservations
             WHERE id = ? AND customer_id = ?
               AND status IN ('draft', 'pending_approval', 'awaiting_payment', 'confirmed')
             FOR UPDATE"
        );
        $current->execute([$id, $user['id']]);
        $oldStatus = $current->fetchColumn();
        if ($oldStatus === false) {
            $db->rollBack();
            respond(409, ['error' => 'Reservasi tidak ditemukan atau tidak dapat dibatalkan.']);
        }
        $db->prepare(
            "UPDATE reservations SET status = 'cancelled', cancellation_reason = ?, cancellation_note = ?
             WHERE id = ?"
        )->execute([
            trim((string)($data['reason'] ?? 'Pembatalan oleh pelanggan')) ?: 'Pembatalan oleh pelanggan',
            trim((string)($data['note'] ?? '')) ?: null,
            $id,
        ]);
        $history = $db->prepare(
            "INSERT INTO reservation_status_history (reservation_id, old_status, new_status, changed_by)
             VALUES (?, ?, 'cancelled', ?)"
        );
        $history->execute([$id, $oldStatus, $user['id']]);
        $db->commit();
        respond(200, ['message' => 'Reservasi dibatalkan.']);
    }

    if ($action === 'reservation_reschedule') {
        $user = require_user();
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $startsAt = parse_datetime($data['startsAt'] ?? '');
        $endsAt = parse_datetime($data['endsAt'] ?? '');
        if (!$id || $endsAt <= $startsAt) {
            respond(422, ['error' => 'Reservasi atau rentang jadwal tidak valid.']);
        }
        $stmt = $db->prepare(
            "INSERT INTO reservation_reschedules
             (reservation_id, requested_by, old_starts_at, old_ends_at,
              proposed_starts_at, proposed_ends_at, reason, note)
             SELECT id, :user_id, starts_at, ends_at, :starts_at, :ends_at, :reason, :note
             FROM reservations
             WHERE id = :id AND customer_id = :owner_id
               AND status IN ('confirmed', 'awaiting_payment')"
        );
        $stmt->execute([
            'user_id' => $user['id'],
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'reason' => trim((string)($data['reason'] ?? 'Perubahan jadwal')) ?: 'Perubahan jadwal',
            'note' => trim((string)($data['note'] ?? '')) ?: null,
            'id' => $id,
            'owner_id' => $user['id'],
        ]);
        if ($stmt->rowCount() !== 1) {
            respond(409, ['error' => 'Reservasi tidak ditemukan atau tidak dapat dijadwalkan ulang.']);
        }
        respond(201, ['message' => 'Permintaan perubahan jadwal tersimpan.']);
    }

    if ($action === 'approval_decide') {
        $user = require_staff();
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $approved = ($data['decision'] ?? '') === 'approve';
        if (!$id || !in_array(($data['decision'] ?? ''), ['approve', 'reject'], true)) {
            respond(422, ['error' => 'Keputusan persetujuan tidak valid.']);
        }
        $newStatus = $approved ? 'awaiting_payment' : 'rejected';
        $db->beginTransaction();
        $update = $db->prepare(
            "UPDATE reservations SET status = :status
             WHERE id = :id AND status = 'pending_approval'"
        );
        $update->execute(['status' => $newStatus, 'id' => $id]);
        if ($update->rowCount() !== 1) {
            $db->rollBack();
            respond(409, ['error' => 'Reservasi sudah diproses atau tidak ditemukan.']);
        }
        $approval = $db->prepare(
            "INSERT INTO reservation_approvals
             (reservation_id, stage, decision, reviewer_id, note, reviewed_at)
             VALUES (?, 'documents_and_dp', ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE decision = VALUES(decision), reviewer_id = VALUES(reviewer_id),
               note = VALUES(note), reviewed_at = VALUES(reviewed_at)"
        );
        $approval->execute([
            $id,
            $approved ? 'approved' : 'rejected',
            $user['id'],
            trim((string)($data['note'] ?? '')) ?: null,
        ]);
        $history = $db->prepare(
            'INSERT INTO reservation_status_history (reservation_id, old_status, new_status, changed_by, note)
             VALUES (?, ?, ?, ?, ?)'
        );
        $history->execute([$id, 'pending_approval', $newStatus, $user['id'], trim((string)($data['note'] ?? '')) ?: null]);
        $db->commit();
        respond(200, ['message' => $approved ? 'Reservasi disetujui.' : 'Reservasi ditolak.']);
    }

    if ($action === 'reschedule_decide') {
        $user = require_staff();
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $approved = ($data['decision'] ?? '') === 'approve';
        if (!$id || !in_array(($data['decision'] ?? ''), ['approve', 'reject'], true)) {
            respond(422, ['error' => 'Keputusan perubahan jadwal tidak valid.']);
        }
        $db->beginTransaction();
        $stmt = $db->prepare(
            "SELECT rr.*, r.vehicle_id FROM reservation_reschedules rr
             JOIN reservations r ON r.id = rr.reservation_id
             WHERE rr.id = :id AND rr.status = 'pending' FOR UPDATE"
        );
        $stmt->execute(['id' => $id]);
        $request = $stmt->fetch();
        if (!$request) {
            $db->rollBack();
            respond(404, ['error' => 'Permintaan perubahan jadwal tidak ditemukan.']);
        }
        if ($approved && $request['vehicle_id']) {
            $overlap = $db->prepare(
                "SELECT COUNT(*) FROM reservations
                 WHERE vehicle_id = :vehicle_id AND id <> :reservation_id
                   AND status IN ('pending_approval', 'awaiting_payment', 'confirmed', 'ongoing')
                   AND starts_at < :ends_at AND ends_at > :starts_at"
            );
            $overlap->execute([
                'vehicle_id' => $request['vehicle_id'],
                'reservation_id' => $request['reservation_id'],
                'starts_at' => $request['proposed_starts_at'],
                'ends_at' => $request['proposed_ends_at'],
            ]);
            if ((int)$overlap->fetchColumn() > 0) {
                $db->rollBack();
                respond(409, ['error' => 'Jadwal baru bertabrakan dengan reservasi lain.']);
            }
        }
        $newRequestStatus = $approved ? 'approved' : 'rejected';
        $db->prepare(
            'UPDATE reservation_reschedules SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?'
        )->execute([$newRequestStatus, $user['id'], $id]);
        if ($approved) {
            $db->prepare(
                'UPDATE reservations SET starts_at = ?, ends_at = ? WHERE id = ?'
            )->execute([
                $request['proposed_starts_at'],
                $request['proposed_ends_at'],
                $request['reservation_id'],
            ]);
        }
        $db->commit();
        respond(200, ['message' => $approved ? 'Jadwal baru disetujui.' : 'Permintaan jadwal ditolak.']);
    }

    if ($action === 'payment_create') {
        $user = require_user();
        $reservationId = filter_var($data['reservationId'] ?? null, FILTER_VALIDATE_INT);
        $amount = filter_var($data['amount'] ?? null, FILTER_VALIDATE_FLOAT);
        $methodValue = (string)($data['method'] ?? '');
        if (!$reservationId || $amount === false || $amount <= 0 ||
            !in_array($methodValue, ['bank_transfer', 'card_qris', 'cash', 'other'], true)) {
            respond(422, ['error' => 'Data pembayaran tidak valid.']);
        }
        $reservationStmt = $db->prepare(
            "SELECT id, customer_id, status FROM reservations WHERE id = ?"
        );
        $reservationStmt->execute([$reservationId]);
        $reservation = $reservationStmt->fetch();
        if (!$reservation ||
            ($reservation['customer_id'] != $user['id'] && !in_array($user['role'], ['admin', 'station_staff'], true))) {
            respond(404, ['error' => 'Reservasi tidak ditemukan.']);
        }
        $paymentType = (string)($data['paymentType'] ?? 'full');
        if (!in_array($paymentType, ['deposit', 'balance', 'full', 'refund'], true)) {
            $paymentType = 'full';
        }
        $stmt = $db->prepare(
            "INSERT INTO payments
             (reservation_id, payment_type, method, amount, status, transaction_reference, recorded_by)
             VALUES (?, ?, ?, ?, 'pending', ?, ?)"
        );
        $stmt->execute([
            $reservationId,
            $paymentType,
            $methodValue,
            $amount,
            trim((string)($data['reference'] ?? '')) ?: null,
            $user['id'],
        ]);
        respond(201, ['id' => (int)$db->lastInsertId(), 'message' => 'Pembayaran menunggu verifikasi petugas.']);
    }

    if ($action === 'payment_confirm') {
        $user = require_staff();
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) {
            respond(422, ['error' => 'Pembayaran tidak valid.']);
        }
        $db->beginTransaction();
        $stmt = $db->prepare(
            "SELECT p.reservation_id FROM payments p
             WHERE p.id = ? AND p.status = 'pending' FOR UPDATE"
        );
        $stmt->execute([$id]);
        $reservationId = $stmt->fetchColumn();
        if (!$reservationId) {
            $db->rollBack();
            respond(409, ['error' => 'Pembayaran tidak ditemukan atau sudah diproses.']);
        }
        $db->prepare(
            "UPDATE payments SET status = 'paid', paid_at = NOW(), recorded_by = ? WHERE id = ?"
        )->execute([$user['id'], $id]);
        $totals = $db->prepare(
            "SELECT r.estimated_total,
                    COALESCE(SUM(CASE WHEN p.status = 'paid' THEN p.amount ELSE 0 END), 0) AS paid_amount
             FROM reservations r LEFT JOIN payments p ON p.reservation_id = r.id
             WHERE r.id = ? GROUP BY r.id"
        );
        $totals->execute([$reservationId]);
        $summary = $totals->fetch();
        if ($summary && $summary['estimated_total'] > 0 &&
            $summary['paid_amount'] >= $summary['estimated_total']) {
            $db->prepare(
                "UPDATE reservations SET status = 'confirmed' WHERE id = ? AND status = 'awaiting_payment'"
            )->execute([$reservationId]);
        }
        $db->commit();
        respond(200, ['message' => 'Pembayaran dikonfirmasi.']);
    }

    if ($action === 'vehicle_create') {
        require_staff();
        $categoryId = filter_var($data['categoryId'] ?? null, FILTER_VALIDATE_INT);
        $plate = strtoupper(required_string($data, 'plateNumber', 20));
        $make = required_string($data, 'make', 80);
        $model = required_string($data, 'model', 100);
        $capacity = max(1, min(99, (int)($data['capacity'] ?? 1)));
        $rate = max(0, (float)($data['dailyRate'] ?? 0));
        if (!$categoryId) {
            respond(422, ['error' => 'Kategori kendaraan wajib dipilih.']);
        }
        $stmt = $db->prepare(
            "INSERT INTO vehicles
             (category_id, plate_number, make, model, passenger_capacity, daily_rate, status)
             VALUES (:category_id, :plate_number, :make, :model, :capacity, :rate, 'available')"
        );
        try {
            $stmt->execute([
                'category_id' => $categoryId,
                'plate_number' => $plate,
                'make' => $make,
                'model' => $model,
                'capacity' => $capacity,
                'rate' => $rate,
            ]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                respond(409, ['error' => 'Plat nomor sudah terdaftar atau kategori tidak ditemukan.']);
            }
            throw $exception;
        }
        respond(201, ['id' => (int)$db->lastInsertId(), 'message' => 'Kendaraan tersimpan.']);
    }

    if ($action === 'maintenance_create') {
        $user = require_staff();
        $vehicleId = filter_var($data['vehicleId'] ?? null, FILTER_VALIDATE_INT);
        $startDate = (string)($data['startDate'] ?? '');
        $endDate = (string)($data['estimatedEndDate'] ?? '');
        $jobType = required_string($data, 'jobType', 120);
        if (!$vehicleId || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            respond(422, ['error' => 'Unit dan tanggal servis wajib diisi.']);
        }
        if ($endDate !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate) || $endDate < $startDate)) {
            respond(422, ['error' => 'Tanggal estimasi selesai tidak valid.']);
        }
        $vendorId = filter_var($data['vendorId'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $db->beginTransaction();
        $stmt = $db->prepare(
            "INSERT INTO maintenance_jobs
             (vehicle_id, vendor_id, created_by, job_type, description, status, start_date,
              estimated_end_date, estimated_cost)
             VALUES (:vehicle_id, :vendor_id, :created_by, :job_type, :description, 'scheduled',
              :start_date, :estimated_end_date, :estimated_cost)"
        );
        $stmt->execute([
            'vehicle_id' => $vehicleId,
            'vendor_id' => $vendorId,
            'created_by' => $user['id'],
            'job_type' => $jobType,
            'description' => trim((string)($data['description'] ?? '')) ?: null,
            'start_date' => $startDate,
            'estimated_end_date' => $endDate !== '' ? $endDate : null,
            'estimated_cost' => max(0, (float)($data['estimatedCost'] ?? 0)),
        ]);
        $maintenanceId = (int)$db->lastInsertId();
        foreach (array_slice((array)($data['checklist'] ?? []), 0, 30) as $item) {
            $itemName = is_array($item) ? trim((string)($item['name'] ?? '')) : trim((string)$item);
            if ($itemName === '') {
                continue;
            }
            $db->prepare(
                'INSERT INTO maintenance_checklist_items
                 (maintenance_job_id, item_name, is_completed, completed_at)
                 VALUES (?, ?, ?, ?)'
            )->execute([
                $maintenanceId,
                mb_substr($itemName, 0, 180),
                is_array($item) && !empty($item['completed']) ? 1 : 0,
                is_array($item) && !empty($item['completed']) ? date('Y-m-d H:i:s') : null,
            ]);
        }
        $db->prepare("UPDATE vehicles SET status = 'maintenance' WHERE id = ?")->execute([$vehicleId]);
        $db->commit();
        respond(201, ['id' => $maintenanceId, 'message' => 'Jadwal perawatan tersimpan.']);
    }

    if ($action === 'maintenance_complete') {
        require_staff();
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) {
            respond(422, ['error' => 'Servis tidak valid.']);
        }
        $db->beginTransaction();
        $stmt = $db->prepare(
            "UPDATE maintenance_jobs SET status = 'completed', completed_at = NOW()
             WHERE id = :id AND status IN ('scheduled', 'in_progress', 'waiting_parts')"
        );
        $stmt->execute(['id' => $id]);
        if ($stmt->rowCount() !== 1) {
            $db->rollBack();
            respond(409, ['error' => 'Pekerjaan servis tidak ditemukan atau sudah selesai.']);
        }
        $vehicleStmt = $db->prepare(
            'SELECT vehicle_id FROM maintenance_jobs WHERE id = ?'
        );
        $vehicleStmt->execute([$id]);
        $vehicleId = (int)$vehicleStmt->fetchColumn();
        $remaining = $db->prepare(
            "SELECT COUNT(*) FROM maintenance_jobs
             WHERE vehicle_id = ? AND id <> ? AND status IN ('scheduled', 'in_progress', 'waiting_parts')"
        );
        $remaining->execute([$vehicleId, $id]);
        if ((int)$remaining->fetchColumn() === 0) {
            $db->prepare("UPDATE vehicles SET status = 'available' WHERE id = ?")->execute([$vehicleId]);
        }
        $db->commit();
        respond(200, ['message' => 'Servis ditandai selesai.']);
    }

    if ($action === 'handover_create') {
        $user = require_staff();
        $reservationId = filter_var($data['reservationId'] ?? null, FILTER_VALIDATE_INT);
        $eventType = (string)($data['eventType'] ?? '');
        $odometer = filter_var($data['odometerKm'] ?? null, FILTER_VALIDATE_INT);
        $fuelPercent = filter_var($data['fuelPercent'] ?? null, FILTER_VALIDATE_FLOAT);
        if (!$reservationId || !in_array($eventType, ['check_out', 'check_in'], true) ||
            $odometer === false || ($fuelPercent !== false && ($fuelPercent < 0 || $fuelPercent > 100))) {
            respond(422, ['error' => 'Data serah terima tidak lengkap.']);
        }
        $db->beginTransaction();
        $reservationStmt = $db->prepare(
            'SELECT id, vehicle_id, status FROM reservations WHERE id = ? FOR UPDATE'
        );
        $reservationStmt->execute([$reservationId]);
        $reservation = $reservationStmt->fetch();
        if (!$reservation || !$reservation['vehicle_id']) {
            $db->rollBack();
            respond(404, ['error' => 'Reservasi atau unit tidak ditemukan.']);
        }
        $validStatus = $eventType === 'check_out'
            ? $reservation['status'] === 'confirmed'
            : $reservation['status'] === 'ongoing';
        if (!$validStatus) {
            $db->rollBack();
            respond(409, ['error' => 'Status reservasi tidak sesuai dengan tahap serah terima.']);
        }
        $handover = $db->prepare(
            'INSERT INTO handover_events
             (reservation_id, event_type, vehicle_id, recorded_by, odometer_km, fuel_percent, condition_notes)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $handover->execute([
            $reservationId,
            $eventType,
            $reservation['vehicle_id'],
            $user['id'],
            $odometer,
            $fuelPercent === false ? null : $fuelPercent,
            trim((string)($data['notes'] ?? '')) ?: null,
        ]);
        $handoverId = (int)$db->lastInsertId();
        foreach (array_slice((array)($data['checklist'] ?? []), 0, 30) as $item) {
            if (!is_array($item) || trim((string)($item['name'] ?? '')) === '') {
                continue;
            }
            $check = $db->prepare(
                'INSERT INTO handover_checklist_items (handover_event_id, item_name, is_checked)
                 VALUES (?, ?, ?)'
            );
            $check->execute([
                $handoverId,
                mb_substr(trim($item['name']), 0, 160),
                !empty($item['checked']) ? 1 : 0,
            ]);
        }
        $newStatus = $eventType === 'check_out' ? 'ongoing' : 'completed';
        $db->prepare('UPDATE reservations SET status = ? WHERE id = ?')->execute([$newStatus, $reservationId]);
        if ($eventType === 'check_in') {
            $db->prepare("UPDATE vehicles SET status = 'available', odometer_km = ? WHERE id = ?")
                ->execute([$odometer, $reservation['vehicle_id']]);
        } else {
            $db->prepare("UPDATE vehicles SET status = 'rented', odometer_km = ? WHERE id = ?")
                ->execute([$odometer, $reservation['vehicle_id']]);
        }
        $db->prepare(
            'INSERT INTO reservation_status_history (reservation_id, old_status, new_status, changed_by)
             VALUES (?, ?, ?, ?)'
        )->execute([$reservationId, $reservation['status'], $newStatus, $user['id']]);
        if ($eventType === 'check_out') {
            $contractNumber = 'CTR-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $db->prepare(
                "INSERT INTO rental_contracts (reservation_id, contract_number, status)
                 VALUES (?, ?, 'active')
                 ON DUPLICATE KEY UPDATE status = 'active'"
            )->execute([$reservationId, $contractNumber]);
        } else {
            $db->prepare(
                "INSERT INTO vehicle_inspections
                 (vehicle_id, reservation_id, handover_event_id, inspector_id, inspection_type, result, findings)
                 VALUES (?, ?, ?, ?, 'return', ?, ?)"
            )->execute([
                $reservation['vehicle_id'],
                $reservationId,
                $handoverId,
                $user['id'],
                trim((string)($data['notes'] ?? '')) === '' ? 'passed' : 'issues_found',
                trim((string)($data['notes'] ?? '')) ?: null,
            ]);
            $db->prepare(
                "UPDATE rental_contracts SET status = 'completed' WHERE reservation_id = ?"
            )->execute([$reservationId]);
        }
        $db->commit();
        respond(201, ['id' => $handoverId, 'message' => 'Serah terima berhasil dicatat.']);
    }

    respond(404, ['error' => 'Endpoint tidak ditemukan.']);
} catch (PDOException $exception) {
    error_log('FleetPass database error: ' . $exception->getMessage());
    respond(503, [
        'error' => 'Database belum siap atau koneksi gagal. Pastikan MySQL aktif dan database.sql sudah diimpor.',
    ]);
} catch (Throwable $exception) {
    error_log('FleetPass API error: ' . $exception->getMessage());
    respond(500, ['error' => 'Terjadi kesalahan server. Periksa log PHP untuk detailnya.']);
}
