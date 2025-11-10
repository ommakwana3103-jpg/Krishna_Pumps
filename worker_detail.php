<?php
include 'db_config.php';
if (session_status() == PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['admin'])) { header("Location: login.php"); exit(); }

$worker_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$from = $_GET['start_date'] ?? '';
$to = $_GET['end_date'] ?? '';
$status = $_GET['status'] ?? null;

// basic worker
$worker = $conn->query("SELECT * FROM workers WHERE id=$worker_id")->fetch_assoc();
if (!$worker) { echo "<div class='container mt-5 alert alert-danger'>Worker not found.</div>"; exit; }

// counts (use status=0 = unpaid)
$cntPending = (int)$conn->query("SELECT COUNT(*) c FROM worker_work WHERE worker_id=$worker_id AND (bill IS NULL OR bill=0) AND status=0")->fetch_assoc()['c'];
$cntCompleted = (int)$conn->query("SELECT COUNT(*) c FROM worker_work WHERE worker_id=$worker_id AND bill>0 AND status=0")->fetch_assoc()['c'];
$cntLabour = (int)$conn->query("SELECT COUNT(*) c FROM labour_work WHERE worker_id=$worker_id AND status=0")->fetch_assoc()['c'];

$default = $cntPending > 0 ? 'pending' : 'completed';
if (!$status) $status = $default;
$isPending = ($status === 'pending');

// ----------------- build filter for normal work (unpaid) -----------------
$filter = "WHERE w.worker_id=$worker_id AND w.status=0";
if ($from && $to) {
  $from_date = date('Y-m-d', strtotime($from));
  $to_date = date('Y-m-d', strtotime($to));
  $filter .= " AND w.work_date BETWEEN '$from_date' AND '$to_date'";
}
$filter .= $isPending ? " AND (w.bill IS NULL OR w.bill=0)" : " AND w.bill>0";

// pagination for completed only
$perPage = 30;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page-1) * $perPage;
$totalRows = 0;
if ($status === 'completed') {
  $cntRes = $conn->query("SELECT COUNT(DISTINCT w.id) c FROM worker_work w LEFT JOIN worker_motor_work wm ON w.id=wm.work_id $filter");
  $totalRows = (int)$cntRes->fetch_assoc()['c'];
}

// fetch entries (LIMIT only when completed)
$sql = "SELECT w.id,w.work_date,w.cost,w.bill,
               GROUP_CONCAT(mp.name ORDER BY mp.name SEPARATOR ', ') AS parts
        FROM worker_work w
        LEFT JOIN worker_motor_work wm ON w.id=wm.work_id
        LEFT JOIN motor_parts mp ON wm.part_id=mp.id
        $filter
        GROUP BY w.id
        ORDER BY w.work_date DESC, w.id DESC";
if ($status === 'completed') $sql .= " LIMIT $offset, $perPage";
$result = $conn->query($sql);
$data_by_date = [];
while($row = $result->fetch_assoc()){ $data_by_date[$row['work_date']][] = $row; }

// labour (unpaid)
$labour_sql = "SELECT * FROM labour_work WHERE worker_id=$worker_id AND status=0 ORDER BY work_date DESC";
$labour_data = $conn->query($labour_sql);
$total_labour = 0;
foreach($labour_data as $ld){ $total_labour += $ld['price']; }
$labour_data->data_seek(0);

