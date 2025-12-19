<?php
// payment-system-demo.php
// DEMO: Smart Manual Payment Verification System (All-in-one for demo)
// Requirements: PHP 7+, MySQL, file_uploads enabled
// NOTE: For real use, split logic into separate files and secure uploads/DB

// --- CONFIG ---
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'demo_payments';
$recipient_whatsapp = '923308273801'; // Recipient WhatsApp number (03308273801)
$admin_whatsapp = '923032787940'; // Sender/Admin WhatsApp number (03032787940)
$textmebot_apikey = 'rqps5eEE7FDv'; // TextMeBot API key
$base_url = (isset($_SERVER['HTTPS']) ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']);

// --- DB INIT (auto create table if not exists) ---
// Pehle database create karo (agar nahi hai)
$conn = new mysqli($db_host, $db_user, $db_pass);
if ($conn->connect_error) die('DB Error: ' . $conn->connect_error);
$conn->query("CREATE DATABASE IF NOT EXISTS $db_name");
$conn->close();

// Ab database ke sath dobara connect karo
$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($conn->connect_error) die('DB Error: ' . $conn->connect_error);

// Ab table create karo
$conn->query("CREATE TABLE IF NOT EXISTS payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  unique_id VARCHAR(16) NOT NULL,
  name VARCHAR(100),
  phone VARCHAR(30),
  email VARCHAR(100),
  method VARCHAR(30),
  image VARCHAR(255),
  status VARCHAR(20) DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// --- Helper: Generate Unique ID ---
function generateUniqueId() {
    return 'SU' . rand(1000,9999) . strtoupper(substr(md5(uniqid()),0,2));
}

// --- TextMeBot WhatsApp Function (Text + Image) ---
function send_textmebot_with_image(
    $message = "Test",
    $image_url = "",
    $phone = null,
    $apikey = null
) {
    global $textmebot_apikey, $admin_whatsapp;
    if ($apikey === null || $apikey === '') {
        $apikey = $textmebot_apikey;
    }
    if ($phone === null || $phone === '') {
        $phone = "+" . $admin_whatsapp;
    }
    $url = 'https://api.textmebot.com/send.php?recipient=' . urlencode($phone) .
           '&text=' . urlencode($message) .
           '&apikey=' . $apikey;
    if ($image_url) {
        $url .= '&file=' . urlencode($image_url);
    }
    if($ch = curl_init($url)) {
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
        $html = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        // Debug: API response formatted
        if (php_sapi_name() !== 'cli') {
            echo '<div style="background:#f8f9fa;border:1.5px solid #ddd;padding:16px;margin:16px 0 24px 0;border-radius:8px;font-family:monospace;font-size:1em;max-width:600px;">';
            if (preg_match('/Recipient\'s Phone number: (.+)/', $html, $m1)) echo 'Recipient\'s Phone number: <b>' . htmlspecialchars($m1[1]) . '</b><br>';
            if (preg_match('/Sender\'s phone number: (.+)/', $html, $m2)) echo 'Sender\'s phone number: <b>' . htmlspecialchars($m2[1]) . '</b><br>';
            if (preg_match('/Result: (.+)/', $html, $m3)) echo 'Result: <b>' . htmlspecialchars($m3[1]) . '</b><br>';
            echo 'Status: <b>' . $status . '</b>';
            echo '</div>';
        }
        curl_close($ch);
        return (int) $status;
    } else {
        return false;
    }
}

// --- Test WhatsApp Message (sirf test ke liye, baad mein hata dein) ---
// send_textmebot("Yeh test message hai TextMeBot se");

// --- Handle Form Submission ---
$upload_success = false;
$error = '';
$unique_id = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['paynow'])) {
    $name = trim($_POST['name']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    $method = trim($_POST['method']);
    $unique_id = trim($_POST['unique_id']);
    $img_path = '';
    if (isset($_FILES['receipt']) && $_FILES['receipt']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['receipt']['name'], PATHINFO_EXTENSION));
        $img_path = 'uploads/' . $unique_id . '.' . $ext;
        if (!is_dir('uploads')) mkdir('uploads');
        move_uploaded_file($_FILES['receipt']['tmp_name'], $img_path);
        // --- Public image URL for WhatsApp ---
        $public_img_url = 'https://yourdomain.com/' . $img_path;
    } else {
        $error = 'Receipt image required.';
    }
    if (!$error) {
        $stmt = $conn->prepare("INSERT INTO payments (unique_id, name, phone, email, method, image) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('ssssss', $unique_id, $name, $phone, $email, $method, $img_path);
        $stmt->execute();
        $stmt->close();
        $upload_success = true;
        // --- WhatsApp Notification (Neat Format) ---
        $approve_link = "$base_url/payment-system-demo.php?verify=$unique_id&status=approved";
        $reject_link = "$base_url/payment-system-demo.php?verify=$unique_id&status=rejected";
        $msg = "🧾 New Payment Request\n" .
               "Name: $name\n" .
               "Phone: $phone\n" .
               "Method: $method\n" .
               "Payment ID: $unique_id\n" .
               "Receipt: $public_img_url\n\n" .
               "✅ [Approve Payment] $approve_link\n" .
               "🔴 [Reject Payment] $reject_link";
        send_textmebot_with_image($msg, '', '+923308273801');
        header('Location: ?check=' . $unique_id);
        exit;
    }
}

