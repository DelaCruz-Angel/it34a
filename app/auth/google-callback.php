
<?php

require_once(__DIR__ . '/../../config/config.php');

try {

    // 1. Verify OAuth state to prevent CSRF attacks

    if (
        !isset($_GET['state']) ||
        !is_string($_GET['state']) ||
        empty($_SESSION['oauth_state']) ||
        !hash_equals($_SESSION['oauth_state'], $_GET['state'])
    ) {
        throw new Exception('Invalid OAuth state.');
    }

    unset($_SESSION['oauth_state']);

    // 2. Check if Google returned an error

    if (!empty($_GET['error'])) {
        throw new Exception('Google sign-in was cancelled or denied.');
    }

    // 3. Check authorization code

    if (empty($_GET['code']) || !is_string($_GET['code'])) {
        throw new Exception('Google authorization code is missing.');
    }

    // 4. Initialize Google Client

    $client = new Google\Client();

    $client->setClientId(GOOGLE_CLIENT_ID);
    $client->setClientSecret(GOOGLE_CLIENT_SECRET);
    $client->setRedirectUri(GOOGLE_REDIRECT_URI);

    // 5. Exchange authorization code for token

    $token = $client->fetchAccessTokenWithAuthCode($_GET['code']);

    if (isset($token['error']) || empty($token['id_token'])) {
        throw new Exception('Failed to obtain Google ID token.');
    }

    // 6. Verify Google ID token

    $payload = $client->verifyIdToken($token['id_token']);

    if (
        !$payload ||
        empty($payload['sub']) ||
        empty($payload['email']) ||
        empty($payload['email_verified'])
    ) {
        throw new Exception('Google account information is invalid or unverified.');
    }

    // 7. Extract Google user information

    $googleId = $payload['sub'];
    $email    = $payload['email'];
    $name     = $payload['name'] ?? 'google_user';
    $avatar   = $payload['picture'] ?? null;

    // 8. Find existing account using Google ID

    $stmt = $pdo->prepare(
        'SELECT * FROM users WHERE user_google_id = ? LIMIT 1'
    );

    $stmt->execute([$googleId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    // 9. If not found, check for an existing local account using email

    if (!$user) {

        $stmt = $pdo->prepare(
            'SELECT * FROM users WHERE user_email = ? LIMIT 1'
        );

        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {

            // Link Google to the existing account.
            // Preserve its local password and provider value.

            $stmt = $pdo->prepare(
                'UPDATE users
                 SET user_google_id = ?,
                     user_avatar_url = ?
                 WHERE user_id = ?'
            );

            $stmt->execute([
                $googleId,
                $avatar,
                $user['user_id']
            ]);
        }
    }

    // 10. Create a new account if no existing account was found

    if (!$user) {

        // Generate a unique username

        $base = preg_replace(
            '/[^a-z0-9_]/',
            '',
            strtolower($name)
        ) ?: 'guser';

        $base = substr($base, 0, 14);
        $username = $base;

        for ($i = 1; ; $i++) {

            $chk = $pdo->prepare(
                'SELECT 1 FROM users
                 WHERE user_username = ?
                 LIMIT 1'
            );

            $chk->execute([$username]);

            if (!$chk->fetchColumn()) {
                break;
            }

            $username = $base . $i;
        }

        // Create Google account with NULL password

        $stmt = $pdo->prepare(
            'INSERT INTO users (
                user_email,
                user_username,
                user_password,
                user_google_id,
                user_auth_provider,
                user_avatar_url,
                user_role
            ) VALUES (?, ?, NULL, ?, ?, ?, ?)'
        );

        $stmt->execute([
            $email,
            $username,
            $googleId,
            'google',
            $avatar,
            'user'
        ]);

        // Retrieve newly created account

        $stmt = $pdo->prepare(
            'SELECT * FROM users WHERE user_id = ? LIMIT 1'
        );

        $stmt->execute([$pdo->lastInsertId()]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$user) {
        throw new Exception('Failed to find or create user account.');
    }

    // 11. Check for an existing active session

    if (hasActiveUserSession($pdo, $user['user_id'])) {
        throw new Exception(
            'This account is already logged in on another device.'
        );
    }

    // 12. Regenerate session ID for security

    session_regenerate_id(true);

    // 13. Store user information in PHP session

    $_SESSION['user_id']       = (int) $user['user_id'];
    $_SESSION['user_email']    = $user['user_email'];
    $_SESSION['user_username'] = $user['user_username'];
    $_SESSION['user_role']     = $user['user_role'];

    // 14. Create database session record

    $_SESSION['session_id'] = startUserSession($pdo);

    // 15. Record Google login activity

    logActivity(
        $pdo,
        $_SESSION['user_id'],
        $_SESSION['user_email'],
        'google_login',
        'success'
    );

    // 16. Redirect according to the user's role

    header(
        'Location: ' . BASE_URL .
        '/app/' . $_SESSION['user_role'] . '/index.php'
    );

    exit;

} catch (Throwable $e) {

    // Record the actual error in the PHP error log

    error_log('Google OAuth Error: ' . $e->getMessage());

    // Display an error while testing locally

    echo '<h2>Google Sign-in Failed</h2>';

    echo '<p>' .
        htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') .
        '</p>';

    exit;
}

?>
