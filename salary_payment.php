<?php
require 'db_config.php';
header('Content-Type: application/json');
if (session_status()===PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['admin'])) { echo json_encode([]); exit; }

$worker_id = isset($_GET['worker_id']) ? (int)$_GET['worker_id'] : 0;
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
if ($worker_id<=0 || !$from || !$to) { echo json_encode(['completed_salary'=>0,'labour_total'=>0,'advance_total'=>0,'final_amount'=>0]); exit; }

$from_date = date('Y-m-d', strtotime($from));
$to_date = date('Y-m-d', strtotime($to));

// completed salary (50% of margin on unpaid rows)
$stmt = $conn->prepare("SELECT IFNULL(SUM((w.bill - w.cost)/2),0) AS completed_salary, IFNULL(SUM(w.bill - w.cost),0) AS completed_margin FROM worker_work w WHERE w.worker_id=? AND w.status=0 AND w.bill>0 AND w.work_date BETWEEN ? AND ?");
$stmt->bind_param("iss",$worker_id,$from_date,$to_date);
$stmt->execute(); $r = $stmt->get_result()->fetch_assoc();
$completed_salary = (float)($r['completed_salary'] ?? 0);
$completed_margin = (float)($r['completed_margin'] ?? 0);

// labour
$stmt = $conn->prepare("SELECT IFNULL(SUM(price),0) AS labour_total FROM labour_work WHERE worker_id=? AND status=0 AND work_date BETWEEN ? AND ?");
$stmt->bind_param("iss",$worker_id,$from_date,$to_date); $stmt->execute(); $lab = $stmt->get_result()->fetch_assoc()['labour_total'] ?? 0;

// advance (unpaid, in range)
$stmt = $conn->prepare("SELECT IFNULL(SUM(amount),0) AS advance_total FROM advance_salary WHERE worker_id=? AND status=0 AND date_advance BETWEEN ? AND ?");
$stmt->bind_param("iss",$worker_id,$from_date,$to_date); $stmt->execute(); $adv = $stmt->get_result()->fetch_assoc()['advance_total'] ?? 0;

$final = ($completed_salary + $lab) - $adv;
if ($final < 0) $final = 0.0;

echo json_encode([
  'completed_salary'=>(float)$completed_salary,
  'completed_margin'=>(float)$completed_margin,
  'labour_total'=>(float)$lab,
  'advance_total'=>(float)$adv,
  'final_amount' => (float)$final
]);
