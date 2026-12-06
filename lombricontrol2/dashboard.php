<?php
session_start();
require 'conexion.php';

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

$id_usuario     = $_SESSION['usuario_id'];
$nombre_usuario = $_SESSION['usuario'];

// ---- Cama del usuario ----
$consultaCama = $pdo->prepare("SELECT id_cama, tamano_m2, cantidad_lombrices_inicial
                               FROM camas_lombriz WHERE id_usuario = ? LIMIT 1");
$consultaCama->execute([$id_usuario]);
$cama = $consultaCama->fetch(PDO::FETCH_ASSOC);
$id_cama            = $cama ? (int)$cama['id_cama'] : 0;
$tamano_m2          = $cama ? $cama['tamano_m2'] : 1.00;
$cantidad_lombrices = $cama ? $cama['cantidad_lombrices_inicial'] : 2000;

//  SOBRESCRITURA PARA PROTOTIPO FÍSICO
if (defined('MODO_PROTOTIPO') && MODO_PROTOTIPO) {
    $tamano_m2          = PROTO_TAMANO_M2;
    $cantidad_lombrices = PROTO_CANTIDAD_LOMBRICES;
}

// ---- Última lectura del sensor (POR CAMA, no global) ----
$consultaSensor = $pdo->prepare("
    SELECT id_dispositivo FROM dispositivos_sensores
    WHERE id_cama = ? LIMIT 1
");
$consultaSensor->execute([$id_cama]);
$sensor = $consultaSensor->fetch(PDO::FETCH_ASSOC);
$id_dispositivo = $sensor ? (int)$sensor['id_dispositivo'] : 0;

$lectura = null;
if ($id_dispositivo > 0) {
    $consultaLectura = $pdo->prepare("SELECT temperatura, humedad, nivel_lixiviado, fecha_hora
                                      FROM lecturas_sensores WHERE id_dispositivo = ?
                                      ORDER BY fecha_hora DESC LIMIT 1");
    $consultaLectura->execute([$id_dispositivo]);
    $lectura = $consultaLectura->fetch(PDO::FETCH_ASSOC);
}

if (!$lectura) {
    $lectura = [
        'temperatura'     => 20.0,
        'humedad'         => 70.0,
        'nivel_lixiviado' => 0.0,
        'fecha_hora'      => date('Y-m-d H:i:s')
    ];
}

// ---- Últimas actividades registradas ----
$stmt = $pdo->prepare("
    SELECT MAX(fecha_completada)
    FROM tareas
    WHERE id_cama = ? AND tipo = 'ALIMENTACION' AND estatus = 'COMPLETADA'
      AND fecha_completada IS NOT NULL
");
$stmt->execute([$id_cama]);
$ultimaAlimentacionBD = $stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT MAX(fecha_completada)
    FROM tareas
    WHERE id_cama = ? AND tipo = 'LIXIVIADO' AND estatus = 'COMPLETADA'
      AND fecha_completada IS NOT NULL
");
$stmt->execute([$id_cama]);
$ultimaRecoleccionBD = $stmt->fetchColumn();

// Si no hay registros, dar valores "vencidos" para que dispare alerta la primera vez
$ultima_alimentacion = $ultimaAlimentacionBD
    ? date('Y-m-d', strtotime($ultimaAlimentacionBD))
    : date('Y-m-d', strtotime('-3 days'));

$ultima_recoleccion = $ultimaRecoleccionBD
    ? date('Y-m-d', strtotime($ultimaRecoleccionBD))
    : date('Y-m-d', strtotime('-7 days'));


// LÓGICA DE TAREAS AUTOMÁTICAS 

$diasSinAlimento   = (int)((strtotime(date('Y-m-d')) - strtotime($ultima_alimentacion)) / 86400);
$diasSinRecolectar = (int)((strtotime(date('Y-m-d')) - strtotime($ultima_recoleccion))  / 86400);
$nivelLixiviado    = (float)$lectura['nivel_lixiviado'];


if (defined('MODO_PROTOTIPO') && MODO_PROTOTIPO) {
    // 0.2 L/m² * 0.1564 m² ≈ 0.031 L = 31 mL
    $umbralLixiviado = 0.2 * (float)$tamano_m2;
} else {
    $umbralLixiviado = max(0.2, 0.2 * (float)$tamano_m2);
}
$umbralRiesgo    = $umbralLixiviado * 3; // 3x el umbral = riesgo de acumulación

$tocaAlimentar  = ($diasSinAlimento   >= 3);
$tocaRecolectar = ($nivelLixiviado >= $umbralLixiviado || $diasSinRecolectar >= 7);
$lixiviadoEnRiesgo = ($nivelLixiviado >= $umbralRiesgo);

function crearTareaAutomaticaSiNoExiste($pdo, $id_cama, $id_dispositivo, $titulo, $tipo, $regla, $prioridad = 'ALTA') {
    // 1) ¿Existe una pendiente/en proceso igual?
    $stmt = $pdo->prepare("
        SELECT id_tarea FROM tareas
        WHERE id_cama = ? AND tipo = ? AND modo = 'AUTOMATIZADA'
          AND estatus IN ('PENDIENTE','EN_PROCESO','ADVERTENCIA')
        LIMIT 1
    ");
    $stmt->execute([$id_cama, $tipo]);
    if ($stmt->fetch()) return null;

    $stmt = $pdo->prepare("
        SELECT id_tarea FROM tareas
        WHERE id_cama = ? AND tipo = ? AND modo = 'AUTOMATIZADA'
          AND estatus = 'COMPLETADA'
          AND DATE(fecha_completada) = CURDATE()
        LIMIT 1
    ");
    $stmt->execute([$id_cama, $tipo]);
    if ($stmt->fetch()) return null;

    // 3) Crear
    $ins = $pdo->prepare("
        INSERT INTO tareas
            (id_cama, id_dispositivo, titulo, descripcion, tipo, modo,
             regla_disparo, prioridad, estatus, fecha_vencimiento)
        VALUES (?, ?, ?, '', ?, 'AUTOMATIZADA', ?, ?, 'PENDIENTE', CURDATE())
    ");
    $ins->execute([$id_cama, $id_dispositivo, $titulo, $tipo, $regla, $prioridad]);
    return (int)$pdo->lastInsertId();
}

if ($id_cama > 0) {
    if ($tocaAlimentar) {
        crearTareaAutomaticaSiNoExiste(
            $pdo, $id_cama, $id_dispositivo ?: null,
            'Alimentar lombrices', 'ALIMENTACION',
            "dias_sin_alimento >= 3 (actual: $diasSinAlimento)"
        );
    }
    if ($tocaRecolectar) {
        crearTareaAutomaticaSiNoExiste(
            $pdo, $id_cama, $id_dispositivo ?: null,
            'Recolectar lixiviado', 'LIXIVIADO',
            "nivel_lixiviado >= 1.0 ó días_sin_recoleccion >= 7 (nivel: {$nivelLixiviado}L, días: $diasSinRecolectar)"
        );
    }
}

$tareas_dashboard = [];
if ($id_cama > 0) {
    $stmtTareas = $pdo->prepare("
        SELECT id_tarea, titulo, tipo, prioridad, estatus, fecha_vencimiento, modo
        FROM tareas
        WHERE id_cama = ?
          AND estatus IN ('PENDIENTE','EN_PROCESO','ADVERTENCIA')
          AND NOT (modo = 'AUTOMATIZADA' AND tipo IN ('ALIMENTACION','LIXIVIADO'))
        ORDER BY
            CASE prioridad WHEN 'ALTA' THEN 1 WHEN 'MEDIA' THEN 2 ELSE 3 END,
            fecha_vencimiento ASC
        LIMIT 3
    ");
    $stmtTareas->execute([$id_cama]);
    $tareas_dashboard = $stmtTareas->fetchAll(PDO::FETCH_ASSOC);
}

$alertasCriticas = [];
if ($tocaAlimentar)  $alertasCriticas[] = "Alimento requerido (hace $diasSinAlimento días).";
if ($tocaRecolectar) $alertasCriticas[] = "Lixiviado listo para recolectar (nivel: {$nivelLixiviado} L).";


$racionKg = ($cantidad_lombrices / 2000) * 1.0;

$estadoAlimento = [
    'toca'      => $tocaAlimentar,
    'dias'      => $diasSinAlimento,
    'racion_kg' => round($racionKg, 1),
];

$estadoLixiviado = [
    'toca'    => $tocaRecolectar,
    'dias'    => $diasSinRecolectar,
    'nivel'   => (float)$nivelLixiviado,
    'umbral'  => (float)$umbralLixiviado,
    'riesgo'  => $lixiviadoEnRiesgo,
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel - Lombricontrol</title>
    <link rel="stylesheet" href="lombricontrol.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:ital,wght@0,200..1000;1,200..1000&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        /* ---- Banner de alertas sobrio (sin emojis ni sombras) ---- */
        .alert-banner {
            background: #f4f7ee;
            border-left: 4px solid #81a84f;
            color: #334331;
            padding: .9rem 1.1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            font-family: "Nunito", sans-serif;
        }
        .alert-banner strong {
            font-family: "Bebas Neue", sans-serif;
            font-size: 1.2rem;
            letter-spacing: 1px;
        }
        .alert-banner ul { list-style: none; margin: .3rem 0 0 0; padding: 0; }
        .alert-banner li { margin: .15rem 0; font-weight: 600; font-size: .9rem; }

        .tasks-list { list-style: none; padding: 0; margin: 0 0 1rem 0; }
        .task-item {
            display: flex; align-items: center; gap: .75rem;
            padding: .7rem .85rem; margin-bottom: .5rem;
            background: #fff; border-radius: 8px;
            border-left: 4px solid #64748b;
            font-family: "Nunito", sans-serif;
        }
        .task-item[data-tipo="RIEGO"]        { border-left-color: #3b82f6; }
        .task-item[data-tipo="TEMPERATURA"]  { border-left-color: #f97316; }
        .task-item[data-tipo="AIREACION"]    { border-left-color: #14b8a6; }
        .task-item[data-tipo="SEPARACION"]   { border-left-color: #8b5cf6; }
        .task-item[data-tipo="LIXIVIADO"]    { border-left-color: #eab308; }
        .task-item[data-tipo="ALIMENTACION"] { border-left-color: #84cc16; }
        .task-item[data-tipo="OTRO"]         { border-left-color: #64748b; }

        .task-item input[type="checkbox"] { width: 18px; height: 18px; cursor: pointer; accent-color: #81a84f; }
        .task-item-content { flex: 1; min-width: 0; }
        .task-item-title { font-weight: 700; color: #1a1a1a; font-size: .95rem; margin: 0; }
        .task-item-meta  { font-size: .78rem; color: #666; margin-top: .15rem; }
        .task-item-priority {
            font-size: .7rem; font-weight: 800; padding: 2px 8px;
            border-radius: 10px; color: #fff;
        }
        .task-item-priority.ALTA  { background: #dc2626; }
        .task-item-priority.MEDIA { background: #eab308; color: #333; }
        .task-item-priority.BAJA  { background: #81a84f; }

        .tasks-empty { text-align: center; color: #777; padding: 1rem; font-size: .9rem; font-style: italic; }

        .btn-admin-tareas {
            display: inline-flex; align-items: center; justify-content: center;
            gap: .5rem; width: 100%; padding: .8rem 1.5rem;
            background: #81a84f; color: #fff; border: none; border-radius: 6px;
            font-family: "Bebas Neue", sans-serif; font-size: 1.2rem;
            letter-spacing: 1px; cursor: pointer;
        }
        .btn-admin-tareas:hover { background: #6b8f3d; }

        .btn-ya-lo-hice {
            background: #81a84f; color: #fff; border: none; border-radius: 6px;
            padding: .5rem 1rem; font-family: "Bebas Neue", sans-serif;
            font-size: 1.1rem; letter-spacing: 1px; cursor: pointer;
        }
        .btn-ya-lo-hice:hover { background: #6b8f3d; }
        .btn-ya-lo-hice:disabled { background: #bbb; cursor: not-allowed; }
    </style>
</head>


<body class="pagina-dashboard">
    <div class="app">
        <aside>
            <div class="logo"><img src="logo.png" alt="Logo"></div>
            <button class="nav" aria-current="page">INICIO</button>
            <button class="nav" onclick="document.getElementById('tareas').scrollIntoView({behavior:'smooth'})">TAREAS</button>
            <button class="nav" onclick="abrirChat()">AYUDA</button>
            <button class="nav" onclick="window.location.href='ajustes.php';">AJUSTES</button>
            <button class="exit" title="Cerrar sesión" onclick="window.location.href='cerrar_sesion.php'">
                <svg viewBox="0 0 64 64" fill="none" stroke="#fff" stroke-width="5"><path d="M26 6H10v52h16"/><path d="M24 32h34M46 20l12 12-12 12"/></svg>
            </button>
        </aside>
        <main>
            <header>
                <h1 class="pill" id="pill">CARGANDO...</h1>
                <div class="user">
                    <i>❤︎</i>
                    <div>
                        <strong><?php echo htmlspecialchars($_SESSION['usuario']); ?></strong><br>
                        <small>Cama de <?php echo $tamano_m2; ?> m² · <?php echo $cantidad_lombrices; ?> lombrices</small>
                    </div>
                </div>
            </header>

            <!-- Banner de alertas críticas -->
            <?php if (!empty($alertasCriticas)): ?>
                <div class="alert-banner" role="alert">
                    <div>
                        <strong>Tareas urgentes pendientes</strong>
                        <ul>
                            <?php foreach ($alertasCriticas as $a): ?>
                                <li><?= htmlspecialchars($a) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <section class="panel">
                <div>
                    <h2>TEMPERATURA</h2>
                    <div class="card">
                        <div class="track">
                            <div class="bar"></div>
                            <div class="needle" id="agujaTemperatura"></div>
                        </div>
                        <div class="scale"><span>bajo</span><span>Ideal</span><span>Alto</span></div>
                    </div>
                    <div class="desc" id="descTemperatura"></div>
                </div>

                <div>
                    <h2>HUMEDAD</h2>
                    <div class="card">
                        <div class="track">
                            <div class="bar"></div>
                            <div class="needle" id="agujaHumedad"></div>
                        </div>
                        <div class="scale"><span>Seco</span><span>Ideal</span><span>Mojado</span></div>
                    </div>
                    <div class="desc" id="descHumedad"></div>
                </div>

                <div class="alert-card" id="tarjetaAlimento">
    <div class="big" id="tituloAlimento">ALIMENTO</div>
    <p id="infoAlimento"></p>
    <button class="btn btn-ya-lo-hice" id="botonAlimento" style="display:none"
            onclick="completarTareaCritica(this, 'ALIMENTACION')">
        Ya lo hice
    </button>
    <button class="btn-help-duda" title="¿Cómo alimentar a mis lombrices?"
            onclick="preguntarAlChat('¿Cómo debo alimentar a mis lombrices y en qué cantidad?')">
        ?
    </button>
</div>

                <div class="alert-card" id="tarjetaLixiviado">
                    <div class="big" id="tituloLixiviado">LIXIVIADO</div>
                    <div class="meter"><div id="barraLixiviado"></div></div>
                    <p id="infoLixiviado"></p>
                    <button class="btn btn-ya-lo-hice" id="botonLixiviado" style="display:none"
                            onclick="completarTareaCritica(this, 'LIXIVIADO')">
                        Ya lo hice
                    </button>
                </div>

                <div class="tasks" id="tareas">
                    <h2>TAREAS</h2>
                    <div class="card">
                        <ul class="tasks-list" id="lista-tareas-dashboard">
                            <?php if (empty($tareas_dashboard)): ?>
                                <li class="tasks-empty">
                                    <i class="fa-regular fa-circle-check"></i>
                                    No tienes otras tareas pendientes.
                                </li>
                            <?php else: ?>
                                <?php foreach ($tareas_dashboard as $t): ?>
                                    <li class="task-item" data-id="<?= (int)$t['id_tarea'] ?>" data-tipo="<?= htmlspecialchars($t['tipo']) ?>">
                                        <input type="checkbox" onchange="completarTareaDashboard(this)">
                                        <div class="task-item-content">
                                            <div class="task-item-title">
                                                <?= htmlspecialchars($t['titulo']) ?>
                                                <?php if ($t['modo'] === 'AUTOMATIZADA'): ?>
                                                    <span class="auto-badge"><i class="fa-solid fa-robot"></i> auto</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="task-item-meta">
                                                <?php
                                                    $fechaTxt = $t['fecha_vencimiento']
                                                        ? date('d/m/Y', strtotime($t['fecha_vencimiento']))
                                                        : 'sin fecha';
                                                    echo "Vence: $fechaTxt";
                                                ?>
                                            </div>
                                        </div>
                                        <span class="task-item-priority <?= $t['prioridad'] ?>"><?= $t['prioridad'] ?></span>
                                    </li>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </ul>
                        <button type="button" class="btn-admin-tareas" onclick="window.location.href='tareas.php';">
                            <i class="fa-solid fa-list-check"></i> ADMINISTRAR TAREAS
                        </button>
                    </div>
                </div>

                <div class="stamp" id="sello"></div>
            </section>
        </main>
    </div>

    <script>
        const DATOS_BD = {
            temperatura:        <?php echo json_encode((float)$lectura['temperatura']); ?>,
            humedad:            <?php echo json_encode((float)$lectura['humedad']); ?>,
            nivel_lixiviado:    <?php echo json_encode((float)$lectura['nivel_lixiviado']); ?>,
            fecha_lectura:      <?php echo json_encode($lectura['fecha_hora']); ?>,
            tamano_m2:          <?php echo json_encode((float)$tamano_m2); ?>,
            cantidad_lombrices: <?php echo json_encode((int)$cantidad_lombrices); ?>
        };

        const ESTADO = {
            alimento:  <?php echo json_encode($estadoAlimento); ?>,
            lixiviado: <?php echo json_encode($estadoLixiviado); ?>
        };

        const COLORES = { rojo: '#eb4d62', amarillo: '#e8f374', verde: '#83a74d' };

        const TEMPERATURA = {
            puntos: [5, 15, 25, 35],
            zonas: [
                { maximo: 10, tipo: 'Muy fría', color: 'rojo', descripcion: 'Por debajo de 10 °C casi no comen.', accion: 'Cubre el cajón con una cobija.' },
                { maximo: 15, tipo: 'Fría', color: 'rojo', descripcion: 'Actividad lenta.', accion: 'Evita corrientes de aire.' },
                { maximo: 25, tipo: 'Ideal', color: 'amarillo', descripcion: 'Rango óptimo (15 a 25 °C).', accion: 'Manten tu caja en la sombra.' },
                { maximo: 30, tipo: 'Cálida', color: 'verde', descripcion: 'Se acercan al límite.', accion: 'Mueve tu lombricario a la sombra.' },
                { maximo: 99, tipo: 'Caliente', color: 'verde', descripcion: 'Riesgo de muerte.', accion: 'URGENCIA!!! sombra y ventilacion.' }
            ]
        };

        const HUMEDAD = {
            puntos: [40, 70, 85, 100],
            zonas: [
                { maximo: 50, tipo: 'Muy seca', color: 'rojo', descripcion: 'Se deshidratan rápido.', accion: 'ROCIA agua sin encharcar.' },
                { maximo: 70, tipo: 'Baja', color: 'rojo', descripcion: 'El sustrato se está secando.', accion: 'ROCIA un poco de agua.' },
                { maximo: 85, tipo: 'Correcta', color: 'amarillo', descripcion: 'Rango ideal (70 a 85 %).', accion: 'nada.' },
                { maximo: 90, tipo: 'Alta', color: 'verde', descripcion: 'Exceso moderado.', accion: 'Agrega material seco, como carton' },
                { maximo: 101, tipo: 'Exceso', color: 'verde', descripcion: 'Está encharcado.', accion: 'Mezcla material seco.' }
            ]
        };

        function obtenerZona(c, v) { return c.zonas.find(z => v <= z.maximo) || c.zonas[c.zonas.length - 1]; }
        function obtenerPosicion(c, v) {
            const p = c.puntos, o = [0, 37.5, 62.5, 100];
            if (v <= p[0]) return 0;
            if (v >= p[3]) return 100;
            for (let i = 0; i < 3; i++) {
                if (v <= p[i+1]) return o[i] + (v - p[i]) / (p[i+1] - p[i]) * (o[i+1] - o[i]);
            }
            return 50;
        }
        function dibujarMedidor(c, v, idAguja, idDesc, nombre) {
            const z = obtenerZona(c, v);
            document.getElementById(idAguja).style.left = obtenerPosicion(c, v) + '%';
            document.getElementById(idDesc).innerHTML = `
                <h3>${nombre} ${z.tipo} <span class="badge" style="background:${COLORES[z.color]}">${z.tipo}</span></h3>
                <p>${z.descripcion}</p>
                <p class="tip"><b>Que hacer:</b> ${z.accion}</p>
            `;
            return z;
        }

        async function completarTareaCritica(btn, tipo) {
            const nombres = {
                ALIMENTACION: 'la alimentación de las lombrices',
                LIXIVIADO: 'la recolección de lixiviado'
            };

            if (!confirm(`¿Confirmas que ya realizaste ${nombres[tipo]}?`)) return;

            btn.disabled = true;
            btn.textContent = 'Guardando...';

            try {
                const body = new URLSearchParams({
                    accion: 'registrar_critica',
                    tipo: tipo
                });

                const res = await fetch('tareas.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body
                });

                const data = await res.json();
                if (!data.ok) throw new Error(data.error || 'Error al registrar');

                btn.textContent = 'Completado';
                setTimeout(() => location.reload(), 900);
            } catch (e) {
                alert('No se pudo registrar la actividad: ' + e.message);
                btn.disabled = false;
                btn.textContent = 'Ya lo hice';
            }
        }

        async function completarTareaDashboard(checkbox) {
            const li = checkbox.closest('.task-item');
            const idTarea = li.dataset.id;
            if (!idTarea) return;

            li.classList.add('loading');
            try {
                const body = new URLSearchParams({ accion: 'completar', id_tarea: idTarea });
                const res  = await fetch('tareas.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body
                });
                const data = await res.json();
                if (!data.ok) throw new Error(data.error || 'Error al completar');

                li.style.transition = 'opacity .3s, transform .3s';
                li.style.opacity = '0';
                li.style.transform = 'translateX(30px)';
                setTimeout(() => {
                    li.remove();
                    const lista = document.getElementById('lista-tareas-dashboard');
                    if (lista.querySelectorAll('.task-item').length === 0) {
                        lista.innerHTML = `<li class="tasks-empty">
                            <i class="fa-regular fa-circle-check"></i>
                            No tienes otras tareas pendientes.
                        </li>`;
                    }
                }, 300);
            } catch (e) {
                alert('No se pudo completar la tarea: ' + e.message);
                checkbox.checked = false;
                li.classList.remove('loading');
            }
        }

        function iniciar() {
            const zonaT = dibujarMedidor(TEMPERATURA, DATOS_BD.temperatura, 'agujaTemperatura', 'descTemperatura', 'Temperatura');
            const zonaH = dibujarMedidor(HUMEDAD,     DATOS_BD.humedad,     'agujaHumedad',     'descHumedad',     'Humedad');

            const indicador = document.getElementById('pill');
            const todoBien  = zonaT.color === 'amarillo' && zonaH.color === 'amarillo';
            indicador.className = 'pill ' + (todoBien ? 'ok' : 'warn');
            indicador.innerHTML = todoBien ? 'SISTEMA OPERANDO CORRECTAMENTE' : 'SISTEMA REQUIERE ATENCIÓN';

            const { toca: tocaAlimentar, dias: diasSinAlimento, racion_kg: racion } = ESTADO.alimento;
            const tarjetaA = document.getElementById('tarjetaAlimento');
            const tituloA  = document.getElementById('tituloAlimento');
            const infoA    = document.getElementById('infoAlimento');
            const botonA   = document.getElementById('botonAlimento');

            if (tocaAlimentar) {
                tarjetaA.classList.add('due');
                tituloA.textContent = 'ALIMENTO REQUERIDO';
                infoA.innerHTML = `Última vez: hace ${diasSinAlimento} días.<br>
                                   Medida sugerida: <b>${racion.toFixed(1)} kg</b> de residuos.`;
                botonA.style.display = 'inline-block';
            } else {
                tarjetaA.classList.remove('due');
                tituloA.textContent = 'ALIMENTO AL DÍA';
                infoA.innerHTML = `Última vez: hace ${diasSinAlimento} días.`;
                botonA.style.display = 'none';
            }

            
const { toca: tocaRecolectar, dias: diasSinRecolectar, nivel, umbral, riesgo } = ESTADO.lixiviado;
const tarjetaL = document.getElementById('tarjetaLixiviado');
const tituloL  = document.getElementById('tituloLixiviado');
const infoL    = document.getElementById('infoLixiviado');
const barraL   = document.getElementById('barraLixiviado');
const botonL   = document.getElementById('botonLixiviado');

barraL.style.width = Math.min(100, (nivel / umbral) * 100) + '%';

if (riesgo) {
    // ⚠️ Nivel excesivo
    tarjetaL.classList.add('due');
    tarjetaL.classList.add('danger'); // opcional: estilo rojo
    tituloL.textContent = '¡LIXIVIADO AL LÍMITE!';
    infoL.innerHTML = `Nivel actual: <b>${nivel.toFixed(2)} L</b> — excede el doble del umbral (${umbral.toFixed(2)} L).<br>
                       <b>Riesgo de acumulación.</b> Recolecta cuanto antes.`;
    botonL.style.display = 'inline-block';
} else if (tocaRecolectar) {
    tarjetaL.classList.add('due');
    tarjetaL.classList.remove('danger');
    tituloL.textContent = 'LIXIVIADO LISTO';
    infoL.innerHTML = `Nivel actual: <b>${nivel.toFixed(2)} L</b> (umbral: ${umbral.toFixed(2)} L).<br>
                       Última recolección: hace ${diasSinRecolectar} días.`;
    botonL.style.display = 'inline-block';
} else {
    tarjetaL.classList.remove('due', 'danger');
    tituloL.textContent = 'LIXIVIADO AL DÍA';
    infoL.innerHTML = `Nivel actual: <b>${nivel.toFixed(2)} L</b> de ${umbral.toFixed(2)} L.<br>
                       Última recolección: hace ${diasSinRecolectar} días.`;
    botonL.style.display = 'none';
}

            document.getElementById('sello').textContent = `Última lectura: ${DATOS_BD.fecha_lectura}`;
        }

        document.addEventListener('DOMContentLoaded', iniciar);
    </script>


<div id="lc-chat-overlay" class="lc-chat-overlay" onclick="cerrarChat()"></div>

<aside id="lc-chat-panel" class="lc-chat-panel" aria-hidden="true">
    <div class="lc-chat-container">
        <div class="lc-chat-header">
            <span>Asistente Lombricontrol</span>
            <button class="lc-chat-close" onclick="cerrarChat()" title="Cerrar">✕</button>
        </div>
        <div class="lc-chat-box" id="lc-chatBox">
            <div class="lc-mensaje lc-bot">
                ¡Hola, Hola! Soy tu asistente de Lombricontrol. ¿Qué duda tienes sobre tu lombricario o el clima? (★‿★)
            </div>
        </div>
        <div class="lc-input-area">
            <input type="text" id="lc-userInput" placeholder="Escribe tu duda aquí..."
                   onkeypress="if(event.key === 'Enter') enviarMensaje()">
            <button onclick="enviarMensaje()">Enviar</button>
        </div>
    </div>
</aside>

<style>
/* ===== PANEL DEL CHAT ===== */

.lc-chat-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,.35);
    opacity: 0;
    pointer-events: none;
    transition: opacity .3s ease;
    z-index: 9998;
}

.lc-chat-overlay.lc-open {
    opacity: 1;
    pointer-events: auto;
}

.lc-chat-panel {
    position: fixed;
    top: 0;
    right: 0;
    width: 480px;
    max-width: 100%;
    height: 100vh;
    height: 100dvh;
    background: #f0f4f0;
    box-shadow: -4px 0 18px rgba(0,0,0,.18);
    transform: translateX(100%);
    transition: transform .35s cubic-bezier(.4,0,.2,1);
    z-index: 9999;
    display: flex;
    flex-direction: column;
    font-family: Arial, sans-serif;
    box-sizing: border-box;
    border-radius:8px;
}

.lc-chat-panel.lc-open {
    transform: translateX(0);
}

.lc-chat-container {
    display: flex;
    flex-direction: column;
    width: 100%;
    height: 100%;
    min-width: 0;
    min-height: 0;
    background: white;
    box-sizing: border-box;
    overflow: hidden;
    border-radius:8px;
}

.lc-chat-container * {
    box-sizing: border-box;
}

.lc-chat-header {
    flex-shrink: 0;
    background: #83a74d;
    color: white;
    padding: 15px 18px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-weight: bold;
    font-size: 15px;
}

.lc-chat-close {
    background: transparent;
    border: none;
    color: white;
    font-size: 18px;
    cursor: pointer;
    padding: 0 6px;
    line-height: 1;
    width: auto;
    flex-shrink: 0;
}

.lc-chat-box {
    flex: 1;
    min-height: 0;
    min-width: 0;
    padding: 18px;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 10px;
    background: #ffffff;
}

.lc-mensaje {
    padding: 12px 16px;
    border-radius: 15px;
    max-width: 82%;
    font-size: 14px;
    line-height: 1.4;
    overflow-wrap: anywhere;
}

.lc-usuario {
    background: #83a74d;
    align-self: flex-end;
    border-bottom-right-radius: 2px;
}

.lc-bot {
    background: #735d3e;
    align-self: flex-start;
    border-bottom-left-radius: 2px;
}

.lc-input-area {
    display: flex;
    flex-shrink: 0;
    width: 100%;
    min-width: 0;
    border-top: 1px solid #ddd;
    background: white;
    padding: 0;
    gap: 0;
}

.lc-input-area input {
    flex: 1;
    width: 0;
    min-width: 0;
    border: none;
    padding: 16px;
    font-size: 14px;
    outline: none;
    font-family: inherit;
    box-sizing: border-box;
}

.lc-input-area button {
    flex-shrink: 0;
    width: auto;
    min-width: 85px;
    background: #735d3e;
    color: white;
    border: none;
    padding: 0 16px;
    cursor: pointer;
    font-weight: bold;
    font-family: inherit;
    box-sizing: border-box;
}

.lc-input-area button:hover {
    background: #83a74d;
}

.alert-card.due.danger {
    border-left-color: #dc2626;
    background: #000000;
}
.alert-card.due.danger .big {
    color: #b91c1c;
}




.alert-card { position: relative; } 

.btn-help-duda {
    position: absolute;
    bottom: 8px;
    right: 10px;
    width: 26px;
    height: 26px;
    border-radius: 50%;
    border: 2px solid #81a84f;
    background: #fff;
    color: #81a84f;
    font-weight: 900;
    font-family: "Bebas Neue", sans-serif;
    font-size: 1rem;
    line-height: 1;
    cursor: pointer;
    transition: background .2s, transform .15s;
}
.btn-help-duda:hover {
    background: #81a84f;
    color: #fff;
    transform: scale(1.1);
}

/* Adaptación para pantallas pequeñas */
@media (max-width: 500px) {
    .lc-chat-panel {
        width: 100%;
        max-width: 100%;
    }
}
</style>

<script>
const LC_LATITUD  = 27.4828;
const LC_LONGITUD = -109.9304;



function preguntarAlChat(pregunta) {
    abrirChat();
    setTimeout(() => {
        const input = document.getElementById('lc-userInput');
        if (input) {
            input.value = pregunta;
            input.focus();
        }
    }, 400);
}






function abrirChat() {
    document.getElementById('lc-chat-panel').classList.add('lc-open');
    document.getElementById('lc-chat-overlay').classList.add('lc-open');
    document.getElementById('lc-chat-panel').setAttribute('aria-hidden', 'false');
    setTimeout(() => document.getElementById('lc-userInput').focus(), 350);
}

function cerrarChat() {
    document.getElementById('lc-chat-panel').classList.remove('lc-open');
    document.getElementById('lc-chat-overlay').classList.remove('lc-open');
    document.getElementById('lc-chat-panel').setAttribute('aria-hidden', 'true');
}

async function lc_obtenerClimaActual() {
    try {
        const urlClima = `https://api.open-meteo.com/v1/forecast?latitude=${LC_LATITUD}&longitude=${LC_LONGITUD}&current_weather=true&daily=temperature_2m_max,temperature_2m_min,precipitation_probability_max&timezone=auto&forecast_days=3`;
        const res  = await fetch(urlClima);
        const data = await res.json();

        return `
            DATOS METEOROLÓGICOS EN TIEMPO REAL DE LA ZONA:
            - Temperatura actual: ${data.current_weather.temperature}°C
            - Pronóstico de hoy: Máxima ${data.daily.temperature_2m_max[0]}°C, Mínima ${data.daily.temperature_2m_min[0]}°C, Probabilidad de lluvia: ${data.daily.precipitation_probability_max[0]}%
        `;
    } catch (e) {
        return "Datos del clima no disponibles temporalmente.";
    }
}

async function enviarMensaje() {
    const input = document.getElementById("lc-userInput");
    const texto = input.value.trim();
    if (!texto) return;

    lc_agregarMensaje(texto, "lc-usuario");
    input.value = "";

    const idCargando = lc_agregarMensaje("Analizando...", "lc-bot");

    try {
        const reporteClima = await lc_obtenerClimaActual();

        const respuestaServidor = await fetch('api_proxy.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ mensaje: texto, clima: reporteClima })
        });

        const textoCrudo = await respuestaServidor.text();
        const elementoCargando = document.getElementById(idCargando);
        if (elementoCargando) elementoCargando.remove();

        let datos;
        try {
            datos = JSON.parse(textoCrudo);
        } catch (e) {
            lc_agregarMensaje("❌ PHP devolvió esto (mira consola F12): " + textoCrudo.substring(0, 100), "lc-bot");
            console.error("Respuesta cruda del servidor PHP:", textoCrudo);
            return;
        }

        if (datos.error) {
            lc_agregarMensaje("❌ Error: " + (datos.error.message || datos.error), "lc-bot");
            return;
        }

        if (datos.choices && datos.choices[0]?.message?.content) {
            lc_agregarMensaje(datos.choices[0].message.content, "lc-bot");
        } else {
            lc_agregarMensaje("⚠️ Respuesta inesperada del servidor.", "lc-bot");
        }
    } catch (error) {
        const elementoCargando = document.getElementById(idCargando);
        if (elementoCargando) elementoCargando.remove();
        lc_agregarMensaje("❌ Error de red real: " + error.message, "lc-bot");
        console.error(error);
    }
}

function lc_agregarMensaje(texto, clase) {
    const chatBox = document.getElementById("lc-chatBox");
    const div = document.createElement("div");
    const id  = "lc-msg-" + Date.now() + Math.random();
    div.id = id;
    div.className = `lc-mensaje ${clase}`;
    div.textContent = texto;
    chatBox.appendChild(div);
    chatBox.scrollTop = chatBox.scrollHeight;
    return id;
}

</script>


<script src="global.js"></script>

</body>
</html>