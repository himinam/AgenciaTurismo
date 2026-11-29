
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_administrador();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: listar.php");
    exit;
}

$id = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    $_SESSION["mensaje_viaje"] = "El viaje seleccionado no es válido.";
    $_SESSION["tipo_mensaje"] = "error";

    header("Location: listar.php");
    exit;
}

try {

    $conexion->begin_transaction();

    /* =========================================
       VERIFICAR QUE EXISTA Y BLOQUEAR EL VIAJE
    ========================================= */

    $stmt = $conexion->prepare("
        SELECT id
        FROM viajes
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->bind_param("i", $id);
    $stmt->execute();

    $viaje = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$viaje) {
        throw new Exception("El viaje no existe o ya fue eliminado.");
    }

    /* =========================================
       VERIFICAR PASAJEROS
    ========================================= */

    $stmt = $conexion->prepare("
        SELECT COUNT(*) AS total
        FROM pasajeros
        WHERE viaje_id = ?
    ");

    $stmt->bind_param("i", $id);
    $stmt->execute();

    $total_pasajeros = (int)$stmt->get_result()->fetch_assoc()["total"];
    $stmt->close();

    /* =========================================
       VERIFICAR GASTOS
    ========================================= */

    $stmt = $conexion->prepare("
        SELECT COUNT(*) AS total
        FROM gastos_viaje
        WHERE viaje_id = ?
    ");

    $stmt->bind_param("i", $id);
    $stmt->execute();

    $total_gastos = (int)$stmt->get_result()->fetch_assoc()["total"];
    $stmt->close();

    /* =========================================
       VERIFICAR PLANES ASOCIADOS
    ========================================= */

    $stmt = $conexion->prepare("
        SELECT COUNT(*) AS total
        FROM viaje_planes
        WHERE viaje_id = ?
    ");

    $stmt->bind_param("i", $id);
    $stmt->execute();

    $total_planes = (int)$stmt->get_result()->fetch_assoc()["total"];
    $stmt->close();

    /* =========================================
       PROTEGER INFORMACIÓN
    ========================================= */

    if (
        $total_pasajeros > 0 ||
        $total_gastos > 0 ||
        $total_planes > 0
    ) {

        throw new Exception(
            "No puedes eliminar este viaje porque tiene registros asociados. Puedes cancelarlo para conservar su información."
        );
    }

    /* =========================================
       ELIMINAR VIAJE
    ========================================= */

    $stmt = $conexion->prepare("
        DELETE FROM viajes
        WHERE id = ?
    ");

    $stmt->bind_param("i", $id);
    $stmt->execute();

    if ($stmt->affected_rows !== 1) {
        throw new Exception("No fue posible eliminar el viaje.");
    }

    $stmt->close();

    $conexion->commit();

    $_SESSION["mensaje_viaje"] = "Viaje eliminado correctamente.";
    $_SESSION["tipo_mensaje"] = "success";

} catch (Throwable $e) {

    $conexion->rollback();

    $_SESSION["mensaje_viaje"] = $e instanceof Exception
        ? $e->getMessage()
        : "No fue posible eliminar el viaje.";

    $_SESSION["tipo_mensaje"] = "error";
}

header("Location: listar.php");
exit;
