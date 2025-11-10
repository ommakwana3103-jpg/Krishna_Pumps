<?php
session_start();
if (!isset($_SESSION['admin'])) { header("Location: login.php"); exit(); }
require 'db_config.php';

$worker_id = isset($_GET['worker_id']) ? (int)$_GET['worker_id'] : 0;
if ($worker_id <= 0) { header("Location: add_work.php"); exit(); }

// Fetch worker info
$wRes = $conn->query("SELECT name FROM workers WHERE id=$worker_id");
if ($wRes->num_rows == 0) die("Worker not found.");
$worker = $wRes->fetch_assoc()['name'];

// Worker list
$workers = $conn->query("SELECT id, name FROM workers ORDER BY name")->fetch_all(MYSQLI_ASSOC);

// Entries
$result = $conn->query("SELECT * FROM labour_work WHERE worker_id=$worker_id ORDER BY work_date DESC, id DESC");
$entries = $result->fetch_all(MYSQLI_ASSOC);
$total = array_sum(array_column($entries, 'price'));
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Labour Work - <?= htmlspecialchars($worker) ?> | Krishna Pump</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  body{background:#f5f6fa;}
  .card{border:none;box-shadow:0 2px 6px rgba(0,0,0,0.1);border-radius:12px;}
  .table thead th{background:#194787;color:#fff;}
  .btn-sm{padding:2px 6px;font-size:0.8rem;}
  .filter-section{display:flex;gap:8px;align-items:center;margin-bottom:12px;flex-wrap:wrap;}
</style>
</head>
<body>
<?php include 'sidebar.php'; ?>

<div class="main" style="margin-left:250px;padding:20px;max-width:950px;">
  <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-3">
    <h4 class="m-0">👷 Labour Work — <span class="text-success"><?= htmlspecialchars($worker) ?></span></h4>
    <div class="d-flex gap-2">
      <select class="form-select form-select-sm" id="changeWorker" onchange="changeWorker(this.value)">
        <option value="">Change Worker...</option>
        <?php foreach($workers as $w): ?>
          <option value="<?= $w['id'] ?>" <?= $w['id']==$worker_id?'selected':'' ?>><?= htmlspecialchars($w['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <select class="form-select form-select-sm" id="changeCategory" onchange="changeCategory(this.value)">
        <option value="">Change Category...</option>
        <option value="labouring_add_work.php?worker_id=<?= $worker_id ?>" selected>Labouring</option>
        <option value="add_work.php?worker_id=<?= $worker_id ?>">Margin</option>
      </select>
    </div>
  </div>

  <!-- Add Form -->
  <div class="card mb-4">
    <div class="card-header bg-success text-white"><b>Add Labour Work</b></div>
    <div class="card-body">
      <form id="labourForm" class="row g-3">
        <input type="hidden" name="worker_id" value="<?= $worker_id ?>">
        <div class="col-md-3"><input type="date" name="work_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-md-6"><input type="text" name="description" class="form-control" placeholder="Description" required></div>
        <div class="col-md-3 d-flex">
          <input type="number" name="price" class="form-control me-2" step="0.01" placeholder="₹" required>
          <button class="btn btn-success px-3">Save</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Filter -->
  <div class="filter-section">
    <label class="mb-0">From</label>
    <input id="fromDate" type="date" class="form-control form-control-sm" style="max-width:160px">
    <label class="mb-0">To</label>
    <input id="toDate" type="date" class="form-control form-control-sm" style="max-width:160px">
    <button class="btn btn-primary btn-sm" onclick="applyFilter()">Apply</button>
    <button class="btn btn-outline-secondary btn-sm" onclick="resetFilter()">Reset</button>
  </div>

  <!-- Table -->
  <div class="card">
    <div class="card-header bg-success text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <b>🧾 Labour Work Entries</b>
      <b class="ms-3">Total: ₹<span id="totalPrice"><?= number_format($total,2) ?></span></b>
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-bordered align-middle mb-0" id="workTable">
          <thead>
            <tr><th>#</th><th>Date</th><th>Description</th><th class="text-end">Price (₹)</th><th class="text-center">Action</th></tr>
          </thead>
          <tbody id="workTableBody">
            <?php if ($entries): $i=1; foreach($entries as $e): ?>
              <tr data-id="<?= $e['id'] ?>">
                <td><?= $i++ ?></td>
                <td><?= date('Y-m-d', strtotime($e['work_date'])) ?></td>
                <td><?= htmlspecialchars($e['description']) ?></td>
                <td class="text-end"><?= number_format($e['price'],2) ?></td>
                <td class="text-center">
                  <button class="btn btn-sm btn-primary" onclick="editRow(this)">✏️</button>
                  <button class="btn btn-sm btn-danger" onclick="deleteRow(this)">🗑️</button>
                </td>
              </tr>
            <?php endforeach; else: ?>
              <tr><td colspan="5" class="text-center text-muted py-4">No entries yet.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
const form = document.getElementById('labourForm');
const tableBody = document.getElementById('workTableBody');
const totalPriceEl = document.getElementById('totalPrice');

// Add
form.addEventListener('submit', async(e)=>{
  e.preventDefault();
  const data = Object.fromEntries(new FormData(form).entries());
  const resp = await fetch('save_labour_work.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)});
  const res = await resp.json();
  if(res.status==='success'){
    const row = document.createElement('tr');
    row.dataset.id = res.id;
    row.innerHTML = `
      <td>${tableBody.rows.length+1}</td>
      <td>${data.work_date}</td>
      <td>${data.description}</td>
      <td class="text-end">${parseFloat(data.price).toFixed(2)}</td>
      <td class="text-center">
        <button class="btn btn-sm btn-primary" onclick="editRow(this)">✏️</button>
        <button class="btn btn-sm btn-danger" onclick="deleteRow(this)">🗑️</button>
      </td>`;
    tableBody.prepend(row);
    updateTotal();
    form.reset();
    form.work_date.value = new Date().toISOString().slice(0,10);
  }
});

// Edit
async function editRow(btn){
  const tr = btn.closest('tr');
  const id = tr.dataset.id;
  const date = tr.children[1].textContent;
  const desc = tr.children[2].textContent;
  const price = tr.children[3].textContent;

  tr.innerHTML = `
    <td>${tr.children[0].textContent}</td>
    <td><input type="date" value="${date}" class="form-control form-control-sm"></td>
    <td><input type="text" value="${desc}" class="form-control form-control-sm"></td>
    <td><input type="number" value="${price}" step="0.01" class="form-control form-control-sm text-end"></td>
    <td class="text-center">
      <button class="btn btn-sm btn-success" onclick="saveEdit(this, ${id})">💾</button>
      <button class="btn btn-sm btn-secondary" onclick="cancelEdit()">↩️</button>
    </td>`;
}

function cancelEdit(){ location.reload(); }

async function saveEdit(btn,id){
  const tr = btn.closest('tr');
  const inputs = tr.querySelectorAll('input');
  const [date,desc,price] = [inputs[0].value,inputs[1].value,inputs[2].value];
  const resp = await fetch('update_labour_work.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({id,date,desc,price})});
  const res = await resp.json();
  if(res.status==='success'){
    tr.innerHTML = `
      <td>${tr.children[0].textContent}</td>
      <td>${date}</td>
      <td>${desc}</td>
      <td class="text-end">${parseFloat(price).toFixed(2)}</td>
      <td class="text-center">
        <button class="btn btn-sm btn-primary" onclick="editRow(this)">✏️</button>
        <button class="btn btn-sm btn-danger" onclick="deleteRow(this)">🗑️</button>
      </td>`;
    updateTotal();
  }
}

// Delete
async function deleteRow(btn){
  const tr = btn.closest('tr');
  const id = tr.dataset.id;
  const resp = await fetch('delete_labour_work.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({id})});
  const res = await resp.json();
  if(res.status==='success'){ tr.remove(); updateTotal(); }
}

// ✅ Update total (only visible rows)
function updateTotal(){
  let sum=0;
  document.querySelectorAll('#workTableBody tr').forEach(tr=>{
    if(tr.style.display === 'none' || !tr.dataset.id) return;
    const val = parseFloat(tr.children[3]?.textContent||0);
    if(!isNaN(val)) sum+=val;
  });
  totalPriceEl.textContent = sum.toFixed(2);
}

// ✅ Perfect Filter Logic
function applyFilter(){
  const from = document.getElementById('fromDate').value;
  const to = document.getElementById('toDate').value;
  document.querySelectorAll('#workTableBody tr').forEach(tr=>{
    if(!tr.dataset.id) return;
    const d = tr.children[1].textContent;
    const show = (!from || d >= from) && (!to || d <= to);
    tr.style.display = show ? '' : 'none';
  });
  updateTotal();
}

// ✅ Reset Filter
function resetFilter(){
  document.getElementById('fromDate').value = '';
  document.getElementById('toDate').value = '';
  document.querySelectorAll('#workTableBody tr').forEach(tr=>{
    if(tr.dataset.id) tr.style.display = '';
  });
  updateTotal();
}

// Worker/category change
function changeWorker(id){ if(id) window.location.href=`labouring_add_work.php?worker_id=${id}`; }
function changeCategory(url){ if(url) window.location.href=url; }
</script>
</body>
</html>
