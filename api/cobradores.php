<?php

declare(strict_types=1);

// Compromisos de pago agrupados por cobrador (vista «Cobradores» de Pagos) y, con ?lista=nombres, los cobradores que
// se pueden elegir en un compromiso. Solo lectura.

require_once __DIR__ . '/../app/api.php';
require_once __DIR__ . '/../app/cobradores.php';
require_once __DIR__ . '/../app/sas.php';

if (api_method() !== 'GET') {
    json_response(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

$db = Db::get();

if (api_string($_GET, 'lista', 10) === 'nombres') {
    $deSas = [];
    try {
        $sas = SasDb::get();
        $deSas = $sas === null ? [] : sas_cobradores($sas);
    } catch (Throwable $error) {
        // Sin SAS quedan los cobradores que ya conoce la Agenda.
        error_log('SAS Imperio: no se pudieron leer los cobradores: ' . $error->getMessage());
    }
    json_response(['ok' => true, 'data' => cobradores_nombres($db, $deSas)]);
}

$periodo = cobradores_periodo_pedido();
json_response(['ok' => true, 'data' => [
    'titulo' => $periodo['titulo'],
    'titulo_gestionados' => $periodo['titulo_gestionados'],
    'grupos' => cobradores_grupos($db, $periodo),
]]);
