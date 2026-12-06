
<?php

// Load application configuration
require_once(__DIR__ . '/../../config/config.php');

// Initialize Google Client
$client = new Google\Client();

$client->setClientId(GOOGLE_CLIENT_ID);
$client->setClientSecret(GOOGLE_CLIENT_SECRET);
$client->setRedirectUri(GOOGLE_REDIRECT_URI);

// Request Google profile information
$client->addScope('email');
$client->addScope('profile');

// Security: Generate a random OAuth state
$_SESSION['oauth_state'] = bin2hex(random_bytes(16));

$client->setState($_SESSION['oauth_state']);

// Redirect user to Google's authentication page
header('Location: ' . $client->createAuthUrl());
exit;

