
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$error = "";

/* =====================================================
   DATOS INICIALES
===================================================== */

$pasajero_id = (int)($_GET["pasajero_id"] ?? $_POST["pasajero_id"] ?? 0);

$cuenta_id = (int)($_POST["cuenta_id"] ?? 0);
$valor = trim($_POST["valor"] ?? "");
$referencia = trim($_POST["referencia"] ?? "");
$observaciones = trim($_POST["observaciones"] ?? "");

if ($pasajero_id <= 0) {
    header("Location: ../pasajeros/listar.php");
    exit;
}

/* =====================================================
   CONSULTAR PASAJERO
===================================================== */

function consultarPasajero($conexion, $id) {

    $sql = "SELECT
                p.id,
                p.nombre,
                p.cedula,
                p.precio_venta,
                p.estado,
                p.viaje_id,
                v.destino,
                (
                    SELECT COALESCE(SUM(pp.valor), 0)
                    FROM pagos_pasajeros pp
                    WHERE pp.pasajero_id = p.id
                ) AS total_pagado
            FROM pasajeros p
            INNER JOIN viajes v ON v.id = p.viaje_id
            WHERE p.id = ?";

    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();

    $resultado = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $resultado;
}

/* =====================================================
   CONSULTAR CUENTAS ACTIVAS
===================================================== */

$resultado_cuentas = $conexion->query(
    "SELECT id, nombre
     FROM cuentas
     WHERE estado = 1
     ORDER BY id ASC"
);

$cuentas = [];

while ($cuenta = $resultado_cuentas->fetch_assoc()) {
    $cuentas[] = $cuenta;
}

/* =====================================================
   REGISTRAR ABONO
===================================================== */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if ($cuenta_id <= 0) {

        $error = "Selecciona la cuenta donde se recibió el dinero.";

    } elseif ($valor === "" || !is_numeric($valor)) {

        $error = "Ingresa un valor de abono válido.";

    } elseif ((float)$valor <= 0) {

        $error = "El valor del abono debe ser mayor que cero.";

    } else {

        $valor_pago = round((float)$valor, 2);

        try {

            $conexion->begin_transaction();

            /*
             * Bloquear el pasajero mientras se valida
             * el saldo para evitar pagos simultáneos
             * superiores al precio del viaje.
             */

            $stmt = $conexion->prepare(
                "SELECT id, precio_venta, estado
                 FROM pasajeros
                 WHERE id = ?
                 FOR UPDATE"
            );

            $stmt->bind_param("i", $pasajero_id);
            $stmt->execute();

            $pasajero_bloqueado = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$pasajero_bloqueado) {

                throw new Exception(
                    "No se encontró el pasajero seleccionado."
                );

            } elseif ($pasajero_bloqueado["estado"] !== "inscrito") {

                throw new Exception(
                    "No puedes registrar pagos a un pasajero cancelado."
                );

            }

            /* Consultar total de abonos anteriores */

            $stmt = $conexion->prepare(
                "SELECT COALESCE(SUM(valor), 0) AS total_pagado
                 FROM pagos_pasajeros
                 WHERE pasajero_id = ?"
            );

            $stmt->bind_param("i", $pasajero_id);
            $stmt->execute();

            $resultado_pagado = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            $precio_venta = (float)$pasajero_bloqueado["precio_venta"];
            $total_pagado = (float)$resultado_pagado["total_pagado"];

            $saldo = max(0, $precio_venta - $total_pagado);

            /* Verificar cuenta activa */

            $stmt = $conexion->prepare(
                "SELECT id
                 FROM cuentas
                 WHERE id = ? AND estado = 1"
            );

            $stmt->bind_param("i", $cuenta_id);
            $stmt->execute();

            $cuenta_existe = $stmt->get_result()->num_rows > 0;

            $stmt->close();

            if (!$cuenta_existe) {

                throw new Exception(
                    "La cuenta seleccionada no existe o está inactiva."
                );

            } elseif ($saldo <= 0) {

                throw new Exception(
                    "Este pasajero ya pagó el valor completo del viaje."
                );

            } elseif ($valor_pago > $saldo) {

                throw new Exception(
                    "El abono supera el saldo pendiente de $" .
                    number_format($saldo, 0, ",", ".")
                );

            } else {

                /* Insertar abono */

                $sql = "INSERT INTO pagos_pasajeros
                        (
                            pasajero_id,
                            cuenta_id,
                            valor,
                            referencia,
                            observaciones
                        )
                        VALUES (?, ?, ?, ?, ?)";

                $stmt = $conexion->prepare($sql);

                $stmt->bind_param(
                    "iidss",
                    $pasajero_id,
                    $cuenta_id,
                    $valor_pago,
                    $referencia,
                    $observaciones
                );

                $stmt->execute();
                $stmt->close();

                $conexion->commit();

                $_SESSION["mensaje_pasajero"] =
                    "Abono registrado correctamente.";

                $_SESSION["tipo_mensaje_pasajero"] = "success";

                header(
                    "Location: historial_pasajero.php?pasajero_id=" .
                    $pasajero_id
                );

                exit;
            }

        } catch (Throwable $e) {

            try {
                $conexion->rollback();
            } catch (Throwable $rollback_error) {
                // Evitar interrupciones si falla el rollback.
            }

            $error = $e->getMessage();
        }
    }
}

