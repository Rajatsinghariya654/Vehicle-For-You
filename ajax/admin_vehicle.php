<?php
/**
 * ajax/admin_vehicle.php
 * Admin AJAX: add / edit / delete vehicles (with image upload)
 */

if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/admin_auth_check.php';
require_once __DIR__ . '/../includes/Csrf.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') Csrf::verify();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$pdo    = getDbConnection();

// ---- DELETE ----
if ($action === 'delete') {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$id) { echo json_encode(['error' => 'Invalid ID']); exit; }

    // Remove cover image if exists
    $stmt = $pdo->prepare("SELECT image_path FROM vehicles WHERE id=:id");
    $stmt->execute(['id' => $id]);
    $row  = $stmt->fetch();
    if ($row && $row['image_path'] && file_exists(__DIR__ . '/../' . $row['image_path'])) {
        unlink(__DIR__ . '/../' . $row['image_path']);
    }

    // Remove gallery image files too (DB rows cascade automatically)
    $galleryStmt = $pdo->prepare("SELECT image_path FROM vehicle_images WHERE vehicle_id=:id");
    $galleryStmt->execute(['id' => $id]);
    foreach ($galleryStmt->fetchAll() as $img) {
        if (!empty($img['image_path']) && file_exists(__DIR__ . '/../' . $img['image_path'])) {
            unlink(__DIR__ . '/../' . $img['image_path']);
        }
    }

    $pdo->prepare("DELETE FROM vehicles WHERE id=:id")->execute(['id' => $id]);
    echo json_encode(['success' => true]);
    exit;
}

// ---- GET GALLERY (for populating the edit modal) ----
if ($action === 'get_gallery') {
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$id) { echo json_encode(['error' => 'Invalid ID']); exit; }
    $stmt = $pdo->prepare("SELECT id, image_path FROM vehicle_images WHERE vehicle_id=:id ORDER BY sort_order ASC");
    $stmt->execute(['id' => $id]);
    echo json_encode(['success' => true, 'images' => $stmt->fetchAll()]);
    exit;
}

// ---- DELETE ONE GALLERY IMAGE ----
if ($action === 'delete_gallery_image') {
    $imgId = filter_input(INPUT_POST, 'image_id', FILTER_VALIDATE_INT);
    if (!$imgId) { echo json_encode(['error' => 'Invalid ID']); exit; }
    $stmt = $pdo->prepare("SELECT image_path FROM vehicle_images WHERE id=:id");
    $stmt->execute(['id' => $imgId]);
    $img = $stmt->fetch();
    if ($img && file_exists(__DIR__ . '/../' . $img['image_path'])) {
        unlink(__DIR__ . '/../' . $img['image_path']);
    }
    $pdo->prepare("DELETE FROM vehicle_images WHERE id=:id")->execute(['id' => $imgId]);
    echo json_encode(['success' => true]);
    exit;
}

// ---- TOGGLE AVAILABILITY ----
if ($action === 'toggle') {
    $id  = filter_input(INPUT_POST, 'id',    FILTER_VALIDATE_INT);
    $val = filter_input(INPUT_POST, 'value', FILTER_VALIDATE_INT);
    if (!$id) { echo json_encode(['error' => 'Invalid ID']); exit; }

    if ($val) {
        // Trying to mark AVAILABLE — refuse if it's currently out with a customer.
        $activeStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM rentals
             WHERE vehicle_id = :id AND status = 'confirmed'
               AND pickup_datetime <= NOW() AND return_datetime >= NOW()"
        );
        $activeStmt->execute(['id' => $id]);
        if ((int) $activeStmt->fetchColumn() > 0) {
            echo json_encode(['error' => 'This vehicle is currently out with a customer and cannot be marked available until it is returned.']);
            exit;
        }
    }

    $pdo->prepare("UPDATE vehicles SET is_available=:v WHERE id=:id")->execute(['v' => $val, 'id' => $id]);
    echo json_encode(['success' => true]);
    exit;
}

