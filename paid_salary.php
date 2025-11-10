<?php
include 'db_config.php';
if (session_status()===PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['admin'])) { header("Location: login.php"); exit; }

$worker_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$worker = $conn->query("SELECT * FROM workers WHERE id=$worker_id")->fetch_assoc();
if (!$worker) { echo "Worker not found"; exit; }

$stmt = $conn->prepare("SELECT id, DATE_FORMAT(paid_on,'%Y-%m-%d %H:%i') paid_on, total_completed, total_labour, total_advance, final_amount, note FROM salary_payment WHERE worker_id=? ORDER BY paid_on DESC");
$stmt->bind_param("i",$worker_id); $stmt->execute(); $res = $stmt->get_result();
$rows = $res->fetch_all(MYSQLI_ASSOC);
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Paid Salary - <?= htmlspecialchars($worker['name']) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<?php include 'sidebar.php'; ?>
<div class="container-fluid" style="margin-top:12px;">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h5>💰 Paid Salary — <?= htmlspecialchars($worker['name']) ?></h5>
    <a href="worker_detail.php?id=<?= $worker_id ?>" class="btn btn-secondary btn-sm">← Back</a>
  </div>

  <div class="table-responsive">
    <table class="table table-bordered table-sm">
      <thead class="table-light"><tr><th>Paid On</th><th>Completed</th><th>Labour</th><th>Advance</th><th class="text-end">Final</th><th>Action</th></tr></thead>
      <tbody>
        <?php if ($rows): foreach($rows as $r): ?>
          <tr>
            <td><?= htmlspecialchars($r['paid_on']) ?></td>
            <td>₹<?= number_format($r['total_completed'],2) ?></td>
            <td>₹<?= number_format($r['total_labour'],2) ?></td>
            <td class="text-danger">₹<?= number_format($r['total_advance'],2) ?></td>
            <td class="text-end">₹<?= number_format($r['final_amount'],2) ?></td>
            <td><button class="btn btn-sm btn-primary view-details" data-id="<?= $r['id'] ?>">View Details</button></td>
          </tr>
        <?php endforeach; else: ?>
          <tr><td colspan="6" class="text-center">No paid salaries yet.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <div id="detailWrap" style="display:none;" class="mt-3"></div>
</div>

<script>
document.querySelectorAll('.view-details').forEach(b=>{
  b.onclick = async function(){
    const id = this.dataset.id;
    const wrap = document.getElementById('detailWrap'); wrap.style.display='block'; wrap.innerHTML = 'Loading...';
    try {
      const res = await fetch('view_salary_details.php?payment_id=' + id);
      const j = await res.json();
      let html = '<div class="card p-3"><h6>Details</h6>';
      html += '<h6 class="mt-2">Completed Work</h6><table class="table table-sm"><thead><tr><th>Date</th><th>Cost</th><th>Bill</th><th>Margin</th></tr></thead><tbody>';
      j.works.forEach(w=> html += `<tr><td>${w.work_date}</td><td class="text-end">₹${parseFloat(w.cost).toFixed(2)}</td><td class="text-end">₹${parseFloat(w.bill).toFixed(2)}</td><td class="text-end">₹${(parseFloat(w.bill)-parseFloat(w.cost)).toFixed(2)}</td></tr>`);
      html += '</tbody></table>';
      html += '<h6 class="mt-2">Labouring</h6><table class="table table-sm"><thead><tr><th>Date</th><th>Description</th><th class="text-end">Amount</th></tr></thead><tbody>';
      j.labours.forEach(l=> html += `<tr><td>${l.work_date}</td><td>${l.description}</td><td class="text-end">₹${parseFloat(l.price).toFixed(2)}</td></tr>`);
      html += '</tbody></table>';
      html += '<h6 class="mt-2">Advances</h6><table class="table table-sm"><thead><tr><th>Date</th><th>Type</th><th class="text-end">Amount</th></tr></thead><tbody>';
      j.advances.forEach(a=> html += `<tr><td>${a.date_advance}</td><td>${a.cash_gpay}</td><td class="text-end">₹${parseFloat(a.amount).toFixed(2)}</td></tr>`);
      html += '</tbody></table></div>';
      wrap.innerHTML = html;
    } catch (err) { wrap.innerHTML = '<div class="text-danger">Error loading details</div>'; console.error(err); }
  };
});
</script>
</body>
</html>
