<?php require 'db.php'; 
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Check if email exists
    $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $check->execute([$_POST['email']]);
    if($check->rowCount() > 0) {
        $error = "Email already registered.";
    } else {
        $stmt = $pdo->prepare("INSERT INTO users (name, email, password, department) VALUES (?, ?, ?, ?)");
        $stmt->execute([$_POST['name'], $_POST['email'], password_hash($_POST['password'], PASSWORD_DEFAULT), $_POST['department']]);
        $success = "Registration successful! Please wait for approval.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Register - Mail Management System</title>
    <link rel="icon" type="image/png" href="logo2.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body class="bg-gradient-to-br from-blue-900 via-slate-800 to-slate-900 h-screen flex items-center justify-center p-4">
    <div class="bg-white/10 backdrop-blur-lg border border-white/20 p-8 rounded-2xl shadow-2xl w-full max-w-md text-white">
        <div class="text-center mb-6">
            <h2 class="text-2xl font-bold">Request Access</h2>
            <p class="text-slate-300 text-xs mt-1">Join the university correspondence network</p>
        </div>

        <?php if(isset($error)) echo "<div class='bg-red-500/20 text-red-200 p-2 rounded mb-4 text-xs text-center'>$error</div>"; ?>
        <?php if(isset($success)) echo "<div class='bg-green-500/20 text-green-200 p-2 rounded mb-4 text-xs text-center'>$success</div>"; ?>

        <form method="POST" class="space-y-4">
            <div class="grid grid-cols-2 gap-3">
                <input type="text" name="name" required placeholder="Full Name" class="bg-slate-800/50 border border-slate-600 rounded p-2.5 text-sm focus:ring-2 focus:ring-blue-500 outline-none">
                <input type="text" name="department" required placeholder="Department" class="bg-slate-800/50 border border-slate-600 rounded p-2.5 text-sm focus:ring-2 focus:ring-blue-500 outline-none">
            </div>
            <input type="email" name="email" required placeholder="Email Address" class="w-full bg-slate-800/50 border border-slate-600 rounded p-2.5 text-sm focus:ring-2 focus:ring-blue-500 outline-none">
            <input type="password" name="password" required placeholder="Choose Password" class="w-full bg-slate-800/50 border border-slate-600 rounded p-2.5 text-sm focus:ring-2 focus:ring-blue-500 outline-none">
            
            <button class="w-full bg-green-600 hover:bg-green-500 text-white font-bold py-3 rounded-lg shadow-lg transition-all mt-2">Submit Request</button>
        </form>

        <p class="text-center text-sm text-slate-400 mt-6">
            Already have an account? <a href="login.php" class="text-blue-400 hover:text-white font-semibold">Login</a>
        </p>
    </div>
</body>
</html>