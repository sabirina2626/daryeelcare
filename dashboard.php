<?php
// pages/patient/dashboard.php — only a logged-in patient can open this page
require_once __DIR__ . '/../../includes/auth.php';
require_role('patient');            // authorisation: check the role on EVERY private page

$user = current_user();
$pageTitle = 'My dashboard';
require __DIR__ . '/../../includes/header.php';
?>
<section class="welcome">
    <div>
        <p class="eyebrow">My dashboard</p>
        <h1>Welcome, <?= e($user['name']) ?></h1>
        <p>You are logged in as <b>patient</b>. Your pages are listed below.</p>
    </div>
    <span class="chip"><i class="icon ic-calendar"></i> <?= date('l, j F Y') ?></span>
</section>

<div class="section section-head"><h2>My clinic</h2></div>
<div class="tiles">
    <a class="tile" href="<?= BASE_URL ?>/pages/patient/book.php">
        <span class="icon-box"><i class="icon ic-calendar"></i></span>
        <b>Book appointment</b><span>Department, doctor, date, time</span><em>Your task</em>
    </a>
    <a class="tile" href="<?= BASE_URL ?>/pages/patient/my-appointments.php">
        <span class="icon-box"><i class="icon ic-clock"></i></span>
        <b>My appointments</b><span>Upcoming and past, cancel</span><em>Your task</em>
    </a>
    <a class="tile" href="<?= BASE_URL ?>/pages/patient/history.php">
        <span class="icon-box"><i class="icon ic-file"></i></span>
        <b>My history</b><span>Diagnosis, prescription, lab results</span><em>Your task</em>
    </a>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (function_exists('require_login')) {
    require_login();
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$history = [];

if (isset($pdo) && $pdo instanceof PDO) {
    $stmt = $pdo->prepare("
        SELECT a.id, a.appointment_date, a.appointment_time, a.reason, a.status, a.cancel_reason,
               d.full_name AS doctor_name
        FROM appointments a
        LEFT JOIN doctors d ON d.id = a.doctor_id
        WHERE a.patient_id = :patient_id
          AND a.status IN ('completed', 'cancelled', 'no_show')
        ORDER BY a.appointment_date DESC, a.appointment_time DESC
    ");
    $stmt->execute([':patient_id' => $user_id]);
    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="so">
<head>
  <meta charset="UTF-8">
  <title>Taariikhda Ballamaha - DaryeelCare</title>
</head>
<body>
  <h2>Taariikhda Ballamaha (Appointment History)</h2>
  <p>
    <a href="my-appointments.php">Ballamahayga</a> |
    <a href="book.php">Qabso Ballan Cusub</a> |
    <a href="dashboard.php">Dashboard</a>
  </p>

  <table border="1" cellpadding="8" cellspacing="0">
    <thead>
      <tr>
        <th>#</th>
        <th>Dhakhtarka</th>
        <th>Taariikhda</th>
        <th>Waqtiga</th>
        <th>Sababta</th>
        <th>Xaaladda</th>
        <th>Sababta Joojinta</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($history)): ?>
        <tr><td colspan="7">Taariikh ballameed ma jirto.</td></tr>
      <?php else: ?>
        <?php foreach ($history as $row): ?>
          <tr>
            <td><?= (int)$row['id'] ?></td>
            <td><?= htmlspecialchars($row['doctor_name'] ?? 'N/A') ?></td>
            <td><?= htmlspecialchars($row['appointment_date']) ?></td>
            <td><?= htmlspecialchars($row['appointment_time']) ?></td>
            <td><?= htmlspecialchars($row['reason'] ?? '-') ?></td>
            <td><?= htmlspecialchars($row['status']) ?></td>
            <td><?= htmlspecialchars($row['cancel_reason'] ?? '-') ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</body>
</html>