<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (function_exists('require_role')) {
    require_role('doctor');
} elseif (function_exists('require_login')) {
    require_login();
}

$error   = '';
$success = '';
$rows    = [];
$doctorId = 0;
$userId   = (int)($_SESSION['user_id'] ?? 0);

$hasVisitNotes = false;
$hasSlotActive = false;

function visits_has_column($pdo, $conn, string $table, string $column): bool
{
    if (isset($pdo) && $pdo instanceof PDO) {
        $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($column));
        return $stmt ? (bool)$stmt->fetch() : false;
    }
    if (isset($conn) && $conn instanceof mysqli) {
        $safeCol = $conn->real_escape_string($column);
        $res = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$safeCol}'");
        return ($res && $res->num_rows > 0);
    }
    return false;
}

try {
    if ($userId <= 0) {
        throw new RuntimeException('Fadlan marka hore soo gal.');
    }

    $hasVisitNotes = visits_has_column($pdo ?? null, $conn ?? null, 'appointments', 'visit_notes');
    $hasSlotActive = visits_has_column($pdo ?? null, $conn ?? null, 'appointments', 'slot_active');

    if (isset($pdo) && $pdo instanceof PDO) {
        $docStmt = $pdo->prepare("SELECT id FROM doctors WHERE user_id = :user_id LIMIT 1");
        $docStmt->execute([':user_id' => $userId]);
        $doctorId = (int)$docStmt->fetchColumn();
        if ($doctorId <= 0) {
            throw new RuntimeException('Xisaabta dhakhtarka lama xiriirin diiwaanka doctors.');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['complete_id'])) {
            if (function_exists('check_csrf')) {
                check_csrf();
            }

            $apptId = (int)$_POST['complete_id'];
            $notes  = trim((string)($_POST['visit_notes'] ?? ''));

            if ($apptId <= 0) {
                throw new RuntimeException('ID-ga ballanta ma saxna.');
            }
            if ($hasVisitNotes && $notes === '') {
                throw new RuntimeException('Fadlan qor qoraalka booqashada (diagnosis / notes).');
            }

            $pdo->beginTransaction();
            try {
                $apptStmt = $pdo->prepare("
                    SELECT id, patient_id, status
                    FROM appointments
                    WHERE id = :id AND doctor_id = :doctor_id
                    FOR UPDATE
                ");
                $apptStmt->execute([':id' => $apptId, ':doctor_id' => $doctorId]);
                $appt = $apptStmt->fetch(PDO::FETCH_ASSOC);

                if (!$appt) {
                    throw new RuntimeException('Ballantan kuma qorna dhakhtarkan.');
                }
                if ($appt['status'] === 'completed') {
                    throw new RuntimeException('Ballantan horay ayaa loo dhammaystiray.');
                }

                $insStmt = $pdo->prepare("
                    INSERT INTO visits (appointment_id, doctor_id, patient_id, diagnosis, notes, created_at)
                    VALUES (:appointment_id, :doctor_id, :patient_id, :diagnosis, :notes, NOW())
                ");
                $insStmt->execute([
                    ':appointment_id' => $apptId,
                    ':doctor_id'      => $doctorId,
                    ':patient_id'     => (int)$appt['patient_id'],
                    ':diagnosis'      => $notes !== '' ? $notes : 'Completed visit',
                    ':notes'          => $notes !== '' ? $notes : null,
                ]);

                $setParts = ["status = 'completed'"];
                $params = [':id' => $apptId, ':doctor_id' => $doctorId];
                if ($hasVisitNotes) {
                    $setParts[] = "visit_notes = :notes";
                    $params[':notes'] = $notes !== '' ? $notes : null;
                }
                if ($hasSlotActive) {
                    $setParts[] = "slot_active = NULL";
                }

                $updSql = "UPDATE appointments SET " . implode(', ', $setParts) . " WHERE id = :id AND doctor_id = :doctor_id";
                $updStmt = $pdo->prepare($updSql);
                $updStmt->execute($params);

                $pdo->commit();
                $success = "Booqashada #{$apptId} waa la kaydiyay oo ballantiina waa la dhammaystiray.";
            } catch (PDOException $e) {
                $pdo->rollBack();
                if (($e->errorInfo[1] ?? 0) === 1062 || $e->getCode() === '23000') {
                    throw new RuntimeException('Ballantan horay ayaa visit looga sameeyay.');
                }
                throw $e;
            } catch (Throwable $txError) {
                $pdo->rollBack();
                throw $txError;
            }
        }

        $notesCol = $hasVisitNotes ? 'a.visit_notes,' : '';
        $sqlSelect = "
            SELECT a.id, a.patient_id, a.doctor_id, a.appointment_date, a.appointment_time, a.reason, a.status, {$notesCol}
                   d.full_name AS doctor_name
            FROM appointments a
            LEFT JOIN doctors d ON d.id = a.doctor_id
            WHERE a.doctor_id = :doctor_id
              AND a.status IN ('booked', 'pending', 'confirmed', 'completed')
            ORDER BY a.appointment_date DESC, a.appointment_time DESC
        ";
        $listStmt = $pdo->prepare($sqlSelect);
        $listStmt->execute([':doctor_id' => $doctorId]);
        $rows = $listStmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif (isset($conn) && $conn instanceof mysqli) {
        $docStmt = $conn->prepare("SELECT id FROM doctors WHERE user_id = ? LIMIT 1");
        $docStmt->bind_param('i', $userId);
        $docStmt->execute();
        $docStmt->bind_result($doctorId);
        $docStmt->fetch();
        $docStmt->close();
        $doctorId = (int)$doctorId;

        if ($doctorId <= 0) {
            throw new RuntimeException('Xisaabta dhakhtarka lama xiriirin diiwaanka doctors.');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['complete_id'])) {
            if (function_exists('check_csrf')) {
                check_csrf();
            }

            $apptId = (int)$_POST['complete_id'];
            $notes  = trim((string)($_POST['visit_notes'] ?? ''));

            if ($apptId <= 0) {
                throw new RuntimeException('ID-ga ballanta ma saxna.');
            }
            if ($hasVisitNotes && $notes === '') {
                throw new RuntimeException('Fadlan qor qoraalka booqashada (diagnosis / notes).');
            }

            $conn->begin_transaction();
            try {
                $apptStmt = $conn->prepare("
                    SELECT patient_id, status
                    FROM appointments
                    WHERE id = ? AND doctor_id = ?
                    FOR UPDATE
                ");
                $apptStmt->bind_param('ii', $apptId, $doctorId);
                $apptStmt->execute();
                $apptStmt->bind_result($patientId, $status);
                if (!$apptStmt->fetch()) {
                    $apptStmt->close();
                    throw new RuntimeException('Ballantan kuma qorna dhakhtarkan.');
                }
                $apptStmt->close();
                if ($status === 'completed') {
                    throw new RuntimeException('Ballantan horay ayaa loo dhammaystiray.');
                }

                $patientId = (int)$patientId;
                $diagVal = $notes !== '' ? $notes : 'Completed visit';
                $notesVal = $notes !== '' ? $notes : null;

                $insStmt = $conn->prepare("
                    INSERT INTO visits (appointment_id, doctor_id, patient_id, diagnosis, notes, created_at)
                    VALUES (?, ?, ?, ?, ?, NOW())
                ");
                $insStmt->bind_param('iiiss', $apptId, $doctorId, $patientId, $diagVal, $notesVal);
                if (!$insStmt->execute()) {
                    $errno = $insStmt->errno;
                    $errMsg = $insStmt->error;
                    $insStmt->close();
                    if ($errno === 1062) {
                        throw new RuntimeException('Ballantan horay ayaa visit looga sameeyay.');
                    }
                    throw new RuntimeException($errMsg);
                }
                $insStmt->close();

                if ($hasVisitNotes && $hasSlotActive) {
                    $updStmt = $conn->prepare("UPDATE appointments SET status = 'completed', visit_notes = ?, slot_active = NULL WHERE id = ? AND doctor_id = ?");
                    $updStmt->bind_param('sii', $notesVal, $apptId, $doctorId);
                } elseif ($hasVisitNotes) {
                    $updStmt = $conn->prepare("UPDATE appointments SET status = 'completed', visit_notes = ? WHERE id = ? AND doctor_id = ?");
                    $updStmt->bind_param('sii', $notesVal, $apptId, $doctorId);
                } elseif ($hasSlotActive) {
                    $updStmt = $conn->prepare("UPDATE appointments SET status = 'completed', slot_active = NULL WHERE id = ? AND doctor_id = ?");
                    $updStmt->bind_param('ii', $apptId, $doctorId);
                } else {
                    $updStmt = $conn->prepare("UPDATE appointments SET status = 'completed' WHERE id = ? AND doctor_id = ?");
                    $updStmt->bind_param('ii', $apptId, $doctorId);
                }
                if (!$updStmt->execute()) {
                    throw new RuntimeException($updStmt->error);
                }
                $updStmt->close();

                $conn->commit();
                $success = "Booqashada #{$apptId} waa la kaydiyay oo ballantiina waa la dhammaystiray.";
            } catch (Throwable $txError) {
                $conn->rollback();
                throw $txError;
            }
        }

        $notesCol = $hasVisitNotes ? 'a.visit_notes,' : '';
        $sqlSelect = "
            SELECT a.id, a.patient_id, a.doctor_id, a.appointment_date, a.appointment_time, a.reason, a.status, {$notesCol}
                   d.full_name AS doctor_name
            FROM appointments a
            LEFT JOIN doctors d ON d.id = a.doctor_id
            WHERE a.doctor_id = ?
              AND a.status IN ('booked', 'pending', 'confirmed', 'completed')
            ORDER BY a.appointment_date DESC, a.appointment_time DESC
        ";
        $listStmt = $conn->prepare($sqlSelect);
        $listStmt->bind_param('i', $doctorId);
        $listStmt->execute();
        $res = $listStmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
        $listStmt->close();
    } else {
        throw new RuntimeException('Xiriirka database-ka lama helin.');
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="so">
<head>
  <meta charset="UTF-8">
  <title>Doctor Visits - DaryeelCare</title>
</head>
<body>
  <h2>Doctor Visits (Booqashooyinka Dhakhtarka)</h2>
  <p>
    <a href="dashboard.php">Doctor Dashboard</a> |
    <a href="../patient/history.php">Patient History</a>
  </p>

  <?php if ($error !== ''): ?>
    <p style="color:red;"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
  <?php endif; ?>

  <?php if ($success !== ''): ?>
    <p style="color:green;"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></p>
  <?php endif; ?>

  <table border="1" cellpadding="8" cellspacing="0">
    <thead>
      <tr>
        <th>#</th>
        <th>Dhakhtarka</th>
        <th>Patient ID</th>
        <th>Taariikhda</th>
        <th>Waqtiga</th>
        <th>Sababta</th>
        <th>Xaaladda</th>
        <th>Qoraalka Booqashada &amp; Fal</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)): ?>
        <tr><td colspan="8">Ma jirto booqasho la heli karo.</td></tr>
      <?php else: ?>
        <?php foreach ($rows as $row): ?>
          <tr>
            <td><?= (int)$row['id'] ?></td>
            <td><?= htmlspecialchars((string)($row['doctor_name'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= (int)$row['patient_id'] ?></td>
            <td><?= htmlspecialchars((string)($row['appointment_date'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars((string)($row['appointment_time'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars((string)($row['reason'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars((string)$row['status'], ENT_QUOTES, 'UTF-8') ?></td>
            <td>
              <?php if ($row['status'] !== 'completed'): ?>
                <form method="POST" style="margin:0;">
                  <?php if (function_exists('csrf_field')) { csrf_field(); } ?>
                  <input type="hidden" name="complete_id" value="<?= (int)$row['id'] ?>">
                  <?php if ($hasVisitNotes): ?>
                    <input type="text" name="visit_notes" placeholder="Qoraal kooban..." required>
                  <?php endif; ?>
                  <button type="submit">Dhammaystir (Completed)</button>
                </form>
                <a href="visit-details.php?id=<?= (int)$row['id'] ?>">Faahfaahin</a>
              <?php else: ?>
                <?= htmlspecialchars((string)($row['visit_notes'] ?? 'Completed'), ENT_QUOTES, 'UTF-8') ?> |
                <a href="visit-details.php?id=<?= (int)$row['id'] ?>">Faahfaahin</a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</body>
</html>