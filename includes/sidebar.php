
<?php

$base_url = "/";

$ruta_actual = $_SERVER["SCRIPT_NAME"] ?? "";
$archivo_actual = basename($ruta_actual);

$accion_actual = $_GET["accion"] ?? "";

$rol = $_SESSION["rol"] ?? "empleado";

/* =========================================
   IDENTIFICAR MÓDULOS
========================================= */

$es_inicio = (
    $archivo_actual === "index.php" &&
    strpos($ruta_actual, "/modulos/") === false
);

$es_ciudades = strpos($ruta_actual, "/modulos/ciudades/") !== false;

$es_proveedores = strpos($ruta_actual, "/modulos/proveedores/") !== false;

$es_planes = strpos($ruta_actual, "/modulos/planes/") !== false;

$es_cotizaciones = strpos($ruta_actual, "/modulos/cotizaciones/") !== false;

$es_viajes = strpos($ruta_actual, "/modulos/viajes/") !== false;

$es_pasajeros = strpos($ruta_actual, "/modulos/pasajeros/") !== false;

$es_gastos = strpos($ruta_actual, "/modulos/gastos/") !== false;

$es_reportes = (
    strpos($ruta_actual, "/modulos/reportes/") !== false ||
    $archivo_actual === "reporte_general.php"
);

$es_pagos_pasajeros = $es_pasajeros && $accion_actual === "pagar";

?>

<aside class="sidebar">

    <div class="logo">
        <h2>✈ AGENCIA TURISMO</h2>
        <p>Sistema de gestión</p>
    </div>

    <nav class="menu">

        <!-- INICIO -->

        <p class="menu-titulo">INICIO</p>

        <a href="<?= $base_url ?>index.php"
           class="<?= $es_inicio ? 'activo' : '' ?>">

            <span>▦</span>
            <span class="texto">Panel principal</span>

        </a>

        <!-- 1. REGISTRO DE INFORMACIÓN -->

        <p class="menu-titulo">1. REGISTRA LA INFORMACIÓN</p>

        <a href="<?= $base_url ?>modulos/ciudades/listar.php"
           class="<?= $es_ciudades ? 'activo' : '' ?>">

            <span>🌎</span>
            <span class="texto">Ciudades y destinos</span>

        </a>

        <a href="<?= $base_url ?>modulos/proveedores/listar.php"
           class="<?= $es_proveedores ? 'activo' : '' ?>">

            <span>🤝</span>
            <span class="texto">Proveedores</span>

        </a>

        <!-- 2. PREPARAR OFERTA -->

        <p class="menu-titulo">2. PREPARA LA OFERTA</p>

        <a href="<?= $base_url ?>modulos/planes/listar.php"
           class="<?= $es_planes ? 'activo' : '' ?>">

            <span>📦</span>
            <span class="texto">Planes de viaje</span>

        </a>

        <!-- 3. GESTIONAR VIAJES -->

        <p class="menu-titulo">3. GESTIONA LOS VIAJES</p>

        <a href="<?= $base_url ?>modulos/viajes/listar.php"
           class="<?= $es_viajes && !$es_reportes ? 'activo' : '' ?>">

            <span>✈️</span>
            <span class="texto">Viajes</span>

        </a>

        <a href="<?= $base_url ?>modulos/pasajeros/listar.php"
           class="<?= $es_pasajeros && !$es_pagos_pasajeros ? 'activo' : '' ?>">

            <span>👥</span>
            <span class="texto">Pasajeros</span>

        </a>

        <!-- 4. CONTROL FINANCIERO -->

        <p class="menu-titulo">4. CONTROL FINANCIERO</p>

        <a href="<?= $base_url ?>modulos/gastos/listar.php"
           class="<?= $es_gastos ? 'activo' : '' ?>">

            <span>🧾</span>
            <span class="texto">Gastos de viajes</span>

        </a>

        <a href="<?= $base_url ?>modulos/pasajeros/listar.php?accion=pagar"
           class="<?= $es_pagos_pasajeros ? 'activo' : '' ?>">

            <span>💳</span>
            <span class="texto">Pagos de pasajeros</span>

        </a>

        <!-- CERRAR SESIÓN -->

        <p class="menu-titulo">CUENTA</p>

        <a href="<?= $base_url ?>cerrar_sesion.php">

            <span>↪</span>
            <span class="texto">Cerrar sesión</span>

        </a>

    </nav>

</aside>
