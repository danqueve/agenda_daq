<?php

declare(strict_types=1);

// Planilla de cobranza para imprimir: una hoja A4 por cobrador. Se abre desde Pagos › Cobradores.
// ?periodo= hoy | semana | todo | elegir (con desde y hasta) · ?cobrador= nombre, «@sin» o vacío para todos.

require_once __DIR__ . '/app/api.php';
require_once __DIR__ . '/app/cobradores.php';

$periodo = cobradores_periodo_pedido();
$grupos = cobradores_grupos(Db::get(), $periodo, api_string($_GET, 'cobrador', 100));
?>
<!doctype html>
<html lang="es-AR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e('Planilla de cobranza' . (count($grupos) === 1 ? ' · ' . $grupos[0]['nombre'] : '') . ' · ' . date('d-m-Y')) ?></title>
    <link rel="stylesheet" href="<?= e(asset('assets/css/tokens.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/planilla.css')) ?>">
</head>
<body>
    <nav class="planilla-barra">
        <a href="./">Volver a la agenda</a>
        <?php if ($grupos !== []): ?>
            <button type="button" onclick="window.print()">Imprimir</button>
        <?php endif; ?>
    </nav>
    <?php if ($grupos === []): ?>
        <main class="hoja"><p>No hay compromisos para imprimir en este período.</p></main>
    <?php endif; ?>
    <?php foreach ($grupos as $grupo): ?>
        <?php require __DIR__ . '/app/vistas/parciales/planilla_cobrador.php'; ?>
    <?php endforeach; ?>
    <?php if ($grupos !== []): ?>
        <script>
            window.addEventListener('load', () => window.print());
        </script>
    <?php endif; ?>
</body>
</html>