// advance (unpaid)
$total_advance = (float)($conn->query("SELECT IFNULL(SUM(amount),0) total_advance FROM advance_salary WHERE worker_id=$worker_id AND status=0")->fetch_assoc()['total_advance'] ?? 0);
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Worker Detail - <?= htmlspecialchars($worker['name']) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
<style>
body{background:#f4f5fa;font-family:'Segoe UI',sans-serif;font-size:14px;}
td,th{font-size:15px;white-space:nowrap;}
td.parts-col{white-space:normal;max-width:300px;}
.inline-edit{width:100px;text-align:right;}
.day-total td{font-weight:600;}
.summary-box{background:#fff;padding:10px;border-radius:8px;box-shadow:0 2px 6px rgba(0,0,0,0.05);}
.small-btn{padding:.35rem .6rem;font-size:.85rem;}
</style>
</head>
<body>
<?php include 'sidebar.php'; ?>

<div class="container-fluid" style="margin-top:12px;">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h5>👷 <?= htmlspecialchars($worker['name']) ?> — Detail</h5>
    <div>
      <a href="export_pdf.php?id=<?= $worker_id ?>&status=<?= $status ?>" class="btn btn-success small-btn">📄 PDF</a>
      <a href="add_work.php?worker_id=<?= $worker_id ?>" class="btn btn-info small-btn">➕ Add Work</a>
      <!-- NEW: Paid Salary button (opens paid_salary.php) -->
      <a href="paid_salary.php?id=<?= $worker_id ?>" class="btn btn-warning small-btn">💰 Paid Salary</a>
    </div>
  </div>

  <!-- Filter -->
  <form method="get" class="row g-2 mb-3">
    <input type="hidden" name="id" value="<?= $worker_id ?>">
    <div class="col-md-3"><input type="date" name="start_date" value="<?= htmlspecialchars($from) ?>" class="form-control"></div>
    <div class="col-md-3"><input type="date" name="end_date" value="<?= htmlspecialchars($to) ?>" class="form-control"></div>
    <div class="col-md-6 d-flex gap-2">
      <button class="btn btn-primary">Filter</button>
      <a class="btn <?= $status==='pending'?'btn-primary':'btn-outline-primary' ?>" href="?id=<?= $worker_id ?>&status=pending">Pending (<?= $cntPending ?>)</a>
      <a class="btn <?= $status==='completed'?'btn-success':'btn-outline-success' ?>" href="?id=<?= $worker_id ?>&status=completed">Completed (<?= $cntCompleted ?>)</a>
      <a class="btn <?= $status==='labour'?'btn-warning':'btn-outline-warning' ?>" href="?id=<?= $worker_id ?>&status=labour">Labouring (<?= $cntLabour ?>)</a>
    </div>
  </form>

    <!-- MAIN Table: Completed / Pending -->
  <?php if ($status !== 'labour'): ?>
  <div class="table-responsive my-3">
    <table class="table table-bordered table-sm" id="workTable">
      <thead class="table-primary"><tr><th>Date</th><th>Sr</th><th>Parts</th><th>Cost</th><th>Bill</th><th>Margin</th><th>Salary (50%)</th><th>Action</th></tr></thead>
      <tbody>
        <?php
        $grand_cost=$grand_bill=$grand_margin=$grand_salary=0;
        foreach($data_by_date as $date=>$entries):
          $sr=1; $day_cost=$day_bill=$day_margin=$day_salary=0;
          foreach($entries as $row):
            $cost = (float)$row['cost']; $bill = (float)$row['bill'];
            $margin = $bill - $cost; $salary = $margin / 2;
            $day_cost += $cost; $day_bill += $bill; $day_margin += $margin; $day_salary += $salary;
            $grand_cost += $cost; $grand_bill += $bill; $grand_margin += $margin; $grand_salary += $salary;
        ?>
        <tr data-id="<?= $row['id'] ?>" data-date="<?= $date ?>">
          <td><?= $sr===1?date('d-m-Y',strtotime($date)):'' ?></td>
          <td><?= $sr++ ?></td>
          <td class="parts-col"><?= htmlspecialchars($row['parts']) ?></td>
          <td><input class="inline-edit cost form-control form-control-sm" type="number" value="<?= number_format($cost,2,'.','') ?>"></td>
          <td><input class="inline-edit bill form-control form-control-sm" type="number" value="<?= number_format($bill,2,'.','') ?>"></td>
          <td class="margin">₹<?= number_format($margin,2) ?></td>
          <td class="salary text-success fw-bold">₹<?= number_format($salary,2) ?></td>
          <td><button class="btn btn-sm btn-danger delete-work">Delete</button></td>
        </tr>
        <?php endforeach; ?>
        <tr class="table-light day-total" data-date="<?= $date ?>">
          <td colspan="3">Total (<?= date('d-m-Y',strtotime($date)) ?>)</td>
          <td class="day-cost">₹<?= number_format($day_cost,2) ?></td>
          <td class="day-bill">₹<?= number_format($day_bill,2) ?></td>
          <td class="day-margin">₹<?= number_format($day_margin,2) ?></td>
          <td class="day-salary fw-bold">₹<?= number_format($day_salary,2) ?></td>
          <td></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot class="table-secondary">
        <tr>
          <th colspan="3">Grand Total</th>
          <th id="grandCost">₹<?= number_format($grand_cost,2) ?></th>
          <th id="grandBill">₹<?= number_format($grand_bill,2) ?></th>
          <th id="grandMargin">₹<?= number_format($grand_margin,2) ?></th>
          <th id="grandSalary" class="text-success">₹<?= number_format($grand_salary,2) ?></th>
          <th></th>
        </tr>
        <tr>
          <td colspan="6" class="text-end">Labouring Total</td>
          <td id="labourTotal">₹<?= number_format($total_labour,2) ?></td>
          <td></td>
        </tr>
        <tr>
          <td colspan="6" class="text-end">Final Total (Grand + Labour)</td>
          <td id="finalTotal">₹<?= number_format($grand_salary + $total_labour,2) ?></td>
          <td></td>
        </tr>
        <tr>
          <td colspan="6" class="text-end">Advance (highlight)</td>
          <td id="advanceTaken" class="text-danger">₹<?= number_format($total_advance,2) ?></td>
          <td></td>
        </tr>
      </tfoot>
    </table>
  </div>

  <!-- Pagination for completed -->
  <?php if ($status === 'completed'): 
    $totalPages = max(1, ceil($totalRows / $perPage));
  ?>
  <nav><ul class="pagination">
    <li class="page-item <?= $page<=1?'disabled':'' ?>"><a class="page-link" href="?id=<?= $worker_id ?>&status=completed&page=<?= max(1,$page-1) ?>">&laquo; Prev</a></li>
    <?php for($p=1;$p<=min($totalPages,7);$p++): ?>
      <li class="page-item <?= $p===$page?'active':'' ?>"><a class="page-link" href="?id=<?= $worker_id ?>&status=completed&page=<?= $p ?>"><?= $p ?></a></li>
    <?php endfor; ?>
    <li class="page-item <?= $page>=$totalPages?'disabled':'' ?>"><a class="page-link" href="?id=<?= $worker_id ?>&status=completed&page=<?= min($totalPages,$page+1) ?>">Next &raquo;</a></li>
  </ul></nav>
  <?php endif; ?>

  <?php else: // labour view ?>
  <div class="table-responsive my-3">
    <table class="table table-bordered table-sm">
      <thead class="table-primary"><tr><th>Date</th><th>Description</th><th>Price (₹)</th><th>Action</th></tr></thead>
      <tbody>
        <?php if ($labour_data->num_rows>0): while($l=$labour_data->fetch_assoc()): ?>
          <tr data-id="<?= $l['id'] ?>"><td><?= date('d-m-Y',strtotime($l['work_date'])) ?></td><td><?= htmlspecialchars($l['description']) ?></td><td>₹<?= number_format($l['price'],2) ?></td><td><a class="btn btn-danger btn-sm" href="delete_laboring.php?id=<?= $l['id'] ?>&worker_id=<?= $worker_id ?>">Delete</a></td></tr>
        <?php endwhile; else: ?><tr><td colspan="4" class="text-center">No labour work found.</td></tr><?php endif; ?>
      </tbody>
      <tfoot class="table-secondary"><tr><td colspan="2" class="text-end">Total Labour Amount</td><td colspan="2" class="text-success fw-bold">₹<?= number_format($total_labour,2) ?></td></tr></tfoot>
    </table>
  </div>
  <?php endif; ?>
  <!-- Layout: left summary & advance form + list on right -->
  <div class="row">
    <div class="col-md-4">
      <div class="summary-box mb-3">
        <h6 class="mb-2">Salary Summary (From → To)</h6>
        <div class="mb-2">
          <label class="form-label small mb-1">From</label>
          <input id="summaryFrom" type="date" class="form-control form-control-sm">
        </div>
        <div class="mb-2">
          <label class="form-label small mb-1">To</label>
          <input id="summaryTo" type="date" class="form-control form-control-sm">
        </div>
        <div class="d-grid gap-2 mt-2">
          <button id="summaryPreview" class="btn btn-primary btn-sm">Preview</button>
          <button id="summaryPay" class="btn btn-success btn-sm">Pay This Salary</button>
        </div>
        <hr>
        <div>
          <div class="d-flex justify-content-between"><div>Margin Work (50%)</div><div id="sumCompleted">₹0.00</div></div>
          <div class="d-flex justify-content-between"><div>Labouring</div><div id="sumLabour">₹0.00</div></div>
          <div class="d-flex justify-content-between"><div>Advance (highlight)</div><div id="sumAdvance" class="text-danger">₹0.00</div></div>
          <hr>
          <div class="d-flex justify-content-between fw-bold"><div>Final (Comp + Labour - Adv)</div><div id="sumFinal">₹0.00</div></div>
        </div>
      </div>
    </div>

    <div class="col-md-8">
      <!-- Advance form -->
      <div class="summary-box mb-3">
        <h6 class="mb-2">Add Advance</h6>
        <form id="advanceForm" class="row g-2">
          <input type="hidden" name="worker_id" value="<?= $worker_id ?>">
          <div class="col-4"><input id="adv_date" name="date_advance" type="date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
          <div class="col-3">
            <select id="adv_type" name="cash_gpay" class="form-select form-select-sm">
              <option value="cash">Cash</option>
              <option value="gpay">GPay</option>
            </select>
          </div>
          <div class="col-3"><input id="adv_amount" name="amount" type="number" step="0.01" class="form-control form-control-sm" placeholder="Amount"></div>
          <div class="col-2"><button id="advAddBtn" class="btn btn-success btn-sm w-100">Add</button></div>
        </form>
      </div>

      <!-- Advance table -->
      <div class="summary-box">
        <h6 class="mb-2">Advances Taken (Unpaid)</h6>
        <div style="max-height:300px; overflow:auto;">
          <table class="table table-sm table-bordered mb-0" id="advTable">
            <thead class="table-light"><tr><th>Date</th><th>Type</th><th class="text-end">Amount</th><th>Action</th></tr></thead>
            <tbody><!-- filled by JS --></tbody>
            <tfoot><tr><th colspan="2">Total</th><th id="advTotal" class="text-end">₹0.00</th><th></th></tr></tfoot>
          </table>
        </div>
      </div>
    </div>
  </div>



</div>

<script>
// helper
function formatRupee(n){ return '₹'+(parseFloat(n)||0).toFixed(2); }

// recalc totals (client-side)
function recalcTotals(){
  let grandCost=0, grandBill=0, grandMargin=0, grandSalary=0;
  document.querySelectorAll('.day-total').forEach(dayRow=>{
    const date = dayRow.dataset.date;
    let dayCost=0, dayBill=0, dayMargin=0, daySalary=0;
    document.querySelectorAll(`tr[data-date='${date}']`).forEach(tr=>{
      if (tr.classList.contains('day-total')) return;
      const cost = parseFloat(tr.querySelector('.cost').value) || 0;
      const bill = parseFloat(tr.querySelector('.bill').value) || 0;
      const margin = bill - cost; const salary = margin/2;
      dayCost += cost; dayBill += bill; dayMargin += margin; daySalary += salary;
      tr.querySelector('.margin').textContent = formatRupee(margin);
      tr.querySelector('.salary').textContent = formatRupee(salary);
    });
    dayRow.querySelector('.day-cost').textContent = formatRupee(dayCost);
    dayRow.querySelector('.day-bill').textContent = formatRupee(dayBill);
    dayRow.querySelector('.day-margin').textContent = formatRupee(dayMargin);
    dayRow.querySelector('.day-salary').textContent = formatRupee(daySalary);
    grandCost += dayCost; grandBill += dayBill; grandMargin += dayMargin; grandSalary += daySalary;
  });
  document.getElementById('grandCost').textContent = formatRupee(grandCost);
  document.getElementById('grandBill').textContent = formatRupee(grandBill);
  document.getElementById('grandMargin').textContent = formatRupee(grandMargin);
  document.getElementById('grandSalary').textContent = formatRupee(grandSalary);

  const labour = parseFloat(document.getElementById('labourTotal').textContent.replace(/[^0-9.-]/g,'')) || 0;
  const advance = parseFloat(document.getElementById('advanceTaken').textContent.replace(/[^0-9.-]/g,'')) || 0;
  document.getElementById('finalTotal').textContent = formatRupee(grandSalary + labour);
  document.getElementById('remainingSalary').textContent = formatRupee(grandSalary + labour - advance);
}

// inline edit -> update server
document.querySelectorAll('.inline-edit').forEach(inp=>{
  inp.addEventListener('change', async (e)=>{
    const tr = e.target.closest('tr');
    const id = tr.dataset.id;
    const cost = parseFloat(tr.querySelector('.cost').value) || 0;
    const bill = parseFloat(tr.querySelector('.bill').value) || 0;
    // update UI
    recalcTotals();
    // send
    try {
      await fetch('update_work.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({ id, cost, bill }) });
    } catch (err) { console.error(err); }
  });
});

// delete work
document.querySelectorAll('.delete-work').forEach(btn=>{
  btn.addEventListener('click', async (e)=>{
    e.preventDefault();
    const tr = btn.closest('tr');
    const id = tr.dataset.id;
    try {
      const res = await fetch('delete_work.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({ id }) });
      const json = await res.json();
      if (json.success || json.status === 'success') { tr.remove(); recalcTotals(); }
    } catch (err) { console.error(err); }
  });
});

// ----- ADVANCE CRUD via AJAX -----
async function loadAdvances(){
  const tbody = document.querySelector('#advTable tbody');
  tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted">Loading...</td></tr>';
  try {
    const res = await fetch('advance_actions.php?worker_id=' + <?= $worker_id ?>);
    const arr = await res.json();
    tbody.innerHTML = '';
    let total = 0;
    if (!arr.length) tbody.innerHTML = '<tr><td colspan="4" class="text-center">No advances</td></tr>';
    arr.forEach(a=>{
      total += parseFloat(a.amount) || 0;
      const tr = document.createElement('tr'); tr.dataset.id = a.id;
      tr.innerHTML = `<td>${a.date_advance}</td><td>${a.cash_gpay}</td><td class="text-end">₹${parseFloat(a.amount).toFixed(2)}</td>
        <td class="text-center">
          <button class="btn btn-sm btn-outline-primary adv-edit">Edit</button>
          <button class="btn btn-sm btn-outline-danger adv-del">Del</button>
        </td>`;
      tbody.appendChild(tr);
    });
    document.getElementById('advTotal').textContent = formatRupee(total);
    document.getElementById('sumAdvance').textContent = formatRupee(total);
    document.getElementById('advTotal').textContent = formatRupee(total);
    // attach buttons
    document.querySelectorAll('.adv-del').forEach(b=> b.onclick = async function(){
      const id = this.closest('tr').dataset.id;
      await fetch('advance_actions.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({ action:'delete', id }) });
      await loadAdvances();
    });
    document.querySelectorAll('.adv-edit').forEach(b=> b.onclick = function(){
      const tr = this.closest('tr');
      const id = tr.dataset.id;
      const date = tr.children[0].textContent;
      const type = tr.children[1].textContent;
      const amount = parseFloat(tr.children[2].textContent.replace(/[^0-9.-]/g,'')) || 0;
      document.getElementById('adv_date').value = date;
      document.getElementById('adv_type').value = type;
      document.getElementById('adv_amount').value = amount;
      const btn = document.getElementById('advAddBtn'); btn.dataset.editId = id; btn.textContent = 'Save';
    });
  } catch (err) { console.error(err); tbody.innerHTML = '<tr><td colspan="4" class="text-danger">Error</td></tr>'; }
}

// add/edit advance form
document.getElementById('advanceForm').addEventListener('submit', async (e)=>{
  e.preventDefault();
  const date = document.getElementById('adv_date').value;
  const type = document.getElementById('adv_type').value;
  const amount = parseFloat(document.getElementById('adv_amount').value) || 0;
  if (amount <= 0) return;
  const btn = document.getElementById('advAddBtn');
  const editId = btn.dataset.editId ? parseInt(btn.dataset.editId) : 0;
  if (editId) {
    await fetch('advance_actions.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({ action:'edit', id: editId, date, type, amount }) });
    delete btn.dataset.editId; btn.textContent = 'Add';
  } else {
    await fetch('advance_actions.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({ action:'add', worker_id: <?= $worker_id ?>, date, type, amount }) });
  }
  document.getElementById('adv_amount').value = '';
  await loadAdvances();
});

// initial load
loadAdvances();
recalcTotals();

// ----- Salary Summary preview & pay -----
document.getElementById('summaryPreview').addEventListener('click', async (e)=>{
  e.preventDefault();
  const from = document.getElementById('summaryFrom').value;
  const to = document.getElementById('summaryTo').value;
  if (!from || !to) {
    alert('Please select both From and To dates.');
    return;
  }

  try {
    // ✅ use correct file name: salary_payment.php
    const res = await fetch(`salary_payment.php?worker_id=<?= $worker_id ?>&from=${from}&to=${to}`);
    const json = await res.json();

    // update summary values
    document.getElementById('sumCompleted').textContent = formatRupee(json.completed_salary);
    document.getElementById('sumLabour').textContent = formatRupee(json.labour_total);
    document.getElementById('sumAdvance').textContent = formatRupee(json.advance_total);
    document.getElementById('sumFinal').textContent = formatRupee(json.final_amount);
  } catch (err) {
    console.error('Preview error:', err);
    alert('Error while fetching salary preview.');
  }
});

document.getElementById('summaryPay').addEventListener('click', async (e)=>{
  e.preventDefault();
  const from = document.getElementById('summaryFrom').value;
  const to = document.getElementById('summaryTo').value;
  if (!from || !to) {
    alert('Please select both From and To dates.');
    return;
  }

  try {
    const res = await fetch('salary_payment.php', {
      method: 'POST',
      headers: {'Content-Type':'application/json'},
      body: JSON.stringify({
        worker_id: <?= $worker_id ?>,
        from_date: from,
        to_date: to,
        note: ''
      })
    });

    const json = await res.json();
    if (json.status === 'success') {
      alert('Salary marked as paid successfully!');
      window.location.href = 'worker_detail.php?id=<?= $worker_id ?>';
    } else {
      console.error(json);
      alert('Error while paying salary.');
    }
  } catch (err) {
    console.error('Pay salary error:', err);
    alert('Something went wrong during payment.');
  }
});

</script>
</body>
</html>
