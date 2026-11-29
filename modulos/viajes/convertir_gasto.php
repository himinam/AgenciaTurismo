
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
}

$servicio_id = filter_input(INPUT_POST, "servicio_id", FILTER_VALIDATE_INT);

if (!$servicio_id || $servicio_id <= 0) {
    die("Servicio no válido.");
}

$conexion->begin_transaction();

try {

    /*
     * Bloquear el servicio para evitar que dos solicitudes
     * lo conviertan en gasto al mismo tiempo.
     */

    $stmt = $conexion->prepare("
        SELECT
            vs.id,
            vs.viaje_id,
            vs.ciudad_id,
            vs.proveedor_id,
            vs.proveedor_nombre,
            vs.nombre_servicio,
            vs.unidad_cobro,
            vs.precio_unitario,
            vs.cantidad,
            vs.subtotal,
            vs.observaciones,
            vs.gasto_id
        FROM viaje_servicios vs
        WHERE vs.id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->bind_param("i", $servicio_id);
    $stmt->execute();

    $servicio = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$servicio) {
        throw new Exception("El servicio no existe.");
    }

    if (!empty($servicio["gasto_id"])) {
        throw new Exception("Este servicio ya fue convertido en un gasto.");
    }

    $viaje_id = (int)$servicio["viaje_id"];
    $ciudad_id = (int)$servicio["ciudad_id"];
    $proveedor_id = (int)$servicio["proveedor_id"];

    $precio = (float)$servicio["precio_unitario"];
    $cantidad = (float)$servicio["cantidad"];
    $subtotal = (float)$servicio["subtotal"];

    if ($precio < 0 || $cantidad <= 0 || $subtotal < 0) {
        throw new Exception("Los valores del servicio no son válidos.");
    }

    /*
     * Crear el gasto real.
     */

    $concepto = substr(
        (string)$servicio["nombre_servicio"],
        0,
        150
    );

    $tipo = (string)$servicio["unidad_cobro"];

    $personas = 1;
    $costo_por_persona = $subtotal;

    $observaciones = trim(
        (string)$servicio["observaciones"]
    );

    $observaciones_conversion =
        "Gasto generado desde el servicio #" . $servicio_id;

    if ($observaciones !== "") {
        $observaciones .= "\n";
    }

    $observaciones .= $observaciones_conversion;

    $stmt = $conexion->prepare("
        INSERT INTO gastos_viaje (
            viaje_id,
            proveedor_id,
            concepto,
            tipo,
            precio,
            cantidad,
            personas,
            costo_por_persona,
            valor_total,
            observaciones
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "iissddiidds",
        $viaje_id,
        $proveedor_id,
        $concepto,
        $tipo,
        $precio,
        $cantidad,
        $personas,
        $costo_por_persona,
        $subtotal,
        $observaciones
    );

    $stmt->execute();

    $gasto_id = (int)$conexion->insert_id;

    $stmt->close();

    /*
     * Relacionar el servicio con el gasto creado.
     */

    $stmt = $conexion->prepare("
        UPDATE viaje_servicios
        SET gasto_id = ?
        WHERE id = ?
          AND gasto_id IS NULL
    ");

    $stmt->bind_param("ii", $gasto_id, $servicio_id);
    $stmt->execute();

    if ($stmt->affected_rows !== 1) {
        $stmt->close();
        throw new Exception("No fue posible relacionar el servicio con el gasto.");
    }

    $stmt->close();

    $conexion->commit();

    $_SESSION["mensaje_costos"] = "El servicio se convirtió en un gasto correctamente.";

    header("Location: costos.php?id=" . $viaje_id . "&convertido=1");
    exit;

} catch (Throwable $e) {

    $conexion->rollback();

    $_SESSION["error_costos"] = $e->getMessage();

    if (isset($viaje_id) && $viaje_id > 0) {
        header("Location: costos.php?id=" . $viaje_id);
        exit;
    }

    die("No fue posible convertir el servicio en gasto.");
}
