
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

$error = "";

$ciudad_id = 0;
$destino = "";
$modalidad = "";
$fecha_salida = "";
$fecha_regreso = "";
$descripcion = "";
$estado = "planeado";
$capacidad_bus = "";

/* =====================================================
   CONSULTAR CIUDADES ACTIVAS
===================================================== */

$ciudades = [];

$sql_ciudades = "
    SELECT id, nombre, departamento
    FROM ciudades
    WHERE estado = 'activa'
    ORDER BY nombre ASC
";

$resultado_ciudades = $conexion->query($sql_ciudades);

if ($resultado_ciudades) {
    while ($fila = $resultado_ciudades->fetch_assoc()) {
        $ciudades[] = $fila;
    }
}

/* =====================================================
   PROCESAR FORMULARIO
===================================================== */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $ciudad_id = filter_input(
        INPUT_POST,
        "ciudad_id",
        FILTER_VALIDATE_INT
    ) ?: 0;

    $modalidad = trim($_POST["modalidad"] ?? "");
    $fecha_salida = trim($_POST["fecha_salida"] ?? "");
    $fecha_regreso = trim($_POST["fecha_regreso"] ?? "");
    $descripcion = trim($_POST["descripcion"] ?? "");
    $estado = trim($_POST["estado"] ?? "planeado");

    $capacidad_bus = trim($_POST["capacidad_bus"] ?? "");

    $estados_permitidos = [
        "planeado",
        "abierto",
        "en_curso",
        "finalizado",
        "cancelado"
    ];

    /* Validar ciudad */

    if ($ciudad_id <= 0) {

        $error = "Debes seleccionar una ciudad.";

    } else {

        $consulta_ciudad = $conexion->prepare("
            SELECT nombre
            FROM ciudades
            WHERE id = ?
              AND estado = 'activa'
            LIMIT 1
        ");

        $consulta_ciudad->bind_param("i", $ciudad_id);
        $consulta_ciudad->execute();

        $resultado_ciudad = $consulta_ciudad->get_result();
        $ciudad = $resultado_ciudad->fetch_assoc();

        $consulta_ciudad->close();

        if (!$ciudad) {
            $error = "La ciudad seleccionada no existe o está inactiva.";
        } else {
            $destino = $ciudad["nombre"];
        }
    }

    /* Validar estado */

    if (
        $error === "" &&
        !in_array($estado, $estados_permitidos, true)
    ) {
        $error = "El estado seleccionado no es válido.";
    }

    /* Validar capacidad del bus */

    if ($error === "") {

        if (
            $capacidad_bus === "" ||
            !ctype_digit($capacidad_bus) ||
            (int)$capacidad_bus <= 0
        ) {

            $error = "Debes ingresar una capacidad de bus válida, mayor que cero.";

        } else {

            $capacidad_bus = (int)$capacidad_bus;
        }
    }

    /* Validar fechas */

    if ($error === "") {

        $salida = DateTime::createFromFormat(
            "Y-m-d",
            $fecha_salida
        );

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
       GUARDAR VIAJE
    ===================================================== */

    if ($error === "") {

        $fecha_regreso_db = $fecha_regreso !== ""
            ? $fecha_regreso
            : null;

        $sql = "
            INSERT INTO viajes
            (
                destino,
                ciudad_id,
                modalidad,
                fecha_salida,
                fecha_regreso,
                descripcion,
                estado,
                capacidad_bus
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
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
            $capacidad_bus
        );

        if ($stmt->execute()) {

            $_SESSION["mensaje_viaje"] = "Viaje registrado correctamente.";
            $_SESSION["tipo_mensaje"] = "success";

            $stmt->close();

            header("Location: listar.php");
            exit;

        } else {

            $error = "No fue posible registrar el viaje. Verifica la información e inténtalo nuevamente.";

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

<title>Registrar viaje</title>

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

.ayuda {
    font-size: 12px;
    color: #64748b;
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

            <h2>Registrar viaje</h2>

            <span>
                <?= htmlspecialchars(
                    $_SESSION["nombre"] ?? "Usuario",
                    ENT_QUOTES,
                    "UTF-8"
                ) ?>
            </span>

        </header>

        <section class="seccion">

            <h2>Información del viaje</h2>

            <p>Completa los datos para crear un nuevo viaje.</p>

            <div class="formulario-contenedor">

                <?php if ($error !== ""): ?>

                    <div class="error">
                        <?= htmlspecialchars(
                            $error,
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>
                    </div>

                <?php endif; ?>

                <?php if (count($ciudades) === 0): ?>

                    <div class="error">
                        No hay ciudades activas registradas.
                        Primero debes registrar una ciudad en el módulo Ciudades.
                    </div>

                    <div class="botones">

                        <a href="../ciudades/crear.php" class="btn-volver">
                            Registrar ciudad
                        </a>

                        <a href="listar.php" class="btn-volver">
                            Volver
                        </a>

                    </div>

                <?php else: ?>

                    <form method="POST">

                        <div class="formulario-grid">

                            <div class="campo completo">

                                <label>Ciudad de destino *</label>

                                <select name="ciudad_id" required>

                                    <option value="">
                                        Seleccionar ciudad
                                    </option>

                                    <?php foreach ($ciudades as $ciudad_item): ?>

                                        <?php

                                        $texto_ciudad = $ciudad_item["nombre"];

                                        if (!empty($ciudad_item["departamento"])) {
                                            $texto_ciudad .= " - " . $ciudad_item["departamento"];
                                        }

                                        ?>

                                        <option
                                            value="<?= (int)$ciudad_item["id"] ?>"
                                            <?= $ciudad_id == $ciudad_item["id"] ? "selected" : "" ?>
                                        >
                                            <?= htmlspecialchars(
                                                $texto_ciudad,
                                                ENT_QUOTES,
                                                "UTF-8"
                                            ) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                                <span class="ayuda">
                                    Las ciudades se administran desde el módulo Ciudades.
                                </span>

                            </div>

                            <div class="campo">

                                <label>Modalidad</label>

                                <select name="modalidad">

                                    <option value="">
                                        Seleccionar modalidad
                                    </option>

                                    <option value="Excursión" <?= $modalidad === "Excursión" ? "selected" : "" ?>>
                                        Excursión
                                    </option>

                                    <option value="Paquete turístico" <?= $modalidad === "Paquete turístico" ? "selected" : "" ?>>
                                        Paquete turístico
                                    </option>

                                    <option value="Plan terrestre" <?= $modalidad === "Plan terrestre" ? "selected" : "" ?>>
                                        Plan terrestre
                                    </option>

                                    <option value="Plan aéreo" <?= $modalidad === "Plan aéreo" ? "selected" : "" ?>>
                                        Plan aéreo
                                    </option>

                                    <option value="Otro" <?= $modalidad === "Otro" ? "selected" : "" ?>>
                                        Otro
                                    </option>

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
                                    value="<?= htmlspecialchars($fecha_salida, ENT_QUOTES, "UTF-8") ?>"
                                    required
                                >

                            </div>

                            <div class="campo">

                                <label>Fecha de regreso</label>

                                <input
                                    type="date"
                                    name="fecha_regreso"
                                    value="<?= htmlspecialchars($fecha_regreso, ENT_QUOTES, "UTF-8") ?>"
                                >

                            </div>

                            <div class="campo completo">

                                <label>Capacidad del bus *</label>

                                <input
                                    type="number"
                                    name="capacidad_bus"
                                    min="1"
                                    step="1"
                                    value="<?= htmlspecialchars((string)$capacidad_bus, ENT_QUOTES, "UTF-8") ?>"
                                    placeholder="Ejemplo: 40"
                                    required
                                >

                                <span class="ayuda">
                                    Ingresa la cantidad total de puestos disponibles para este viaje.
                                </span>

                            </div>

                            <div class="campo completo">

                                <label>Descripción u observaciones</label>

                                <textarea
                                    name="descripcion"
                                    placeholder="Información adicional del viaje..."
                                ><?= htmlspecialchars(
                                    $descripcion,
                                    ENT_QUOTES,
                                    "UTF-8"
                                ) ?></textarea>

                            </div>

                        </div>

                        <div class="botones">

                            <button type="submit" class="btn-guardar">
                                Guardar viaje
                            </button>

                            <a href="listar.php" class="btn-volver">
                                Cancelar
                            </a>

                        </div>

                    </form>

                <?php endif; ?>

            </div>

        </section>

    </main>

</div>

</body>
</html>
