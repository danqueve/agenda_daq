<?php

declare(strict_types=1);

require_once __DIR__ . '/compromisos.php';

/** Valor de ?cobrador= para los compromisos que no tienen cobrador. */
const COBRADOR_SIN_ASIGNAR = '@sin';

/** Períodos de la vista «Cobradores» y de la planilla impresa. */
const COBRADORES_PERIODOS = ['hoy', 'semana', 'todo', 'elegir'];

/**
 * Fechas que abarca un período. Los pendientes se filtran por la fecha prometida y los gestionados por el día en que se
 * registró el resultado. «hoy», «semana» y «todo» suman siempre lo vencido; «elegir» respeta el rango tal cual.
 *
 * @return array{titulo: string, titulo_gestionados: string, pendientes_desde: ?string, pendientes_hasta: ?string,
 *               gestionados_desde: string, gestionados_hasta: string}|null null si el período o el rango no son válidos
 */
function cobradores_periodo(string $periodo, ?string $desde, ?string $hasta, string $hoy): ?array
{
    $corta = static fn (string $iso): string => date('d/m/Y', (int) strtotime($iso));
    switch ($periodo) {
        case 'hoy':
            return [
                'titulo' => 'Hoy ' . $corta($hoy) . ' y vencidos', 'titulo_gestionados' => 'Gestionados hoy',
                'pendientes_desde' => null, 'pendientes_hasta' => $hoy, 'gestionados_desde' => $hoy, 'gestionados_hasta' => $hoy,
            ];
        case 'semana':
            $lunes = date('Y-m-d', (int) strtotime($hoy . ' -' . ((int) date('N', (int) strtotime($hoy)) - 1) . ' days'));
            $domingo = date('Y-m-d', (int) strtotime("{$lunes} +6 days"));

            return [
                'titulo' => 'Semana del ' . $corta($lunes) . ' al ' . $corta($domingo) . ' y vencidos',
                'titulo_gestionados' => 'Gestionados esta semana',
                'pendientes_desde' => null, 'pendientes_hasta' => $domingo, 'gestionados_desde' => $lunes, 'gestionados_hasta' => $domingo,
            ];
        case 'todo':
            return [
                'titulo' => 'Todo lo pendiente al ' . $corta($hoy), 'titulo_gestionados' => 'Gestionados hoy',
                'pendientes_desde' => null, 'pendientes_hasta' => null, 'gestionados_desde' => $hoy, 'gestionados_hasta' => $hoy,
            ];
        case 'elegir':
            if ($desde === null || $hasta === null || $hasta < $desde) {
                return null;
            }

            return [
                'titulo' => $desde === $hasta ? $corta($desde) : 'Del ' . $corta($desde) . ' al ' . $corta($hasta),
                'titulo_gestionados' => 'Gestionados en esas fechas',
                'pendientes_desde' => $desde, 'pendientes_hasta' => $hasta, 'gestionados_desde' => $desde, 'gestionados_hasta' => $hasta,
            ];
    }

    return null;
}

/** Período pedido en el query string (?periodo=, ?desde=, ?hasta=). Responde 422 si no es válido. */
function cobradores_periodo_pedido(): array
{
    $periodo = cobradores_periodo(
        api_string($_GET, 'periodo', 10) ?: COBRADORES_PERIODOS[0],
        compromiso_fecha_filtro('desde'),
        compromiso_fecha_filtro('hasta'),
        date('Y-m-d')
    );
    if ($periodo === null) {
        json_response(['ok' => false, 'error' => 'El período no es válido: revisá las fechas.'], 422);
    }

    return $periodo;
}

/**
 * Compromisos del período agrupados por cobrador (por orden alfabético; los que no tienen, al final). En cada grupo,
 * los pendientes por fecha prometida y los gestionados (pagado, parcial, incumplido o reprogramado), lo último primero.
 *
 * @param array<string, mixed> $periodo lo que devuelve cobradores_periodo()
 * @param string $cobrador nombre exacto, COBRADOR_SIN_ASIGNAR o '' para todos
 * @return list<array<string, mixed>>
 */