// --- Handle Admin Verification (Approve/Reject) ---
if (isset($_GET['verify']) && isset($_GET['status'])) {
    $uid = preg_replace('/[^A-Z0-9]/i','', $_GET['verify']);
    $status = ($_GET['status'] === 'approved') ? 'approved' : 'rejected';
    $conn->query("UPDATE payments SET status='$status' WHERE unique_id='$uid'");
    // Sirf confirmation message show karo, redirect hata do
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Payment '.ucfirst($status).'</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"></head><body><div class="container" style="max-width:500px;margin-top:40px;"><div class="card p-4 text-center">';
    if ($status === 'approved') {
        echo '<h2 class="text-success">Payment Approved!</h2><p>User ka access update ho gaya hai.<br>Is tab ko band kar dein.</p>';
    } else {
        echo '<h2 class="text-danger">Payment Rejected</h2><p>User ka access update ho gaya hai.<br>Is tab ko band kar dein.</p>';
    }
    echo '</div></div></body></html>';
    exit;
}

// --- Handle User Status Check (after payment) ---
if (isset($_GET['check'])) {
    $uid = preg_replace('/[^A-Z0-9]/i','', $_GET['check']);
    $res = $conn->query("SELECT status FROM payments WHERE unique_id='$uid'");
    $locked = true;
    if ($row = $res->fetch_assoc()) {
        if ($row['status'] === 'approved') $locked = false;
    }
    // Show only the modern card UI, no echo HTML
    ?>
    <style>
    .modern-card {
        max-width: 420px;
        margin: 48px auto 0 auto;
        border-radius: 18px;
        box-shadow: 0 6px 32px rgba(80,40,120,0.13);
        border: 2.5px solid #ffe066;
        background: #fffbe6;
        transition: box-shadow 0.2s, border 0.2s;
        position: relative;
    }
    .modern-card.unlocked {
        border-color: #51cf66;
        background: linear-gradient(120deg,#e6fff2 60%,#d3ffe6 100%);
        box-shadow: 0 8px 32px rgba(40,180,80,0.13);
        animation: pop 0.5s;
    }
    @keyframes pop {
        0% { transform: scale(0.95); }
        80% { transform: scale(1.03); }
        100% { transform: scale(1); }
    }
    .modern-card .icon {
        font-size: 3.2em;
        margin-bottom: 8px;
        display: block;
    }
    .modern-card .download-btn {
        font-size: 1.2em;
        padding: 12px 32px;
        border-radius: 8px;
        margin-top: 18px;
        font-weight: 600;
        box-shadow: 0 2px 8px rgba(40,180,80,0.10);
        transition: background 0.2s;
    }
    .modern-card .download-btn:hover {
        background: #38d996;
        color: #fff;
    }
    .modern-card .checkmark {
        display: inline-block;
        width: 48px;
        height: 48px;
        border-radius: 50%;
        background: #51cf66;
        color: #fff;
        font-size: 2em;
        line-height: 48px;
        margin-bottom: 10px;
        animation: pop 0.5s;
    }
    </style>
    <div class="modern-card <?php if(!$locked): ?>unlocked<?php endif; ?> text-center">
        <?php if ($locked): ?>
            <span class="icon">🔒</span>
            <h4 class="mb-2">Notes Locked</h4>
            <p class="text-warning mb-0">Admin se approval ka wait karein.<br>Approve hone par yahan unlock ho jayega.</p>
            <script>setTimeout(function(){ location.reload(); }, 5000);</script>
        <?php else: ?>
            <span class="checkmark">✔</span>
            <h4 class="mb-2 text-success">Notes Unlocked!</h4>
            <a href="sample-notes.pdf" class="btn btn-success download-btn" target="_blank">⬇ Download PDF Notes</a>
        <?php endif; ?>
    </div>
    <?php
    exit;
}

// --- HTML/Bootstrap UI ---
$unique_id = generateUniqueId();
$locked = true;
if (isset($_GET['check'])) {
    $uid = preg_replace('/[^A-Z0-9]/i','', $_GET['check']);
    $res = $conn->query("SELECT status FROM payments WHERE unique_id='".$conn->real_escape_string($uid)."'");
    if ($row = $res->fetch_assoc()) {
        if ($row['status'] === 'approved') $locked = false;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Receipt Upload Demo</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f7fafd; }
        .container { max-width: 500px; margin-top: 40px; }
        .card { box-shadow: 0 4px 24px rgba(80,40,120,0.10); }
        .modern-card {
            max-width: 420px;
            margin: 32px auto 0 auto;
            border-radius: 18px;
            box-shadow: 0 6px 32px rgba(80,40,120,0.13);
            border: 2.5px solid #ffe066;
            background: #fffbe6;
            transition: box-shadow 0.2s, border 0.2s;
            position: relative;
        }
        .modern-card.unlocked {
            border-color: #51cf66;
            background: linear-gradient(120deg,#e6fff2 60%,#d3ffe6 100%);
            box-shadow: 0 8px 32px rgba(40,180,80,0.13);
            animation: pop 0.5s;
        }
        @keyframes pop {
            0% { transform: scale(0.95); }
            80% { transform: scale(1.03); }
            100% { transform: scale(1); }
        }
        .modern-card .icon {
            font-size: 3.2em;
            margin-bottom: 8px;
            display: block;
        }
        .modern-card .download-btn {
            font-size: 1.2em;
            padding: 12px 32px;
            border-radius: 8px;
            margin-top: 18px;
            font-weight: 600;
            box-shadow: 0 2px 8px rgba(40,180,80,0.10);
            transition: background 0.2s;
        }
        .modern-card .download-btn:hover {
            background: #38d996;
            color: #fff;
        }
        .modern-card .checkmark {
            display: inline-block;
            width: 48px;
            height: 48px;
            border-radius: 50%;
            background: #51cf66;
            color: #fff;
            font-size: 2em;
            line-height: 48px;
            margin-bottom: 10px;
            animation: pop 0.5s;
        }
    </style>
</head>
<body>
<div class="container">
    <div class="card p-4">
        <h3 class="mb-3">Upload Payment Receipt</h3>
        <?php if (isset($_GET['check'])): ?>
            <?php
            $uid = preg_replace('/[^A-Z0-9]/i','', $_GET['check']);
            $locked = true;
            $res = $conn->query("SELECT status FROM payments WHERE unique_id='".$conn->real_escape_string($uid)."'");
            if ($row = $res->fetch_assoc()) {
                if ($row['status'] === 'approved') $locked = false;
            }
            ?>
            <div class="modern-card <?php if(!$locked): ?>unlocked<?php endif; ?> text-center">
                <?php if ($locked): ?>
                    <span class="icon">🔒</span>
                    <h4 class="mb-2">Notes Locked</h4>
                    <p class="text-warning mb-0">Admin se approval ka wait karein.<br>Approve hone par yahan unlock ho jayega.</p>
                    <script>setTimeout(function(){ location.reload(); }, 5000);</script>
                <?php else: ?>
                    <span class="checkmark">✔</span>
                    <h4 class="mb-2 text-success">Notes Unlocked!</h4>
                    <a href="sample-notes.pdf" class="btn btn-success download-btn" target="_blank">⬇ Download PDF Notes</a>
                <?php endif; ?>
            </div>
        <?php elseif ($upload_success): ?>
            <div class="alert alert-success">Payment request submitted!<br>Your Payment ID: <b><?=htmlspecialchars($unique_id)?></b><br>
            <a href="?check=<?=htmlspecialchars($unique_id)?>">Check Status</a></div>
            <!-- Locked/Unlocked Card Directly Below Success Alert -->
            <?php
            // Check status for this unique_id
            $locked_card = true;
            $status_card = 'pending';
            if (isset($unique_id) && $unique_id) {
                $res = $conn->query("SELECT status FROM payments WHERE unique_id='".$conn->real_escape_string($unique_id)."'");
                if ($row = $res->fetch_assoc()) {
                    $status_card = $row['status'];
                    if ($row['status'] === 'approved') $locked_card = false;
                }
            }
            ?>
            <div class="card mt-4 p-4 text-center shadow border-2 <?php if($locked_card): ?>border-warning<?php else: ?>border-success<?php endif; ?>" style="max-width:400px;margin:0 auto;">
                <?php if ($locked_card): ?>
                    <h4><span style="font-size:2em;">🔒</span> Notes Locked</h4>
                    <p class="text-warning mb-0">Admin se approval ka wait karein.<br>Approve hone par yahan unlock ho jayega.</p>
                <?php else: ?>
                    <h4><span style="font-size:2em;">🔓</span> Notes Unlocked!</h4>
                    <a href="sample-notes.pdf" class="btn btn-success btn-lg mt-2" target="_blank">Download PDF Notes</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
        <form method="post" enctype="multipart/form-data">
            <div class="mb-2">
                <label>Name</label>
                <input type="text" name="name" class="form-control" required>
            </div>
            <div class="mb-2">
                <label>Phone</label>
                <input type="text" name="phone" class="form-control" required>
            </div>
            <div class="mb-2">
                <label>Email</label>
                <input type="email" name="email" class="form-control" required>
            </div>
            <div class="mb-2">
                <label>Payment Method</label>
                <select name="method" class="form-control" required>
                    <option value="JazzCash">JazzCash</option>
                    <option value="Easypaisa">Easypaisa</option>
                </select>
            </div>
            <div class="mb-2">
                <label>Upload Receipt (Image)</label>
                <input type="file" name="receipt" class="form-control" accept="image/*" required>
            </div>
            <input type="hidden" name="unique_id" value="<?=$unique_id?>">
            <button type="submit" name="paynow" class="btn btn-primary w-100">Pay Now</button>
        </form>
        <?php if ($error): ?><div class="alert alert-danger mt-2"><?=$error?></div><?php endif; ?>
        <?php endif; ?>
    </div>
</div>
</body>
</html> 