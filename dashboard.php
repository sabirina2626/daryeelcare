<?php
session_start();

require_once __DIR__ . '/../../includes/auth.php';
require_role('doctor');

$user = current_user();

$pageTitle = "Doctor Dashboard";

require __DIR__ . '/../../includes/header.php';
?>

<section class="welcome">
    <div>
        <p>Doctor Dashboard</p>

        <h1>
            Welcome, <?= htmlspecialchars($user['name'] ?? 'Doctor') ?>
        </h1>

        <p>You are logged in as a doctor.
           Your pages are listed below.</p>
    </div>

    <span class="chip">
        <?= date('d F Y') ?>
    </span>
</section>

<div class="section section-head">
    <h2>My Work</h2>
</div>

<div class="tiles">

    <!-- TODAY -->
    <a class="tile"
       href="<?= BASE_URL ?>/pages/doctor/today.php">

        <span class="icon-box">📅</span>

        <b>Today</b>

        <span>Today's appointments in time order</span>

        <span>Open page →</span>
    </a>

    <!-- RECORD VISIT -->
    <a class="tile"
       href="<?= BASE_URL ?>/pages/doctor/record_visit.php">

        <span class="icon-box">📋</span>

        <b>Record Visit</b>

        <span>Diagnosis, prescriptions and notes</span>

        <span>Open page →</span>
    </a>

    <!-- LAB RESULTS -->
    <a class="tile"
       href="<?= BASE_URL ?>/pages/doctor/lab_results.php">

        <span class="icon-box">🧪</span>

        <b>Lab Results</b>

        <span>Add tests and laboratory results</span>

        <span>Open page →</span>
    </a>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>