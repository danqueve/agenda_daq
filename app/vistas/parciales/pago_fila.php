<?php

declare(strict_types=1);

/**
 * Fila compacta de un compromiso, para usar dentro de un x-for cuya variable Alpine se llama `pago`: quién, detalle,
 * SAS, monto, estado y acciones. Se usa en Pagos › Agenda y Pagos › Cobradores.
 *
 * @var string|null $detalle expresión Alpine de la segunda línea; por defecto, detallePagoFila(pago)
 */
$detalle = $detalle ?? 'detallePagoFila(pago)';
?>
<article class="pago-fila" :class="clasePagoFila(pago)">
    <button
        type="button"
        class="pago-fila__persona"
        @click="abrirFicha(pago.contacto_id)"
    >
        <span class="pago-fila__nombre" x-text="pago.contacto_nombre"></span>
        <span class="pago-fila__detalle" x-text="<?= $detalle ?>"></span>
        <span
            class="pago-fila__aviso"
            x-show="avisoPagoTexto(pago)"
            x-text="avisoPagoTexto(pago)"
        ></span>
    </button>
    <div class="pago-fila__sas" x-show="chipSas(pago) || sugerenciaSas(pago)">
        <?php require __DIR__ . '/pago_sas.php'; ?>
    </div>
    <strong class="pago-fila__monto tabular" x-text="montoPagoTexto(pago)"></strong>
    <span
        class="chip-estado chip-estado--estado pago-fila__estado"
        x-text="estadoAtrasoPago(pago)"
    ></span>
    <?php $variante = 'fila'; require __DIR__ . '/pago_acciones.php'; ?>
</article>
