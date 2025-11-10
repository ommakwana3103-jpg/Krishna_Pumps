<?php
// get_salary_history.php
require 'db_config.php';
header('Content-Type: application/json');
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['admin'])) { echo json_encode([]); exit; }

$worker_id = isset($_GET['worker_id']) ? (int)$_GET['worker_id'] : 0;
if ($worker_id <= 0) { echo json_encode([]); exit; }

$stmt = $conn->prepare("SELECT id, from_date, to_date, completed_salary, labour_total, advance_total, final_amount, paid_on, note FROM salary_payment WHERE worker_id=? ORDER BY paid_on DESC");
$stmt->bind_param("i", $worker_id);
$stmt->execute();
$res = $stmt->get_result();
$out = [];
while ($r = $res->fetch_assoc()) $out[] = $r;
echo json_encode($out);
