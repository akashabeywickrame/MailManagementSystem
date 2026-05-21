<?php require 'db.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$_POST['email']]);
    $user = $stmt->fetch();

    if ($user && password_verify($_POST['password'], $user['password'])) {
        if ($user['is_approved']) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['name'] = $user['name'];
            header("Location: index.php");
            exit;
        } else {
            $error = "Account pending approval by Vice Chancellor.";
        }
    } else {
        $error = "Invalid email or password.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Login - Mail Management System</title>
    <link rel="icon" type="image/png" href="logo2.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body class="bg-gradient-to-br from-blue-900 via-slate-800 to-slate-900 h-screen flex items-center justify-center p-4">
    <div class="bg-white/10 backdrop-blur-lg border border-white/20 p-8 rounded-2xl shadow-2xl w-full max-w-md text-white">
        <div class="text-center mb-8">
            <img src="logo2.png" alt="Logo" class="w-28 h-28 mx-auto mb-4 transform rotate-3 hover:rotate-0 transition-transform duration-300 object-contain">
            <h2 class="text-3xl font-bold tracking-tight">Welcome Back</h2>
            <p class="text-slate-300 text-sm mt-2">Sign in to access the Mail Management System</p>
        </div>

        <?php if(isset($error)) echo "<div class='bg-red-500/20 border border-red-500/50 text-red-200 p-3 rounded-lg mb-4 text-sm text-center'>$error</div>"; ?>

        <form method="POST" class="space-y-5">
            <div>
                <label class="block text-xs font-bold uppercase text-slate-400 mb-1">Email Address</label>
                <div class="relative">
                    <i class="fas fa-envelope absolute left-3 top-3 text-slate-500"></i>
                    <input type="email" name="email" required class="w-full bg-slate-800/50 border border-slate-600 rounded-lg py-2.5 pl-10 pr-3 text-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-none transition placeholder-slate-500" placeholder="staff@gs.pdn.ac.lk">
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold uppercase text-slate-400 mb-1">Password</label>
                <div class="relative">
                    <i class="fas fa-lock absolute left-3 top-3 text-slate-500"></i>
                    <input type="password" name="password" required class="w-full bg-slate-800/50 border border-slate-600 rounded-lg py-2.5 pl-10 pr-3 text-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-none transition placeholder-slate-500" placeholder="••••••••">
                </div>
                <div class="flex justify-end mt-1">
                    <a href="forgot_password.php" class="text-xs text-blue-400 hover:text-blue-300">Forgot Password?</a>
                </div>
            </div>
            <button class="w-full bg-blue-600 hover:bg-blue-500 text-white font-bold py-3 rounded-lg shadow-lg hover:shadow-blue-500/30 transition-all transform active:scale-95">Sign In</button>
        </form>

        <p class="text-center text-sm text-slate-400 mt-6">
            New staff member? <a href="register.php" class="text-blue-400 hover:text-white font-semibold transition">Request Access</a>
        </p>
    </div>
</body>
</html>