/* =====================================================
   CONSULTAR INFORMACIÓN ACTUALIZADA
===================================================== */

$pasajero = consultarPasajero($conexion, $pasajero_id);

if (!$pasajero) {
    header("Location: ../pasajeros/listar.php");
    exit;
}

$precio = (float)$pasajero["precio_venta"];
$pagado = (float)$pasajero["total_pagado"];

$pendiente = max(0, $precio - $pagado);

$porcentaje = $precio > 0
    ? min(100, ($pagado / $precio) * 100)
    : 0;

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Registrar abono</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

        .formulario-contenedor {
            background: white;
            padding: 28px;
            border-radius: 12px;
            max-width: 750px;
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
            min-height: 90px;
            resize: vertical;
        }

        .resumen {
            background: #f3f6fa;
            padding: 18px;
            border-radius: 9px;
            margin-bottom: 22px;
        }

        .resumen p {
            margin: 8px 0;
            color: #26364d;
        }

        .saldo {
            font-size: 20px;
            font-weight: 700;
            color: #15803d;
        }

        .progreso {
            height: 10px;
            background: #e5e7eb;
            border-radius: 20px;
            overflow: hidden;
            margin-top: 12px;
        }

        .progreso div {
            height: 100%;
            background: #16a34a;
        }

        .botones {
            display: flex;
            gap: 12px;
            margin-top: 25px;
            flex-wrap: wrap;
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
            background: #1e3a5f;
        }

        .btn-volver {
            background: #e9edf3;
            color: #26364d;
            padding: 12px 22px;
            border-radius: 7px;
            text-decoration: none;
            display: inline-block;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
            padding: 13px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .completado {
            background: #dcfce7;
            color: #166534;
            padding: 16px;
            border-radius: 9px;
            margin-top: 20px;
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

            <h2>Registrar abono</h2>

            <span>
                <?php echo htmlspecialchars($_SESSION["nombre"] ?? "Usuario"); ?>
            </span>

        </header>

        <section class="seccion">

            <h2>Nuevo pago de pasajero</h2>

            <p>
                Registra el dinero recibido y la cuenta donde ingresó.
            </p>

            <div class="formulario-contenedor">

                <?php if ($error !== ""): ?>

                    <div class="error">
                        <?php echo htmlspecialchars($error); ?>
                    </div>

                <?php endif; ?>

                <?php if ($pasajero["estado"] !== "inscrito"): ?>

                    <div class="error">
                        Este pasajero está cancelado y no puede recibir nuevos abonos.
                    </div>

                    <a href="../pasajeros/listar.php" class="btn-volver">
                        Volver a pasajeros
                    </a>

                <?php else: ?>

                    <div class="resumen">

                        <p>
                            <strong>Pasajero:</strong>
                            <?php echo htmlspecialchars($pasajero["nombre"]); ?>
                        </p>

                        <p>
                            <strong>Documento:</strong>
                            <?php echo htmlspecialchars($pasajero["cedula"]); ?>
                        </p>

                        <p>
                            <strong>Destino:</strong>
                            <?php echo htmlspecialchars($pasajero["destino"]); ?>
                        </p>

                        <p>
                            <strong>Precio del viaje:</strong>
                            $<?php echo number_format($precio, 0, ",", "."); ?>
                        </p>

                        <p>
                            <strong>Total pagado:</strong>
                            $<?php echo number_format($pagado, 0, ",", "."); ?>
                        </p>

                        <p class="saldo">
                            Saldo pendiente:
                            $<?php echo number_format($pendiente, 0, ",", "."); ?>
                        </p>

                        <strong>
                            Porcentaje pagado:
                            <?php echo number_format($porcentaje, 1); ?>%
                        </strong>

                        <div class="progreso">
                            <div style="width:<?php echo $porcentaje; ?>%;"></div>
                        </div>

                    </div>

                    <?php if ($pendiente <= 0): ?>

                        <div class="completado">
                            <strong>¡Pago completado!</strong>
                            <p>
                                Este pasajero ya pagó el valor completo del viaje.
                            </p>
                        </div>

                        <a
                            href="historial_pasajero.php?pasajero_id=<?php echo $pasajero_id; ?>"
                            class="btn-volver"
                        >
                            Ver historial de pagos
                        </a>

                    <?php else: ?>

                        <form method="POST">

                            <input
                                type="hidden"
                                name="pasajero_id"
                                value="<?php echo $pasajero_id; ?>"
                            >

                            <div class="formulario-grid">

                                <div class="campo completo">

                                    <label>Cuenta donde se recibió el dinero *</label>

                                    <select name="cuenta_id" required>

                                        <option value="">
                                            Seleccionar cuenta
                                        </option>

                                        <?php foreach ($cuentas as $cuenta): ?>

                                            <option
                                                value="<?php echo (int)$cuenta["id"]; ?>"
                                                <?php echo ($cuenta_id == $cuenta["id"]) ? "selected" : ""; ?>
                                            >
                                                <?php echo htmlspecialchars($cuenta["nombre"]); ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <?php if (empty($cuentas)): ?>
                                        <small style="color:#dc2626;">
                                            No hay cuentas activas. Debes activar o crear una cuenta antes de registrar el pago.
                                        </small>
                                    <?php endif; ?>

                                </div>

                                <div class="campo completo">

                                    <label>Valor del abono *</label>

                                    <input
                                        type="number"
                                        name="valor"
                                        min="0.01"
                                        max="<?php echo htmlspecialchars((string)$pendiente); ?>"
                                        step="0.01"
                                        placeholder="Ej: 100000"
                                        value="<?php echo htmlspecialchars($valor); ?>"
                                        required
                                    >

                                    <small>
                                        El valor máximo permitido es:
                                        $<?php echo number_format($pendiente, 0, ",", "."); ?>
                                    </small>

                                </div>

                                <div class="campo completo">

                                    <label>Referencia del pago</label>

                                    <input
                                        type="text"
                                        name="referencia"
                                        maxlength="100"
                                        placeholder="Número de comprobante o referencia"
                                        value="<?php echo htmlspecialchars($referencia); ?>"
                                    >

                                </div>

                                <div class="campo completo">

                                    <label>Observaciones</label>

                                    <textarea
                                        name="observaciones"
                                        placeholder="Información adicional del pago..."
                                    ><?php echo htmlspecialchars($observaciones); ?></textarea>

                                </div>

                            </div>

                            <div class="botones">

                                <button
                                    type="submit"
                                    class="btn-guardar"
                                    <?php echo empty($cuentas) ? "disabled" : ""; ?>
                                >
                                    Guardar abono
                                </button>

                                <a
                                    href="../pasajeros/listar.php"
                                    class="btn-volver"
                                >
                                    Cancelar
                                </a>

                            </div>

                        </form>

                    <?php endif; ?>

                    <div style="margin-top:20px;">

                        <a
                            href="historial_pasajero.php?pasajero_id=<?php echo $pasajero_id; ?>"
                            class="btn-volver"
                        >
                            Consultar historial de pagos
                        </a>

                    </div>

                <?php endif; ?>

            </div>

        </section>

    </main>

</div>

</body>
</html>

<?php
$conexion->close();
?>
