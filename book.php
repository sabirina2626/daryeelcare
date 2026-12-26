<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (function_exists('require_role')) {
    require_role('patient');
} elseif (function_exists('require_login')) {
    require_login();
}

$error = '';
$success = '';

$departments = [];
$doctors = [];

function table_exists_book($pdo, $conn, string $table): bool
{
    if (isset($pdo) && $pdo instanceof PDO) {
        $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table));
        return $stmt ? (bool)$stmt->fetchColumn() : false;
    }
    if (isset($conn) && $conn instanceof mysqli) {
        $safe = $conn->real_escape_string($table);
        $res = $conn->query("SHOW TABLES LIKE '{$safe}'");
        return ($res && $res->num_rows > 0);
    }
    return false;
}

if (isset($pdo) && $pdo instanceof PDO) {
    $departments = $pdo->query("SELECT id, name FROM departments ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    $doctors = $pdo->query("SELECT id, full_name, department_id FROM doctors ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);
} elseif (isset($conn) && $conn instanceof mysqli) {
    $resDept = $conn->query("SELECT id, name FROM departments ORDER BY name");
    if ($resDept) {
        while ($row = $resDept->fetch_assoc()) {
            $departments[] = $row;
        }
    }
    $resDoc = $conn->query("SELECT id, full_name, department_id FROM doctors ORDER BY full_name");
    if ($resDoc) {
        while ($row = $resDoc->fetch_assoc()) {
            $doctors[] = $row;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (function_exists('check_csrf')) {
        check_csrf();
    }

    $doctor_id = (int)($_POST['doctor_id'] ?? 0);
    $appt_date = trim((string)($_POST['appointment_date'] ?? ''));
    $appt_time = trim((string)($_POST['appointment_time'] ?? ''));
    $reason    = trim((string)($_POST['reason'] ?? ''));
    $user_id   = (int)($_SESSION['user_id'] ?? 0);

    $todayStr = date('Y-m-d');
    $maxDateStr = date('Y-m-d', strtotime('+30 days'));
    $dayName = $appt_date !== '' ? date('l', strtotime($appt_date)) : '';

    if ($user_id <= 0) {
        $error = 'Fadlan marka hore soo gal (login).';
    } elseif ($doctor_id <= 0 || $appt_date === '' || $appt_time === '') {
        $error = 'Fadlan dooro dhakhtarka, taariikhda, iyo waqtiga.';
    } elseif ($appt_date < $todayStr || $appt_date > $maxDateStr) {
        $error = 'Ballanta waxaa la qabsan karaa 30 maalmood gudahood oo keliya (laga bilaabo maanta).';
    } else {
        try {
            $scheduleTable = null;
            foreach (['doctor_schedules', 'schedules'] as $cand) {
                if (table_exists_book($pdo ?? null, $conn ?? null, $cand)) {
                    $scheduleTable = $cand;
                    break;
                }
            }

            if (isset($pdo) && $pdo instanceof PDO) {
                if ($scheduleTable !== null) {
                    $schedStmt = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM `{$scheduleTable}`
                        WHERE doctor_id = :doctor_id
                          AND day_of_week = :day_of_week
                          AND start_time <= :appt_time
                          AND end_time >= :appt_time
                    ");
                    $schedStmt->execute([
                        ':doctor_id'   => $doctor_id,
                        ':day_of_week' => $dayName,
                        ':appt_time'   => $appt_time,
                    ]);
                    if ((int)$schedStmt->fetchColumn() === 0) {
                        throw new RuntimeException('Waqtiga aad dooratay kuma jiro jadwalka shaqada ee dhakhtarka.');
                    }
                }

                $dupStmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM appointments
                    WHERE doctor_id = :doctor_id
                      AND appointment_date = :appointment_date
                      AND appointment_time = :appointment_time
                      AND slot_active = 1
                ");
                $dupStmt->execute([
                    ':doctor_id'        => $doctor_id,
                    ':appointment_date' => $appt_date,
                    ':appointment_time' => $appt_time,
                ]);
                if ((int)$dupStmt->fetchColumn() > 0) {
                    throw new RuntimeException('Waqtigan horay ayaa ballan loogu qabtay (slot_active = 1).');
                }

                $stmt = $pdo->prepare("
                    INSERT INTO appointments (patient_id, doctor_id, appointment_date, appointment_time, reason, status, slot_active)
                    VALUES (:patient_id, :doctor_id, :appointment_date, :appointment_time, :reason, 'booked', 1)
                ");
                $stmt->execute([
                    ':patient_id'       => $user_id,
                    ':doctor_id'        => $doctor_id,
                    ':appointment_date' => $appt_date,
                    ':appointment_time' => $appt_time,
                    ':reason'           => $reason !== '' ? $reason : null,
                ]);
            } elseif (isset($conn) && $conn instanceof mysqli) {
                if ($scheduleTable !== null) {
                    $schedStmt = $conn->prepare("
                        SELECT COUNT(*)
                        FROM `{$scheduleTable}`
                        WHERE doctor_id = ?
                          AND day_of_week = ?
                          AND start_time <= ?
                          AND end_time >= ?
                    ");
                    $schedStmt->bind_param('isss', $doctor_id, $dayName, $appt_time, $appt_time);
                    $schedStmt->execute();
                    $schedStmt->bind_result($schedCount);
                    $schedStmt->fetch();
                    $schedStmt->close();
                    if ((int)$schedCount === 0) {
                        throw new RuntimeException('Waqtiga aad dooratay kuma jiro jadwalka shaqada ee dhakhtarka.');
                    }
                }

                $dupStmt = $conn->prepare("
                    SELECT COUNT(*)
                    FROM appointments
                    WHERE doctor_id = ?
                      AND appointment_date = ?
                      AND appointment_time = ?
                      AND slot_active = 1
                ");
                $dupStmt->bind_param('iss', $doctor_id, $appt_date, $appt_time);
                $dupStmt->execute();
                $dupStmt->bind_result($dupCount);
                $dupStmt->fetch();
                $dupStmt->close();
                if ((int)$dupCount > 0) {
                    throw new RuntimeException('Waqtigan horay ayaa ballan loogu qabtay (slot_active = 1).');
                }

                $stmt = $conn->prepare("
                    INSERT INTO appointments (patient_id, doctor_id, appointment_date, appointment_time, reason, status, slot_active)
                    VALUES (?, ?, ?, ?, ?, 'booked', 1)
                ");
                $reasonVal = $reason !== '' ? $reason : null;
                $stmt->bind_param('iisss', $user_id, $doctor_id, $appt_date, $appt_time, $reasonVal);
                if (!$stmt->execute()) {
                    throw new RuntimeException($stmt->error);
                }
                $stmt->close();
            } else {
                throw new RuntimeException('Xiriirka database-ka lama helin.');
            }
            $success = 'Ballanta si guul leh ayaa loo qabtay.';
        } catch (Throwable $e) {
            $error = 'Qalad ayaa dhacay: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="so">
<head>
  <meta charset="UTF-8">
  <title>Qabso Ballan - DaryeelCare</title>
</head>
<body>
  <h2>Qabso Ballan (Book Appointment)</h2>
  <p>
    <a href="dashboard.php">Dashboard</a> |
    <a href="my-appointments.php">Ballamahayga</a> |
    <a href="history.php">Taariikhda</a>
  </p>

  <?php if ($error !== ''): ?>
    <p style="color:red;"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
  <?php endif; ?>

  <?php if ($success !== ''): ?>
    <p style="color:green;"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></p>
  <?php endif; ?>

  <form method="POST">
    <?php if (function_exists('csrf_field')) { csrf_field(); } ?>

    <label>Dhakhtarka:</label><br>
    <select name="doctor_id" required>
      <option value="">-- Dooro --</option>
      <?php foreach ($doctors as $doc): ?>
        <?php
          $label = trim((string)($doc['full_name'] ?? ''));
          if ($label === '' || is_numeric($label)) {
              $label = 'Doctor #' . (int)$doc['id'];
          }
        ?>
        <option value="<?= (int)$doc['id'] ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
      <?php endforeach; ?>
    </select><br><br>

    <label>Taariikhda:</label><br>
    <input type="date" name="appointment_date" min="<?= htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" max="<?= htmlspecialchars(date('Y-m-d', strtotime('+30 days')), ENT_QUOTES, 'UTF-8') ?>" required><br><br>

    <label>Waqtiga:</label><br>
    <input type="time" name="appointment_time" required><br><br>

    <label>Sababta (Reason):</label><br>
    <input type="text" name="reason"><br><br>

    <button type="submit">Xaqiiji Ballanta</button>
  </form>
</body>
</html>