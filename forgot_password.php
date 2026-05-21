<?php 
require 'db.php';

// Import PHPMailer classes manually
require 'PHPMailer/Exception.php';
require 'PHPMailer/PHPMailer.php';
require 'PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$msg = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'];
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    
    if ($stmt->fetch()) {
        $token = bin2hex(random_bytes(32));
        $expiry = date("Y-m-d H:i:s", strtotime("+1 hour"));
        
        $update = $pdo->prepare("UPDATE users SET reset_token = ?, reset_expires = ? WHERE email = ?");
        
        if($update->execute([$token, $expiry, $email])) {
            
            // --- MAIL CONFIGURATION START ---
            $mail = new PHPMailer(true);

            try {
                // Server settings
                $mail->isSMTP();
                $mail->Host       = 'smtp.gmail.com';         // Set the SMTP server to send through
                $mail->SMTPAuth   = true;                     // Enable SMTP authentication
                $mail->Username   = 'your_email@gmail.com';   // SMTP username (YOUR GMAIL)
                $mail->Password   = 'xxxx xxxx xxxx xxxx';    // SMTP password (YOUR APP PASSWORD)
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = 587;

                // Recipients
                $mail->setFrom('your_email@gmail.com', 'UniTrack Admin'); // Sender Address
                $mail->addAddress($email);                                // Recipient Address

                // Content
                $resetLink = "http://localhost/mail_tracker/reset_password.php?token=" . $token;
                
                $mail->isHTML(true);
                $mail->Subject = 'Password Reset Request - Mail Management System';
                $mail->Body    = "
                    <div style='font-family: Arial, sans-serif; color: #333;'>
                        <h2>Password Reset</h2>
                        <p>We received a request to reset your password for the Mail Management System.</p>
                        <p>Click the button below to reset it:</p>
                        <a href='$resetLink' style='background-color: #2563EB; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block;'>Reset Password</a>
                        <p style='margin-top: 20px; font-size: 12px; color: #666;'>If you did not request this, please ignore this email.</p>
                    </div>
                ";
                $mail->AltBody = "Reset your password by visiting this link: $resetLink";

                $mail->send();
                $msg = "A reset link has been sent to your email address.";
                $msgType = "success";
            } catch (Exception $e) {
                $msg = "Message could not be sent. Mailer Error: {$mail->ErrorInfo}";
                $msgType = "error";
            }
            // --- MAIL CONFIGURATION END ---

        } else {
            $msg = "Database error: Could not save token.";
            $msgType = "error";
        }
    } else {
        $msg = "No account found with that email.";
        $msgType = "error";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <title>Forgot Password - Mail Management System</title>
    <link rel="icon" type="image/jpg" href="logo2.jpg">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body class="bg-slate-900 h-screen flex items-center justify-center">
    <div class="bg-white p-8 rounded-2xl shadow-2xl w-96 text-center">
        <img src="logo2.jpg" alt="Logo" class="h-16 w-16 mx-auto mb-4 rounded-full border shadow-sm">
        <h2 class="text-xl font-bold mb-2 text-slate-800">Reset Password</h2>
        <p class="text-xs text-slate-500 mb-6">Enter your email to receive a reset link</p>
        
        <?php if($msg): ?>
            <div class="mb-4 text-xs font-bold p-2 rounded <?php echo ($msgType == 'success') ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>">
                <?php echo $msg; ?>
            </div>
        <?php endif; ?>
        
        <form method="POST" class="space-y-4">
            <div class="relative">
                <i class="fas fa-envelope absolute left-3 top-3 text-slate-400"></i>
                <input type="email" name="email" required placeholder="Enter your email" class="w-full pl-10 border p-2 rounded focus:ring-2 focus:ring-blue-500 outline-none">
            </div>
            <button class="w-full bg-blue-600 text-white p-2 rounded hover:bg-blue-700 font-bold shadow-lg">Send Link</button>
        </form>
        
        <a href="login.php" class="block mt-6 text-xs text-slate-400 hover:text-slate-600">Back to Login</a>
    </div>
</body>
</html>