// ---- HELPER: handle image upload ----
function handleImageUpload(?array $file, ?string $existingPath = null, string $brand = '', string $model = ''): ?string
{
    if (!$file || $file['error'] !== UPLOAD_ERR_OK) return $existingPath;
    if ($file['size'] > 5 * 1024 * 1024) return $existingPath; // 5 MB max
    if (!is_uploaded_file($file['tmp_name'])) return $existingPath;

    // Never trust $file['type'] — it's supplied by the browser and trivially
    // spoofable. Instead, inspect the file's actual bytes.
    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $realMime = $finfo ? finfo_file($finfo, $file['tmp_name']) : false;
    if ($finfo) finfo_close($finfo);

    if (!$realMime || !isset($allowedMimes[$realMime])) {
        return $existingPath;
    }

    // Also confirm PHP's image parser can genuinely decode it as an image
    // (blocks disguised/polyglot files that pass the MIME sniff above).
    $imageInfo = @getimagesize($file['tmp_name']);
    if ($imageInfo === false) {
        return $existingPath;
    }

    $ext = $allowedMimes[$realMime];

    // Build filename like "mahindraThar" from brand + model
    $clean = function (string $s): string {
        $s = preg_replace('/[^a-zA-Z0-9]+/', ' ', $s);
        $words = array_filter(explode(' ', trim($s)));
        return implode('', array_map('ucfirst', array_map('strtolower', $words)));
    };
    $base = lcfirst($clean($brand) . $clean($model));
    if ($base === '') $base = 'vehicle';

    $uploadDir = __DIR__ . '/../assets/uploads/vehicles/';
    $name = $base . '.' . $ext;
    $i = 2;
    while (file_exists($uploadDir . $name)) {
        $name = $base . '-' . $i . '.' . $ext;
        $i++;
    }
    $dest = $uploadDir . $name;

    if (move_uploaded_file($file['tmp_name'], $dest)) {
        chmod($dest, 0644); // never leave uploaded files executable
        if ($existingPath && file_exists(__DIR__ . '/../' . $existingPath)) {
            unlink(__DIR__ . '/../' . $existingPath);
        }
        return 'assets/uploads/vehicles/' . $name;
    }
    return $existingPath;
}

// ---- ADD ----
/**
 * Handles the multi-file gallery_images[] upload, validating each file the
 * same way as the cover image (real content-type sniffing, not client-supplied).
 * Appends new rows to vehicle_images; existing gallery photos are untouched.
 */
function handleGalleryUpload(PDO $pdo, int $vehicleId, ?array $files): void
{
    if (!$files || empty($files['name'][0])) {
        return;
    }

    $allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $uploadDir = __DIR__ . '/../assets/uploads/vehicles/';
    $maxFiles = 6;

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM vehicle_images WHERE vehicle_id = :vid");
    $countStmt->execute(['vid' => $vehicleId]);
    $existingCount = (int) $countStmt->fetchColumn();

    $fileCount = count($files['name']);
    for ($i = 0; $i < $fileCount && ($existingCount + $i) < $maxFiles; $i++) {
        if ($files['error'][$i] !== UPLOAD_ERR_OK) continue;
        if ($files['size'][$i] > 5 * 1024 * 1024) continue;
        if (!is_uploaded_file($files['tmp_name'][$i])) continue;

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $realMime = $finfo ? finfo_file($finfo, $files['tmp_name'][$i]) : false;
        if ($finfo) finfo_close($finfo);
        if (!$realMime || !isset($allowedMimes[$realMime])) continue;
        if (@getimagesize($files['tmp_name'][$i]) === false) continue;

        $ext = $allowedMimes[$realMime];
        $name = 'vehicle' . $vehicleId . '-gallery-' . uniqid() . '.' . $ext;
        $dest = $uploadDir . $name;

        if (move_uploaded_file($files['tmp_name'][$i], $dest)) {
            chmod($dest, 0644);
            $ins = $pdo->prepare(
                "INSERT INTO vehicle_images (vehicle_id, image_path, sort_order) VALUES (:vid, :path, :sort)"
            );
            $ins->execute([
                'vid'  => $vehicleId,
                'path' => 'assets/uploads/vehicles/' . $name,
                'sort' => $existingCount + $i,
            ]);
        }
    }
}

