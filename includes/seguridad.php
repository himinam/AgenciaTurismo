
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function verificar_sesion() {

    if (!isset($_SESSION["usuario_id"])) {

        header("Location: login.php");
        exit;
    }
}

function verificar_administrador() {

    verificar_sesion();

    if (($_SESSION["rol"] ?? "") !== "administrador") {

        http_response_code(403);
        exit("Acceso denegado. Esta sección es exclusiva para el administrador.");
    }
}

?>
