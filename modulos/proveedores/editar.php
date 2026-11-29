
<?php
require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$id = (int)($_GET["id"] ?? $_POST["id"] ?? 0);

if ($id <= 0) {
    header("Location: listar.php");
    exit;
}

$error = "";

$tipos = [
    "Hotel",
    "Transporte",
    "Restaurante",
    "Guía turístico",
    "Entradas y actividades",
    "Agencia aliada",
    "Otro"
];

/* CONSULTAR PROVEEDOR */

$stmt = $conexion->prepare("
    SELECT id, nombre, tipo, telefono, correo
    FROM proveedores
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $id);
$stmt->execute();

$proveedor = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$proveedor) {
    header("Location: listar.php");
    exit;
}

$nombre = $proveedor["nombre"];
$tipo = $proveedor["tipo"] ?? "";
$telefono = $proveedor["telefono"] ?? "";
$correo = $proveedor["correo"] ?? "";

/* CONSULTAR CIUDADES ACTIVAS */

$ciudades = [];

$resultado_ciudades = $conexion->query("
    SELECT id, nombre, departamento
    FROM ciudades
    WHERE estado = 'activa'
    ORDER BY nombre ASC
");

while ($fila = $resultado_ciudades->fetch_assoc()) {
    $ciudades[] = $fila;
}

/* CONSULTAR CIUDADES RELACIONADAS */

$ciudades_seleccionadas = [];

$stmt_ciudades = $conexion->prepare("
    SELECT ciudad_id
    FROM proveedor_ciudad
    WHERE proveedor_id = ?
");

$stmt_ciudades->bind_param("i", $id);
$stmt_ciudades->execute();

$resultado_relaciones = $stmt_ciudades->get_result();

while ($fila = $resultado_relaciones->fetch_assoc()) {
    $ciudades_seleccionadas[] = (int)$fila["ciudad_id"];
}

$stmt_ciudades->close();

/* ACTUALIZAR PROVEEDOR */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nombre = trim($_POST["nombre"] ?? "");
    $tipo = trim($_POST["tipo"] ?? "");
    $telefono = trim($_POST["telefono"] ?? "");
    $correo = trim($_POST["correo"] ?? "");

    $ciudades_seleccionadas = $_POST["ciudades"] ?? [];

    if (!is_array($ciudades_seleccionadas)) {
        $ciudades_seleccionadas = [];
    }

    $ciudades_seleccionadas = array_values(array_unique(array_filter(
        array_map("intval", $ciudades_seleccionadas),
        fn($ciudad_id) => $ciudad_id > 0
    )));

    if ($nombre === "") {
        $error = "El nombre del proveedor es obligatorio.";

    } elseif (
        $correo !== "" &&
        !filter_var($correo, FILTER_VALIDATE_EMAIL)
    ) {
        $error = "Ingresa un correo electrónico válido.";

    } elseif (
        $tipo !== "" &&
        !in_array($tipo, $tipos, true)
    ) {
        $error = "El tipo de proveedor seleccionado no es válido.";

    } else {

        $ids_validos = array_map(
            "intval",
            array_column($ciudades, "id")
        );

        foreach ($ciudades_seleccionadas as $ciudad_id) {
            if (!in_array($ciudad_id, $ids_validos, true)) {
                $error = "Una de las ciudades seleccionadas no es válida.";
                break;
            }
        }

        if ($error === "") {

            try {
                $conexion->begin_transaction();

                /* ACTUALIZAR DATOS */

                $stmt = $conexion->prepare("
                    UPDATE proveedores
                    SET nombre = ?,
                        tipo = ?,
                        telefono = ?,
                        correo = ?
                    WHERE id = ?
                ");

                $stmt->bind_param(
                    "ssssi",
                    $nombre,
                    $tipo,
                    $telefono,
                    $correo,
                    $id
                );

                $stmt->execute();
                $stmt->close();

                /* ACTUALIZAR CIUDADES */

                $stmt_eliminar = $conexion->prepare("
                    DELETE FROM proveedor_ciudad
                    WHERE proveedor_id = ?
                ");

                $stmt_eliminar->bind_param("i", $id);
                $stmt_eliminar->execute();
                $stmt_eliminar->close();

                if (!empty($ciudades_seleccionadas)) {

                    $stmt_relacion = $conexion->prepare("
                        INSERT INTO proveedor_ciudad
                        (proveedor_id, ciudad_id)
                        VALUES (?, ?)
                    ");

                    foreach ($ciudades_seleccionadas as $ciudad_id) {

                        $stmt_relacion->bind_param(
                            "ii",
                            $id,
                            $ciudad_id
                        );

                        $stmt_relacion->execute();
                    }

                    $stmt_relacion->close();
                }

                $conexion->commit();

                $_SESSION["mensaje_proveedor"] =
                    "Proveedor actualizado correctamente.";

                $_SESSION["tipo_mensaje_proveedor"] = "success";

                header("Location: listar.php");
                exit;

            } catch (Throwable $e) {

                $conexion->rollback();

                $error = "No fue posible actualizar el proveedor. Verifica los datos e inténtalo nuevamente.";
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Editar proveedor | Agencia Turismo</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>
        .formulario {
            background: white;
            padding: 24px;
            border: 1px solid #e5eaf0;
            border-radius: 10px;
            max-width: 700px;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 17px;
        }

        .campo {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .completo {
            grid-column: 1 / -1;
        }

        .campo label {
            font-weight: 600;
            color: #26364d;
            font-size: 13px;
        }

        .campo input,
        .campo select {
            width: 100%;
            box-sizing: border-box;
            padding: 11px 12px;
            border: 1px solid #dce2ea;
            border-radius: 7px;
            font-size: 14px;
            background: white;
        }

        .campo select[multiple] {
            min-height: 130px;
        }

        .ayuda {
            color: #64748b;
            font-size: 12px;
        }

        .botones {
            display: flex;
            gap: 10px;
            margin-top: 23px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 11px 18px;
            border: none;
            border-radius: 7px;
            text-decoration: none;
            cursor: pointer;
            font-size: 13px;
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
            font-size: 14px;
        }

        @media(max-width: 650px) {
            .grid {
                grid-template-columns: 1fr;
            }

            .completo {
                grid-column: auto;
            }

            .botones {
                flex-direction: column;
            }

            .botones .btn {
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
            <h2>Editar proveedor</h2>

            <span>
                <?php echo htmlspecialchars($_SESSION["nombre"] ?? "Usuario"); ?>
            </span>
        </header>

        <section class="seccion">

            <h2>Modificar proveedor</h2>
            <p>Actualiza los datos y las ciudades donde trabaja.</p>

            <div class="formulario">

                <?php if ($error !== ""): ?>
                    <div class="error">
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <form method="POST">

                    <input
                        type="hidden"
                        name="id"
                        value="<?php echo $id; ?>"
                    >

                    <div class="grid">

                        <div class="campo completo">
                            <label for="nombre">Nombre del proveedor *</label>

                            <input
                                type="text"
                                id="nombre"
                                name="nombre"
                                value="<?php echo htmlspecialchars($nombre); ?>"
                                maxlength="150"
                                required
                            >
                        </div>

                        <div class="campo">
                            <label for="tipo">Tipo de proveedor</label>

                            <select name="tipo" id="tipo">
                                <option value="">Seleccionar tipo</option>

                                <?php foreach ($tipos as $opcion): ?>
                                    <option
                                        value="<?php echo htmlspecialchars($opcion); ?>"
                                        <?php echo $tipo === $opcion ? "selected" : ""; ?>
                                    >
                                        <?php echo htmlspecialchars($opcion); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="campo">
                            <label for="telefono">Teléfono</label>

                            <input
                                type="text"
                                id="telefono"
                                name="telefono"
                                value="<?php echo htmlspecialchars($telefono); ?>"
                                maxlength="30"
                            >
                        </div>

                        <div class="campo completo">
                            <label for="correo">Correo electrónico</label>

                            <input
                                type="email"
                                id="correo"
                                name="correo"
                                value="<?php echo htmlspecialchars($correo); ?>"
                                maxlength="120"
                            >
                        </div>

                        <div class="campo completo">
                            <label for="ciudades">Ciudades donde trabaja</label>

                            <select
                                name="ciudades[]"
                                id="ciudades"
                                multiple
                            >
                                <?php foreach ($ciudades as $ciudad): ?>
                                    <option
                                        value="<?php echo (int)$ciudad["id"]; ?>"
                                        <?php echo in_array(
                                            (int)$ciudad["id"],
                                            $ciudades_seleccionadas,
                                            true
                                        ) ? "selected" : ""; ?>
                                    >
                                        <?php
                                        echo htmlspecialchars($ciudad["nombre"]);

                                        if (!empty($ciudad["departamento"])) {
                                            echo " - " . htmlspecialchars($ciudad["departamento"]);
                                        }
                                        ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <span class="ayuda">
                                Puedes seleccionar varias ciudades.
                            </span>
                        </div>

                    </div>

                    <div class="botones">
                        <button type="submit" class="btn guardar">
                            Guardar cambios
                        </button>

                        <a href="listar.php" class="btn volver">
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

<?php
$conexion->close();
?>
