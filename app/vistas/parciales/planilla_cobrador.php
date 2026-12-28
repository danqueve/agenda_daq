<?php

declare(strict_types=1);

/**
 * Hoja de un cobrador en la planilla impresa (planilla.php): lo que tiene para cobrar, con espacio para anotar lo que
 * cobró, lo ya gestionado en el período y las firmas.
 *
 * @var array<string, mixed> $grupo un elemento de cobradores_grupos()
 * @var array<string, mixed> $periodo lo que devuelve cobradores_periodo()
 */
$fechaCorta = static fn (?string $fecha): string => $fecha ? date('d/m/y', (int) strtotime($fecha)) : '';
$resultados = ['pagado' => 'Pagado', 'parcial' => 'Pago parcial', 'incumplido' => 'No pagó', 'reprogramado' => 'Reprogramado'];
?>
<section class="hoja">
    <header class="hoja__cabecera">
        <div>
            <p class="hoja__empresa">Imperio Comercial · Planilla de cobranza</p>
            <h1><?= e($grupo['nombre']) ?></h1>
            <p><?= e($periodo['titulo']) ?></p>
        </div>
        <div class="hoja__total">
            <p>Total a cobrar</p>
            <strong><?= e(cobradores_monto($grupo['pendiente'])) ?></strong>
            <p>Impreso el <?= date('d/m/Y H:i') ?></p>
        </div>
    </header>

    <?php if ($grupo['pendientes'] === []): ?>
        <p>No tiene compromisos pendientes en este período.</p>
    <?php else: ?>
        <table class="hoja__tabla">
            <thead>
                <tr>
                    <th class="col-fecha">Fecha</th>
                    <th>Cliente</th>
                    <th class="col-concepto">Concepto</th>
                    <th class="col-monto">Monto</th>
                    <th class="col-cobro">Cobró</th>
                    <th class="col-observaciones">Observaciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($grupo['pendientes'] as $pago): ?>
                    <tr class="fila-completar">
                        <td>
                            <?= $fechaCorta($pago['fecha_compromiso']) ?>
                            <?php if ((int) $pago['dias_atraso'] > 0): ?>
                                <small>Vencido <?= (int) $pago['dias_atraso'] ?> d</small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong><?= e($pago['contacto_nombre']) ?></strong>
                            <small><?= e(implode(' · ', array_filter([$pago['contacto_celular'], $pago['contacto_localidad']]))) ?></small>
                        </td>
                        <td><?= e($pago['concepto']) ?></td>
                        <td class="col-monto"><?= e(cobradores_monto($pago['monto'])) ?></td>
                        <td></td>
                        <td></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tbody>
                <tr class="fila-total">
                    <td colspan="3">
                        <?= count($grupo['pendientes']) ?> para cobrar<?php if ((float) $grupo['vencido'] > 0): ?>
                            · <?= e(cobradores_monto($grupo['vencido'])) ?> vencido<?php endif; ?>
                    </td>
                    <td class="col-monto"><?= e(cobradores_monto($grupo['pendiente'])) ?></td>
                    <td></td>
                    <td></td>
                </tr>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($grupo['gestionados'] !== []): ?>
        <h2><?= e($periodo['titulo_gestionados']) ?></h2>
        <table class="hoja__tabla">
            <thead>
                <tr>
                    <th class="col-fecha">Registrado</th>
                    <th>Cliente</th>
                    <th class="col-concepto">Concepto</th>
                    <th class="col-monto">Monto</th>
                    <th class="col-cobro">Resultado</th>
                    <th class="col-monto">Cobrado</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($grupo['gestionados'] as $pago): ?>
                    <tr>
                        <td><?= $fechaCorta($pago['fecha_resolucion']) ?></td>
                        <td><?= e($pago['contacto_nombre']) ?></td>
                        <td><?= e($pago['concepto']) ?></td>
                        <td class="col-monto"><?= e(cobradores_monto($pago['monto'])) ?></td>
                        <td><?= e($resultados[$pago['estado']] ?? '') ?></td>
                        <td class="col-monto"><?= $pago['monto_pagado'] === null ? '—' : e(cobradores_monto($pago['monto_pagado'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tbody>
                <tr class="fila-total">
                    <td colspan="5"><?= count($grupo['gestionados']) ?> <?= count($grupo['gestionados']) === 1 ? 'gestionado' : 'gestionados' ?> · total cobrado</td>
                    <td class="col-monto"><?= e(cobradores_monto($grupo['cobrado'])) ?></td>
                </tr>
            </tbody>
        </table>
    <?php endif; ?>

    <footer class="hoja__firmas">
        <p>Total rendido: $</p>
        <p>Firma del cobrador</p>
        <p>Recibió</p>
    </footer>
</section>
