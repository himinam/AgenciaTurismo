
<?php
require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$error = "";

$nombre = "";
$tipo = "";
$telefono = "";
$correo = "";

$ciudades_seleccionadas = [];

$tipos = [
    "Hotel",
    "Transporte",
    "Restaurante",
    "Guía turístico",
    "Entradas y actividades",
    "Agencia aliada",
    "Otro"
];

/* =========================================
   CONSULTAR CIUDADES ACTIVAS
========================================= */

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

$resultado_ciudades->free();

/* =========================================
   REGISTRAR PROVEEDOR
========================================= */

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
        fn($id) => $id > 0
    )));

    /* VALIDACIONES */

    if ($nombre === "") {

        $error = "El nombre del proveedor es obligatorio.";

    } elseif (mb_strlen($nombre) > 150) {

        $error = "El nombre no puede superar los 150 caracteres.";

    } elseif ($tipo === "" || !in_array($tipo, $tipos, true)) {

        $error = "Selecciona un tipo de proveedor válido.";

    } elseif ($correo !== "" && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {

        $error = "Ingresa un correo electrónico válido.";

    } elseif (mb_strlen($telefono) > 30) {

        $error = "El teléfono no puede superar los 30 caracteres.";

    } else {

        /* COMPROBAR QUE LAS CIUDADES EXISTAN Y ESTÉN ACTIVAS */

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

            if (empty($ciudades_seleccionadas)) {

                $error = "Selecciona al menos una ciudad donde trabaja el proveedor.";
            }
        }

        /* GUARDAR PROVEEDOR Y SUS CIUDADES */

        if ($error === "") {

            try {

                $conexion->begin_transaction();

                $stmt = $conexion->prepare("
                    INSERT INTO proveedores
                    (nombre, tipo, telefono, correo)
                    VALUES (?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    "ssss",
                    $nombre,
                    $tipo,
                    $telefono,
                    $correo
                );

                $stmt->execute();

                $proveedor_id = $conexion->insert_id;

                $stmt->close();

                /* RELACIONAR PROVEEDOR CON CIUDADES */

                $stmt_relacion = $conexion->prepare("
                    INSERT INTO proveedor_ciudad
                    (proveedor_id, ciudad_id)
                    VALUES (?, ?)
                ");

                foreach ($ciudades_seleccionadas as $ciudad_id) {

                    $stmt_relacion->bind_param(
                        "ii",
                        $proveedor_id,
                        $ciudad_id
                    );

                    $stmt_relacion->execute();
                }

                $stmt_relacion->close();

                $conexion->commit();

                $_SESSION["mensaje_proveedor"] =
                    "Proveedor registrado correctamente.";

                $_SESSION["tipo_mensaje_proveedor"] = "success";

                header("Location: listar.php");
                exit;

            } catch (Throwable $e) {

                $conexion->rollback();

                $error = "No fue posible registrar el proveedor. Verifica los datos e inténtalo nuevamente.";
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

    <title>Registrar proveedor | Agencia Turismo</title>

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
            min-height: 150px;
        }

        .ayuda {
            color: #64748b;
            font-size: 12px;
            line-height: 1.5;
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

            <h2>Proveedores</h2>

            <span>
                <?php echo htmlspecialchars($_SESSION["nombre"] ?? "Usuario"); ?>
            </span>

        </header>

        <section class="seccion">

            <h2>Nuevo proveedor</h2>

            <p>
                Registra la información del proveedor, su categoría
                y las ciudades donde ofrece sus servicios.
            </p>

            <div class="formulario">

                <?php if ($error !== ""): ?>

                    <div class="error">
                        <?php echo htmlspecialchars($error); ?>
                    </div>

                <?php endif; ?>

                <form method="POST">

                    <div class="grid">

                        <div class="campo completo">

                            <label for="nombre">
                                Nombre del proveedor *
                            </label>

                            <input
                                type="text"
                                id="nombre"
                                name="nombre"
                                value="<?php echo htmlspecialchars($nombre); ?>"
                                maxlength="150"
                                placeholder="Ej: Hotel Paraíso"
                                required
                            >

                        </div>

                        <div class="campo">

                            <label for="tipo">
                                Tipo de proveedor *
                            </label>

                            <select name="tipo" id="tipo" required>

                                <option value="">
                                    Seleccionar tipo
                                </option>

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

                            <label for="telefono">
                                Teléfono
                            </label>

                            <input
                                type="text"
                                id="telefono"
                                name="telefono"
                                value="<?php echo htmlspecialchars($telefono); ?>"
                                maxlength="30"
                                placeholder="Número de contacto"
                            >

                        </div>

                        <div class="campo completo">

                            <label for="correo">
                                Correo electrónico
                            </label>

                            <input
                                type="email"
                                id="correo"
                                name="correo"
                                value="<?php echo htmlspecialchars($correo); ?>"
                                maxlength="120"
                                placeholder="proveedor@correo.com"
                            >

                        </div>

                        <div class="campo completo">

                            <label for="ciudades">
                                Ciudades donde trabaja *
                            </label>

                            <select
                                name="ciudades[]"
                                id="ciudades"
                                multiple
                                required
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
                                Mantén presionada la tecla Ctrl para seleccionar
                                más de una ciudad en el computador.
                            </span>

                        </div>

                    </div>

                    <div class="botones">

                        <button type="submit" class="btn guardar">
                            Guardar proveedor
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