function cobradores_grupos(PDO $db, array $periodo, string $cobrador = ''): array
{
    $pendiente = ["c.estado = 'pendiente'"];
    $params = ['gest_desde' => $periodo['gestionados_desde'], 'gest_hasta' => $periodo['gestionados_hasta']];
    if ($periodo['pendientes_desde'] !== null) {
        $pendiente[] = 'DATE(c.fecha_compromiso) >= :pend_desde';
        $params['pend_desde'] = $periodo['pendientes_desde'];
    }
    if ($periodo['pendientes_hasta'] !== null) {
        $pendiente[] = 'DATE(c.fecha_compromiso) <= :pend_hasta';
        $params['pend_hasta'] = $periodo['pendientes_hasta'];
    }
    $where = '((' . implode(' AND ', $pendiente) . ")
               OR (c.estado <> 'pendiente' AND DATE(c.fecha_resolucion) BETWEEN :gest_desde AND :gest_hasta))";
    if ($cobrador === COBRADOR_SIN_ASIGNAR) {
        $where .= ' AND ' . COMPROMISO_COBRADOR_SQL . ' IS NULL';
    } elseif ($cobrador !== '') {
        $where .= ' AND ' . COMPROMISO_COBRADOR_SQL . ' = :cobrador';
        $params['cobrador'] = $cobrador;
    }

    $stmt = $db->prepare(
        'SELECT ' . COMPROMISO_COLUMNAS_SQL . ', ' . COMPROMISO_SITUACION_SQL . ' AS situacion, '
        . COMPROMISO_ATRASO_SQL . ' AS dias_atraso, ' . COMPROMISO_COBRADOR_COLUMNAS_SQL . ",
                k.nombre AS contacto_nombre, k.celular AS contacto_celular, k.celular_norm AS contacto_celular_norm,
                k.sas_cliente_id AS contacto_sas_cliente_id, k.localidad AS contacto_localidad
         FROM compromisos c INNER JOIN contactos k ON k.id = c.contacto_id
         WHERE {$where}
         ORDER BY " . COMPROMISO_COBRADOR_SQL . " IS NULL, " . COMPROMISO_COBRADOR_SQL . ",
                  IF(c.estado = 'pendiente', c.fecha_compromiso, NULL) ASC, c.fecha_resolucion DESC, k.nombre ASC, c.id ASC"
    );
    $stmt->execute($params);

    $grupos = [];
    foreach ($stmt as $fila) {
        // El mismo cobrador puede venir escrito distinto ("Diego Loto" / "diego loto"): es un solo grupo.
        $clave = $fila['cobrador_nombre'] === null ? COBRADOR_SIN_ASIGNAR : mb_strtolower(trim((string) $fila['cobrador_nombre']));
        $grupos[$clave] ??= [
            'filtro' => $fila['cobrador_nombre'] ?? COBRADOR_SIN_ASIGNAR,
            'nombre' => $fila['cobrador_nombre'] ?? 'Sin cobrador',
            'pendientes' => [], 'gestionados' => [], 'pendiente' => 0, 'vencido' => 0, 'cobrado' => 0,
        ];
        $grupo = &$grupos[$clave];
        if ($fila['estado'] === 'pendiente') {
            $grupo['pendientes'][] = $fila;
            $grupo['pendiente'] += api_centavos($fila['monto']);
            $grupo['vencido'] += $fila['situacion'] === 'vencido' ? api_centavos($fila['monto']) : 0;
        } else {
            $grupo['gestionados'][] = $fila;
            $grupo['cobrado'] += api_centavos($fila['monto_pagado']);
        }
        unset($grupo);
    }

    return array_map(static function (array $grupo): array {
        foreach (['pendiente', 'vencido', 'cobrado'] as $total) {
            $grupo[$total] = centavos_a_decimal($grupo[$total]);
        }

        return $grupo;
    }, array_values($grupos));
}

/**
 * Nombres para elegir cobrador: los que ya se usan en la Agenda más los de SAS ($deSas), sin repetir.
 *
 * @param list<string> $deSas
 * @return list<string>
 */
function cobradores_nombres(PDO $db, array $deSas): array
{
    $usados = $db->query(
        "SELECT cobrador_nombre FROM contactos WHERE cobrador_nombre <> ''
         UNION SELECT cobrador_nombre FROM compromisos WHERE cobrador_nombre <> ''"
    )->fetchAll(PDO::FETCH_COLUMN);

    $nombres = [];
    foreach ([...$deSas, ...$usados] as $nombre) {
        $nombre = trim((string) $nombre);
        $nombres[mb_strtolower($nombre)] ??= $nombre;
    }
    ksort($nombres);

    return array_values($nombres);
}

/** "$45.000" o "$45.000,50": importe para la planilla impresa. */
function cobradores_monto(mixed $monto): string
{
    $centavos = api_centavos($monto);

    return '$' . number_format($centavos / 100, $centavos % 100 === 0 ? 0 : 2, ',', '.');
}
