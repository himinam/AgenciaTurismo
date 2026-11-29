
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$error = "";
$transaccion_activa = false;

/* =====================================================
   IDENTIFICAR PASAJERO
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
   CONSULTAR PASAJERO
===================================================== */

$stmt = $conexion->prepare("
    SELECT *
    FROM pasajeros
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $id);
$stmt->execute();

$pasajero = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$pasajero) {
    header("Location: listar.php");
    exit;
}

/* =====================================================
   CONSULTAR VIAJES DISPONIBLES

   Se conservan los viajes activos y el viaje actual,
   aunque ya no esté disponible para nuevos registros.
===================================================== */

$stmt = $conexion->prepare("
    SELECT
        id,
        destino,
        fecha_salida
    FROM viajes
    WHERE estado IN ('planeado', 'abierto')
       OR id = ?
    ORDER BY fecha_salida ASC
");

$stmt->bind_param("i", $pasajero["viaje_id"]);
$stmt->execute();

$resultado_viajes = $stmt->get_result();

$viajes = [];

while ($fila = $resultado_viajes->fetch_assoc()) {
    $viajes[] = $fila;
}

$stmt->close();

/* =====================================================
   DATOS INICIALES
===================================================== */

$viaje_id = (int)$pasajero["viaje_id"];

$nombre = $pasajero["nombre"] ?? "";
$cedula = $pasajero["cedula"] ?? "";
$telefono = $pasajero["telefono"] ?? "";

$precio_cupo = (float)($pasajero["precio_cupo"] ?? 0);

$cantidad_ninos = (int)($pasajero["cantidad_ninos"] ?? 0);

$cantidad_ninos_mayores = (int)(
    $pasajero["cantidad_ninos_mayores"] ?? 0
);

$valor_seguro_nino = (float)(
    $pasajero["valor_seguro_nino"] ?? 0
);

$total_seguro_ninos = (float)(
    $pasajero["total_seguro_ninos"] ?? 0
);

$precio_venta = (float)$pasajero["precio_venta"];

if ($precio_cupo <= 0 && $cantidad_ninos_mayores == 0) {
    $precio_cupo = $precio_venta;
}

$observaciones = $pasajero["observaciones"] ?? "";
$estado = $pasajero["estado"] ?? "inscrito";

/* =====================================================
   ACTUALIZAR PASAJERO
===================================================== */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $viaje_id = (int)($_POST["viaje_id"] ?? 0);

    $nombre = trim($_POST["nombre"] ?? "");
    $cedula = trim($_POST["cedula"] ?? "");
    $telefono = trim($_POST["telefono"] ?? "");

    $precio_cupo = trim($_POST["precio_cupo"] ?? "");

    $cantidad_ninos = trim($_POST["cantidad_ninos"] ?? "0");

    $cantidad_ninos_mayores = trim(
        $_POST["cantidad_ninos_mayores"] ?? "0"
    );

    $valor_seguro_nino = trim(
        $_POST["valor_seguro_nino"] ?? "0"
    );

    $observaciones = trim($_POST["observaciones"] ?? "");
    $estado = trim($_POST["estado"] ?? "");

    /* =============================================
       VALIDACIONES
    ============================================= */

    if (
        $viaje_id <= 0 ||
        $nombre === "" ||
        $precio_cupo === "" ||
        $cantidad_ninos === "" ||
        $cantidad_ninos_mayores === "" ||
        $valor_seguro_nino === ""
    ) {

        $error = "Completa los campos obligatorios.";

    } elseif (
        !is_numeric($precio_cupo) ||
        !is_finite((float)$precio_cupo) ||
        (float)$precio_cupo <= 0 ||
        !ctype_digit($cantidad_ninos) ||
        !ctype_digit($cantidad_ninos_mayores) ||
        !is_numeric($valor_seguro_nino) ||
        !is_finite((float)$valor_seguro_nino) ||
        (float)$valor_seguro_nino < 0
    ) {

        $error = "Verifica los valores ingresados. El precio del cupo debe ser mayor que cero.";

    } elseif (
        (int)$cantidad_ninos > 0 &&
        (float)$valor_seguro_nino <= 0
    ) {

        $error = "Ingresa el valor del seguro de los niños menores de 5 años.";

    } elseif (
        !in_array($estado, ["inscrito", "cancelado"], true)
    ) {

        $error = "El estado seleccionado no es válido.";

    } elseif (
        strlen($nombre) > 150 ||
        strlen($cedula) > 30 ||
        strlen($telefono) > 30
    ) {

        $error = "Verifica la longitud de los datos ingresados.";

    } else {

        try {

            /* =============================================
               INICIAR TRANSACCIÓN
            ============================================= */

            $conexion->begin_transaction();
            $transaccion_activa = true;

            /* =============================================
               BLOQUEAR REGISTRO DEL PASAJERO
            ============================================= */

            $stmt = $conexion->prepare("
                SELECT id
                FROM pasajeros
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->bind_param("i", $id);
            $stmt->execute();

            $pasajero_existe = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$pasajero_existe) {
                throw new Exception(
                    "El pasajero ya no existe."
                );
            }

            /* =============================================
               VERIFICAR VIAJE SELECCIONADO

               Permite viajes activos y el viaje actual
               del pasajero.
            ============================================= */

            $stmt = $conexion->prepare("
                SELECT id
                FROM viajes
                WHERE id = ?
                  AND (
                      estado IN ('planeado', 'abierto')
                      OR id = ?
                  )
                FOR UPDATE
            ");

            $stmt->bind_param(
                "ii",
                $viaje_id,
                $pasajero["viaje_id"]
            );

            $stmt->execute();

            $viaje_existe = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$viaje_existe) {
                throw new Exception(
                    "El viaje seleccionado no está disponible."
                );
            }

            /* =============================================
               CALCULAR VALORES

               Adulto responsable:
               1 cupo completo.

               Niños menores de 5 años:
               Solo seguro.

               Niños de 5 años o más:
               1 cupo completo cada uno.
            ============================================= */

            $precio_cupo = (float)$precio_cupo;

            $cantidad_ninos = (int)$cantidad_ninos;

            $cantidad_ninos_mayores = (int)$cantidad_ninos_mayores;

            $valor_seguro_nino = (float)$valor_seguro_nino;

            // Seguro únicamente para niños menores de 5 años.
            $total_seguro_ninos =
                $cantidad_ninos * $valor_seguro_nino;

            // Adulto responsable + niños de 5 años o más.
            $cantidad_cupos = 1 + $cantidad_ninos_mayores;

            // Total de cupos completos.
            $total_cupos = $cantidad_cupos * $precio_cupo;

            // Total que debe pagar la familia.
            $precio_venta = $total_cupos + $total_seguro_ninos;

            // Cantidad total de personas.
            $cantidad_personas =
                1 + $cantidad_ninos + $cantidad_ninos_mayores;

            if (
                !is_finite($total_seguro_ninos) ||
                !is_finite($total_cupos) ||
                !is_finite($precio_venta) ||
                $precio_venta <= 0
            ) {
                throw new Exception(
                    "No fue posible calcular correctamente el total de la familia."
                );
            }

            /* =============================================
               CONSULTAR PAGOS REALIZADOS
            ============================================= */

            $stmt = $conexion->prepare("
                SELECT COALESCE(SUM(valor), 0) AS total
                FROM pagos_pasajeros
                WHERE pasajero_id = ?
            ");

            $stmt->bind_param("i", $id);
            $stmt->execute();

            $total_pagado = (float)$stmt
                ->get_result()
                ->fetch_assoc()["total"];

            $stmt->close();

            /* =============================================
               VALIDAR SALDO
            ============================================= */

            if ($precio_venta < $total_pagado) {

                throw new Exception(
                    "El total no puede ser inferior a lo que ya ha pagado la familia: $" .
                    number_format($total_pagado, 0, ",", ".")
                );
            }

            /* =============================================
               ACTUALIZAR PASAJERO
            ============================================= */

            $sql = "
                UPDATE pasajeros
                SET
                    viaje_id = ?,
                    nombre = ?,
                    cedula = ?,
                    telefono = ?,
                    precio_venta = ?,
                    precio_cupo = ?,
                    cantidad_ninos = ?,
                    cantidad_ninos_mayores = ?,
                    valor_seguro_nino = ?,
                    total_seguro_ninos = ?,
                    observaciones = ?,
                    estado = ?
                WHERE id = ?
            ";

            $stmt = $conexion->prepare($sql);

            $stmt->bind_param(
                "isssddiiddssi",
                $viaje_id,
                $nombre,
                $cedula,
                $telefono,
                $precio_venta,
                $precio_cupo,
                $cantidad_ninos,
                $cantidad_ninos_mayores,
                $valor_seguro_nino,
                $total_seguro_ninos,
                $observaciones,
                $estado,
                $id
            );

            $stmt->execute();
            $stmt->close();

            /* =============================================
               CONFIRMAR ACTUALIZACIÓN
            ============================================= */

            $conexion->commit();
            $transaccion_activa = false;

            $_SESSION["mensaje_pasajero"] =
                "Pasajero actualizado correctamente.";

            $_SESSION["tipo_mensaje_pasajero"] = "success";

            header("Location: listar.php?viaje_id=" . $viaje_id);
            exit;

        } catch (Throwable $e) {

            if ($transaccion_activa) {

                try {
                    $conexion->rollback();
                } catch (Throwable $errorRollback) {
                    // Se conserva el error original.
                }

                $transaccion_activa = false;
            }

            $error = $e->getMessage();
        }
    }
}

/* =====================================================
   FUNCION PARA MOSTRAR VALORES
===================================================== */

function escapar($valor) {

    return htmlspecialchars(
        (string)($valor ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );

}

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Editar pasajero</title>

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
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}

.campo {
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 0;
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

.campo input:focus,
.campo select:focus,
.campo textarea:focus {
    outline: none;
    border-color: #315f91;
    box-shadow: 0 0 0 3px rgba(49, 95, 145, 0.10);
}

.campo textarea {
    min-height: 100px;
    resize: vertical;
}

.campo small {
    color: #718096;
    line-height: 1.5;
}

.seccion-ninos {
    grid-column: 1 / -1;
    background: #f5f7fb;
    padding: 18px;
    border-radius: 9px;
    border: 1px solid #e1e7ef;
}

.seccion-ninos h3 {
    margin-top: 0;
    color: #26364d;
}

.seccion-ninos p {
    color: #526176;
    font-size: 14px;
}

.seccion-ninos hr {
    border: 0;
    border-top: 1px solid #dce2ea;
    margin: 22px 0;
}

.total-familia {
    grid-column: 1 / -1;
    background: #edf3fb;
    padding: 18px;
    border-radius: 9px;
}

.total-familia p {
    margin: 7px 0;
    display: flex;
    justify-content: space-between;
    gap: 15px;
}

.total-familia strong {
    color: #10213b;
    text-align: right;
}

.total-familia .total-principal {
    font-size: 19px;
    margin-top: 15px;
    padding-top: 13px;
    border-top: 1px solid #d4deeb;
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

.btn-guardar:hover {
    background: #1b365d;
}

.btn-volver {
    background: #e9edf3;
    color: #26364d;
    padding: 12px 22px;
    border-radius: 7px;
    text-decoration: none;
    text-align: center;
}

.error {
    background: #fee2e2;
    color: #991b1b;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
    line-height: 1.5;
}

@media(max-width: 650px) {

    .formulario-grid {
        grid-template-columns: 1fr;
    }

    .campo.completo,
    .seccion-ninos,
    .total-familia {
        grid-column: 1;
    }

    .formulario-contenedor {
        padding: 18px;
    }

    .botones {
        flex-direction: column;
    }

    .btn-guardar,
    .btn-volver {
        width: 100%;
        box-sizing: border-box;
    }

}

</style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">

            <h2>Editar pasajero</h2>

            <span>
                <?php echo escapar($_SESSION["nombre"] ?? "Usuario"); ?>
            </span>

        </header>

        <section class="seccion">

            <h2>Modificar información</h2>

            <p>
                Actualiza los datos del adulto responsable y los niños que lleva.
            </p>

            <div class="formulario-contenedor">

                <?php if ($error !== ""): ?>

                    <div class="error">
                        <?php echo escapar($error); ?>
                    </div>

                <?php endif; ?>

                <form method="POST">

                    <input
                        type="hidden"
                        name="id"
                        value="<?php echo (int)$id; ?>"
                    >

                    <div class="formulario-grid">

                        <div class="campo completo">

                            <label>Viaje *</label>

                            <select name="viaje_id" required>

                                <?php foreach ($viajes as $viaje): ?>

                                    <option
                                        value="<?php echo (int)$viaje["id"]; ?>"
                                        <?php echo ($viaje_id == $viaje["id"]) ? "selected" : ""; ?>
                                    >

                                        <?php
                                        echo escapar(
                                            $viaje["destino"] . " - " .
                                            date("d/m/Y", strtotime($viaje["fecha_salida"]))
                                        );
                                        ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="campo completo">

                            <label>Nombre del adulto responsable *</label>

                            <input
                                type="text"
                                name="nombre"
                                maxlength="150"
                                value="<?php echo escapar($nombre); ?>"
                                required
                            >

                        </div>

                        <div class="campo">

                            <label>Cédula o documento</label>

                            <input
                                type="text"
                                name="cedula"
                                maxlength="30"
                                value="<?php echo escapar($cedula); ?>"
                            >

                        </div>

                        <div class="campo">

                            <label>Teléfono</label>

                            <input
                                type="text"
                                name="telefono"
                                maxlength="30"
                                value="<?php echo escapar($telefono); ?>"
                            >

                        </div>

                        <div class="campo completo">

                            <label>Precio del cupo *</label>

                            <input
                                type="number"
                                id="precio_cupo"
                                name="precio_cupo"
                                min="0.01"
                                step="0.01"
                                value="<?php echo escapar($precio_cupo); ?>"
                                required
                            >

                            <small>
                                Este valor se cobra al adulto responsable y a cada niño de 5 años en adelante.
                            </small>

                        </div>

                        <div class="seccion-ninos">

                            <h3>Niños menores de 5 años</h3>

                            <p>
                                Pagan solamente el seguro. No pagan cupo.
                            </p>

                            <div class="formulario-grid">

                                <div class="campo">

                                    <label>Cantidad de niños</label>

                                    <input
                                        type="number"
                                        id="cantidad_ninos"
                                        name="cantidad_ninos"
                                        min="0"
                                        step="1"
                                        value="<?php echo escapar($cantidad_ninos); ?>"
                                    >

                                </div>

                                <div class="campo">

                                    <label>Seguro por cada niño</label>

                                    <input
                                        type="number"
                                        id="valor_seguro_nino"
                                        name="valor_seguro_nino"
                                        min="0"
                                        step="0.01"
                                        value="<?php echo escapar($valor_seguro_nino); ?>"
                                    >

                                </div>

                            </div>

                            <hr>

                            <h3>Niños de 5 años en adelante</h3>

                            <p>
                                Pagan el cupo completo, igual que un adulto.
                            </p>

                            <div class="campo">

                                <label>Cantidad de niños</label>

                                <input
                                    type="number"
                                    id="cantidad_ninos_mayores"
                                    name="cantidad_ninos_mayores"
                                    min="0"
                                    step="1"
                                    value="<?php echo escapar($cantidad_ninos_mayores); ?>"
                                >

                            </div>

                        </div>

                        <div class="total-familia">

                            <p>
                                Cupos completos:
                                <strong id="mostrar_cantidad_cupos">1</strong>
                            </p>

                            <p>
                                Total de los cupos:
                                <strong id="mostrar_cupos">$0</strong>
                            </p>

                            <p>
                                Total de seguros de menores de 5 años:
                                <strong id="mostrar_seguros">$0</strong>
                            </p>

                            <p>
                                Total de personas:
                                <strong id="mostrar_personas">1</strong>
                            </p>

                            <p class="total-principal">
                                Total a cobrar a la familia:
                                <strong id="mostrar_total">$0</strong>
                            </p>

                        </div>

                        <div class="campo">

                            <label>Estado</label>

                            <select name="estado">

                                <option
                                    value="inscrito"
                                    <?php echo ($estado === "inscrito") ? "selected" : ""; ?>
                                >
                                    Inscrito
                                </option>

                                <option
                                    value="cancelado"
                                    <?php echo ($estado === "cancelado") ? "selected" : ""; ?>
                                >
                                    Cancelado
                                </option>

                            </select>

                        </div>

                        <div class="campo completo">

                            <label>Observaciones</label>

                            <textarea name="observaciones"><?php echo escapar($observaciones); ?></textarea>

                        </div>

                    </div>

                    <div class="botones">

                        <button type="submit" class="btn-guardar">
                            Guardar cambios
                        </button>

                        <a
                            href="listar.php?viaje_id=<?php echo (int)$viaje_id; ?>"
                            class="btn-volver"
                        >
                            Cancelar
                        </a>

                    </div>

                </form>

            </div>

        </section>

    </main>

</div>

<script>

function actualizarTotal() {

    const cupo = Math.max(
        0,
        parseFloat(document.getElementById("precio_cupo").value) || 0
    );

    const menores = Math.max(
        0,
        parseInt(document.getElementById("cantidad_ninos").value, 10) || 0
    );

    const mayores = Math.max(
        0,
        parseInt(document.getElementById("cantidad_ninos_mayores").value, 10) || 0
    );

    const seguro = Math.max(
        0,
        parseFloat(document.getElementById("valor_seguro_nino").value) || 0
    );

    // Adulto responsable + niños de 5 años o más.
    const cantidadCupos = 1 + mayores;

    const totalCupos = cantidadCupos * cupo;

    // Los menores de 5 años pagan solamente seguro.
    const totalSeguros = menores * seguro;

    // Adulto responsable + todos los niños.
    const totalPersonas = 1 + menores + mayores;

    const total = totalCupos + totalSeguros;

    const formato = new Intl.NumberFormat("es-CO", {
        style: "currency",
        currency: "COP",
        maximumFractionDigits: 0
    });

    document.getElementById("mostrar_cantidad_cupos").textContent =
        cantidadCupos;

    document.getElementById("mostrar_cupos").textContent =
        formato.format(totalCupos);

    document.getElementById("mostrar_seguros").textContent =
        formato.format(totalSeguros);

    document.getElementById("mostrar_personas").textContent =
        totalPersonas;

    document.getElementById("mostrar_total").textContent =
        formato.format(total);

}

document.getElementById("precio_cupo").addEventListener("input", actualizarTotal);

document.getElementById("cantidad_ninos").addEventListener("input", actualizarTotal);

document.getElementById("cantidad_ninos_mayores").addEventListener("input", actualizarTotal);

document.getElementById("valor_seguro_nino").addEventListener("input", actualizarTotal);

actualizarTotal();

</script>

</body>
</html>

<?php
$conexion->close();
?>
