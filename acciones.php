<?php
declare(strict_types=1);

require_once __DIR__ . '/conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$accion = $_POST['accion'] ?? '';
$pisoFiltro = $_POST['piso_filtro'] ?? 'Todos';
$espacioSeleccionado = $_POST['espacio_seleccionado'] ?? '';

function redirigir(string $piso, string $espacio, string $tipo, string $mensaje): void
{
    $query = http_build_query([
        'piso'    => $piso,
        'espacio' => $espacio,
        'msg_tipo'=> $tipo,
        'msg'     => $mensaje,
    ]);
    header("Location: index.php?{$query}");
    exit;
}

try {
    switch ($accion) {
        case 'cambiar_estado':
            $numeroEspacio = trim($_POST['numero_espacio'] ?? '');
            $nuevoEstado   = trim($_POST['nuevo_estado'] ?? '');
            $motivo        = trim($_POST['motivo'] ?? '');

            if ($numeroEspacio === '' || $nuevoEstado === '') {
                redirigir($pisoFiltro, $espacioSeleccionado, 'error', 'Faltan datos para cambiar el estado.');
            }

            $stmtCat = $pdo->prepare('SELECT categoria_espacio FROM ESPACIO WHERE numero_espacio = :espacio');
            $stmtCat->execute([':espacio' => $numeroEspacio]);
            $categoria = $stmtCat->fetchColumn();

            if (!$categoria) {
                redirigir($pisoFiltro, $espacioSeleccionado, 'error', 'El espacio no existe.');
            }

            if ($categoria === 'bano' && !in_array($nuevoEstado, ['abierto', 'fuera_de_servicio'], true)) {
                redirigir($pisoFiltro, $espacioSeleccionado, 'error', 'Los baños solo pueden estar abiertos o fuera de servicio.');
            }

            $stmtUpd = $pdo->prepare('
                UPDATE ESTADO_TIEMPO_REAL_ESPACIO
                SET estado_actual = :estado,
                    motivo_o_actividad = :motivo
                WHERE numero_espacio = :espacio
            ');
            $stmtUpd->execute([
                ':estado'  => $nuevoEstado,
                ':motivo'  => $motivo !== '' ? $motivo : null,
                ':espacio' => $numeroEspacio,
            ]);

            redirigir($pisoFiltro, $numeroEspacio, 'ok', "Estado de {$numeroEspacio} actualizado a '{$nuevoEstado}'.");

        case 'iniciar_limpieza':
            $numeroEspacio = trim($_POST['numero_espacio'] ?? '');
            $intendencia   = trim($_POST['numero_empleado_intendencia'] ?? '');
            $observaciones = trim($_POST['observaciones'] ?? '');

            if ($numeroEspacio === '' || $intendencia === '') {
                redirigir($pisoFiltro, $espacioSeleccionado, 'error', 'Selecciona espacio y personal de intendencia.');
            }

            $stmt = $pdo->prepare('
                INSERT INTO REGISTRO_LIMPIEZA (
                    numero_espacio, numero_empleado_intendencia, fecha, hora_inicio, estado_limpieza, observaciones
                ) VALUES (
                    :espacio, :intendencia, CURDATE(), CURTIME(), "en_proceso", :obs
                )
            ');
            $stmt->execute([
                ':espacio'     => $numeroEspacio,
                ':intendencia' => $intendencia,
                ':obs'         => $observaciones !== '' ? $observaciones : null,
            ]);

            redirigir($pisoFiltro, $numeroEspacio, 'ok', "Limpieza iniciada en {$numeroEspacio}.");

        case 'terminar_limpieza':
            $idLimpieza    = (int) ($_POST['id_limpieza'] ?? 0);
            $numeroEspacio = trim($_POST['numero_espacio'] ?? '');

            if ($idLimpieza <= 0) {
                redirigir($pisoFiltro, $espacioSeleccionado, 'error', 'ID de limpieza inválido.');
            }

            $stmt = $pdo->prepare('
                UPDATE REGISTRO_LIMPIEZA
                SET estado_limpieza = "completada",
                    hora_termino = CURTIME()
                WHERE id_limpieza = :id
            ');
            $stmt->execute([':id' => $idLimpieza]);

            redirigir($pisoFiltro, $numeroEspacio, 'ok', "Limpieza #{$idLimpieza} marcada como completada.");

        case 'iniciar_reserva':
            $idReserva     = (int) ($_POST['id_reserva'] ?? 0);
            $numeroEspacio = trim($_POST['numero_espacio'] ?? '');

            if ($idReserva <= 0) {
                redirigir($pisoFiltro, $espacioSeleccionado, 'error', 'Selecciona una reserva válida.');
            }

            $stmt = $pdo->prepare('CALL sp_iniciar_reserva(:id_reserva)');
            $stmt->execute([':id_reserva' => $idReserva]);

            redirigir($pisoFiltro, $numeroEspacio, 'ok', "Reserva #{$idReserva} activada en tiempo real.");

        case 'finalizar_reserva':
            $idReserva     = (int) ($_POST['id_reserva'] ?? 0);
            $nuevoEstado   = trim($_POST['nuevo_estado_reserva'] ?? 'finalizada');
            $numeroEspacio = trim($_POST['numero_espacio'] ?? '');

            if ($idReserva <= 0 || !in_array($nuevoEstado, ['finalizada', 'cancelada'], true)) {
                redirigir($pisoFiltro, $espacioSeleccionado, 'error', 'Datos inválidos para finalizar la reserva.');
            }

            $stmt = $pdo->prepare('CALL sp_finalizar_reserva(:id_reserva, :estado_reserva)');
            $stmt->execute([
                ':id_reserva'     => $idReserva,
                ':estado_reserva' => $nuevoEstado,
            ]);

            redirigir($pisoFiltro, $numeroEspacio, 'ok', "Reserva #{$idReserva} marcada como {$nuevoEstado}.");

        default:
            redirigir($pisoFiltro, $espacioSeleccionado, 'error', 'Acción no reconocida.');
    }
} catch (PDOException $e) {
    redirigir($pisoFiltro, $espacioSeleccionado, 'error', 'Error SQL: ' . $e->getMessage());
}
