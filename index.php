
<?php
require_once 'config/config.php';

if(isset($_SESSION['user_id'])){
    header('Location: ' . BASE_URL . '/app/' . $_SESSION['user_role'] . '/index.php');
    exit;
}

$error='';

if($_SERVER['REQUEST_METHOD'] === 'POST'){

    requireCsrfToken();

    $login = trim($_POST['login'] ?? '');
    $password = $_POST['password'] ?? '';

    $error = 'Invalid login credentials';

    if ($login==='' || $password ===''){
        
        // Log incomplete login attempt
        logActivity(
            $pdo,
            null,
            $login,
            'login',
            'failed'
        );

    } else {

        $result = loginUser($pdo,$login,$password);

        if($result===true){
            // Log complete login attempt
            logActivity(
                $pdo,$_SESSION['user_id'],
                $_SESSION['user_email'],
                'login',
                'success'
            );

            header('Location: ' . BASE_URL . '/app/' . $_SESSION['user_role'] . '/index.php');
            exit;

        } elseif ($result === 'active_session'){

            $error = 'This account is already logged in on another device';

        } else {

            $error = 'Invalid Login Credentials';
        }
    }
}

?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login</title>
</head>
<body>

<form method="POST">
    <input
        type="hidden"
        name="csrf_token"
        value="<?= htmlspecialchars(generateCsrfToken()) ?>"
    >

    <label>Username or Email</label>
    <input type="text" name="login" required>
    <br>
    <br>

    <label>Password</label>
    <input type="password" name="password" required>
    <br>

    <button type="submit">Sign In</button>
</form>

<!-- Google Sign-In Button: Outside the existing form -->
<hr>

<a href="<?= BASE_URL ?>/app/auth/google-redirect.php"
   style="display:inline-block;
          padding:10px 16px;
          background:#4285F4;
          color:#fff;
          text-decoration:none;
          border-radius:4px;">
    Sign in with Google
</a>

<!-- Show login errors -->
<?php if ($error !== ''): ?>
    <p>
        <?= htmlspecialchars($error) ?>
    </p>
<?php endif; ?>

<!-- Show session timeout message -->
<?php if (isset($_GET['timeout'])): ?>
    <p>Your session has expired due to inactivity. Please log in again.</p>
<?php endif; ?>

<!-- Show Google OAuth error -->
<?php if (($_GET['error'] ?? '') === 'oauth'): ?>
    <p style="color:red;">Google sign-in failed. Please try again.</p>
<?php endif; ?>

</body>
</html>
