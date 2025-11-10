<?php
require 'db_config.php';
$data = json_decode(file_get_contents("php://input"), true);
$id = (int)$data['id'];
$date = $conn->real_escape_string($data['date']);
$desc = $conn->real_escape_string($data['desc']);
$price = (float)$data['price'];

$q = "UPDATE labour_work SET work_date='$date', description='$desc', price=$price WHERE id=$id";
echo json_encode(['status' => $conn->query($q) ? 'success' : 'error']);
