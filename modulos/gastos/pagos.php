
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$error = "";

$gasto_id = (int)($_GET["gasto_id"] ?? $_POST["gasto_id"] ?? 0);

if ($gasto_id <= 0) {
    header("Location: listar.php");
    exit;
}

/* =====================================================
   CONSULTAR GASTO Y PAGOS
===================================================== */

function consultarGastoPago($conexion, $id) {

    $sql = "SELECT
                g.id,
                g.concepto,
                g.valor_total,
                g.viaje_id,
                v.destino,
                pr.nombre AS proveedor,
                COALESCE(pagos.total_pagado, 0) AS total_pagado
            FROM gastos_viaje g
            INNER JOIN viajes v
                ON v.id = g.viaje_id
            LEFT JOIN proveedores pr
                ON pr.id = g.proveedor_id
            LEFT JOIN (
                SELECT gasto_id, SUM(valor) AS total_pagado
                FROM pagos_proveedores
                GROUP BY gasto_id
            ) pagos
                ON pagos.gasto_id = g.id
            WHERE g.id = ?
            LIMIT 1";

    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();

    $resultado = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $resultado;
}

/* =====================================================
   REGISTRAR PAGO
===================================================== */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $cuenta_id = (int)($_POST["cuenta_id"] ?? 0);
    $valor = trim($_POST["valor"] ?? "");
    $referencia = trim($_POST["referencia"] ?? "");
    $observaciones = trim($_POST["observaciones"] ?? "");

    if ($cuenta_id <= 0) {

        $error = "Selecciona la cuenta de donde salió el dinero.";

    } elseif ($valor === "" || !is_numeric($valor)) {

        $error = "Ingresa un valor de pago válido.";

    } elseif ((float)$valor <= 0) {

        $error = "El pago debe ser mayor que cero.";

    } else {

        $valor_pago = round((float)$valor, 2);

        try {

            $conexion->begin_transaction();

            /* =============================================
               BLOQUEAR EL GASTO
            ============================================= */

            $stmt = $conexion->prepare(
                "SELECT valor_total
                 FROM gastos_viaje
                 WHERE id = ?
                 FOR UPDATE"
            );

            $stmt->bind_param("i", $gasto_id);
            $stmt->execute();

            $gasto_bloqueado = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$gasto_bloqueado) {
                throw new Exception("No se encontró el gasto seleccionado.");
            }

            $total_gasto = round(
                (float)$gasto_bloqueado["valor_total"],
                2
            );

            /* =============================================
               CONSULTAR PAGOS ANTERIORES
            ============================================= */

            $stmt = $conexion->prepare(
                "SELECT COALESCE(SUM(valor), 0) AS total_pagado
                 FROM pagos_proveedores
                 WHERE gasto_id = ?"
            );

            $stmt->bind_param("i", $gasto_id);
            $stmt->execute();

            $resultado_pagado = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            $total_pagado = round(
                (float)$resultado_pagado["total_pagado"],
                2
            );

            $saldo = round($total_gasto - $total_pagado, 2);

            /* =============================================
               VERIFICAR CUENTA
            ============================================= */

            $stmt = $conexion->prepare(
                "SELECT id
                 FROM cuentas
                 WHERE id = ?
                 AND estado = 1
                 LIMIT 1"
            );

            $stmt->bind_param("i", $cuenta_id);
            $stmt->execute();

            $cuenta_valida = $stmt->get_result()->num_rows > 0;

            $stmt->close();

            if (!$cuenta_valida) {

                throw new Exception(
                    "La cuenta seleccionada no existe o está inactiva."
                );

            } elseif ($saldo <= 0) {

                throw new Exception(
                    "Este gasto ya está completamente pagado."
                );

            } elseif ($valor_pago > $saldo) {

                throw new Exception(
                    "El pago supera el saldo pendiente de $" .
                    number_format($saldo, 0, ",", ".")
                );

            } else {

                /* =============================================
                   GUARDAR PAGO
                ============================================= */

                $sql = "INSERT INTO pagos_proveedores
                        (
                            gasto_id,
                            cuenta_id,
                            valor,
                            referencia,
                            observaciones
                        )
                        VALUES (?, ?, ?, ?, ?)";

                $stmt = $conexion->prepare($sql);

                $stmt->bind_param(
                    "iidss",
                    $gasto_id,
                    $cuenta_id,
                    $valor_pago,
                    $referencia,
                    $observaciones
                );

                $stmt->execute();
                $stmt->close();

                $conexion->commit();

                $_SESSION["mensaje_gasto"] =
                    "Pago al proveedor registrado correctamente.";

                $_SESSION["tipo_mensaje_gasto"] = "success";

                header("Location: pagos.php?gasto_id=" . $gasto_id);
                exit;
            }

        } catch (Throwable $e) {

            try {
                $conexion->rollback();
            } catch (Throwable $rollback_error) {
                // No interrumpir la página si falla el rollback.
            }

            $error = $e->getMessage();
        }
    }
}

