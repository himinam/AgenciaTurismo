
<?php
require_once "../../includes/seguridad.php";
require_once "../../conexion.php";

verificar_administrador();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: listar.php");
    exit;
}

$id = (int)($_POST["id"] ?? 0);

if ($id <= 0) {
    $_SESSION["mensaje_proveedor"] = "Proveedor no válido.";
    $_SESSION["tipo_mensaje_proveedor"] = "error";

    header("Location: listar.php");
    exit;
}

$stmt = $conexion->prepare(
    "UPDATE proveedores
     SET estado = IF(estado = 1, 0, 1)
     WHERE id = ?"
);

$stmt->bind_param("i", $id);
$stmt->execute();

if ($stmt->affected_rows > 0) {
    $_SESSION["mensaje_proveedor"] = "Estado del proveedor actualizado correctamente.";
    $_SESSION["tipo_mensaje_proveedor"] = "success";
} else {
    $_SESSION["mensaje_proveedor"] = "No se encontró el proveedor o no hubo cambios.";
    $_SESSION["tipo_mensaje_proveedor"] = "error";
}

$stmt->close();

header("Location: listar.php");
exit;
