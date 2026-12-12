
<?php

$servidor = "localhost";
$usuario = "root";
$password = "";
$basedatos = "NOMBRE_BASE_DATOS";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conexion = new mysqli(
        $servidor,
        $usuario,
        $password,
        $basedatos
    );

    $conexion->set_charset("utf8mb4");

} catch (mysqli_sql_exception $e) {
    die("No fue posible conectar con la base de datos.");
}

?>
