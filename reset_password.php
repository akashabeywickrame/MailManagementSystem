<?php require 'db.php';
$token = $_GET['token'] ?? '';
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $token = $_POST['token'];

    // Check token existence and expiry
    $stmt = $pdo->prepare("SELECT id FROM users WHERE reset_token = ? AND reset_expires > NOW()");
    $stmt->execute([$token]);
    
    if ($stmt->fetch()) {
        $update = $pdo->prepare("UPDATE users SET password = ?, reset_token = NULL, reset_expires = NULL WHERE reset_token = ?");
        $update->execute([$pass, $token]);
        header("Location: login.php?msg=PasswordChanged");
        exit;
    } else {
        $msg = "Invalid or expired token.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>New Password - Mail Management System</title>
    <link rel="icon" type="image/png" href="logo2.png">
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-900 h-screen flex items-center justify-center">
    <div class="bg-white p-8 rounded-2xl shadow-2xl w-96 text-center">
        <img src="logo2.png" class="h-16 w-16 mx-auto mb-4 rounded-full">
        <h2 class="text-xl font-bold mb-4 text-slate-800">Set New Password</h2>
        <?php if($msg) echo "<p class='text-red-500 text-xs mb-4 font-bold'>$msg</p>"; ?>
        
        <form method="POST" class="space-y-4">
            <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
            <input type="password" name="password" required placeholder="New Password" class="w-full border p-2 rounded focus:ring-2 focus:ring-green-500 outline-none">
            <button class="w-full bg-green-600 text-white p-2 rounded hover:bg-green-700 font-bold shadow-lg">Update Password</button>
        </form>
    </div>
</body>
</html>