
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

$error = "";

$estados_permitidos = [
    "planeado",
    "abierto",
    "en_curso",
    "finalizado",
    "cancelado"
];

$modalidades = [
    "Excursión",
    "Paquete turístico",
    "Plan terrestre",
    "Plan aéreo",
    "Otro"
];

/* =====================================================
   IDENTIFICAR VIAJE
===================================================== */

$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $id = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);
}

if (!$id || $id <= 0) {
    header("Location: listar.php");
    exit;
}

/* =====================================================
   BUSCAR VIAJE
===================================================== */

$stmt = $conexion->prepare("
    SELECT *
    FROM viajes
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $id);
$stmt->execute();

$viaje = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$viaje) {
    header("Location: listar.php");
    exit;
}

/* =====================================================
   CONSULTAR CIUDADES
===================================================== */

$ciudades = [];

$resultado_ciudades = $conexion->query("
    SELECT id, nombre, departamento, estado
    FROM ciudades
    ORDER BY nombre ASC
");

if ($resultado_ciudades) {
    while ($fila = $resultado_ciudades->fetch_assoc()) {
        $ciudades[] = $fila;
    }
}

/* =====================================================
   DATOS INICIALES
===================================================== */

$ciudad_id = (int)($viaje["ciudad_id"] ?? 0);
$destino = $viaje["destino"] ?? "";
$modalidad = $viaje["modalidad"] ?? "";
$fecha_salida = $viaje["fecha_salida"] ?? "";
$fecha_regreso = $viaje["fecha_regreso"] ?? "";
$descripcion = $viaje["descripcion"] ?? "";
$estado = $viaje["estado"] ?? "planeado";

/* =====================================================
   ACTUALIZAR VIAJE
===================================================== */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $ciudad_id = filter_input(INPUT_POST, "ciudad_id", FILTER_VALIDATE_INT) ?: 0;

    $modalidad = trim($_POST["modalidad"] ?? "");
    $fecha_salida = trim($_POST["fecha_salida"] ?? "");
    $fecha_regreso = trim($_POST["fecha_regreso"] ?? "");
    $descripcion = trim($_POST["descripcion"] ?? "");
    $estado = trim($_POST["estado"] ?? "");

    /* Validar ciudad */

    if ($ciudad_id <= 0) {

        $error = "Debes seleccionar una ciudad.";

    } else {

        $consulta_ciudad = $conexion->prepare("
            SELECT nombre
            FROM ciudades
            WHERE id = ?
            LIMIT 1
        ");

        $consulta_ciudad->bind_param("i", $ciudad_id);
        $consulta_ciudad->execute();

        $ciudad_seleccionada = $consulta_ciudad
            ->get_result()
            ->fetch_assoc();

        $consulta_ciudad->close();

        if (!$ciudad_seleccionada) {

            $error = "La ciudad seleccionada no existe.";

        } else {

            $destino = $ciudad_seleccionada["nombre"];

            // No permitir asignar un viaje a una ciudad inactiva.
            $consulta_estado = $conexion->prepare("
                SELECT estado
                FROM ciudades
                WHERE id = ?
                LIMIT 1
            ");

            $consulta_estado->bind_param("i", $ciudad_id);
            $consulta_estado->execute();

            $datos_estado = $consulta_estado
                ->get_result()
                ->fetch_assoc();

            $consulta_estado->close();

            if (
                $datos_estado["estado"] !== "activa" &&
                $ciudad_id !== (int)($viaje["ciudad_id"] ?? 0)
            ) {
                $error = "No puedes asignar el viaje a una ciudad inactiva.";
            }
        }
    }

    /* Validar modalidad */

    if (
        $error === "" &&
        $modalidad !== "" &&
        !in_array($modalidad, $modalidades, true)
    ) {
        $error = "La modalidad seleccionada no es válida.";
    }

    /* Validar estado */

    if (
        $error === "" &&
        !in_array($estado, $estados_permitidos, true)
    ) {
        $error = "El estado seleccionado no es válido.";
    }

    /* Validar fechas */

    if ($error === "") {

        $salida = DateTime::createFromFormat("Y-m-d", $fecha_salida);
        $regreso = null;

        if (
            !$salida ||
            $salida->format("Y-m-d") !== $fecha_salida
        ) {

            $error = "La fecha de salida no es válida.";

        } elseif ($fecha_regreso !== "") {

            $regreso = DateTime::createFromFormat(
                "Y-m-d",
                $fecha_regreso
            );

            if (
                !$regreso ||
                $regreso->format("Y-m-d") !== $fecha_regreso
            ) {

                $error = "La fecha de regreso no es válida.";

            } elseif ($regreso < $salida) {

                $error = "La fecha de regreso no puede ser anterior a la salida.";

            }
        }
    }

    /* =====================================================
       GUARDAR CAMBIOS
    ===================================================== */

    if ($error === "") {

        $fecha_regreso_db = $fecha_regreso !== ""
            ? $fecha_regreso
            : null;

        $sql = "
            UPDATE viajes
            SET destino = ?,
                ciudad_id = ?,
                modalidad = ?,
                fecha_salida = ?,
                fecha_regreso = ?,
                descripcion = ?,
                estado = ?
            WHERE id = ?
        ";

        $stmt = $conexion->prepare($sql);

        $stmt->bind_param(
            "sisssssi",
            $destino,
            $ciudad_id,
            $modalidad,
            $fecha_salida,
            $fecha_regreso_db,
            $descripcion,
            $estado,
            $id
        );

        if ($stmt->execute()) {

            $stmt->close();

            $_SESSION["mensaje_viaje"] = "Viaje actualizado correctamente.";
            $_SESSION["tipo_mensaje"] = "success";

            header("Location: listar.php");
            exit;

        } else {

            $error = "No fue posible actualizar el viaje.";

        }

        $stmt->close();
    }
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Editar viaje</title>

<link rel="stylesheet" href="../../assets/css/estilos.css">

<style>

.formulario-contenedor {
    background: white;
    padding: 28px;
    border-radius: 12px;
    max-width: 850px;
    box-shadow: 0 3px 15px rgba(0,0,0,0.05);
}

.formulario-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
}

.campo {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.campo.completo {
    grid-column: 1 / -1;
}

.campo label {
    font-weight: 600;
    color: #26364d;
}

.campo input,
.campo select,
.campo textarea {
    padding: 12px;
    border: 1px solid #dce2ea;
    border-radius: 7px;
    font-size: 14px;
    width: 100%;
    box-sizing: border-box;
}

.campo textarea {
    min-height: 110px;
    resize: vertical;
}

.botones {
    display: flex;
    gap: 12px;
    margin-top: 25px;
}

.btn-guardar {
    background: #10213b;
    color: white;
    border: none;
    padding: 12px 22px;
    border-radius: 7px;
    cursor: pointer;
    font-weight: 600;
}

.btn-volver {
    background: #e9edf3;
    color: #26364d;
    padding: 12px 22px;
    border-radius: 7px;
    text-decoration: none;
}

.error {
    background: #fee2e2;
    color: #991b1b;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
}

@media(max-width: 650px) {

    .formulario-grid {
        grid-template-columns: 1fr;
    }

    .campo.completo {
        grid-column: auto;
    }

}

</style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">

            <h2>Editar viaje</h2>

            <span>
                <?= htmlspecialchars($_SESSION["nombre"] ?? "Usuario") ?>
            </span>

        </header>

        <section class="seccion">

            <h2>Modificar información del viaje</h2>

            <p>Actualiza los datos que necesites.</p>

            <div class="formulario-contenedor">

                <?php if ($error !== ""): ?>

                    <div class="error">
                        <?= htmlspecialchars($error) ?>
                    </div>

                <?php endif; ?>

                <form method="POST">

                    <input
                        type="hidden"
                        name="id"
                        value="<?= (int)$id ?>"
                    >

                    <div class="formulario-grid">

                        <div class="campo completo">

                            <label>Ciudad de destino *</label>

                            <select name="ciudad_id" required>

                                <option value="">
                                    Seleccionar ciudad
                                </option>

                                <?php foreach ($ciudades as $ciudad_item): ?>

                                    <?php
                                    $nombre_ciudad = $ciudad_item["nombre"];

                                    if (!empty($ciudad_item["departamento"])) {
                                        $nombre_ciudad .= " - " . $ciudad_item["departamento"];
                                    }

                                    $seleccionada = (
                                        $ciudad_id == $ciudad_item["id"]
                                    );
                                    ?>

                                    <option
                                        value="<?= (int)$ciudad_item["id"] ?>"
                                        <?= $seleccionada ? "selected" : "" ?>
                                    >

                                        <?= htmlspecialchars($nombre_ciudad) ?>

                                        <?= $ciudad_item["estado"] === "inactiva" ? " (Inactiva)" : "" ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="campo">

                            <label>Modalidad</label>

                            <select name="modalidad">

                                <option value="">
                                    Seleccionar modalidad
                                </option>

                                <?php foreach ($modalidades as $opcion): ?>

                                    <option
                                        value="<?= htmlspecialchars($opcion) ?>"
                                        <?= $modalidad === $opcion ? "selected" : "" ?>
                                    >
                                        <?= htmlspecialchars($opcion) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="campo">

                            <label>Estado</label>

                            <select name="estado">

                                <option value="planeado" <?= $estado === "planeado" ? "selected" : "" ?>>
                                    Planeado
                                </option>

                                <option value="abierto" <?= $estado === "abierto" ? "selected" : "" ?>>
                                    Abierto para reservas
                                </option>

                                <option value="en_curso" <?= $estado === "en_curso" ? "selected" : "" ?>>
                                    En curso
                                </option>

                                <option value="finalizado" <?= $estado === "finalizado" ? "selected" : "" ?>>
                                    Finalizado
                                </option>

                                <option value="cancelado" <?= $estado === "cancelado" ? "selected" : "" ?>>
                                    Cancelado
                                </option>

                            </select>

                        </div>

                        <div class="campo">

                            <label>Fecha de salida *</label>

                            <input
                                type="date"
                                name="fecha_salida"
                                value="<?= htmlspecialchars($fecha_salida) ?>"
                                required
                            >

                        </div>

                        <div class="campo">

                            <label>Fecha de regreso</label>

                            <input
                                type="date"
                                name="fecha_regreso"
                                value="<?= htmlspecialchars($fecha_regreso) ?>"
                            >

                        </div>

                        <div class="campo completo">

                            <label>Descripción u observaciones</label>

                            <textarea name="descripcion"><?= htmlspecialchars($descripcion) ?></textarea>

                        </div>

                    </div>

                    <div class="botones">

                        <button type="submit" class="btn-guardar">
                            Guardar cambios
                        </button>

                        <a href="listar.php" class="btn-volver">
                            Cancelar
                        </a>

                    </div>

                </form>

            </div>

        </section>

    </main>

</div>

</body>
</html>
