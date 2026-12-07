<?php
declare(strict_types=1);

require_once __DIR__ . '/conexion.php';

$pisoSeleccionado = $_GET['piso'] ?? 'Todos';
$espacioActivo    = $_GET['espacio'] ?? '';
$msgTipo          = $_GET['msg_tipo'] ?? '';
$msgTexto         = $_GET['msg'] ?? '';

$pisosDisponibles = ['Todos', 'Planta Baja', 'Primer Piso', 'Segundo Piso', 'Tercer Piso'];
if (!in_array($pisoSeleccionado, $pisosDisponibles, true)) {
    $pisoSeleccionado = 'Todos';
}

$sqlMapa = 'SELECT * FROM vista_mapa_espacios_tiempo_real';
$paramsMapa = [];

if ($pisoSeleccionado !== 'Todos') {
    $sqlMapa .= ' WHERE piso = :piso';
    $paramsMapa[':piso'] = $pisoSeleccionado;
}
$sqlMapa .= ' ORDER BY FIELD(piso, "Planta Baja", "Primer Piso", "Segundo Piso", "Tercer Piso"), numero_espacio';

$stmtMapa = $pdo->prepare($sqlMapa);
$stmtMapa->execute($paramsMapa);
$espacios = $stmtMapa->fetchAll();

if ($espacioActivo === '' && !empty($espacios)) {
    $espacioActivo = $espacios[0]['numero_espacio'];
}

$detalleItems = [];
$infoEspacioActual = null;

