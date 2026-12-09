<?php
/**
 * Create the admin user or change its password.
 *
 *   php backend/bin/set-password.php admin            # asks for the password
 *   php backend/bin/set-password.php admin --random   # generates and prints one
 */
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

$username = $argv[1] ?? '';
if ($username === '' || !preg_match('/^[a-z0-9._-]{3,40}$/i', $username)) {
    fwrite(STDERR, "Usage: php backend/bin/set-password.php <username> [--random]\n");
    exit(1);
}

if (in_array('--random', $argv, true)) {
    $password = rtrim(strtr(base64_encode(random_bytes(15)), '+/', '-_'), '=');
} else {
    fwrite(STDOUT, 'Neues Passwort (min. 12 Zeichen): ');
    $password = trim((string) fgets(STDIN));
}

try {
    Bbs\Auth::setPassword($username, $password);
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
echo "Passwort für '$username' gesetzt.\n";
if (in_array('--random', $argv, true)) {
    echo "Passwort: $password\n";
}
