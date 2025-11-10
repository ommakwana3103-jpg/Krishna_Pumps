<?php
require 'db_config.php';
header('Content-Type: application/json');

$worker_id = isset($_GET['worker_id']) ? (int)$_GET['worker_id'] : 0;
if ($worker_id <= 0) { echo json_encode([]); exit; }

$stmt = $conn->prepare("SELECT id, work_date, description, price FROM labour_work WHERE worker_id = ? ORDER BY work_date DESC, id DESC");
$stmt->bind_param("i", $worker_id);
$stmt->execute();
$res = $stmt->get_result();

$out = [];
while($row = $res->fetch_assoc()){
  $out[] = [
    'id' => (int)$row['id'],
    'work_date' => $row['work_date'],
    'description' => $row['description'],
    'price' => (float)$row['price']
  ];
}
echo json_encode($out);
