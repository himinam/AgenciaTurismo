
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$error = "";

$gasto_id = (int)($_GET["gasto_id"] ?? $_POST["gasto_id"] ?? 0);
$cuenta_id = (int)($_POST["cuenta_id"] ?? 0);
$valor = trim($_POST["valor"] ?? "");
$referencia = trim($_POST["referencia"] ?? "");
$observaciones = trim($_POST["observaciones"] ?? "");

if ($gasto_id <= 0) {
    header("Location: ../viajes/listar.php");
    exit;
}

/* CONSULTAR GASTO */

function consultarGastoProveedor($conexion, $gasto_id) {

    $sql = "
        SELECT
            g.id,
            g.viaje_id,
            g.concepto,
            g.tipo,
            g.valor_total,
            v.destino
        FROM gastos_viaje g
        INNER JOIN viajes v ON v.id = g.viaje_id
        WHERE g.id = ?
        LIMIT 1
    ";

    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $gasto_id);
    $stmt->execute();

    $gasto = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $gasto;
}

$gasto = consultarGastoProveedor($conexion, $gasto_id);

if (!$gasto) {
    header("Location: ../viajes/listar.php");
    exit;
}

/* CONSULTAR CUENTAS ACTIVAS */

$cuentas = [];

$resultado_cuentas = $conexion->query("
    SELECT id, nombre
    FROM cuentas
    WHERE estado = 1
    ORDER BY id ASC
");

while ($cuenta = $resultado_cuentas->fetch_assoc()) {
    $cuentas[] = $cuenta;
}

/* REGISTRAR PAGO */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if ($cuenta_id <= 0) {

        $error = "Selecciona la cuenta desde donde se realizó el pago.";

    } elseif ($valor === "" || !is_numeric($valor) || (float)$valor <= 0) {

        $error = "Ingresa un valor de pago válido.";

    } else {

        $valor_pago = round((float)$valor, 2);

        try {

            $conexion->begin_transaction();

            /* Bloquear el gasto durante la validación */

            $stmt = $conexion->prepare("
                SELECT id, valor_total
                FROM gastos_viaje
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->bind_param("i", $gasto_id);
            $stmt->execute();

            $gasto_bloqueado = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$gasto_bloqueado) {
                throw new Exception("No se encontró el gasto seleccionado.");
            }

            /* Consultar pagos anteriores */

            $stmt = $conexion->prepare("
                SELECT COALESCE(SUM(valor), 0) AS total_pagado
                FROM pagos_proveedores
                WHERE gasto_id = ?
            ");

            $stmt->bind_param("i", $gasto_id);
            $stmt->execute();

            $resultado_pagado = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $total_gasto = (float)$gasto_bloqueado["valor_total"];
            $total_pagado = (float)$resultado_pagado["total_pagado"];
            $pendiente = max(0, $total_gasto - $total_pagado);

            /* Verificar cuenta */

            $stmt = $conexion->prepare("
                SELECT id
                FROM cuentas
                WHERE id = ? AND estado = 1
                LIMIT 1
            ");

            $stmt->bind_param("i", $cuenta_id);
            $stmt->execute();

            $cuenta_valida = $stmt->get_result()->num_rows > 0;
            $stmt->close();

            if (!$cuenta_valida) {

                throw new Exception("La cuenta seleccionada no existe o está inactiva.");

            } elseif ($pendiente <= 0) {

                throw new Exception("Este gasto ya se encuentra completamente pagado.");

            } elseif ($valor_pago > $pendiente) {

                throw new Exception(
                    "El pago supera el saldo pendiente de $" .
                    number_format($pendiente, 0, ",", ".")
                );

            } else {

                $stmt = $conexion->prepare("
                    INSERT INTO pagos_proveedores
                    (
                        gasto_id,
                        cuenta_id,
                        valor,
                        referencia,
                        observaciones
                    )
                    VALUES (?, ?, ?, ?, ?)
                ");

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

                header(
                    "Location: listar.php?viaje_id=" .
                    (int)$gasto["viaje_id"] .
                    "&pago=registrado"
                );
                exit;
            }

        } catch (Throwable $e) {

            try {
                $conexion->rollback();
            } catch (Throwable $rollback_error) {
                // Evita que un error de rollback interrumpa la página.
            }

            $error = $e->getMessage();
        }
    }
}

/* ACTUALIZAR SALDO */

$stmt = $conexion->prepare("
    SELECT COALESCE(SUM(valor), 0) AS total_pagado
    FROM pagos_proveedores
    WHERE gasto_id = ?
");

$stmt->bind_param("i", $gasto_id);
$stmt->execute();

$resultado = $stmt->get_result()->fetch_assoc();
$stmt->close();

$total_gasto = (float)$gasto["valor_total"];
$total_pagado = (float)$resultado["total_pagado"];
$pendiente = max(0, $total_gasto - $total_pagado);

function dinero($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

?>

<!DOCTYPE html>
<html lang="es">
<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Registrar pago a proveedor</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>
        .formulario {
            background: white;
            padding: 25px;
            border-radius: 12px;
            max-width: 700px;
        }

        .resumen {
            background: #f1f5f9;
            padding: 18px;
            border-radius: 9px;
            margin-bottom: 22px;
            line-height: 1.9;
        }

        .pendiente {
            color: #dc2626;
            font-size: 21px;
            font-weight: 700;
        }

        .campo {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 18px;
        }

        .campo label {
            color: #26364d;
            font-weight: 600;
        }

        .campo input,
        .campo select,
        .campo textarea {
            width: 100%;
            box-sizing: border-box;
            padding: 12px;
            border: 1px solid #dce2ea;
            border-radius: 7px;
            font-size: 14px;
        }

        .campo textarea {
            min-height: 90px;
        }

        .botones {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 22px;
        }

        .btn {
            display: inline-block;
            padding: 12px 19px;
            border: none;
            border-radius: 7px;
            text-decoration: none;
            cursor: pointer;
            font-weight: 600;
        }

        .guardar {
            background: #10213b;
            color: white;
        }

        .volver {
            background: #e9edf3;
            color: #26364d;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 18px;
        }

        .completado {
            background: #dcfce7;
            color: #166534;
            padding: 15px;
            border-radius: 8px;
        }
    </style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">
            <h2>Registrar pago a proveedor</h2>
            <span><?= htmlspecialchars($_SESSION["nombre"] ?? "Usuario") ?></span>
        </header>

        <section class="seccion">

            <h2>Nuevo pago</h2>

            <div class="formulario">

                <?php if ($error !== ""): ?>
                    <div class="error">
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <div class="resumen">

                    <div>
                        <strong>Viaje:</strong>
                        <?= htmlspecialchars($gasto["destino"]) ?>
                    </div>

                    <div>
                        <strong>Concepto:</strong>
                        <?= htmlspecialchars($gasto["concepto"]) ?>
                    </div>

                    <div>
                        <strong>Tipo:</strong>
                        <?= htmlspecialchars($gasto["tipo"] ?? "Sin tipo") ?>
                    </div>

                    <div>
                        <strong>Valor del gasto:</strong>
                        <?= dinero($total_gasto) ?>
                    </div>

                    <div>
                        <strong>Total pagado:</strong>
                        <?= dinero($total_pagado) ?>
                    </div>

                    <div class="pendiente">
                        Saldo pendiente: <?= dinero($pendiente) ?>
                    </div>

                </div>

                <?php if ($pendiente <= 0): ?>

                    <div class="completado">
                        Este gasto ya se encuentra completamente pagado.
                    </div>

                    <div class="botones">
                        <a class="btn volver"
                           href="listar.php?viaje_id=<?= (int)$gasto["viaje_id"] ?>">
                            Volver a pagos
                        </a>
                    </div>

                <?php elseif (empty($cuentas)): ?>

                    <div class="error">
                        No hay cuentas activas. Debes activar o crear una cuenta antes de registrar el pago.
                    </div>

                <?php else: ?>

                    <form method="POST">

                        <input type="hidden"
                               name="gasto_id"
                               value="<?= (int)$gasto_id ?>">

                        <div class="campo">
                            <label>Cuenta desde donde se pagó *</label>

                            <select name="cuenta_id" required>
                                <option value="">Seleccionar cuenta</option>

                                <?php foreach ($cuentas as $cuenta): ?>
                                    <option value="<?= (int)$cuenta["id"] ?>"
                                        <?= $cuenta_id === (int)$cuenta["id"] ? "selected" : "" ?>>
                                        <?= htmlspecialchars($cuenta["nombre"]) ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>
                        </div>

                        <div class="campo">
                            <label>Valor del pago *</label>

                            <input
                                type="number"
                                name="valor"
                                min="0.01"
                                max="<?= htmlspecialchars((string)$pendiente) ?>"
                                step="0.01"
                                value="<?= htmlspecialchars($valor) ?>"
                                placeholder="Ej: 150000"
                                required
                            >

                            <small>
                                El máximo que puedes registrar es <?= dinero($pendiente) ?>.
                            </small>
                        </div>

                        <div class="campo">
                            <label>Referencia del pago</label>

                            <input
                                type="text"
                                name="referencia"
                                maxlength="100"
                                value="<?= htmlspecialchars($referencia) ?>"
                                placeholder="Número de comprobante o transferencia"
                            >
                        </div>

                        <div class="campo">
                            <label>Observaciones</label>

                            <textarea
                                name="observaciones"
                                placeholder="Detalles adicionales del pago..."
                            ><?= htmlspecialchars($observaciones) ?></textarea>
                        </div>

                        <div class="botones">

                            <button type="submit" class="btn guardar">
                                Guardar pago
                            </button>

                            <a class="btn volver"
                               href="listar.php?viaje_id=<?= (int)$gasto["viaje_id"] ?>">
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

<?php
$conexion->close();
?>
