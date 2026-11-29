
<?php

require_once __DIR__ . "/../../includes/seguridad.php";

verificar_sesion();

header("Location: ../ciudades/listar.php");
exit;

