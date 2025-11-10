<?php
require 'db_config.php';
$data = json_decode(file_get_contents("php://input"), true);
$id = (int)$data['id'];
$conn->query("DELETE FROM labour_work WHERE id=$id");
echo json_encode(['status' => 'success']);
