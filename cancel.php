<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (function_exists('require_role')) {
    require_role('patient');
} elseif (function_exists('require_login')) {
    require_login();
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$appt_id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$error   = '';

$appointment = null;
if ($appt_id > 0 && isset($pdo) && $pdo instanceof PDO) {
    $stmt = $pdo->prepare("SELECT * FROM appointments WHERE id = :id AND patient_id = :patient_id LIMIT 1");
    $stmt->execute([':id' => $appt_id, ':patient_id' => $user_id]);
    $appointment = $stmt->fetch(PDO::FETCH_ASSOC);
}

if (!$appointment) {
    $error = 'Ballantan lama helin ama ma laha ogolaansho.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (function_exists('check_csrf')) {
        check_csrf();
    }

    $cancel_reason = trim((string)($_POST['cancel_reason'] ?? ''));
    $apptDateTime = strtotime(($appointment['appointment_date'] ?? '') . ' ' . ($appointment['appointment_time'] ?? '00:00:00'));

    if (($appointment['status'] ?? '') === 'cancelled') {
        $error = 'Ballantan horay ayaa loo joojiyay.';
    } elseif ($apptDateTime !== false && $apptDateTime <= time()) {
        $error = 'Ballan waqtigeedii dhaafay ama socda lama joojin karo.';
    } else {
        try {
            $upd = $pdo->prepare("
                UPDATE appointments
                SET status = 'cancelled',
                    cancel_reason = :cancel_reason,
                    slot_active = NULL
                WHERE id = :id
                  AND patient_id = :patient_id
                  AND status NOT IN ('cancelled', 'completed')
            ");
            $upd->execute([
                ':cancel_reason' => $cancel_reason !== '' ? $cancel_reason : 'Waxaa joojiyay bukaanka',
                ':id'            => $appt_id,
                ':patient_id'    => $user_id,
            ]);

            if ($upd->rowCount() === 0) {
                $error = 'Ballanta lama joojin karin (waxaa laga yaabaa in horay loo dhammeeyay ama loo joojiyay).';
            } else {
                header('Location: my-appointments.php');
                exit;
            }
        } catch (Throwable $e) {
            $error = 'Qalad ayaa dhacay marka la joojinayay ballanta.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="so">
<head>
  <meta charset="UTF-8">
  <title>Jooji Ballanta - DaryeelCare</title>
</head>
<body>
  <h2>Jooji Ballanta (Cancel Appointment)</h2>

  <?php if ($error !== ''): ?>
    <p style="color:red;"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <p><a href="my-appointments.php">Ku noqo Ballamahayga</a></p>
  <?php else: ?>
    <p><strong>Taariikhda:</strong> <?= htmlspecialchars((string)$appointment['appointment_date'], ENT_QUOTES, 'UTF-8') ?></p>
    <p><strong>Waqtiga:</strong> <?= htmlspecialchars((string)$appointment['appointment_time'], ENT_QUOTES, 'UTF-8') ?></p>

    <form method="POST">
      <?php if (function_exists('csrf_field')) { csrf_field(); } ?>
      <input type="hidden" name="id" value="<?= (int)$appointment['id'] ?>">
      <label>Sababta joojinta:</label><br>
      <input type="text" name="cancel_reason" required><br><br>
      <button type="submit">Xaqiiji Joojinta</button>
      <a href="my-appointments.php">Ka noqo</a>
    </form>
  <?php endif; ?>
</body>
</html>