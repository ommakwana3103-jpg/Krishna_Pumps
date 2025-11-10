<?php
require 'db_config.php';
header('Content-Type: application/json');
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['admin'])) { echo json_encode(['error'=>'auth']); exit; }

$method = $_SERVER['REQUEST_METHOD'];
$payload = json_decode(file_get_contents('php://input'), true) ?: $_REQUEST;
$action = $payload['action'] ?? '';

if ($method === 'GET' && isset($_GET['worker_id'])) {
  $worker_id = (int)$_GET['worker_id'];
  $stmt = $conn->prepare("SELECT id, date_advance, amount, cash_gpay, status FROM advance_salary WHERE worker_id=? ORDER BY date_advance DESC, id DESC");
  $stmt->bind_param("i",$worker_id);
  $stmt->execute();
  $res = $stmt->get_result(); $out = [];
  while($r=$res->fetch_assoc()) $out[] = $r;
  echo json_encode($out); exit;
}

if ($method === 'POST' && $action === 'add') {
  $worker_id = (int)($payload['worker_id'] ?? 0);
  $date = $payload['date'] ?? date('Y-m-d');
  $type = $conn->real_escape_string($payload['type'] ?? 'cash');
  $amount = floatval($payload['amount'] ?? 0);
  if ($worker_id>0 && $amount>0) {
    $stmt = $conn->prepare("INSERT INTO advance_salary (worker_id, date_advance, amount, cash_gpay, status) VALUES (?,?,?,?,0)");
    // types: i (int), s (string), d (double), s (string)
    $stmt->bind_param("isds", $worker_id, $date, $amount, $type);
    $ok = $stmt->execute();
    echo json_encode(['status'=>$ok?'success':'error','id'=>$conn->insert_id]); exit;
  }
  echo json_encode(['status'=>'error','msg'=>'invalid']); exit;
}

if ($method === 'POST' && $action === 'edit') {
  $id = (int)($payload['id'] ?? 0);
  $date = $payload['date'] ?? date('Y-m-d');
  $type = $conn->real_escape_string($payload['type'] ?? 'cash');
  $amount = floatval($payload['amount'] ?? 0);
  if ($id>0 && $amount>0) {
    $stmt = $conn->prepare("UPDATE advance_salary SET date_advance=?, amount=?, cash_gpay=? WHERE id=?");
    $stmt->bind_param("sdsi", $date, $amount, $type, $id);
    $ok = $stmt->execute();
    echo json_encode(['status'=>$ok?'success':'error']); exit;
  }
  echo json_encode(['status'=>'error']); exit;
}

if ($method === 'POST' && $action === 'delete') {
  $id = (int)($payload['id'] ?? 0);
  if ($id>0) {
    $stmt = $conn->prepare("DELETE FROM advance_salary WHERE id=?");
    $stmt->bind_param("i",$id);
    $ok = $stmt->execute();
    echo json_encode(['status'=>$ok?'success':'error']); exit;
  }
  echo json_encode(['status'=>'error']); exit;
}

echo json_encode(['status'=>'error','msg'=>'noaction']);