if ($action === 'add') {
    $brand   = trim($_POST['brand']        ?? '');
    $model   = trim($_POST['model']        ?? '');
    $reg     = trim($_POST['reg_number']   ?? '');
    $rate    = floatval($_POST['base_rate']?? 0);
    $type    = $_POST['vehicle_type']      ?? '';
    $tier    = $_POST['tier']              ?? 'Silver';
    $loc     = trim($_POST['location']     ?? '');
    $desc    = trim($_POST['description']  ?? '');
    $avail   = isset($_POST['is_available']) ? 1 : 0;

    $validTypes = ['Car','Bike','Truck','Bus'];
    $validTiers = ['Silver','Gold','Premium'];
    if (!$brand || !$model || !$reg || $rate <= 0 || !in_array($type,$validTypes) || !in_array($tier,$validTiers)) {
        echo json_encode(['error' => 'All required fields must be filled correctly.']); exit;
    }

    // Check duplicate reg number
    $chk = $pdo->prepare("SELECT id FROM vehicles WHERE reg_number=:reg");
    $chk->execute(['reg' => $reg]);
    if ($chk->fetch()) { echo json_encode(['error' => 'Registration number already exists.']); exit; }

    $imagePath = handleImageUpload($_FILES['image'] ?? null, null, $brand, $model);

    $stmt = $pdo->prepare(
        "INSERT INTO vehicles (brand, model, reg_number, base_rate, vehicle_type, tier, location, description, image_path, is_available)
         VALUES (:brand,:model,:reg,:rate,:type,:tier,:loc,:desc,:img,:avail)"
    );
    $stmt->execute([
        'brand' => $brand, 'model' => $model, 'reg' => $reg,
        'rate'  => $rate,  'type'  => $type,  'tier' => $tier,
        'loc'   => $loc,   'desc'  => $desc,  'img'  => $imagePath,
        'avail' => $avail,
    ]);
    $newId = $pdo->lastInsertId();
    handleGalleryUpload($pdo, (int) $newId, $_FILES['gallery_images'] ?? null);
    echo json_encode(['success' => true, 'id' => $newId]);
    exit;
}

// ---- EDIT ----
if ($action === 'edit') {
    $id    = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $brand = trim($_POST['brand']       ?? '');
    $model = trim($_POST['model']       ?? '');
    $reg   = trim($_POST['reg_number']  ?? '');
    $rate  = floatval($_POST['base_rate']?? 0);
    $type  = $_POST['vehicle_type']     ?? '';
    $tier  = $_POST['tier']             ?? 'Silver';
    $loc   = trim($_POST['location']    ?? '');
    $desc  = trim($_POST['description'] ?? '');
    $avail = isset($_POST['is_available']) ? 1 : 0;

    if (!$id || !$brand || !$model || !$reg || $rate <= 0) {
        echo json_encode(['error' => 'All required fields must be filled.']); exit;
    }

    // Get existing image
    $existing = $pdo->prepare("SELECT image_path FROM vehicles WHERE id=:id");
    $existing->execute(['id' => $id]);
    $old = $existing->fetch();

    $imagePath = handleImageUpload($_FILES['image'] ?? null, $old['image_path'] ?? null, $brand, $model);

    $stmt = $pdo->prepare(
        "UPDATE vehicles SET brand=:brand, model=:model, reg_number=:reg, base_rate=:rate,
         vehicle_type=:type, tier=:tier, location=:loc, description=:desc,
         image_path=:img, is_available=:avail WHERE id=:id"
    );
    $stmt->execute([
        'brand'=>$brand,'model'=>$model,'reg'=>$reg,'rate'=>$rate,
        'type'=>$type,'tier'=>$tier,'loc'=>$loc,'desc'=>$desc,
        'img'=>$imagePath,'avail'=>$avail,'id'=>$id
    ]);
    handleGalleryUpload($pdo, $id, $_FILES['gallery_images'] ?? null);
    echo json_encode(['success' => true]);
    exit;
}

echo json_encode(['error' => 'Unknown action.']);
