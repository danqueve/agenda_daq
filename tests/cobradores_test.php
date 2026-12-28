<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo se ejecuta por consola.');
}

date_default_timezone_set('America/Argentina/Tucuman');
require_once __DIR__ . '/../app/cobradores.php';

// [período, desde, hasta, hoy] => [pendientes desde, pendientes hasta, gestionados desde, gestionados hasta] o null.
$casos = [
    [['hoy', null, null, '2026-12-28'], [null, '2026-12-28', '2026-12-28', '2026-12-28']],
    [['semana', null, null, '2026-12-28'], [null, '2027-01-03', '2026-12-28', '2027-01-03']], // lunes
    [['semana', null, null, '2027-01-03'], [null, '2027-01-03', '2026-12-28', '2027-01-03']], // domingo
    [['todo', null, null, '2026-12-28'], [null, null, '2026-12-28', '2026-12-28']],
    [['elegir', '2026-12-01', '2026-12-10', '2026-12-28'], ['2026-12-01', '2026-12-10', '2026-12-01', '2026-12-10']],
    [['elegir', '2026-12-10', '2026-12-01', '2026-12-28'], null],
    [['elegir', '2026-12-10', null, '2026-12-28'], null],
    [['otro', null, null, '2026-12-28'], null],
];

$fallas = 0;
foreach ($casos as [$entrada, $esperado]) {
    $p = cobradores_periodo(...$entrada);
    $resultado = $p === null ? null : [$p['pendientes_desde'], $p['pendientes_hasta'], $p['gestionados_desde'], $p['gestionados_hasta']];
    $ok = $resultado === $esperado;
    $fallas += $ok ? 0 : 1;
    printf("%s %s => %s\n", $ok ? 'OK   ' : 'FALLA', json_encode($entrada), json_encode($resultado));
}

echo $fallas === 0 ? "\nTodos los casos pasaron.\n" : "\n{$fallas} caso(s) fallaron.\n";
exit($fallas === 0 ? 0 : 1);