/* =====================================================
   CONSULTAR INFORMACIÓN ACTUALIZADA
===================================================== */

$gasto = consultarGastoPago($conexion, $gasto_id);

if (!$gasto) {
    header("Location: listar.php");
    exit;
}

$total_gasto = (float)$gasto["valor_total"];
$total_pagado = (float)$gasto["total_pagado"];

$pendiente = max(0, round($total_gasto - $total_pagado, 2));

/* =====================================================
   CONSULTAR CUENTAS ACTIVAS
===================================================== */

$resultado_cuentas = $conexion->query(
    "SELECT id, nombre
     FROM cuentas
     WHERE estado = 1
     ORDER BY nombre ASC"
);

$cuentas = [];

while ($cuenta = $resultado_cuentas->fetch_assoc()) {
    $cuentas[] = $cuenta;
}

/* =====================================================
   HISTORIAL DE PAGOS
===================================================== */

$sql = "SELECT
            pp.id,
            pp.valor,
            pp.fecha_pago,
            pp.referencia,
            pp.observaciones,
            c.nombre AS cuenta
        FROM pagos_proveedores pp
        INNER JOIN cuentas c
            ON c.id = pp.cuenta_id
        WHERE pp.gasto_id = ?
        ORDER BY pp.fecha_pago DESC, pp.id DESC";

$stmt_historial = $conexion->prepare($sql);
$stmt_historial->bind_param("i", $gasto_id);
$stmt_historial->execute();

