<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (function_exists('require_login')) {
    require_login();
}

$id = (int)($_GET['id'] ?? 0);
$visit = null;

$hasVisitNotes = false;
if (isset($pdo) && $pdo instanceof PDO) {
    $chk = $pdo->query("SHOW COLUMNS FROM appointments LIKE 'visit_notes'");
    $hasVisitNotes = (bool)$chk->fetch();
    if ($id > 0) {
        $sql = $hasVisitNotes
            ? "SELECT a.*, d.full_name AS doctor_name FROM appointments a LEFT JOIN doctors d ON d.id = a.doctor_id WHERE a.id = :id LIMIT 1"
            : "SELECT a.id, a.patient_id, a.doctor_id, a.appointment_date, a.appointment_time, a.reason, a.status, d.full_name AS doctor_name FROM appointments a LEFT JOIN doctors d ON d.id = a.doctor_id WHERE a.id = :id LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $visit = $stmt->fetch(PDO::FETCH_ASSOC);
    }
} elseif (isset($conn) && $conn instanceof mysqli) {
    $chk = $conn->query("SHOW COLUMNS FROM appointments LIKE 'visit_notes'");
    $hasVisitNotes = ($chk && $chk->num_rows > 0);
    if ($id > 0) {
        $sql = $hasVisitNotes
            ? "SELECT a.*, d.full_name AS doctor_name FROM appointments a LEFT JOIN doctors d ON d.id = a.doctor_id WHERE a.id = ? LIMIT 1"
            : "SELECT a.id, a.patient_id, a.doctor_id, a.appointment_date, a.appointment_time, a.reason, a.status, d.full_name AS doctor_name FROM appointments a LEFT JOIN doctors d ON d.id = a.doctor_id WHERE a.id = ? LIMIT 1";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $visit = $res ? $res->fetch_assoc() : null;
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="so">
<head>
  <meta charset="UTF-8">
  <title>Faahfaahinta Booqashada - DaryeelCare</title>
</head>
<body>
  <h2>Faahfaahinta Booqashada</h2>
  <p><a href="visits.php">Ku noqo Booqashooyinka</a></p>

  <?php if (!$visit): ?>
    <p style="color:red;">Booqashadan lama helin.</p>
  <?php else: ?>
    <ul>
      <li><strong>ID:</strong> <?= (int)$visit['id'] ?></li>
      <li><strong>Dhakhtarka:</strong> <?= htmlspecialchars($visit['doctor_name'] ?? 'N/A') ?></li>
      <li><strong>Patient ID:</strong> <?= (int)$visit['patient_id'] ?></li>
      <li><strong>Taariikhda:</strong> <?= htmlspecialchars($visit['appointment_date'] ?? '-') ?></li>
      <li><strong>Waqtiga:</strong> <?= htmlspecialchars($visit['appointment_time'] ?? '-') ?></li>
      <li><strong>Sababta:</strong> <?= htmlspecialchars($visit['reason'] ?? '-') ?></li>
      <li><strong>Xaaladda:</strong> <?= htmlspecialchars($visit['status']) ?></li>
      <?php if ($hasVisitNotes): ?>
        <li><strong>Qoraalka Booqashada:</strong> <?= htmlspecialchars($visit['visit_notes'] ?? '-') ?></li>
      <?php endif; ?>
    </ul>
  <?php endif; ?>
</body>
</html>