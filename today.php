<?php
session_start();

require_once __DIR__ . '/../../includes/db.php';

// Hubi doctor login
$user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
$doctor_id = $_SESSION['doctor_id'] ?? null;

$appointments = [];
$error = '';

if (!$user_id && !$doctor_id) {
    $error = "Please login as a doctor first.";
} else {
    try {

        // Hel doctor ID
        if (!$doctor_id) {
            $stmt = $pdo->prepare(
                "SELECT id FROM doctors WHERE user_id = ? LIMIT 1"
            );
            $stmt->execute([$user_id]);
            $doctor = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$doctor) {
                throw new Exception("Doctor account was not found.");
            }

            $doctor_id = $doctor['id'];
        }

        // Soo qaad appointments-ka maanta
        $sql = "
            SELECT
                a.id,
                a.appointment_date,
                a.appointment_time,
                a.reason,
                a.status,
                p.user_id AS patient_user_id,
                pu.full_name AS patient_name,
                du.full_name AS doctor_name

            FROM appointments a

            LEFT JOIN patients p
                ON p.id = a.patient_id

            LEFT JOIN users pu
                ON pu.id = p.user_id

            LEFT JOIN doctors d
                ON d.id = a.doctor_id

            LEFT JOIN users du
                ON du.id = d.user_id

            WHERE a.doctor_id = ?
              AND a.appointment_date = CURDATE()

            ORDER BY a.appointment_time ASC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$doctor_id]);

        $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Today's Appointments | My Clinic</title>

<style>
body {
    font-family: Arial, sans-serif;
    background: #f4f7fb;
    margin: 0;
    padding: 25px;
    color: #263445;
}

.container {
    max-width: 1100px;
    margin: auto;
}

h1 {
    color: #176b87;
}

.subtitle {
    color: #667788;
    margin-bottom: 25px;
}

.card {
    background: white;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 2px 10px #00000010;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

th, td {
    padding: 14px;
    border-bottom: 1px solid #eee;
    text-align: left;
}

th {
    background: #176b87;
    color: white;
}

tr:hover {
    background: #f4f9fc;
}

.status {
    padding: 6px 10px;
    border-radius: 5px;
    background: #e6f4ea;
    color: #238344;
}

.empty {
    padding: 25px;
    text-align: center;
    color: #777;
}

.error {
    background: #ffe5e5;
    color: #a00000;
    padding: 15px;
    border-radius: 6px;
}
</style>
</head>

<body>

<div class="container">

    <h1>Today's Appointments</h1>

    <p class="subtitle">
        My Clinic - Doctor Dashboard |
        <?php echo date('d M Y'); ?>
    </p>

    <?php if ($error): ?>

        <div class="error">
            <?php echo htmlspecialchars($error); ?>
        </div>

    <?php elseif (count($appointments) > 0): ?>

        <div class="card">

            <h2>Appointments Today</h2>

            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Patient Name</th>
                        <th>Doctor Name</th>
                        <th>Time</th>
                        <th>Reason</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($appointments as $row): ?>

                    <tr>
                        <td>
                            <?php echo (int)$row['id']; ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars(
                                $row['patient_name'] ?? 'Unknown'
                            ); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars(
                                $row['doctor_name'] ?? 'Unknown'
                            ); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars(
                                $row['appointment_time'] ?? ''
                            ); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars(
                                $row['reason'] ?? ''
                            ); ?>
                        </td>

                        <td>
                            <span class="status">
                                <?php echo htmlspecialchars(
                                    $row['status'] ?? 'booked'
                                ); ?>
                            </span>
                        </td>
                    </tr>

                <?php endforeach; ?>

                </tbody>
            </table>

        </div>

    <?php else: ?>

        <div class="card empty">
            <h2>No Appointments Today</h2>
            <p>You have no appointments scheduled for today.</p>
        </div>

    <?php endif; ?>

</div>

</body>
</html>