$pagos = $stmt_historial->get_result();

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pagos a proveedores</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

        .informacion {
            background: white;
            padding: 22px;
            border-radius: 12px;
            margin: 20px 0;
            border: 1px solid #e5eaf0;
        }

        .informacion p {
            margin: 10px 0;
            color: #334155;
        }

        .resumen {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin: 20px 0;
        }

        .tarjeta {
            background: white;
            padding: 20px;
            border-radius: 12px;
            border: 1px solid #e5eaf0;
        }

        .tarjeta span {
            color: #718096;
            font-size: 13px;
        }

        .tarjeta h2 {
            margin: 12px 0 0;
            color: #10213b;
            font-size: 22px;
        }

        .verde {
            color: #15803d !important;
        }

        .rojo {
            color: #dc2626 !important;
        }

        .formulario {
            background: white;
            padding: 25px;
            border-radius: 12px;
            max-width: 750px;
            margin: 25px 0;
            border: 1px solid #e5eaf0;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
        }

        .campo {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .completo {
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
            min-height: 85px;
            resize: vertical;
        }

        .btn {
            display: inline-block;
            padding: 11px 17px;
            border-radius: 7px;
            text-decoration: none;
            border: none;
            cursor: pointer;
            font-weight: 600;
        }

        .guardar {
            background: #10213b;
            color: white;
        }

        .guardar:hover {
            background: #1e3a5f;
        }

        .volver {
            background: #e9edf3;
            color: #26364d;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
            padding: 13px;
            border-radius: 7px;
            margin-bottom: 18px;
        }

        .completado {
            background: #dcfce7;
            color: #166534;
            padding: 18px;
            border-radius: 9px;
            margin: 20px 0;
        }

        .sin-cuentas {
            background: #fff7ed;
            color: #9a3412;
            padding: 13px;
            border-radius: 7px;
            margin-top: 12px;
        }

        .tabla-contenedor {
            overflow-x: auto;
            background: white;
            border-radius: 10px;
            border: 1px solid #e5eaf0;
        }

        .tabla-contenedor table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        .tabla-contenedor th,
        .tabla-contenedor td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }

        .tabla-contenedor th {
            background: #f3f6fa;
            color: #26364d;
            font-size: 12px;
            text-transform: uppercase;
        }

        .tabla-contenedor td {
            color: #475569;
            font-size: 13px;
        }

        .tabla-contenedor tbody tr:last-child td {
            border-bottom: none;
        }

        @media(max-width:800px) {
            .resumen {
                grid-template-columns: 1fr;
            }
        }

        @media(max-width:600px) {
            .grid {
                grid-template-columns: 1fr;
            }

            .completo {
                grid-column: auto;
            }

            .botones {
                display: flex;
                flex-direction: column;
                gap: 10px;
            }

            .botones .btn {
                text-align: center;
            }
        }

    </style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">

            <h2>Pagos a proveedores</h2>

            <span>
                <?php echo htmlspecialchars($_SESSION["nombre"] ?? "Usuario"); ?>
            </span>

        </header>

        <section class="seccion">

            <h2>Control de pagos</h2>

            <!-- INFORMACIÓN DEL GASTO -->

            <div class="informacion">

                <p>
                    <strong>Viaje:</strong>
                    <?php echo htmlspecialchars($gasto["destino"]); ?>
                </p>

                <p>
                    <strong>Concepto:</strong>
                    <?php echo htmlspecialchars($gasto["concepto"]); ?>
                </p>

                <p>
                    <strong>Proveedor:</strong>
                    <?php echo htmlspecialchars($gasto["proveedor"] ?: "Sin proveedor"); ?>
                </p>

            </div>

            <!-- RESUMEN -->

            <div class="resumen">

                <div class="tarjeta">

                    <span>Valor total del gasto</span>

                    <h2>
                        $<?php echo number_format($total_gasto, 0, ",", "."); ?>
                    </h2>

                </div>

                <div class="tarjeta">

                    <span>Total pagado</span>

                    <h2 class="verde">
                        $<?php echo number_format($total_pagado, 0, ",", "."); ?>
                    </h2>

                </div>

                <div class="tarjeta">

                    <span>Saldo pendiente</span>

                    <h2 class="rojo">
                        $<?php echo number_format($pendiente, 0, ",", "."); ?>
                    </h2>

                </div>

            </div>

            <!-- ERROR -->

            <?php if ($error !== ""): ?>

                <div class="error">
                    <?php echo htmlspecialchars($error); ?>
                </div>

            <?php endif; ?>

            <!-- FORMULARIO DE PAGO -->

            <?php if ($pendiente > 0): ?>

                <?php if (count($cuentas) > 0): ?>

                    <div class="formulario">

                        <h2>Registrar nuevo pago</h2>

                        <form method="POST">

                            <input
                                type="hidden"
                                name="gasto_id"
                                value="<?php echo $gasto_id; ?>"
                            >

                            <div class="grid">

                                <div class="campo completo">

                                    <label>Cuenta de donde salió el dinero *</label>

                                    <select name="cuenta_id" required>

                                        <option value="">Seleccionar cuenta</option>

                                        <?php foreach ($cuentas as $cuenta): ?>

                                            <option value="<?php echo (int)$cuenta["id"]; ?>">
                                                <?php echo htmlspecialchars($cuenta["nombre"]); ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                </div>

                                <div class="campo completo">

                                    <label>Valor del pago *</label>

                                    <input
                                        type="number"
                                        name="valor"
                                        min="0.01"
                                        max="<?php echo htmlspecialchars((string)$pendiente); ?>"
                                        step="0.01"
                                        placeholder="Ej: 200000"
                                        required
                                    >

                                    <small>
                                        Saldo pendiente:
                                        $<?php echo number_format($pendiente, 0, ",", "."); ?>
                                    </small>

                                </div>

                                <div class="campo completo">

                                    <label>Referencia del pago</label>

                                    <input
                                        type="text"
                                        name="referencia"
                                        maxlength="100"
                                        placeholder="Número de comprobante"
                                    >

                                </div>

                                <div class="campo completo">

                                    <label>Observaciones</label>

                                    <textarea
                                        name="observaciones"
                                        placeholder="Detalles adicionales del pago..."
                                    ></textarea>

                                </div>

                            </div>

                            <div class="botones" style="margin-top:22px;">

                                <button type="submit" class="btn guardar">
                                    Guardar pago
                                </button>

                                <a
                                    href="listar.php?viaje_id=<?php echo (int)$gasto["viaje_id"]; ?>"
                                    class="btn volver"
                                >
                                    Volver a gastos
                                </a>

                            </div>

                        </form>

                    </div>

                <?php else: ?>

                    <div class="sin-cuentas">
                        No hay cuentas activas disponibles para registrar el pago.
                    </div>

                <?php endif; ?>

            <?php else: ?>

                <div class="completado">

                    <strong>Gasto completamente pagado.</strong>

                    <p>
                        No queda ningún saldo pendiente para este gasto.
                    </p>

                </div>

            <?php endif; ?>

            <!-- HISTORIAL -->

            <h2 style="margin-top:30px;">Historial de pagos</h2>

            <div class="tabla-contenedor">

                <table>

                    <thead>

                        <tr>
                            <th>#</th>
                            <th>Fecha</th>
                            <th>Cuenta</th>
                            <th>Valor pagado</th>
                            <th>Referencia</th>
                            <th>Observaciones</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if ($pagos->num_rows > 0): ?>

                            <?php $numero = 1; ?>

                            <?php while ($pago = $pagos->fetch_assoc()): ?>

                                <tr>

                                    <td>
                                        <?php echo $numero++; ?>
                                    </td>

                                    <td>
                                        <?php echo date("d/m/Y h:i A", strtotime($pago["fecha_pago"])); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($pago["cuenta"]); ?>
                                    </td>

                                    <td style="color:#15803d;font-weight:700;">
                                        $<?php echo number_format((float)$pago["valor"], 0, ",", "."); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($pago["referencia"] ?: "-"); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($pago["observaciones"] ?: "-"); ?>
                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="6" style="text-align:center;padding:25px;">
                                    Todavía no hay pagos registrados para este gasto.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <div style="margin-top:25px;">

                <a
                    href="listar.php?viaje_id=<?php echo (int)$gasto["viaje_id"]; ?>"
                    class="btn volver"
                >
                    ← Volver a gastos
                </a>

            </div>

        </section>

    </main>

</div>

</body>
</html>

<?php

$stmt_historial->close();
$conexion->close();

?>