if ($espacioActivo !== '') {
    $stmtDet = $pdo->prepare('
        SELECT *
        FROM vista_detalle_mobiliario_espacio
        WHERE numero_espacio = :espacio
        ORDER BY tipo_item, codigo_inventario
    ');
    $stmtDet->execute([':espacio' => $espacioActivo]);
    $detalleItems = $stmtDet->fetchAll();

    foreach ($espacios as $esp) {
        if ($esp['numero_espacio'] === $espacioActivo) {
            $infoEspacioActual = $esp;
            break;
        }
    }
}

$intendenciaLista = $pdo->query('SELECT numero_empleado, nombre_completo, turno FROM INTENDENCIA WHERE estado = "activo" ORDER BY nombre_completo')->fetchAll();
$limpiezasAbiertas = $pdo->query('
    SELECT l.id_limpieza, l.numero_espacio, e.nombre AS nombre_espacio, i.nombre_completo AS personal, l.hora_inicio
    FROM REGISTRO_LIMPIEZA l
    INNER JOIN ESPACIO e ON l.numero_espacio = e.numero_espacio
    INNER JOIN INTENDENCIA i ON l.numero_empleado_intendencia = i.numero_empleado
    WHERE l.estado_limpieza = "en_proceso"
    ORDER BY l.id_limpieza DESC
')->fetchAll();

$reservasActivas = $pdo->query('
    SELECT r.id_reserva, r.numero_espacio, e.nombre AS nombre_espacio, r.motivo, r.hora_inicio, r.hora_fin, r.estado_reserva
    FROM RESERVA_ESPACIO r
    INNER JOIN ESPACIO e ON r.numero_espacio = e.numero_espacio
    WHERE r.estado_reserva = "activa"
    ORDER BY r.fecha_reserva, r.hora_inicio
')->fetchAll();

function badgeColor(string $estado): string
{
    return match ($estado) {
        'libre', 'abierto' => '#16a34a',
        'ocupado'          => '#dc2626',
        'reservado'        => '#ecdb1b',
        'en_limpieza'      => '#01c0ff',
        'fuera_de_servicio'=> '#fa0000',
        default            => '#64748b',
    };  
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Prototipo - Gestión de Espacios y Mobiliario en Tiempo Real</title>
    <style>
        * { box-sizing: border-box; font-family: system-ui, -apple-system, sans-serif; }
        body { margin: 0; background: #f1f5f9; color: #0f172a; }
        header { background: #0f172a; color: #fff; padding: 16px 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }
        header h1 { margin: 0; font-size: 1.2rem; }
        .container { max-width: 1360px; margin: 20px auto; padding: 0 16px; display: grid; grid-template-columns: 2fr 1fr; gap: 20px; align-items: start; }
        @media (max-width: 980px) { .container { grid-template-columns: 1fr; } }
        .filtros { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; }
        .filtros a { text-decoration: none; padding: 8px 14px; border-radius: 8px; background: #fff; color: #0f172a; border: 1px solid #cbd5e1; font-size: 0.9rem; }
        .filtros a.activo { background: #1d4ed8; color: #fff; border-color: #1d4ed8; font-weight: 600; }
        .grid-espacios { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 12px; }
        .card { background: #fff; border-radius: 10px; padding: 14px; border: 1px solid #e2e8f0; box-shadow: 0 1px 2px rgba(0,0,0,.04); }
        .card.seleccionada { border: 2px solid #1d4ed8; }
        .card-top { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 6px; }
        .badge { color: #fff; font-size: 0.75rem; padding: 3px 8px; border-radius: 999px; font-weight: 600; text-transform: uppercase; }
        .meta { font-size: 0.82rem; color: #475569; margin: 4px 0; }
        .btn { display: inline-block; margin-top: 8px; padding: 6px 10px; border-radius: 6px; border: none; cursor: pointer; font-size: 0.85rem; text-decoration: none; }
        .btn-primary { background: #1d4ed8; color: #fff; }
        .btn-success { background: #15803d; color: #fff; }
        .btn-warning { background: #b45309; color: #fff; }
        .btn-secondary { background: #334155; color: #fff; }
        .panel { background: #fff; border-radius: 10px; padding: 16px; border: 1px solid #e2e8f0; margin-bottom: 16px; }
        .panel h2, .panel h3 { margin-top: 0; font-size: 1rem; }
        table { width: 100%; border-collapse: collapse; font-size: 0.82rem; margin-top: 8px; }
        th, td { border-bottom: 1px solid #e2e8f0; padding: 6px 4px; text-align: left; }
        form.inline-form { display: flex; flex-direction: column; gap: 8px; margin-top: 8px; }
        input, select { padding: 7px 9px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.85rem; }
        .alerta { padding: 10px 14px; border-radius: 8px; margin: 12px 16px 0; max-width: 1360px; margin-left: auto; margin-right: auto; font-size: 0.9rem; }
        .alerta.ok { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .alerta.error { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
    </style>
</head>
<body>

<header>
    <h1>Escuela en Tiempo Real — Aulas, Cómputo, Redes, Baños y Mobiliario</h1>
    <span style="font-size: 0.85rem; opacity: 0.85;">Prototipo MySQL + PHP</span>
</header>

<?php if ($msgTexto !== ''): ?>
    <div class="alerta <?= $msgTipo === 'ok' ? 'ok' : 'error' ?>">
        <?= htmlspecialchars($msgTexto) ?>
    </div>
<?php endif; ?>

<div class="container">
   
    <div>
        <div class="filtros">
            <?php foreach ($pisosDisponibles as $piso): ?>
                <a href="?piso=<?= urlencode($piso) ?>&espacio=<?= urlencode($espacioActivo) ?>"
                   class="<?= $pisoSeleccionado === $piso ? 'activo' : '' ?>">
                    <?= htmlspecialchars($piso) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="grid-espacios">
            <?php foreach ($espacios as $esp): ?>
                <?php $estado = (string) $esp['estado_tiempo_real']; ?>
                <div class="card <?= $esp['numero_espacio'] === $espacioActivo ? 'seleccionada' : '' ?>">
                    <div class="card-top">
                        <strong><?= htmlspecialchars($esp['numero_espacio']) ?></strong>
                        <span class="badge" style="background: <?= badgeColor($estado) ?>;">
                            <?= htmlspecialchars($estado) ?>
                        </span>
                    </div>
                    <div style="font-weight: 600;"><?= htmlspecialchars($esp['nombre_espacio']) ?></div>
                    <div class="meta"><?= htmlspecialchars($esp['piso']) ?> · <?= htmlspecialchars($esp['categoria_espacio']) ?></div>
                    <?php if ($esp['categoria_espacio'] !== 'bano'): ?>
                        <div class="meta">Proyector: <strong><?= htmlspecialchars($esp['estado_proyector']) ?></strong></div>
                    <?php endif; ?>
                    <div class="meta">
                        Mobiliario: <strong><?= (int) $esp['total_items'] ?></strong>
                        | PCs: <strong><?= (int) $esp['total_computadoras'] ?></strong>
                        | Incidencias: <strong><?= (int) $esp['items_con_incidencia'] ?></strong>
                    </div>
                    <?php if (!empty($esp['motivo_o_actividad'])): ?>
                        <div class="meta">Nota: <?= htmlspecialchars($esp['motivo_o_actividad']) ?></div>
                    <?php endif; ?>
                    <a class="btn btn-primary"
                       href="?piso=<?= urlencode($pisoSeleccionado) ?>&espacio=<?= urlencode($esp['numero_espacio']) ?>">
                        Ver mobiliario y acciones
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div>
        <?php if ($infoEspacioActual): ?>
            <div class="panel">
                <h2>Espacio seleccionado: <?= htmlspecialchars($infoEspacioActual['numero_espacio']) ?></h2>
                <div class="meta"><strong><?= htmlspecialchars($infoEspacioActual['nombre_espacio']) ?></strong> (<?= htmlspecialchars($infoEspacioActual['piso']) ?>)</div>
                <div class="meta">Estado actual: <strong><?= htmlspecialchars($infoEspacioActual['estado_tiempo_real']) ?></strong></div>
                <?php if ($infoEspacioActual['categoria_espacio'] !== 'bano'): ?>
                    <div class="meta">Estado proyector: <strong><?= htmlspecialchars($infoEspacioActual['estado_proyector']) ?></strong></div>
                <?php endif; ?>

                <h3 style="margin-top: 14px;">Mobiliario y computadoras</h3>
                <?php if (empty($detalleItems) || $detalleItems[0]['id_mobiliario'] === null): ?>
                    <p class="meta">Sin mobiliario ni equipo registrado en este espacio.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Tipo</th>
                                <th>IP / Detalle</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($detalleItems as $item): ?>
                                <?php if ($item['id_mobiliario'] === null) continue; ?>
                                <tr>
                                    <td><?= htmlspecialchars($item['codigo_inventario']) ?></td>
                                    <td><?= htmlspecialchars($item['tipo_item']) ?></td>
                                    <td>
                                        <?= htmlspecialchars($item['direccion_ip'] ?? '-') ?>
                                        <?php if (!empty($item['especificaciones_tecnicas'])): ?>
                                            <br><span style="color:#64748b;"><?= htmlspecialchars($item['especificaciones_tecnicas']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($item['estado_fisico']) ?> / <?= htmlspecialchars($item['estado_uso_actual']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

                <h3 style="margin-top: 16px;">Cambiar estado en tiempo real</h3>
                <form class="inline-form" method="POST" action="acciones.php">
                    <input type="hidden" name="accion" value="cambiar_estado">
                    <input type="hidden" name="piso_filtro" value="<?= htmlspecialchars($pisoSeleccionado) ?>">
                    <input type="hidden" name="espacio_seleccionado" value="<?= htmlspecialchars($espacioActivo) ?>">
                    <input type="hidden" name="numero_espacio" value="<?= htmlspecialchars($espacioActivo) ?>">

                    <select name="nuevo_estado" required>
                        <?php if ($infoEspacioActual['categoria_espacio'] === 'bano'): ?>
                            <option value="abierto">abierto</option>
                            <option value="fuera_de_servicio">fuera_de_servicio</option>
                        <?php else: ?>
                            <option value="libre">libre</option>
                            <option value="ocupado">ocupado</option>
                            <option value="reservado">reservado</option>
                            <option value="en_limpieza">en_limpieza</option>
                            <option value="fuera_de_servicio">fuera_de_servicio</option>
                        <?php endif; ?>
                    </select>
                    <input type="text" name="motivo" placeholder="Motivo o actividad (opcional)">
                    <button class="btn btn-secondary" type="submit">Actualizar estado</button>
                </form>

                <h3 style="margin-top: 16px;">Iniciar limpieza en este espacio</h3>
                <form class="inline-form" method="POST" action="acciones.php">
                    <input type="hidden" name="accion" value="iniciar_limpieza">
                    <input type="hidden" name="piso_filtro" value="<?= htmlspecialchars($pisoSeleccionado) ?>">
                    <input type="hidden" name="espacio_seleccionado" value="<?= htmlspecialchars($espacioActivo) ?>">
                    <input type="hidden" name="numero_espacio" value="<?= htmlspecialchars($espacioActivo) ?>">

                    <select name="numero_empleado_intendencia" required>
                        <option value="">-- Personal de intendencia --</option>
                        <?php foreach ($intendenciaLista as $person): ?>
                            <option value="<?= htmlspecialchars($person['numero_empleado']) ?>">
                                <?= htmlspecialchars($person['nombre_completo']) ?> (<?= htmlspecialchars($person['turno']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" name="observaciones" placeholder="Observaciones de limpieza">
                    <button class="btn btn-warning" type="submit">Iniciar limpieza</button>
                </form>
            </div>
        <?php endif; ?>

        <div class="panel">
            <h3>Limpiezas en proceso</h3>
            <?php if (empty($limpiezasAbiertas)): ?>
                <p class="meta">No hay limpiezas abiertas.</p>
            <?php else: ?>
                <?php foreach ($limpiezasAbiertas as $limp): ?>
                    <div style="border-bottom:1px solid #e2e8f0; padding:8px 0;">
                        <div><strong><?= htmlspecialchars($limp['numero_espacio']) ?></strong> — <?= htmlspecialchars($limp['personal']) ?> (desde <?= htmlspecialchars($limp['hora_inicio']) ?>)</div>
                        <form method="POST" action="acciones.php" style="margin-top:4px;">
                            <input type="hidden" name="accion" value="terminar_limpieza">
                            <input type="hidden" name="piso_filtro" value="<?= htmlspecialchars($pisoSeleccionado) ?>">
                            <input type="hidden" name="espacio_seleccionado" value="<?= htmlspecialchars($espacioActivo) ?>">
                            <input type="hidden" name="numero_espacio" value="<?= htmlspecialchars($limp['numero_espacio']) ?>">
                            <input type="hidden" name="id_limpieza" value="<?= (int) $limp['id_limpieza'] ?>">
                            <button class="btn btn-success" type="submit">Marcar completada</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="panel">
            <h3>Reservas activas</h3>
            <?php if (empty($reservasActivas)): ?>
                <p class="meta">No hay reservas activas.</p>
            <?php else: ?>
                <?php foreach ($reservasActivas as $res): ?>
                    <div style="border-bottom:1px solid #e2e8f0; padding:8px 0;">
                        <div><strong><?= htmlspecialchars($res['numero_espacio']) ?></strong> — <?= htmlspecialchars($res['motivo']) ?></div>
                        <div class="meta"><?= htmlspecialchars($res['hora_inicio']) ?> a <?= htmlspecialchars($res['hora_fin']) ?></div>
                        <form method="POST" action="acciones.php" style="display:flex; gap:6px; margin-top:4px;">
                            <input type="hidden" name="piso_filtro" value="<?= htmlspecialchars($pisoSeleccionado) ?>">
                            <input type="hidden" name="espacio_seleccionado" value="<?= htmlspecialchars($espacioActivo) ?>">
                            <input type="hidden" name="numero_espacio" value="<?= htmlspecialchars($res['numero_espacio']) ?>">
                            <input type="hidden" name="id_reserva" value="<?= (int) $res['id_reserva'] ?>">
                            <button class="btn btn-primary" type="submit" name="accion" value="iniciar_reserva">Activar estado</button>
                            <button class="btn btn-secondary" type="submit" name="accion" value="finalizar_reserva">
                                <input type="hidden" name="nuevo_estado_reserva" value="finalizada">
                                Finalizar
                            </button>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

</body>
</html>