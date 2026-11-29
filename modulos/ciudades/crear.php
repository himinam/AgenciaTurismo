

<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$error = "";

$nombre = "";
$departamento = "";
$estado = "activa";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nombre = trim($_POST["nombre"] ?? "");
    $departamento = trim($_POST["departamento"] ?? "");
    $estado = $_POST["estado"] ?? "activa";

    if ($nombre === "") {

        $error = "El nombre de la ciudad es obligatorio.";

    } elseif (mb_strlen($nombre, "UTF-8") > 150) {

        $error = "El nombre de la ciudad no puede superar los 150 caracteres.";

    } elseif (mb_strlen($departamento, "UTF-8") > 150) {

        $error = "El departamento no puede superar los 150 caracteres.";

    } elseif (!in_array($estado, ["activa", "inactiva"], true)) {

        $error = "El estado seleccionado no es válido.";

    } else {

        $consulta = $conexion->prepare("
            SELECT id
            FROM ciudades
            WHERE UPPER(TRIM(nombre)) = UPPER(TRIM(?))
              AND UPPER(TRIM(COALESCE(departamento, ''))) =
                  UPPER(TRIM(COALESCE(?, '')))
            LIMIT 1
        ");

        $consulta->bind_param("ss", $nombre, $departamento);
        $consulta->execute();

        $existe = $consulta->get_result()->num_rows > 0;

        $consulta->close();

        if ($existe) {

            $error = "Esta ciudad ya se encuentra registrada.";

        } else {

            $stmt = $conexion->prepare("
                INSERT INTO ciudades (
                    nombre,
                    departamento,
                    estado
                )
                VALUES (
                    ?,
                    NULLIF(?, ''),
                    ?
                )
            ");

            $stmt->bind_param(
                "sss",
                $nombre,
                $departamento,
                $estado
            );

            $stmt->execute();
            $stmt->close();

            header("Location: listar.php?mensaje=creada");
            exit;
        }
    }
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Registrar ciudad | Agencia Turismo</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

        .contenido-ciudades {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 30px;
            box-sizing: border-box;
        }

        .formulario-ciudad {
            max-width: 650px;
            margin: 20px auto;
            padding: 28px;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, .05);
        }

        .formulario-ciudad h1 {
            margin: 0 0 8px;
            color: #1e293b;
            font-size: 24px;
        }

        .descripcion-ciudad {
            margin: 0 0 25px;
            color: #64748b;
            font-size: 14px;
            line-height: 1.5;
        }

        .campo-ciudad {
            margin-bottom: 20px;
        }

        .campo-ciudad label {
            display: block;
            margin-bottom: 8px;
            color: #334155;
            font-size: 14px;
            font-weight: 600;
        }

        .campo-ciudad input,
        .campo-ciudad select {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            box-sizing: border-box;
            font-size: 14px;
            background: #fff;
        }

        .campo-ciudad input:focus,
        .campo-ciudad select:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, .10);
        }

        .error-ciudad {
            padding: 12px;
            margin-bottom: 18px;
            background: #fee2e2;
            border: 1px solid #fecaca;
            border-radius: 8px;
            color: #991b1b;
            font-size: 14px;
        }

        .acciones-ciudad {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 28px;
        }

        .btn-ciudad {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 11px 18px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: .2s;
        }

        .btn-guardar {
            background: #2563eb;
            color: white;
        }

        .btn-guardar:hover {
            background: #1d4ed8;
        }

        .btn-cancelar {
            background: #f1f5f9;
            color: #334155;
        }

        .btn-cancelar:hover {
            background: #e2e8f0;
        }

        @media (max-width: 600px) {

            .contenido-ciudades {
                padding: 15px;
            }

            .formulario-ciudad {
                padding: 20px;
            }

            .acciones-ciudad {
                flex-direction: column-reverse;
            }

            .btn-ciudad {
                width: 100%;
                box-sizing: border-box;
            }

        }

    </style>

</head>

<body>

<?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

<main class="contenido-principal">

    <div class="contenido-ciudades">

        <form method="POST" class="formulario-ciudad">

            <h1>Registrar ciudad</h1>

            <p class="descripcion-ciudad">
                Registra el destino turístico para relacionarlo posteriormente con sus planes y proveedores.
            </p>

            <?php if ($error !== ""): ?>

                <div class="error-ciudad">
                    <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
                </div>

            <?php endif; ?>

            <div class="campo-ciudad">

                <label for="nombre">Nombre de la ciudad *</label>

                <input
                    type="text"
                    id="nombre"
                    name="nombre"
                    maxlength="150"
                    value="<?= htmlspecialchars($nombre, ENT_QUOTES, "UTF-8") ?>"
                    placeholder="Ejemplo: Medellín"
                    required
                >

            </div>

            <div class="campo-ciudad">

                <label for="departamento">Departamento</label>

                <input
                    type="text"
                    id="departamento"
                    name="departamento"
                    maxlength="150"
                    value="<?= htmlspecialchars($departamento, ENT_QUOTES, "UTF-8") ?>"
                    placeholder="Ejemplo: Antioquia"
                >

            </div>

            <div class="campo-ciudad">

                <label for="estado">Estado</label>

                <select id="estado" name="estado">

                    <option value="activa" <?= $estado === "activa" ? "selected" : "" ?>>
                        Activa
                    </option>

                    <option value="inactiva" <?= $estado === "inactiva" ? "selected" : "" ?>>
                        Inactiva
                    </option>

                </select>

            </div>

            <div class="acciones-ciudad">

                <a href="listar.php" class="btn-ciudad btn-cancelar">
                    Cancelar
                </a>

                <button type="submit" class="btn-ciudad btn-guardar">
                    Guardar ciudad
                </button>

            </div>

        </form>

    </div>

</main>

</body>

</html>
