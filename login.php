
<?php

session_start();

require_once "conexion.php";

if (isset($_SESSION["usuario_id"])) {
    header("Location: index.php");
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $usuario = trim($_POST["usuario"] ?? "");
    $password = $_POST["password"] ?? "";

    $stmt = $conexion->prepare(
        "SELECT id, nombre, usuario, password, rol
         FROM usuarios
         WHERE usuario = ? AND estado = 1
         LIMIT 1"
    );

    $stmt->bind_param("s", $usuario);
    $stmt->execute();

    $resultado = $stmt->get_result();

    if ($resultado->num_rows === 1) {

        $datos = $resultado->fetch_assoc();

        if (password_verify($password, $datos["password"])) {

            session_regenerate_id(true);

            $_SESSION["usuario_id"] = $datos["id"];
            $_SESSION["nombre"] = $datos["nombre"];
            $_SESSION["usuario"] = $datos["usuario"];
            $_SESSION["rol"] = $datos["rol"];

            header("Location: index.php");
            exit;

        } else {
            $error = "Usuario o contraseña incorrectos.";
        }

    } else {
        $error = "Usuario o contraseña incorrectos.";
    }

    $stmt->close();
}

?>

<!DOCTYPE html>
<html lang="es">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Iniciar sesión | Agencia Turismo</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #eef2f7;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
}

.login-container {
    width: 90%;
    max-width: 420px;
    background: white;
    padding: 35px;
    border-radius: 15px;
    box-shadow: 0 8px 30px rgba(0,0,0,0.08);
}

h1 {
    text-align: center;
    color: #172554;
    margin-bottom: 8px;
}

.descripcion {
    text-align: center;
    color: #64748b;
    margin-bottom: 30px;
}

label {
    display: block;
    margin-bottom: 8px;
    color: #334155;
    font-weight: bold;
}

input {
    width: 100%;
    padding: 13px;
    margin-bottom: 20px;
    border: 1px solid #cbd5e1;
    border-radius: 7px;
    outline: none;
}

input:focus {
    border-color: #2563eb;
}

button {
    width: 100%;
    padding: 14px;
    background: #172554;
    color: white;
    border: none;
    border-radius: 7px;
    font-size: 16px;
    cursor: pointer;
}

button:hover {
    background: #1e40af;
}

.error {
    background: #fee2e2;
    color: #b91c1c;
    padding: 12px;
    border-radius: 7px;
    margin-bottom: 18px;
    text-align: center;
}

</style>

</head>

<body>

<div class="login-container">

<h1>AGENCIA DE TURISMO</h1>

<p class="descripcion">
Ingresa tus datos para continuar
</p>

<?php if ($error !== ""): ?>

<div class="error">
<?= htmlspecialchars($error) ?>
</div>

<?php endif; ?>

<form method="POST">

<label>Usuario</label>

<input
type="text"
name="usuario"
placeholder="Ingresa tu usuario"
required
autocomplete="username"
>

<label>Contraseña</label>

<input
type="password"
name="password"
placeholder="Ingresa tu contraseña"
required
autocomplete="current-password"
>

<button type="submit">
Iniciar sesión
</button>

</form>

</div>

</body>
</html>
