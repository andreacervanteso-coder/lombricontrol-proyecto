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
if (!$cama) die("No se encontró una cama asociada al usuario.");
$idCama            = (int)$cama['id_cama'];
$tamano_m2         = $cama['tamano_m2'];
$cantidad_lombrices= $cama['cantidad_lombrices_inicial'];


$esAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
       && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if ($esAjax) {
    header('Content-Type: application/json; charset=utf-8');
    $accion = $_POST['accion'] ?? $_GET['accion'] ?? '';

    try {
        // ---- LISTAR ----
        if ($accion === 'listar') {
            $stmt = $pdo->prepare("
                SELECT id_tarea, titulo, descripcion, tipo, prioridad, estatus,
                       fecha_vencimiento, modo, regla_disparo, completada_por
                FROM tareas
                WHERE id_cama = ?
                ORDER BY fecha_creacion DESC
            ");
            $stmt->execute([$idCama]);
            echo json_encode(['ok' => true, 'tareas' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            exit;
        }

        if ($accion === 'crear') {
            $titulo      = trim($_POST['titulo'] ?? '');
            $descripcion = trim($_POST['descripcion'] ?? '');
            $tipo        = strtoupper($_POST['tipo'] ?? 'OTRO');
            $prioridad   = strtoupper($_POST['prioridad'] ?? 'MEDIA');
            $modo        = strtoupper($_POST['modo'] ?? 'MANUAL');
            $vencimiento = $_POST['vencimiento'] ?? null;

            $tiposValidos = ['RIEGO','TEMPERATURA','AIREACION','SEPARACION','LIXIVIADO','ALIMENTACION','OTRO'];
            $prioridadesValidas = ['ALTA','MEDIA','BAJA'];
            $modosValidos       = ['MANUAL','AUTOMATIZADA'];

            if ($titulo === ''
                || !in_array($tipo, $tiposValidos)
                || !in_array($prioridad, $prioridadesValidas)
                || !in_array($modo, $modosValidos)) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'Datos inválidos']);
                exit;
            }

            $stmt = $pdo->prepare("
                INSERT INTO tareas
                    (id_cama, id_dispositivo, titulo, descripcion, tipo, modo,
                     regla_disparo, prioridad, estatus, fecha_vencimiento)
                VALUES (?, NULL, ?, ?, ?, ?, NULL, ?, 'PENDIENTE', ?)
            ");
            $stmt->execute([
                $idCama, $titulo, $descripcion, $tipo, $modo, $prioridad, $vencimiento ?: null
            ]);

            echo json_encode(['ok' => true, 'id_tarea' => (int)$pdo->lastInsertId()]);
            exit;
        }

        if ($accion === 'registrar_critica') {

            $tipo = strtoupper($_POST['tipo'] ?? '');
            $tiposPermitidos = ['ALIMENTACION', 'LIXIVIADO'];

            if (!in_array($tipo, $tiposPermitidos, true)) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'Tipo de actividad inválido']);
                exit;
            }

            $stmt = $pdo->prepare("
                SELECT id_tarea
                FROM tareas
                WHERE id_cama = ? AND tipo = ? AND modo = 'AUTOMATIZADA'
                  AND estatus IN ('PENDIENTE','EN_PROCESO','ADVERTENCIA')
                ORDER BY id_tarea DESC LIMIT 1
            ");
            $stmt->execute([$idCama, $tipo]);
            $idTareaPendiente = $stmt->fetchColumn();

            if ($idTareaPendiente) {
                $stmt = $pdo->prepare("
                    UPDATE tareas
                    SET estatus = 'COMPLETADA',
                        fecha_completada = NOW(),
                        completada_por = 'USUARIO'
                    WHERE id_tarea = ? AND id_cama = ?
                ");
                $stmt->execute([$idTareaPendiente, $idCama]);
            } else {
                $titulos = [
                    'ALIMENTACION' => 'Alimentar lombrices',
                    'LIXIVIADO'    => 'Recolectar lixiviado'
                ];
                $stmt = $pdo->prepare("
                    INSERT INTO tareas
                        (id_cama, id_dispositivo, titulo, descripcion, tipo, modo,
                         regla_disparo, prioridad, estatus, fecha_vencimiento,
                         fecha_completada, completada_por)
                    VALUES
                        (?, NULL, ?, 'Actividad registrada desde el dashboard',
                         ?, 'AUTOMATIZADA', 'Registro manual desde dashboard',
                         'ALTA', 'COMPLETADA', CURDATE(), NOW(), 'USUARIO')
                ");
                $stmt->execute([$idCama, $titulos[$tipo], $tipo]);
            }


if ($tipo === 'LIXIVIADO') {
    $stmtDisp = $pdo->prepare("SELECT id_dispositivo FROM dispositivos_sensores WHERE id_cama = ? LIMIT 1");
    $stmtDisp->execute([$idCama]);
    $idDisp = $stmtDisp->fetchColumn();

    if ($idDisp) {
        $stmtUlt = $pdo->prepare("
            SELECT temperatura, humedad FROM lecturas_sensores
            WHERE id_dispositivo = ? ORDER BY fecha_hora DESC LIMIT 1
        ");
        $stmtUlt->execute([$idDisp]);
        $ult = $stmtUlt->fetch(PDO::FETCH_ASSOC) ?: ['temperatura' => 20.0, 'humedad' => 70.0];

        $ins = $pdo->prepare("
            INSERT INTO lecturas_sensores (id_dispositivo, temperatura, humedad, nivel_lixiviado, fecha_hora)
            VALUES (?, ?, ?, 0.0, NOW())
        ");
        $ins->execute([$idDisp, $ult['temperatura'], $ult['humedad']]);
    }
}


            echo json_encode([
                'ok' => true,
                'mensaje' => 'Actividad registrada correctamente'
            ]);
            exit;
        }

        if ($accion === 'completar') {
            $idTarea = (int)($_POST['id_tarea'] ?? 0);
            if ($idTarea <= 0) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'ID inválido']);
                exit;
            }

            $stmt = $pdo->prepare("
                UPDATE tareas
                SET estatus = 'COMPLETADA',
                    fecha_completada = NOW(),
                    completada_por   = 'USUARIO'
                WHERE id_tarea = ? AND id_cama = ?
            ");
            $stmt->execute([$idTarea, $idCama]);
            echo json_encode(['ok' => true, 'afectadas' => $stmt->rowCount()]);
            exit;
        }

        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Acción desconocida']);
        exit;

    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lombricario - Administrador de Tareas</title>
    <link rel="stylesheet" href="lombricontrol.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:ital,wght@0,200..1000;1,200..1000&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
       .main-title { display:flex; align-items:center; gap:1rem; margin-bottom:1.5rem; }
.main-title h1 { font-family:"Bebas Neue",sans-serif; font-size:2.5rem; color:#81a84f; letter-spacing:2px; white-space:nowrap; }
.main-title h1 span { color: black;}
.main-title .line { flex:1; height:4px; background:#81a84f; border-radius:2px; }

.task-table-container { background:#000; border-radius:12px; padding:10px; overflow-x:auto; }
.task-table { width:100%; border-collapse:collapse; background:#fff; border-radius:8px; overflow:hidden; }
.task-table th { background:#334331; color:#fff; font-family:"Bebas Neue",sans-serif; font-size:1.2rem; padding:12px; text-align:center; letter-spacing:1px; }
.task-table td { padding:12px; text-align:center; border-bottom:1px solid #eee; color:#333; font-size:.95rem; font-weight:600; }
.task-table tbody tr:nth-child(even) { background:#f8fcf4; }
.task-table tbody tr:nth-child(odd)  { background:#fff; }

.task-row[data-tipo="RIEGO"]       td:first-child { border-left:6px solid #3b82f6; }
.task-row[data-tipo="TEMPERATURA"] td:first-child { border-left:6px solid #f97316; }
.task-row[data-tipo="AIREACION"]   td:first-child { border-left:6px solid #14b8a6; }
.task-row[data-tipo="SEPARACION"]  td:first-child { border-left:6px solid #8b5cf6; }
.task-row[data-tipo="LIXIVIADO"]   td:first-child { border-left:6px solid #eab308; }
.task-row[data-tipo="OTRO"]        td:first-child { border-left:6px solid #64748b; }
.task-row[data-tipo="ALIMENTACION"] td:first-child { border-left:6px solid #84cc16; }

.status-icon { font-size:1.4rem; font-weight:900; }
.status-alta  { color:#dc2626; }
.status-media { color:#eab308; }
.status-baja  { color:#81a84f; }

.btn-completar {
    background:#81a84f; color:#fff; border:none; border-radius:6px;
    padding:.45rem .8rem; cursor:pointer; font-size:.85rem; font-weight:700;
    transition:background .2s, transform .2s;
}
.btn-completar:hover { background:#6b8f3d; transform:scale(1.05); }
.btn-completar:disabled { background:#bbb; cursor:not-allowed; transform:none; }

.fab { position:fixed; bottom:30px; right:30px; width:65px; height:65px; border-radius:50%; background:#81a84f; color:#fff; font-size:2.5rem; display:flex; justify-content:center; align-items:center; border:none; cursor:pointer; transition:transform .2s, background .2s; z-index:100; }
.fab:hover { background:#6b8f3d; transform:scale(1.1); }

.modal-overlay { position:fixed; inset:0; background:rgba(0,0,0,.6); display:flex; justify-content:center; align-items:center; opacity:0; visibility:hidden; transition:opacity .3s, visibility .3s; z-index:200; }
.modal-overlay.active { opacity:1; visibility:visible; }
.modal-content { background:#fff; padding:2rem; border-radius:12px; width:90%; max-width:480px; transform:scale(.8); transition:transform .3s cubic-bezier(.175,.885,.32,1.275); }
.modal-overlay.active .modal-content { transform:scale(1); }
.modal-content h2 { font-family:"Bebas Neue",sans-serif; color:black; font-size:2rem; margin-bottom:1.2rem; text-align:center; }
.modal-content label { display:block; font-weight:700; color:#333; margin-bottom:.3rem; font-size:.85rem; }
.modal-content input, .modal-content select, .modal-content textarea { width:100%; padding:.7rem; margin-bottom:1rem; border:1px solid #ffffff; border-radius:6px; font-size:.95rem; background:#f8fafc; outline:none; }
.modal-content textarea { resize:vertical; min-height:70px; }
.modal-actions { display:flex; gap:1rem; margin-top:.5rem; }
.modal-actions button { flex:1; padding:.8rem; border:none; border-radius:6px; font-family:"Bebas Neue",sans-serif; font-size:1.3rem; cursor:pointer; }
.btn-cancelar { background:#e2e8f0; color:#333; }
.btn-cancelar:hover { background:#cbd5e1; }
.btn-guardar { background:#81a84f; color:#fff; }
.btn-guardar:hover { background:#6b8f3d; }

#btn-actuales{
    background-color: #735d3e;
    border: none;
    color: white;
    font-family: "Bebas Neue", sans-serif;
    font-size: 1.5rem;
    text-align: center;
    padding: 0.5rem 1rem;
    cursor: pointer;
    border-radius: 5px;
}

#btn-actuales:hover{
    background-color: #83a74d;
}

#btn-historial{
    background-color: #735d3e;
    border: none;
    color: white;
    font-family: "Bebas Neue", sans-serif;
    font-size: 1.5rem;
    text-align: center;
    padding: 0.5rem 1rem;
    cursor: pointer;
    border-radius: 5px;
}

#btn-historial:hover{
    background-color: #83a74d;
}
    </style>
</head>
<body class="pagina-dashboard">

<div class="app">
<aside>
            <div class="logo"><img src="logo.png" alt="Logo"></div>
            <button class="nav" onclick="window.location.href='dashboard.php';">INICIO</button>

            <button style="background-color: #83a74d; color: white; font-family:Bebas Neue, sans-serif; font-size:1.5rem; border-radius: 5px; border: none; padding: 0.5rem 1rem; cursor: pointer;">TAREAS</button>
            <button class="nav" onclick="abrirChat()">AYUDA</button>
            <button class="nav" onclick="window.location.href='ajustes.php';">AJUSTES</button>
            <button class="exit" title="Cerrar sesión" onclick="window.location.href='cerrar_sesion.php'">
                <svg viewBox="0 0 64 64" fill="none" stroke="#fff" stroke-width="5"><path d="M26 6H10v52h16"/><path d="M24 32h34M46 20l12 12-12 12"/></svg>
            </button>
        </aside>

    <main>
        <header>
            <div class="main-title">
                <h1>ADMINISTRADOR DE TAREAS</h1>
                <div class="line"></div>
            </div>
             <div class="user">
                    <i>❤︎</i>
                    <div>
                        <strong><?php echo htmlspecialchars($_SESSION['usuario']); ?></strong><br>
                        <small>Cama de <?php echo $tamano_m2; ?> m² · <?php echo $cantidad_lombrices; ?> lombrices</small>
                    </div>
                </div>
        </header>

        <div class="nav-top">
            <button id="btn-actuales" class="active" onclick="cambiarVista('actuales')">Tareas Actuales</button>
            <button id="btn-historial" onclick="cambiarVista('historial')">Historial de Tareas</button>
        </div>

        <div class="task-table-container">
            <table class="task-table">
                <thead>
                    <tr>
                        <th>TAREA</th>
                        <th>VENCIMIENTO</th>
                        <th>PRIORIDAD</th>
                        <th>DESCRIPCIÓN</th>
                        <th>ESTATUS</th>
                        <th>ACCIÓN</th>
                    </tr>
                </thead>
                <tbody id="tabla-tareas-body"></tbody>
            </table>
        </div>
    </main>
</div>

<button class="fab" onclick="abrirModal()" title="Añadir Tarea">+</button>

<div class="modal-overlay" id="modal-tarea">
    <div class="modal-content">
        <h2>Nueva Tarea</h2>
        <form id="form-tarea" onsubmit="guardarTarea(event)">
            <label for="titulo">Título de la tarea</label>
            <input type="text" id="titulo" required placeholder="Ej. Regar lombrices">

            <label for="descripcion">Descripción corta</label>
            <textarea id="descripcion" required placeholder="Detalles breves..."></textarea>

            <label for="tipo">Tipo de tarea</label>
            <select id="tipo" required>
                <option value="RIEGO">Riego y control</option>
                <option value="TEMPERATURA">Regulación de temperatura</option>
                <option value="AIREACION">Aireación</option>
                <option value="SEPARACION">Separación y extracción</option>
                <option value="LIXIVIADO">Recolección de lixiviado</option>
                <option value="ALIMENTACION">Alimentación</option>
                <option value="OTRO">Otro</option>
            </select>

            <label for="prioridad">Prioridad</label>
            <select id="prioridad" required>
                <option value="ALTA">Alta</option>
                <option value="MEDIA" selected>Media</option>
                <option value="BAJA">Baja</option>
            </select>

            <label for="vencimiento">Fecha de vencimiento</label>
            <input type="date" id="vencimiento" required>

            <div class="modal-actions">
                <button type="button" class="btn-cancelar" onclick="cerrarModal()">Cancelar</button>
                <button type="submit" class="btn-guardar">Guardar Tarea</button>
            </div>
        </form>
    </div>
</div>

<script>


const ENDPOINT = 'tareas.php';

let tareas = [];
let vistaActual = 'actuales';

const tbody = document.getElementById('tabla-tareas-body');
const modal = document.getElementById('modal-tarea');

async function apiPost(accion, data = {}) {
    const body = new URLSearchParams({ accion, ...data });
    const res  = await fetch(ENDPOINT, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body
    });
    return res.json();
}

async function cargarTareas() {
    try {
        const res = await apiPost('listar');
        if (!res.ok) throw new Error(res.error || 'Error al listar');
        tareas = res.tareas;
        renderTareas();
    } catch (e) {
        console.error(e);
        tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;padding:2rem;color:#b91c1c;">
            Error al cargar tareas: ${e.message}</td></tr>`;
    }
}

function renderTareas() {
    tbody.innerHTML = '';

    const filtradas = tareas.filter(t => {
        if (vistaActual === 'actuales') {
            return ['PENDIENTE','EN_PROCESO','ADVERTENCIA'].includes(t.estatus);
        }
        return t.estatus === 'COMPLETADA' || t.estatus === 'VENCIDA';
    });

    if (!filtradas.length) {
        tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:2rem;color:#666;">No hay tareas en esta sección.</td></tr>';
        return;
    }

    filtradas.forEach(t => {
        const tr = document.createElement('tr');
        tr.className = 'task-row';
        tr.dataset.tipo = t.tipo;

        let fecha = '—';
        if (t.fecha_vencimiento) {
            const [y, m, d] = t.fecha_vencimiento.split('-');
            fecha = `${d}/${m}/${y}`;
        }

        let statusHtml = '';
        if (t.estatus === 'COMPLETADA' || t.estatus === 'VENCIDA') {
            statusHtml = '<span class="status-icon status-baja">✔</span>';
        } else if (t.prioridad === 'ALTA') {
            statusHtml = '<span class="status-icon status-alta">✖</span>';
        } else {
            statusHtml = '<span class="status-icon status-media">!</span>';
        }

        let origenBadge = '';
        if (t.modo === 'AUTOMATIZADA') {
            origenBadge = ` <small style="color:#83a74d;font-size:.7rem;">(auto)</small>`;
        }

        const accionHtml = (vistaActual === 'actuales')
            ? `<button class="btn-completar" onclick="marcarCompletada(${t.id_tarea})">
                   <i class="fa-solid fa-check"></i> Completar
               </button>`
            : `<span style="color:#81a84f;font-weight:700;">Finalizada</span>`;

        tr.innerHTML = `
            <td>${escapar(t.titulo)}${origenBadge}</td>
            <td>${fecha}</td>
            <td>${t.prioridad}</td>
            <td>${escapar(t.descripcion || '')}</td>
            <td>${statusHtml}</td>
            <td>${accionHtml}</td>
        `;
        tbody.appendChild(tr);
    });
}

function escapar(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

async function marcarCompletada(id_tarea) {
    try {
        const res = await apiPost('completar', { id_tarea });
        if (!res.ok) throw new Error(res.error || 'Error al completar');
        await cargarTareas();
    } catch (e) {
        alert('No se pudo completar la tarea: ' + e.message);
    }
}

function cambiarVista(v) {
    vistaActual = v;
    document.getElementById('btn-actuales').classList.toggle('active', v === 'actuales');
    document.getElementById('btn-historial').classList.toggle('active', v === 'historial');
    renderTareas();
}

function abrirModal()  { modal.classList.add('active'); }
function cerrarModal() { modal.classList.remove('active'); document.getElementById('form-tarea').reset(); }

async function guardarTarea(e) {
    e.preventDefault();

    const datos = {
        titulo:       document.getElementById('titulo').value.trim(),
        descripcion:  document.getElementById('descripcion').value.trim(),
        tipo:         document.getElementById('tipo').value,
        prioridad:    document.getElementById('prioridad').value,
        vencimiento:  document.getElementById('vencimiento').value
    };

    try {
        const res = await apiPost('crear', datos);
        if (!res.ok) throw new Error(res.error || 'Error al guardar');

        cerrarModal();
        if (vistaActual !== 'actuales') cambiarVista('actuales');
        await cargarTareas();
    } catch (err) {
        alert('No se pudo guardar la tarea: ' + err.message);
    }
}

modal.addEventListener('click', e => { if (e.target === modal) cerrarModal(); });

cargarTareas();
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

@media (max-width: 500px) {
    .lc-chat-panel {
        width: 100%;
        max-width: 100%;
    }
}
</style>

<script>
/* ===================== LÓGICA DEL CHAT ===================== */
const LC_LATITUD  = 27.4828;
const LC_LONGITUD = -109.9304;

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