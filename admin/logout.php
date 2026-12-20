<?php
session_name("SEMBAKOKITA_ADMIN");
session_start();

// Hapus seluruh data session admin
$_SESSION = [];

// Hapus cookie session admin
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        "",
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Hapus session admin
session_destroy();

// Kembali ke halaman login admin
header("Location: login.php");
exit;
?>