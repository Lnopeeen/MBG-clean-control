<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
startAppSession();
$currentUser = requireAdmin();
$csrfToken = ensureCsrfToken();
$pdo = getDatabase();
$rooms = $pdo->query('SELECT id, name, code FROM rooms ORDER BY id')->fetchAll();
$roomIds = array_map(static fn(array $room): int => (int) $room['id'], $rooms);
$selectedRoomId = (int) ($_GET['room_id'] ?? $_POST['room_id'] ?? 0);
if (!in_array($selectedRoomId, $roomIds, true)) {
    $selectedRoomId = $roomIds[0] ?? 0;
}
$selectedRoom = null;
foreach ($rooms as $room) {
    if ((int) $room['id'] === $selectedRoomId) {
        $selectedRoom = $room;
        break;
    }
}

$entities = [
    'indicators' => 'Indikator',
    'rules' => 'Aturan',
    'users' => 'Akun',
];
$entity = (string) ($_GET['entity'] ?? 'indicators');
if (!isset($entities[$entity])) {
    $entity = 'indicators';
}
$errors = [];

function managerEscape(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function managerText(string $key, int $maxLength, bool $required = true): string
{
    $value = trim((string) ($_POST[$key] ?? ''));
    if ($required && $value === '') {
        throw new InvalidArgumentException('Kolom wajib diisi: ' . $key);
    }
    if (mb_strlen($value) > $maxLength) {
        throw new InvalidArgumentException('Isi kolom terlalu panjang: ' . $key);
    }
    return $value;
}

function managerInt(string $key, int $min, int $max): int
{
    $value = filter_var($_POST[$key] ?? null, FILTER_VALIDATE_INT);
    if ($value === false || $value < $min || $value > $max) {
        throw new InvalidArgumentException('Nilai angka tidak valid: ' . $key);
    }
    return $value;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        $errors[] = 'Token keamanan tidak valid. Muat ulang halaman.';
    } else {
        $op = (string) ($_POST['op'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);

        try {
            if ($op === 'save' && $entity === 'indicators') {
                $roomId = managerInt('room_id', 1, PHP_INT_MAX);
                if ($roomId !== $selectedRoomId) {
                    throw new InvalidArgumentException('Pilih ruangan terlebih dahulu sebelum mengubah indikator.');
                }
                $code = strtoupper(managerText('code', 80));
                if (!preg_match('/^[A-Z0-9_]{2,80}$/', $code)) {
                    throw new InvalidArgumentException('Kode indikator hanya boleh berisi huruf, angka, dan garis bawah.');
                }
                $values = [
                    'room_id' => $roomId,
                    'code' => $code,
                    'name' => managerText('name', 200),
                    'description' => managerText('description', 1000, false),
                    'category' => managerText('category', 80),
                    'points' => managerInt('points', 1, 100),
                ];
                if ($id > 0) {
                    $current = $pdo->prepare('SELECT code FROM indicators WHERE id=:id AND room_id=:room_id');
                    $current->execute(['id' => $id, 'room_id' => $roomId]);
                    $currentCode = $current->fetchColumn();
                    if ($currentCode === false) {
                        throw new InvalidArgumentException('Indikator tidak ditemukan.');
                    }
                    if ($currentCode !== $code) {
                        $ruleCount = $pdo->prepare('SELECT COUNT(*) FROM rules WHERE indicator_code=:code');
                        $ruleCount->execute(['code' => $currentCode]);
                        if ((int) $ruleCount->fetchColumn() > 0) {
                            throw new InvalidArgumentException('Kode indikator masih dipakai aturan. Ubah aturan terkait terlebih dahulu.');
                        }
                    }
                    $values['id'] = $id;
                    $values['current_room_id'] = $roomId;
                    $stmt = $pdo->prepare('
                        UPDATE indicators SET room_id=:room_id, code=:code, name=:name,
                            description=:description, category=:category, points=:points
                        WHERE id=:id AND room_id=:current_room_id
                    ');
                    $stmt->execute($values);
                } else {
                    $stmt = $pdo->prepare('
                        INSERT INTO indicators (room_id, code, name, description, category, points)
                        VALUES (:room_id, :code, :name, :description, :category, :points)
                    ');
                    $stmt->execute($values);
                }
            } elseif ($op === 'save' && $entity === 'rules') {
                $code = strtoupper(managerText('indicator_code', 80));
                $indicatorExists = $pdo->prepare('SELECT COUNT(*) FROM indicators WHERE UPPER(code)=UPPER(:code)');
                $indicatorExists->execute(['code' => $code]);
                if ((int) $indicatorExists->fetchColumn() === 0) {
                    throw new InvalidArgumentException('Kode indikator belum terdaftar.');
                }
                $status = managerText('status_level', 20);
                if (!in_array($status, ['Aman', 'Waspada', 'Bahaya', 'Kritis'], true)) {
                    throw new InvalidArgumentException('Level status aturan tidak valid.');
                }
                $values = [
                    'indicator_code' => $code,
                    'indicator_value' => managerInt('indicator_value', 1, 3),
                    'conclusion' => managerText('conclusion', 250),
                    'status_level' => $status,
                    'severity' => managerInt('severity', 1, 10),
                    'kerugian_rp' => managerInt('kerugian_rp', 0, 1000000000),
                    'solusi' => managerText('solusi', 1000),
                ];
                if ($id > 0) {
                    $values['id'] = $id;
                    $stmt = $pdo->prepare('
                        UPDATE rules SET indicator_code=:indicator_code, indicator_value=:indicator_value,
                            conclusion=:conclusion, status_level=:status_level, severity=:severity,
                            kerugian_rp=:kerugian_rp, solusi=:solusi WHERE id=:id
                    ');
                    $stmt->execute($values);
                } else {
                    $stmt = $pdo->prepare('
                        INSERT INTO rules (indicator_code, indicator_value, conclusion, status_level, severity, kerugian_rp, solusi)
                        VALUES (:indicator_code, :indicator_value, :conclusion, :status_level, :severity, :kerugian_rp, :solusi)
                    ');
                    $stmt->execute($values);
                }
            } elseif ($op === 'save' && $entity === 'users') {
                $name = managerText('name', 80);
                $username = managerText('username', 32);
                if (!preg_match('/^[A-Za-z0-9._-]{3,32}$/', $username)) {
                    throw new InvalidArgumentException('Nama pengguna harus 3–32 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.');
                }
                $role = managerText('role', 10);
                if (!in_array($role, ['admin', 'user'], true)) {
                    throw new InvalidArgumentException('Role akun tidak valid.');
                }
                $password = (string) ($_POST['password'] ?? '');
                if ($id === (int) $currentUser['id'] && $role !== 'admin') {
                    throw new InvalidArgumentException('Role admin yang sedang digunakan tidak dapat diturunkan.');
                }
                if ($id > 0) {
                    $existing = $pdo->prepare('SELECT role FROM users WHERE id=:id');
                    $existing->execute(['id' => $id]);
                    $oldRole = $existing->fetchColumn();
                    if ($oldRole === false) {
                        throw new InvalidArgumentException('Akun tidak ditemukan.');
                    }
                    if ($oldRole === 'admin' && $role !== 'admin') {
                        $count = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();
                        if ($count <= 1) {
                            throw new InvalidArgumentException('Minimal harus ada satu akun admin.');
                        }
                    }
                    if ($password !== '' && strlen($password) < 10) {
                        throw new InvalidArgumentException('Kata sandi baru minimal 10 karakter.');
                    }
                    $sql = 'UPDATE users SET name=:name, username=:username, role=:role';
                    $params = ['name' => $name, 'username' => $username, 'role' => $role, 'id' => $id];
                    if ($password !== '') {
                        $sql .= ', password_hash=:password_hash';
                        $params['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
                    }
                    $sql .= ' WHERE id=:id';
                    $pdo->prepare($sql)->execute($params);
                } else {
                    if (strlen($password) < 10) {
                        throw new InvalidArgumentException('Kata sandi minimal 10 karakter.');
                    }
                    $stmt = $pdo->prepare('
                        INSERT INTO users (name, username, role, password_hash)
                        VALUES (:name, :username, :role, :password_hash)
                    ');
                    $stmt->execute([
                        'name' => $name,
                        'username' => $username,
                        'role' => $role,
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    ]);
                }
            } elseif ($op === 'delete' && $id > 0) {
                if ($entity === 'indicators') {
                    $codeStmt = $pdo->prepare('SELECT code FROM indicators WHERE id=:id AND room_id=:room_id');
                    $codeStmt->execute(['id' => $id, 'room_id' => $selectedRoomId]);
                    $code = $codeStmt->fetchColumn();
                    if ($code === false) {
                        throw new InvalidArgumentException('Indikator tidak ditemukan.');
                    }
                    $ruleCount = $pdo->prepare('SELECT COUNT(*) FROM rules WHERE indicator_code=:code');
                    $ruleCount->execute(['code' => $code]);
                    if ((int) $ruleCount->fetchColumn() > 0) {
                        throw new InvalidArgumentException('Indikator masih dipakai aturan. Hapus atau ubah aturan terkait terlebih dahulu.');
                    }
                    $reportDetailCount = $pdo->prepare('SELECT COUNT(*) FROM report_details WHERE indicator_id=:id');
                    $reportDetailCount->execute(['id' => $id]);
                    if ((int) $reportDetailCount->fetchColumn() > 0) {
                        throw new InvalidArgumentException('Indikator tercatat di laporan lama. Data tidak dihapus agar riwayat laporan tetap utuh.');
                    }
                    $stmt = $pdo->prepare('DELETE FROM indicators WHERE id=:id AND room_id=:room_id');
                    $stmt->execute(['id' => $id, 'room_id' => $selectedRoomId]);
                } elseif ($entity === 'rules') {
                    $stmt = $pdo->prepare('DELETE FROM rules WHERE id=:id');
                    $stmt->execute(['id' => $id]);
                } elseif ($entity === 'users') {
                    if ($id === (int) $currentUser['id']) {
                        throw new InvalidArgumentException('Akun admin yang sedang digunakan tidak dapat dihapus.');
                    }
                    $userStmt = $pdo->prepare('SELECT role FROM users WHERE id=:id');
                    $userStmt->execute(['id' => $id]);
                    $userRole = $userStmt->fetchColumn();
                    if ($userRole === 'admin' && (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn() <= 1) {
                        throw new InvalidArgumentException('Minimal harus ada satu akun admin.');
                    }
                    $reportCount = $pdo->prepare('SELECT COUNT(*) FROM reports WHERE user_id=:id');
                    $reportCount->execute(['id' => $id]);
                    if ((int) $reportCount->fetchColumn() > 0) {
                        throw new InvalidArgumentException('Akun ini memiliki laporan. Akun tidak dihapus agar riwayat laporan tetap utuh.');
                    }
                    $stmt = $pdo->prepare('DELETE FROM users WHERE id=:id');
                    $stmt->execute(['id' => $id]);
                }
            } else {
                throw new InvalidArgumentException('Aksi tidak dikenali.');
            }

            $_SESSION['flash'] = $op === 'delete'
                ? 'Data berhasil dihapus.'
                : 'Data berhasil disimpan.';
            header('Location: manage.php?entity=' . rawurlencode($entity)
                . ($entity === 'indicators' ? '&room_id=' . $selectedRoomId : ''));
            exit;
        } catch (InvalidArgumentException $e) {
            $errors[] = $e->getMessage();
        } catch (PDOException $e) {
            $errors[] = str_contains(strtolower($e->getMessage()), 'unique')
                ? 'Kode, nama, atau nama pengguna tersebut sudah digunakan.'
                : 'Database menolak perubahan. Pastikan data yang dipakai masih valid.';
        }
    }
}

$editId = (int) ($_GET['edit'] ?? 0);
$editRow = null;
if ($editId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM {$entity} WHERE id=:id" . ($entity === 'indicators' ? ' AND room_id=:room_id' : ''));
    $params = ['id' => $editId];
    if ($entity === 'indicators') {
        $params['room_id'] = $selectedRoomId;
    }
    $stmt->execute($params);
    $editRow = $stmt->fetch() ?: null;
}

if ($entity === 'indicators' && $selectedRoomId > 0) {
    $stmt = $pdo->prepare('SELECT i.*, r.name AS room_name FROM indicators i JOIN rooms r ON r.id=i.room_id WHERE i.room_id=:room_id ORDER BY i.id');
    $stmt->execute(['room_id' => $selectedRoomId]);
    $indicators = $stmt->fetchAll();
} else {
    $indicators = [];
}
$rules = $pdo->query('SELECT * FROM rules ORDER BY id')->fetchAll();
$users = $pdo->query('SELECT id, name, username, role, created_at FROM users ORDER BY id')->fetchAll();
$indicatorCodes = $pdo->query('SELECT code, MIN(name) AS sample_name FROM indicators GROUP BY code ORDER BY code')->fetchAll();
$activeNav = 'manage';
$pageTitle = 'Kelola Data — MBG Clean Control';
require __DIR__ . '/includes/header.php';
?>
<main class="page-container">
  <?php if (!empty($_SESSION['flash'])): ?>
    <div class="alert-banner alert-success"><?= managerEscape($_SESSION['flash']) ?></div>
    <?php unset($_SESSION['flash']); ?>
  <?php endif; ?>
  <?php if ($errors): ?>
    <div class="alert-banner alert-error"><?php foreach ($errors as $error): ?><div><?= managerEscape($error) ?></div><?php endforeach; ?></div>
  <?php endif; ?>

  <div class="page-header-row">
    <div>
      <p class="eyebrow">Area Administrator</p>
      <h1 class="page-title">Kelola Data Sistem</h1>
      <p class="page-subtitle">Kelola indikator tiap ruangan, aturan analisis, dan akun. Denah serta laporan yang tersimpan tidak diubah di halaman ini.</p>
    </div>
  </div>

  <nav class="manager-tabs" aria-label="Jenis data yang dikelola">
    <?php foreach ($entities as $key => $label): ?>
      <a class="<?= $entity === $key ? 'active' : '' ?>" href="manage.php?entity=<?= managerEscape($key) ?><?= $key === 'indicators' && $selectedRoomId > 0 ? '&amp;room_id=' . $selectedRoomId : '' ?>"><?= managerEscape($label) ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if ($entity === 'indicators'): ?>
    <section class="card-white card-pad manager-form-card">
      <h2>Pilih ruangan</h2>
      <p class="manager-help">Pilih ruangan yang indikatornya ingin dilihat atau diubah. Ruangan sudah tersedia di denah dan tidak dibuat dari halaman ini.</p>
      <?php if ($rooms): ?>
        <form method="get" action="manage.php" class="manager-room-picker">
          <input type="hidden" name="entity" value="indicators">
          <label class="manager-field">
            <span>Ruangan</span>
            <select class="notes-input" name="room_id" required>
              <?php foreach ($rooms as $room): ?>
                <option value="<?= (int) $room['id'] ?>" <?= $selectedRoomId === (int) $room['id'] ? 'selected' : '' ?>><?= managerEscape($room['name']) ?> (<?= managerEscape($room['code']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </label>
          <button class="btn-primary" type="submit">Tampilkan indikator</button>
        </form>
      <?php else: ?>
        <p class="manager-help">Belum ada ruangan yang dapat dipilih.</p>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <section class="card-white card-pad manager-form-card">
    <h2><?= $entity === 'indicators' ? ($editRow ? 'Ubah indikator' : 'Tambah indikator') : ($editRow ? 'Ubah ' . managerEscape($entities[$entity]) : 'Tambah ' . managerEscape($entities[$entity])) ?></h2>
    <?php if ($entity === 'indicators' && $selectedRoomId > 0): ?>
      <p class="manager-help">Ruangan yang dipilih: <strong><?= managerEscape($selectedRoom['name'] ?? '') ?></strong>. Indikator baru akan ditambahkan ke ruangan ini.</p>
    <?php endif; ?>
    <?php if ($entity === 'rules'): ?>
      <p class="manager-help">Aturan menentukan kesimpulan dan saran berdasarkan nilai indikator yang dipilih. IF artinya “jika syarat terpenuhi”, sedangkan THEN adalah hasilnya.</p>
    <?php endif; ?>
    <?php if ($entity !== 'indicators' || $selectedRoomId > 0): ?>
    <form method="post" action="manage.php?entity=<?= managerEscape($entity) ?><?= $entity === 'indicators' ? '&amp;room_id=' . $selectedRoomId : '' ?><?= $editRow ? '&amp;edit=' . (int) $editRow['id'] : '' ?>" class="manager-form">
      <input type="hidden" name="csrf_token" value="<?= managerEscape($csrfToken) ?>">
      <input type="hidden" name="op" value="save">
      <input type="hidden" name="id" value="<?= (int) ($editRow['id'] ?? 0) ?>">

      <?php if ($entity === 'indicators'): ?>
        <input type="hidden" name="room_id" value="<?= $selectedRoomId ?>">
        <label class="manager-field">
          <span>Kode indikator</span>
          <input class="notes-input" name="code" required maxlength="80" value="<?= managerEscape($editRow['code'] ?? '') ?>">
          <small class="manager-help">Kode singkat unik untuk menghubungkan indikator dengan aturan, misalnya AIR_BERSIH. Jangan ubah jika sudah dipakai aturan.</small>
        </label>
        <label class="manager-field manager-field-wide">
          <span>Nama indikator</span>
          <input class="notes-input" name="name" required maxlength="200" value="<?= managerEscape($editRow['name'] ?? '') ?>">
          <small class="manager-help">Nama kondisi yang akan dipilih user saat mengisi laporan.</small>
        </label>
        <label class="manager-field manager-field-wide">
          <span>Deskripsi</span>
          <textarea class="notes-input" name="description" rows="2" maxlength="1000"><?= managerEscape($editRow['description'] ?? '') ?></textarea>
          <small class="manager-help">Penjelasan singkat tentang hal yang perlu diperiksa pada indikator ini.</small>
        </label>
        <label class="manager-field">
          <span>Kategori</span>
          <input class="notes-input" name="category" required maxlength="80" value="<?= managerEscape($editRow['category'] ?? 'Sanitasi Umum') ?>">
          <small class="manager-help">Kelompok/topik indikator, misalnya kebersihan atau sanitasi.</small>
        </label>
        <label class="manager-field">
          <span>Poin</span>
          <input class="notes-input" type="number" name="points" min="1" max="100" required value="<?= (int) ($editRow['points'] ?? 1) ?>">
          <small class="manager-help">Nilai informasi indikator. Saat ini poin ini tidak mengubah hasil analisis otomatis.</small>
        </label>
      <?php elseif ($entity === 'rules'): ?>
        <label class="manager-field">
          <span>Kode indikator</span>
          <select class="notes-input" name="indicator_code" required><?php foreach ($indicatorCodes as $code): ?><option value="<?= managerEscape($code['code']) ?>" <?= ($editRow['indicator_code'] ?? '') === $code['code'] ? 'selected' : '' ?>><?= managerEscape($code['code'] . ' — ' . $code['sample_name']) ?></option><?php endforeach; ?></select>
          <small class="manager-help">Pilih kondisi yang harus diperiksa oleh aturan ini.</small>
        </label>
        <label class="manager-field">
          <span>Bobot minimal</span>
          <input class="notes-input" type="number" name="indicator_value" min="1" max="3" required value="<?= (int) ($editRow['indicator_value'] ?? 1) ?>">
          <small class="manager-help">Nilai minimal jawaban user agar aturan ini cocok (1–3).</small>
        </label>
        <label class="manager-field manager-field-wide">
          <span>Kesimpulan</span>
          <input class="notes-input" name="conclusion" required maxlength="250" value="<?= managerEscape($editRow['conclusion'] ?? '') ?>">
          <small class="manager-help">Ringkasan hasil yang akan ditampilkan jika aturan cocok.</small>
        </label>
        <label class="manager-field">
          <span>Status</span>
          <select class="notes-input" name="status_level"><?php foreach (['Aman', 'Waspada', 'Bahaya', 'Kritis'] as $status): ?><option value="<?= $status ?>" <?= ($editRow['status_level'] ?? 'Waspada') === $status ? 'selected' : '' ?>><?= $status ?></option><?php endforeach; ?></select>
          <small class="manager-help">Tingkat kondisi yang tampil pada hasil laporan.</small>
        </label>
        <label class="manager-field">
          <span>Severity (tingkat keparahan)</span>
          <input class="notes-input" type="number" name="severity" min="1" max="10" required value="<?= (int) ($editRow['severity'] ?? 1) ?>">
          <small class="manager-help">Tingkat keseriusan dampak, dari 1 (ringan) sampai 10 (paling serius).</small>
        </label>
        <label class="manager-field">
          <span>Estimasi dasar (Rp/hari)</span>
          <input class="notes-input" type="number" name="kerugian_rp" min="0" max="1000000000" required value="<?= (int) ($editRow['kerugian_rp'] ?? 0) ?>">
          <small class="manager-help">Perkiraan kerugian per hari jika kondisi ini terjadi.</small>
        </label>
        <label class="manager-field manager-field-wide">
          <span>Solusi</span>
          <textarea class="notes-input" name="solusi" rows="2" maxlength="1000" required><?= managerEscape($editRow['solusi'] ?? '') ?></textarea>
          <small class="manager-help">Langkah yang disarankan untuk menangani kondisi tersebut.</small>
        </label>
      <?php else: ?>
        <label class="manager-field"><span>Nama</span><input class="notes-input" name="name" required maxlength="80" value="<?= managerEscape($editRow['name'] ?? '') ?>"><small class="manager-help">Nama yang ditampilkan untuk akun ini.</small></label>
        <label class="manager-field"><span>Nama pengguna (username)</span><input class="notes-input" name="username" required minlength="3" maxlength="32" value="<?= managerEscape($editRow['username'] ?? '') ?>"><small class="manager-help">ID unik yang dipakai untuk masuk ke aplikasi.</small></label>
        <label class="manager-field"><span>Role (jenis akses)</span><select class="notes-input" name="role"><option value="user" <?= ($editRow['role'] ?? 'user') === 'user' ? 'selected' : '' ?>>User</option><option value="admin" <?= ($editRow['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Admin</option></select><small class="manager-help">Admin mengelola data dan melihat laporan semua user; User mengisi laporan dan melihat laporannya sendiri.</small></label>
        <label class="manager-field"><span>Kata sandi <?= $editRow ? '(isi hanya jika ingin mengganti)' : '(minimal 10 karakter)' ?></span><input class="notes-input" type="password" name="password" <?= $editRow ? '' : 'required minlength="10"' ?> autocomplete="new-password"><small class="manager-help">Kata sandi untuk masuk. Saat mengubah akun, kosongkan jika tidak ingin menggantinya.</small></label>
      <?php endif; ?>

      <div class="manager-form-actions">
        <button class="btn-primary" type="submit"><?= $editRow ? 'Simpan perubahan' : ($entity === 'indicators' ? 'Tambah indikator' : 'Tambah data') ?></button>
        <?php if ($editRow): ?><a class="btn-secondary" href="manage.php?entity=<?= managerEscape($entity) ?><?= $entity === 'indicators' ? '&amp;room_id=' . $selectedRoomId : '' ?>">Batal</a><?php endif; ?>
      </div>
    </form>
    <?php endif; ?>
  </section>

  <section class="card-white table-card mt-section">
    <div class="card-head">
      <h2>Daftar <?= managerEscape($entities[$entity]) ?></h2>
      <span class="chip-muted"><?= count($$entity) ?> data</span>
    </div>
    <div class="table-scroll">
      <table class="data-table">
        <thead><tr>
          <?php if ($entity === 'indicators'): ?><th>Ruangan</th><th>Kode indikator</th><th>Nama indikator</th><th>Kategori</th>
          <?php elseif ($entity === 'rules'): ?><th>IF</th><th>Kesimpulan</th><th>Status</th><th>Estimasi / Hari</th>
          <?php else: ?><th>Nama</th><th>Username</th><th>Role</th><th>Dibuat</th><?php endif; ?>
          <th class="cell-right">Aksi</th>
        </tr></thead>
        <tbody>
          <?php if (!$$entity): ?><tr><td colspan="5" class="cell-empty">Belum ada data.</td></tr><?php endif; ?>
          <?php foreach ($$entity as $row): ?>
            <tr>
              <?php if ($entity === 'indicators'): ?>
                <td><?= managerEscape($row['room_name']) ?></td><td><span class="code-pill"><?= managerEscape($row['code']) ?></span></td>
                <td class="cell-strong"><?= managerEscape($row['name']) ?></td><td><?= managerEscape($row['category']) ?></td>
              <?php elseif ($entity === 'rules'): ?>
                <td><span class="code-pill"><?= managerEscape($row['indicator_code']) ?></span> ≥ <?= (int) $row['indicator_value'] ?></td>
                <td class="cell-strong"><?= managerEscape($row['conclusion']) ?></td><td><?= managerEscape($row['status_level']) ?></td>
                <td><?= managerEscape(formatRupiah((int) $row['kerugian_rp'])) ?></td>
              <?php else: ?>
                <td class="cell-strong"><?= managerEscape($row['name']) ?></td><td><?= managerEscape($row['username']) ?></td>
                <td><?= $row['role'] === 'admin' ? 'Admin' : 'User' ?></td><td><?= managerEscape($row['created_at']) ?></td>
              <?php endif; ?>
              <td class="cell-nowrap cell-right">
                <a class="btn-secondary btn-xs" href="manage.php?entity=<?= managerEscape($entity) ?><?= $entity === 'indicators' ? '&amp;room_id=' . $selectedRoomId : '' ?>&amp;edit=<?= (int) $row['id'] ?>">Ubah</a>
                <?php if (!($entity === 'users' && (int) $row['id'] === (int) $currentUser['id'])): ?>
                  <form method="post" action="manage.php?entity=<?= managerEscape($entity) ?><?= $entity === 'indicators' ? '&amp;room_id=' . $selectedRoomId : '' ?>" class="manager-delete-form" onsubmit="return confirm('Yakin ingin menghapus data ini?');">
                    <input type="hidden" name="csrf_token" value="<?= managerEscape($csrfToken) ?>">
                    <input type="hidden" name="op" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                    <button class="btn-danger-outline" type="submit">Hapus</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
</main>
<script src="assets/app.js" defer></script>
</body>
</html>
