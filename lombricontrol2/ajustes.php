<?php
session_start();
require 'conexion.php';

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

$id_usuario = $_SESSION['usuario_id'];

$stmt = $pdo->prepare("SELECT tamano_m2, cantidad_lombrices_inicial
                       FROM camas_lombriz WHERE id_usuario = ? LIMIT 1");
$stmt->execute([$id_usuario]);
$cama = $stmt->fetch(PDO::FETCH_ASSOC);
$tamano_m2          = $cama ? $cama['tamano_m2'] : 1.00;
$cantidad_lombrices = $cama ? $cama['cantidad_lombrices_inicial'] : 2000;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajustes - Lombricontrol</title>
    <link rel="stylesheet" href="lombricontrol.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:ital,wght@0,200..1000;1,200..1000&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
       
        .main-title { display:flex; align-items:center; gap:1rem; margin-bottom:1.5rem; }
        .main-title h1 { font-family:"Bebas Neue",sans-serif; font-size:2.5rem; color:#81a84f; letter-spacing:2px; white-space:nowrap; }
        .main-title .line { flex:1; height:4px; background:#81a84f; border-radius:2px; }

       
        .settings-wrap {
            display: flex;
            flex-direction: column;
            gap: 1.2rem;
            max-width: 780px;
            margin: 0 auto;
        }

       
        .settings-card {
            background: #fff;
            border-radius: 12px;
            padding: 1.2rem 1.5rem;
            box-shadow: 0 2px 8px rgba(0,0,0,.06);
            border-left: 6px solid #81a84f;
        }

        .settings-card h2 {
            font-family: "Bebas Neue", sans-serif;
            font-size: 1.6rem;
            color: #334331;
            letter-spacing: 1px;
            margin: 0 0 .8rem 0;
            display: flex;
            align-items: center;
            gap: .5rem;
        }
        .settings-card h2 i { color: #81a84f; font-size: 1.3rem; }

       
        .opcion {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            padding: .9rem 0;
            border-bottom: 1px solid #eef2ea;
            font-family: "Nunito", sans-serif;
            color: #334331;
            font-weight: 600;
        }
        .opcion:last-child { border-bottom: none; }

        .opcion .opcion-info { display: flex; flex-direction: column; gap: .15rem; }
        .opcion .opcion-label { font-size: 1rem; color: #1a1a1a; font-weight: 700; }
        .opcion .opcion-desc { font-size: .8rem; color: #777; font-weight: 500; }

        
        .opcion select,
        .opcion button,
        .opcion .toggle {
            font-family: "Nunito", sans-serif;
            font-weight: 700;
            border: none;
            border-radius: 8px;
            padding: .55rem 1rem;
            cursor: pointer;
            transition: background .2s, transform .15s;
        }

        .opcion select {
            background: #f1f5e9;
            color: #334331;
            border: 1px solid #d9e3c9;
            min-width: 140px;
        }
        .opcion select:focus { outline: 2px solid #81a84f; }

        .btn-primary {
            background: #81a84f;
            color: #fff;
        }
        .btn-primary:hover { background: #6b8f3d; }

        .btn-danger {
            background: #dc2626;
            color: #fff;
        }
        .btn-danger:hover { background: #b91c1c; }

        .btn-secondary {
            background: #e2e8f0;
            color: #334331;
        }
        .btn-secondary:hover { background: #cbd5e1; }

       
        .toggle {
            position: relative;
            width: 52px;
            height: 28px;
            background: #cbd5e1;
            border-radius: 14px;
            padding: 0;
            flex-shrink: 0;
        }
        .toggle::after {
            content: "";
            position: absolute;
            top: 3px; left: 3px;
            width: 22px; height: 22px;
            background: #fff;
            border-radius: 50%;
            transition: transform .25s ease;
            box-shadow: 0 1px 3px rgba(0,0,0,.2);
        }
        .toggle.on { background: #81a84f; }
        .toggle.on::after { transform: translateX(24px); }

        
        .version-tag {
            font-family: "Bebas Neue", sans-serif;
            background: #334331;
            color: #fff;
            padding: .2rem .7rem;
            border-radius: 6px;
            letter-spacing: 1px;
            font-size: .95rem;
        }

        
        .settings-card.danger { border-left-color: #dc2626; }
        .settings-card.danger h2 { color: #b91c1c; }
        .settings-card.danger h2 i { color: #dc2626; }

        body.dark-mode {
            background: #121212;
            color: #e8e8e8;
        }
        body.dark-mode .settings-card {
            background: #1e1e1e;
            box-shadow: 0 2px 8px rgba(0,0,0,.4);
        }
        body.dark-mode .opcion { border-bottom-color: #333; color: #ccc; }
        body.dark-mode .opcion .opcion-label { color: #fff; }
        body.dark-mode .opcion .opcion-desc { color: #aaa; }
        body.dark-mode .opcion select {
            background: #2a2a2a;
            color: #fff;
            border-color: #444;
        }
        body.dark-mode .version-tag { background: #81a84f; }
        body.dark-mode .main-title h1 { color: #81a84f; }
    </style>
</head>
<body class="pagina-dashboard">

<div class="app">
    <aside>
        <div class="logo"><img src="logo.png" alt="Logo"></div>
        <button class="nav" onclick="window.location.href='dashboard.php';">INICIO</button>
        <button class="nav" onclick="window.location.href='tareas.php';">TAREAS</button>
        <button class="nav" onclick="abrirChat()">AYUDA</button>
        <button class="nav" aria-current="page">AJUSTES</button>
        <button class="exit" title="Cerrar sesión" onclick="window.location.href='cerrar_sesion.php'">
            <svg viewBox="0 0 64 64" fill="none" stroke="#fff" stroke-width="5"><path d="M26 6H10v52h16"/><path d="M24 32h34M46 20l12 12-12 12"/></svg>
        </button>
    </aside>

    <main>
        <header>
            <div class="main-title">
                <h1>AJUSTES</h1>
                <div class="line"></div>
            </div>
            <div class="user">
                <i>❤︎</i>
                <div>
                    <strong><?= htmlspecialchars($_SESSION['usuario']); ?></strong><br>
                    <small>Cama de <?= $tamano_m2 ?> m² · <?= $cantidad_lombrices ?> lombrices</small>
                </div>
            </div>
        </header>

        <div class="settings-wrap">

            
            <section class="settings-card">
                <h2><i class="fa-solid fa-palette"></i> Apariencia</h2>

                <div class="opcion">
                    <div class="opcion-info">
                        <span class="opcion-label">Modo oscuro</span>
                        <span class="opcion-desc">Cambia los colores para leer mejor de noche.</span>
                    </div>
                    <button id="toggleModo" class="toggle" onclick="toggleModo()" title="Activar modo oscuro"></button>
                </div>

                <div class="opcion">
                    <div class="opcion-info">
                        <span class="opcion-label">Tamaño del texto</span>
                        <span class="opcion-desc">Afecta a todas las páginas del sistema.</span>
                    </div>
                    <select id="tamanoTexto" onchange="cambiarTexto()">
                        <option value="14px">Pequeño</option>
                        <option value="16px" selected>Mediano</option>
                        <option value="18px">Grande</option>
                        <option value="20px">Muy grande</option>
                    </select>
                </div>
            </section>

         
            <section class="settings-card">
                <h2><i class="fa-solid fa-sliders"></i> Preferencias</h2>

                <div class="opcion">
                    <div class="opcion-info">
                        <span class="opcion-label">Idioma de la interfaz</span>
                        <span class="opcion-desc">Por ahora el sistema solo está disponible en español.</span>
                    </div>
                    <select id="idioma" onchange="cambiarIdioma()" disabled title="Próximamente">
                        <option value="es" selected>Español</option>
                        <option value="en">English (próximamente)</option>
                    </select>
                </div>

                <div class="opcion">
                    <div class="opcion-info">
                        <span class="opcion-label">Notificaciones de alertas</span>
                        <span class="opcion-desc">Muestra el banner de tareas urgentes en el dashboard.</span>
                    </div>
                    <button id="toggleAlertas" class="toggle on" onclick="toggleAlertas()"></button>
                </div>
            </section>

           
            <section class="settings-card">
                <h2><i class="fa-solid fa-circle-info"></i> Sistema</h2>

                <div class="opcion">
                    <div class="opcion-info">
                        <span class="opcion-label">Versión del sistema</span>
                        <span class="opcion-desc">Lombricontrol · Dashboard para lombricultura.</span>
                    </div>
                    <span class="version-tag">v1.0.0</span>
                </div>

                <div class="opcion">
                    <div class="opcion-info">
                        <span class="opcion-label">Usuario</span>
                        <span class="opcion-desc">Sesión activa en este navegador.</span>
                    </div>
                    <span class="version-tag"><?= htmlspecialchars($_SESSION['usuario']); ?></span>
                </div>
            </section>

           
            <section class="settings-card danger">
                <h2><i class="fa-solid fa-triangle-exclamation"></i> Reestablecer</h2>

                <div class="opcion">
                    <div class="opcion-info">
                        <span class="opcion-label">Restablecer ajustes</span>
                        <span class="opcion-desc">Vuelve al modo claro, tamaño mediano e idioma español.</span>
                    </div>
                    <button class="btn-danger" onclick="restablecer()">Restablecer</button>
                </div>
            </section>

        </div>
    </main>
</div>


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
.lc-chat-overlay { position:fixed; inset:0; background:rgba(0,0,0,.35); opacity:0; pointer-events:none; transition:opacity .3s ease; z-index:9998; }
.lc-chat-overlay.lc-open { opacity:1; pointer-events:auto; }
.lc-chat-panel { position:fixed; top:0; right:0; width:480px; max-width:100%; height:100vh; height:100dvh; background:#f0f4f0; box-shadow:-4px 0 18px rgba(0,0,0,.18); transform:translateX(100%); transition:transform .35s cubic-bezier(.4,0,.2,1); z-index:9999; display:flex; flex-direction:column; font-family:Arial,sans-serif; box-sizing:border-box; }
.lc-chat-panel.lc-open { transform:translateX(0); }
.lc-chat-container { display:flex; flex-direction:column; width:100%; height:100%; min-width:0; min-height:0; background:white; box-sizing:border-box; overflow:hidden; }
.lc-chat-container * { box-sizing:border-box; }
.lc-chat-header { flex-shrink:0; background:#83a74d; color:white; padding:15px 18px; display:flex; justify-content:space-between; align-items:center; font-weight:bold; font-size:15px; }
.lc-chat-close { background:transparent; border:none; color:white; font-size:18px; cursor:pointer; padding:0 6px; line-height:1; width:auto; flex-shrink:0; }
.lc-chat-box { flex:1; min-height:0; min-width:0; padding:18px; overflow-y:auto; display:flex; flex-direction:column; gap:10px; background:#ffffff; }
.lc-mensaje { padding:12px 16px; border-radius:15px; max-width:82%; font-size:14px; line-height:1.4; overflow-wrap:anywhere; }
.lc-usuario { background:#83a74d; align-self:flex-end; border-bottom-right-radius:2px; }
.lc-bot { background:#735d3e; color:#fff; align-self:flex-start; border-bottom-left-radius:2px; }
.lc-input-area { display:flex; flex-shrink:0; width:100%; min-width:0; border-top:1px solid #ddd; background:white; }
.lc-input-area input { flex:1; width:0; min-width:0; border:none; padding:16px; font-size:14px; outline:none; font-family:inherit; }
.lc-input-area button { flex-shrink:0; min-width:85px; background:#735d3e; color:white; border:none; padding:0 16px; cursor:pointer; font-weight:bold; font-family:inherit; }
.lc-input-area button:hover { background:#83a74d; }
@media (max-width:500px) { .lc-chat-panel { width:100%; max-width:100%; } }
</style>

<script>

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
        return `DATOS METEOROLÓGICOS EN TIEMPO REAL:
- Temperatura actual: ${data.current_weather.temperature}°C
- Hoy: Máx ${data.daily.temperature_2m_max[0]}°C, Mín ${data.daily.temperature_2m_min[0]}°C, Lluvia: ${data.daily.precipitation_probability_max[0]}%`;
    } catch (e) { return "Datos del clima no disponibles temporalmente."; }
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
        const el = document.getElementById(idCargando);
        if (el) el.remove();
        let datos;
        try { datos = JSON.parse(textoCrudo); }
        catch (e) {
            lc_agregarMensaje("❌ PHP devolvió esto: " + textoCrudo.substring(0,100), "lc-bot");
            console.error(textoCrudo); return;
        }
        if (datos.error) { lc_agregarMensaje("❌ Error: " + (datos.error.message || datos.error), "lc-bot"); return; }
        if (datos.choices && datos.choices[0]?.message?.content) {
            lc_agregarMensaje(datos.choices[0].message.content, "lc-bot");
        } else {
            lc_agregarMensaje("⚠️ Respuesta inesperada del servidor.", "lc-bot");
        }
    } catch (error) {
        const el = document.getElementById(idCargando);
        if (el) el.remove();
        lc_agregarMensaje("❌ Error de red: " + error.message, "lc-bot");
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

function aplicarAjustes() {
    const modo  = localStorage.getItem('modo');
    const tam   = localStorage.getItem('tamanoTexto') || '16px';
    const notif = localStorage.getItem('notifAlertas');

    // Modo oscuro
    if (modo === 'oscuro') document.body.classList.add('dark-mode');

    // Tamaño de texto
    document.documentElement.style.fontSize = tam;

    // Botón toggle de modo
    const btnModo = document.getElementById('toggleModo');
    if (btnModo) btnModo.classList.toggle('on', modo === 'oscuro');

    // Select de tamaño
    const selTam = document.getElementById('tamanoTexto');
    if (selTam) selTam.value = tam;

    // Toggle de notificaciones (por defecto ON)
    const btnNotif = document.getElementById('toggleAlertas');
    if (btnNotif) btnNotif.classList.toggle('on', notif !== 'off');
}

function toggleModo() {
    document.body.classList.toggle('dark-mode');
    const oscuro = document.body.classList.contains('dark-mode');
    localStorage.setItem('modo', oscuro ? 'oscuro' : 'claro');
    document.getElementById('toggleModo').classList.toggle('on', oscuro);
}

function cambiarTexto() {
    const val = document.getElementById('tamanoTexto').value;
    document.documentElement.style.fontSize = val;
    localStorage.setItem('tamanoTexto', val);
}

function toggleAlertas() {
    const btn = document.getElementById('toggleAlertas');
    btn.classList.toggle('on');
    localStorage.setItem('notifAlertas', btn.classList.contains('on') ? 'on' : 'off');
}

function cambiarIdioma() {
    // Placeholder: solo guarda preferencia
    const val = document.getElementById('idioma').value;
    localStorage.setItem('idioma', val);
}

function restablecer() {
    if (!confirm('¿Seguro que quieres restablecer todos los ajustes?')) return;
    localStorage.removeItem('modo');
    localStorage.removeItem('tamanoTexto');
    localStorage.removeItem('notifAlertas');
    localStorage.removeItem('idioma');
    location.reload();
}

document.addEventListener('DOMContentLoaded', aplicarAjustes);
</script>

</body>
</html>