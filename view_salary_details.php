<?php
require 'db_config.php';
header('Content-Type: application/json');
if (session_status()===PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['admin'])) { echo json_encode([]); exit; }

$payment_id = isset($_GET['payment_id']) ? (int)$_GET['payment_id'] : 0;
if ($payment_id<=0) { echo json_encode([]); exit; }

$stmt = $conn->prepare("SELECT * FROM salary_payment WHERE id=?");
$stmt->bind_param("i",$payment_id); $stmt->execute(); $meta = $stmt->get_result()->fetch_assoc();
if (!$meta) { echo json_encode([]); exit; }

// parse note for range "range:YYYY-MM-DD|YYYY-MM-DD"
$from = null; $to = null;
if (!empty($meta['note'])) {
  if (preg_match('/range:([0-9]{4}-[0-9]{2}-[0-9]{2})\|([0-9]{4}-[0-9]{2}-[0-9]{2})/', $meta['note'], $m)) {
    $from = $m[1]; $to = $m[2];
  }
}

// fallback: if no range, use paid_on day
if (!$from || !$to) {
  $day = date('Y-m-d', strtotime($meta['paid_on']));
  $from = $to = $day;
}

$worker_id = (int)$meta['worker_id'];

// works included: those with status=1 and date in range (paid set when payment done)
$stmt = $conn->prepare("SELECT id, work_date, cost, bill FROM worker_work WHERE worker_id=? AND work_date BETWEEN ? AND ? AND status=1 ORDER BY work_date");
$stmt->bind_param("iss",$worker_id,$from,$to); $stmt->execute(); $works = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// labours
$stmt = $conn->prepare("SELECT id, work_date, description, price FROM labour_work WHERE worker_id=? AND work_date BETWEEN ? AND ? AND status=1 ORDER BY work_date");
$stmt->bind_param("iss",$worker_id,$from,$to); $stmt->execute(); $labours = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// advances
$stmt = $conn->prepare("SELECT id, date_advance, cash_gpay, amount FROM advance_salary WHERE worker_id=? AND date_advance BETWEEN ? AND ? AND status=1 ORDER BY date_advance");
$stmt->bind_param("iss",$worker_id,$from,$to); $stmt->execute(); $advances = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

echo json_encode(['meta'=>$meta,'works'=>$works,'labours'=>$labours,'advances'=>$advances]);
