
<?php
session_start();

// Hapus seluruh data session admin
unset(
    $_SESSION["admin_id"],
    $_SESSION["admin_username"],
    $_SESSION["admin_csrf_token"]
);

// Hapus session
session_destroy();

// Kembali ke halaman login admin
header("Location: login.php");
exit;
?>
