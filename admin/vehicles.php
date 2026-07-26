<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../includes/admin_auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/Csrf.php';

$pdo = getDbConnection();

// Fetch all vehicles
$search = trim($_GET['search'] ?? '');
$sql    = "SELECT * FROM vehicles WHERE 1=1";
$params = [];
if ($search) {
    $sql .= " AND (brand LIKE :s OR model LIKE :s OR reg_number LIKE :s OR location LIKE :s)";
    $params['s'] = '%' . $search . '%';
}
$sql .= " ORDER BY created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$vehicles = $stmt->fetchAll();

// Vehicles currently out on an active rental (can't be manually marked
// "available" by admin while they're actually out with a customer).
$currentlyRentedIds = [];
if (!empty($vehicles)) {
    $ids = array_column($vehicles, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $activeStmt = $pdo->prepare(
        "SELECT DISTINCT vehicle_id FROM rentals
         WHERE vehicle_id IN ($placeholders) AND status = 'confirmed'
           AND pickup_datetime <= NOW() AND return_datetime >= NOW()"
    );
    $activeStmt->execute($ids);
    $currentlyRentedIds = array_map('intval', $activeStmt->fetchAll(PDO::FETCH_COLUMN));
}

$typeIcon  = ['Car'=>'fa-car-side','Bike'=>'fa-motorcycle','Truck'=>'fa-truck','Bus'=>'fa-bus'];

// Surcharges that each vehicle class adds on top of base_rate
function getSurcharge(string $type): int {
    return match($type) {
        'Car'   => 500,   // insurance charge
        'Truck' => 1000,  // heavy-vehicle surcharge
        'Bus'   => 1500,  // permit + heavy-vehicle surcharge
        default => 0,     // Bike: no surcharge
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="<?= htmlspecialchars(Csrf::token()) ?>">
<title>Vehicles — Admin · Vehicle For You</title>
<link rel="icon" type="image/x-icon" href="../assets/images/favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="../assets/images/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="../assets/images/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="../assets/images/apple-touch-icon.png">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>
<div class="admin-layout">

  <?php include __DIR__ . '/partials/sidebar.php'; ?>

  <div class="admin-main">
    <div class="admin-topbar">
      <div style="display:flex;align-items:center;gap:14px;">
        <button class="admin-topbar__hamburger" id="sidebarToggle"><i class="fa-solid fa-bars"></i></button>
        <h1>Vehicles</h1>
      </div>
      <div class="admin-topbar__actions">
        <!-- Search -->
        <form method="get" style="display:flex;gap:8px;">
          <div class="search-input-wrap">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" name="search" class="search-input" placeholder="Search vehicles…"
              value="<?= htmlspecialchars($search) ?>" autocomplete="off">
          </div>
          <button type="submit" class="btn btn--ghost btn--sm"><i class="fa-solid fa-search"></i></button>
        </form>
        <button class="btn btn--primary" id="addVehicleBtn">
          <i class="fa-solid fa-plus"></i> Add Vehicle
        </button>
      </div>
    </div>

    <div class="admin-content">
      <div class="panel">
        <div class="panel__header">
          <span class="panel__title">All Vehicles (<?= count($vehicles) ?>)</span>
          <?php if ($search): ?>
          <a href="vehicles.php" class="btn btn--ghost btn--sm">
            <i class="fa-solid fa-xmark"></i> Clear search
          </a>
          <?php endif; ?>
        </div>
        <div class="panel__body">
          <table class="admin-table">
            <thead>
              <tr>
                <th>Image</th>
                <th>Vehicle</th>
                <th>Reg #</th>
                <th>Type</th>
                <th>Tier</th>
                <th>Location</th>
                <th>Rate/Day <small style="font-weight:400;opacity:.6;">(user price)</small></th>
                <th>Available</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody id="vehiclesTbody">
              <?php if (empty($vehicles)): ?>
              <tr class="empty-row"><td colspan="9"><i class="fa-solid fa-inbox"></i> No vehicles found</td></tr>
              <?php else: foreach ($vehicles as $v): ?>
              <tr id="vrow-<?= $v['id'] ?>">
                <td>
                  <?php if ($v['image_path'] && file_exists(__DIR__.'/../'.$v['image_path'])): ?>
                    <img class="vehicle-thumb" src="../<?= htmlspecialchars($v['image_path']) ?>" alt="">
                  <?php else: ?>
                    <div class="vehicle-thumb" style="font-size:22px;background:rgba(255,255,255,0.05);border-radius:6px;width:48px;height:36px;display:flex;align-items:center;justify-content:center;">
                      <i class="fa-solid <?= $typeIcon[$v['vehicle_type']] ?? 'fa-car' ?>"></i>
                    </div>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="fw-bold"><?= htmlspecialchars($v['brand'].' '.$v['model']) ?></div>
                  <?php if ($v['description']): ?>
                  <div class="text-muted" style="font-size:12px;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                    <?= htmlspecialchars($v['description']) ?>
                  </div>
                  <?php endif; ?>
                </td>
                <td class="text-muted"><?= htmlspecialchars($v['reg_number']) ?></td>
                <td><span class="badge badge--<?= strtolower($v['vehicle_type']) ?>">
                  <i class="fa-solid <?= $typeIcon[$v['vehicle_type']] ?>"></i> <?= $v['vehicle_type'] ?>
                </span></td>
                <td><span class="badge badge--<?= strtolower($v['tier']) ?>"><?= $v['tier'] ?></span></td>
                <td class="text-muted" style="font-size:13px;"><?= htmlspecialchars($v['location']) ?></td>
                <?php
                  $surcharge  = getSurcharge($v['vehicle_type']);
                  $userRate   = (float)$v['base_rate'] + $surcharge;
                ?>
                <td class="fw-bold">
                  ₹<?= number_format($userRate, 0) ?>
                  <?php if ($surcharge > 0): ?>
                    <div style="font-size:11px;font-weight:400;color:var(--a-muted);margin-top:2px;">
                      Base ₹<?= number_format($v['base_rate'], 0) ?> + ₹<?= number_format($surcharge, 0) ?> surcharge
                    </div>
                  <?php endif; ?>
                </td>
                <td>
                  <?php $isCurrentlyRented = in_array((int) $v['id'], $currentlyRentedIds, true); ?>
                  <?php if ($isCurrentlyRented): ?>
                    <label class="toggle-switch" title="Currently rented out — can't be marked available until returned">
                      <input type="checkbox" class="avail-toggle" data-id="<?= $v['id'] ?>" checked disabled>
                      <span class="toggle-slider"></span>
                    </label>
                    <div style="font-size:10.5px;color:var(--a-danger);font-weight:700;margin-top:4px;white-space:nowrap;">
                      <i class="fa-solid fa-car"></i> Out with customer
                    </div>
                  <?php else: ?>
                    <label class="toggle-switch">
                      <input type="checkbox" class="avail-toggle" data-id="<?= $v['id'] ?>"
                        <?= $v['is_available'] ? 'checked' : '' ?>>
                      <span class="toggle-slider"></span>
                    </label>
                  <?php endif; ?>
                </td>
                <td>
                  <button class="btn btn--ghost btn--sm edit-btn"
                    data-id="<?= $v['id'] ?>"
                    data-brand="<?= htmlspecialchars($v['brand']) ?>"
                    data-model="<?= htmlspecialchars($v['model']) ?>"
                    data-reg="<?= htmlspecialchars($v['reg_number']) ?>"
                    data-rate="<?= $v['base_rate'] ?>"
                    data-type="<?= $v['vehicle_type'] ?>"
                    data-tier="<?= $v['tier'] ?>"
                    data-location="<?= htmlspecialchars($v['location']) ?>"
                    data-desc="<?= htmlspecialchars($v['description'] ?? '') ?>"
                    data-avail="<?= $v['is_available'] ?>"
                    title="Edit">
                    <i class="fa-solid fa-pen"></i>
                  </button>
                  <button class="btn btn--danger btn--sm delete-btn" data-id="<?= $v['id'] ?>"
                    data-name="<?= htmlspecialchars($v['brand'].' '.$v['model']) ?>"
                    style="margin-top:10px;" title="Delete">
                    <i class="fa-solid fa-trash"></i>
                  </button>
                </td>
              </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- ADD / EDIT MODAL -->
<div class="a-modal-overlay" id="vehicleModal">
  <div class="a-modal">
    <div class="a-modal__header">
      <span class="a-modal__title" id="modalHeading">Add Vehicle</span>
      <button class="btn btn--ghost btn--icon" id="closeVehicleModal">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>
    <form id="vehicleForm" enctype="multipart/form-data">
      <input type="hidden" name="action" id="formAction" value="add">
      <input type="hidden" name="id" id="formId" value="">
      <div class="a-modal__body">
        <div class="form-grid">
          <div class="form-group">
            <label for="f_brand">Brand *</label>
            <input type="text" id="f_brand" name="brand" class="form-control" placeholder="Toyota" required>
          </div>
          <div class="form-group">
            <label for="f_model">Model *</label>
            <input type="text" id="f_model" name="model" class="form-control" placeholder="Corolla" required>
          </div>
          <div class="form-group">
            <label for="f_reg">Registration # *</label>
            <input type="text" id="f_reg" name="reg_number" class="form-control" placeholder="RJ14-AB-1234" required>
          </div>
          <div class="form-group">
            <label for="f_rate">Base Rate (₹/day) * <small style="opacity:.65;font-weight:400;">— surcharge added by type</small></label>
            <input type="number" id="f_rate" name="base_rate" class="form-control" placeholder="1500" min="1" required>
            <div id="ratePreview" style="margin-top:6px;font-size:12px;color:var(--a-accent);display:none;">
              💰 User will see: <strong id="ratePreviewVal"></strong>/day
            </div>
          </div>
          <div class="form-group">
            <label for="f_type">Vehicle Type *</label>
            <select id="f_type" name="vehicle_type" class="form-control" required>
              <option value="">Select type</option>
              <option value="Car">🚗 Car</option>
              <option value="Bike">🏍️ Bike</option>
              <option value="Truck">🚚 Truck</option>
              <option value="Bus">🚌 Bus</option>
            </select>
          </div>
          <div class="form-group">
            <label for="f_tier">Tier *</label>
            <select id="f_tier" name="tier" class="form-control" required>
              <option value="Silver">🥈 Silver</option>
              <option value="Gold">🥇 Gold</option>
              <option value="Premium">👑 Premium</option>
            </select>
          </div>
          <div class="form-group span-2">
            <label for="f_location">Location *</label>
            <input type="text" id="f_location" name="location" class="form-control" placeholder="Jaipur, Rajasthan" required>
          </div>
          <div class="form-group span-2">
            <label for="f_desc">Description</label>
            <textarea id="f_desc" name="description" class="form-control" placeholder="Short description of the vehicle…"></textarea>
          </div>
          <div class="form-group span-2">
            <label>Vehicle Image (Cover Photo)</label>
            <div class="upload-area" id="uploadArea">
              <input type="file" name="image" id="f_image" accept="image/*">
              <i class="fa-solid fa-cloud-arrow-up"></i>
              <p><span>Click to upload</span> or drag & drop</p>
              <p style="font-size:12px;margin-top:4px;">PNG, JPG, WebP · Max 5MB</p>
              <div class="upload-preview" id="uploadPreview">
                <img id="previewImg" src="" alt="Preview">
              </div>
            </div>
          </div>
          <div class="form-group span-2">
            <label for="f_gallery">Additional Gallery Photos (optional, up to 6)</label>
            <input type="file" name="gallery_images[]" id="f_gallery" accept="image/*" multiple class="form-control">
            <div id="galleryPreview" style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap;"></div>
            <div id="existingGallery" style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap;"></div>
          </div>
          <div class="form-group span-2">
            <label class="form-check">
              <input type="checkbox" name="is_available" id="f_avail" checked>
              Mark as Available
            </label>
          </div>
        </div>
        <div class="admin-error" id="vehicleError"></div>
      </div>
      <div class="a-modal__footer">
        <button type="button" class="btn btn--ghost" id="cancelVehicleModal">Cancel</button>
        <button type="submit" class="btn btn--primary" id="saveVehicleBtn">
          <i class="fa-solid fa-floppy-disk"></i> Save Vehicle
        </button>
      </div>
    </form>
  </div>
</div>

<!-- DELETE CONFIRM MODAL -->
<div class="a-modal-overlay" id="deleteModal">
  <div class="a-modal" style="max-width:420px;">
    <div class="a-modal__header">
      <span class="a-modal__title" style="color:var(--a-danger);">
        <i class="fa-solid fa-triangle-exclamation"></i> Delete Vehicle
      </span>
      <button class="btn btn--ghost btn--icon" id="closeDeleteModal"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="a-modal__body">
      <p>Are you sure you want to delete <strong id="deleteVehicleName"></strong>?
      This will also remove its image and cannot be undone.</p>
    </div>
    <div class="a-modal__footer">
      <button class="btn btn--ghost" id="cancelDelete">Cancel</button>
      <button class="btn btn--danger" id="confirmDelete">
        <i class="fa-solid fa-trash"></i> Delete
      </button>
    </div>
  </div>
</div>

<div class="a-toast" id="aToast"></div>

<script src="../assets/js/admin.js"></script>
<script>
(function () {
  // ---- Sidebar toggle ----
  document.getElementById('sidebarToggle')?.addEventListener('click', () => {
    document.getElementById('adminSidebar').classList.toggle('is-open');
  });

  // ---- Toast ----
  const toast = document.getElementById('aToast');
  function showToast(msg, type = '') {
    toast.textContent = msg;
    toast.className = 'a-toast is-visible' + (type ? ' a-toast--' + type : '');
    clearTimeout(toast._t);
    toast._t = setTimeout(() => toast.className = 'a-toast', 3200);
  }

  // ---- Modals ----
  const vehicleModal = document.getElementById('vehicleModal');
  const deleteModal  = document.getElementById('deleteModal');
  const form         = document.getElementById('vehicleForm');
  const errorDiv     = document.getElementById('vehicleError');
  let deleteId = null;

  function openVehicleModal() { vehicleModal.classList.add('is-open'); }
  function closeVehicleModal(){ vehicleModal.classList.remove('is-open'); form.reset(); document.getElementById('uploadPreview').style.display='none'; errorDiv.classList.remove('is-visible'); }
  function openDeleteModal()  { deleteModal.classList.add('is-open'); }
  function closeDeleteModal() { deleteModal.classList.remove('is-open'); }

  // ---- Live rate preview ----
  const surchargeMap = { Car: 500, Truck: 1000, Bus: 1500, Bike: 0 };
  function updateRatePreview() {
    const rate = parseFloat(document.getElementById('f_rate').value) || 0;
    const type = document.getElementById('f_type').value;
    const preview = document.getElementById('ratePreview');
    const previewVal = document.getElementById('ratePreviewVal');
    if (rate > 0 && type) {
      const surcharge = surchargeMap[type] || 0;
      previewVal.textContent = '₹' + (rate + surcharge).toLocaleString('en-IN') + (surcharge > 0 ? ' (base ₹' + rate.toLocaleString('en-IN') + ' + ₹' + surcharge + ' surcharge)' : '');
      preview.style.display = 'block';
    } else {
      preview.style.display = 'none';
    }
  }
  document.getElementById('f_rate')?.addEventListener('input', updateRatePreview);
  document.getElementById('f_type')?.addEventListener('change', updateRatePreview);

  document.getElementById('addVehicleBtn')?.addEventListener('click', () => {
    document.getElementById('modalHeading').textContent = 'Add Vehicle';
    document.getElementById('formAction').value = 'add';
    document.getElementById('formId').value = '';
    form.reset();
    document.getElementById('uploadPreview').style.display = 'none';
    openVehicleModal();
  });

  document.querySelectorAll('.edit-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      document.getElementById('modalHeading').textContent = 'Edit Vehicle';
      document.getElementById('formAction').value = 'edit';
      document.getElementById('formId').value    = btn.dataset.id;
      document.getElementById('f_brand').value   = btn.dataset.brand;
      document.getElementById('f_model').value   = btn.dataset.model;
      document.getElementById('f_reg').value     = btn.dataset.reg;
      document.getElementById('f_rate').value    = btn.dataset.rate;
      document.getElementById('f_type').value    = btn.dataset.type;
      document.getElementById('f_tier').value    = btn.dataset.tier;
      document.getElementById('f_location').value= btn.dataset.location;
      document.getElementById('f_desc').value    = btn.dataset.desc;
      document.getElementById('f_avail').checked = btn.dataset.avail === '1';
      updateRatePreview();
      openVehicleModal();
    });
  });

  document.querySelectorAll('.delete-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      deleteId = btn.dataset.id;
      document.getElementById('deleteVehicleName').textContent = btn.dataset.name;
      openDeleteModal();
    });
  });

  document.getElementById('closeVehicleModal')?.addEventListener('click', closeVehicleModal);
  document.getElementById('cancelVehicleModal')?.addEventListener('click', closeVehicleModal);
  document.getElementById('closeDeleteModal')?.addEventListener('click', closeDeleteModal);
  document.getElementById('cancelDelete')?.addEventListener('click', closeDeleteModal);

  // Image preview
  document.getElementById('f_image')?.addEventListener('change', (e) => {
    const file = e.target.files[0];
    if (!file) return;
    const prev = document.getElementById('uploadPreview');
    const img  = document.getElementById('previewImg');
    img.src = URL.createObjectURL(file);
    prev.style.display = 'block';
  });

  // Gallery preview
  document.getElementById('f_gallery')?.addEventListener('change', (e) => {
    const wrap = document.getElementById('galleryPreview');
    if (!wrap) return;
    wrap.innerHTML = '';
    Array.from(e.target.files).slice(0, 6).forEach(file => {
      const img = document.createElement('img');
      img.src = URL.createObjectURL(file);
      img.style.cssText = 'width:56px;height:56px;object-fit:cover;border-radius:8px;border:1px solid var(--a-border);';
      wrap.appendChild(img);
    });
  });

  // Drag styling
  const ua = document.getElementById('uploadArea');
  ua?.addEventListener('dragover', e => { e.preventDefault(); ua.classList.add('is-drag'); });
  ua?.addEventListener('dragleave', () => ua.classList.remove('is-drag'));
  ua?.addEventListener('drop', () => ua.classList.remove('is-drag'));

  // ---- Form submit ----
  form?.addEventListener('submit', async (e) => {
    e.preventDefault();
    errorDiv.classList.remove('is-visible');
    const saveBtn = document.getElementById('saveVehicleBtn');
    saveBtn.disabled = true;
    saveBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving…';

    const fd = new FormData(form);
    fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content);
    try {
      const res  = await fetch('../ajax/admin_vehicle.php', { method: 'POST', body: fd });
      const data = await res.json();
      if (data.error) {
        errorDiv.textContent = data.error;
        errorDiv.classList.add('is-visible');
      } else {
        showToast('Vehicle saved successfully!', 'success');
        setTimeout(() => location.reload(), 800);
      }
    } catch {
      errorDiv.textContent = 'Network error. Please try again.';
      errorDiv.classList.add('is-visible');
    }
    saveBtn.disabled = false;
    saveBtn.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Save Vehicle';
  });

  // ---- Delete confirm ----
  document.getElementById('confirmDelete')?.addEventListener('click', async () => {
    if (!deleteId) return;
    const btn = document.getElementById('confirmDelete');
    btn.disabled = true;
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', deleteId);
    fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content);
    const res  = await fetch('../ajax/admin_vehicle.php', { method: 'POST', body: fd });
    const data = await res.json();
    if (data.success) {
      document.getElementById('vrow-' + deleteId)?.remove();
      showToast('Vehicle deleted.', 'success');
      closeDeleteModal();
    } else {
      showToast('Delete failed: ' + (data.error||'Unknown error'), 'error');
    }
    btn.disabled = false;
  });

  // ---- Availability toggle ----
  document.querySelectorAll('.avail-toggle').forEach(toggle => {
    toggle.addEventListener('change', async () => {
      const fd = new FormData();
      fd.append('action', 'toggle');
      fd.append('id', toggle.dataset.id);
      fd.append('value', toggle.checked ? '1' : '0');
      fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content);
      const res  = await fetch('../ajax/admin_vehicle.php', { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        showToast('Availability updated.', 'success');
      }
    });
  });
})();
</script>
</body>
</html>
