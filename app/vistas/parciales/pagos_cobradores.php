<?php

declare(strict_types=1);

/**
 * Pagos › Cobradores: período, un grupo por cobrador con lo pendiente y lo gestionado, e impresión de la planilla
 * (planilla.php). Lógica en assets/js/cobradores.js.
 */
?>
<template x-if="vistaPagos === 'cobradores'">
    <div class="cobradores">
        <div class="filtro-pills pagos-filtros" role="group" aria-label="Período">
            <template x-for="periodo in cobradoresPeriodos" :key="periodo.id">
                <button
                    class="filtro-pill"
                    type="button"
                    :aria-pressed="cobradoresPeriodo === periodo.id"
                    @click="elegirPeriodoCobradores(periodo.id)"
                    x-text="periodo.texto"
                ></button>
            </template>
        </div>
        <div class="pagos-rango" x-show="cobradoresPeriodo === 'elegir'">
            <label class="pagos-campo">
                <span class="pagos-campo__rotulo">Desde</span>
                <input
                    type="date"
                    x-model="cobradoresDesde"
                    @click="abrirSelectorFecha($event.target)"
                    @change="cargarCobradores()"
                >
            </label>
            <label class="pagos-campo">
                <span class="pagos-campo__rotulo">Hasta</span>
                <input
                    type="date"
                    x-model="cobradoresHasta"
                    @click="abrirSelectorFecha($event.target)"
                    @change="cargarCobradores()"
                >
            </label>
        </div>
        <p class="error-inline" role="alert" x-show="cobradoresError" x-text="cobradoresError"></p>
        <template x-for="grupo in cobradoresDatos.grupos" :key="grupo.filtro">
            <section class="cobrador-grupo">
                <header class="cobrador-grupo__cabecera">
                    <button
                        type="button"
                        class="cobrador-grupo__titulo"
                        :aria-expanded="cobradorAbierto(grupo)"
                        @click="alternarCobrador(grupo)"
                    >
                        <i data-lucide="chevron-down"></i>
                        <span class="cobrador-grupo__datos">
                            <strong x-text="grupo.nombre"></strong>
                            <small class="tabular" x-text="cobradorResumen(grupo)"></small>
                        </span>
                        <strong class="cobrador-grupo__monto tabular" x-text="formatoMonto(grupo.pendiente)"></strong>
                    </button>
                    <a
                        class="pagos-csv"
                        :href="urlPlanillaCobradores(grupo)"
                        target="_blank"
                        rel="noopener"
                        :aria-label="`Imprimir la planilla de ${grupo.nombre}`"
                    ><i data-lucide="printer"></i><span class="cobrador-grupo__imprimir">Imprimir</span></a>
                </header>
                <template x-if="cobradorAbierto(grupo)">
                    <div class="cobrador-grupo__cuerpo">
                        <p class="cobrador-grupo__ayuda" x-show="grupo.filtro === '@sin'">
                            Para asignar un cobrador: Más › Editar compromiso.
                        </p>
                        <template x-for="pago in grupo.pendientes" :key="`cb-${pago.id}`">
                            <?php $detalle = 'detallePagoCobrador(pago)'; require __DIR__ . '/pago_fila.php'; ?>
                        </template>
                        <h3
                            class="cobrador-grupo__subtitulo"
                            x-show="grupo.gestionados.length"
                            x-text="`${cobradoresDatos.titulo_gestionados} (${grupo.gestionados.length})`"
                        ></h3>
                        <template x-for="pago in grupo.gestionados" :key="`cb-${pago.id}`">
                            <?php $detalle = 'detallePagoCobrador(pago)'; require __DIR__ . '/pago_fila.php'; ?>
                        </template>
                    </div>
                </template>
            </section>
        </template>
        <div class="empty-state" x-show="!cobradoresCargando && !cobradoresError && !cobradoresDatos.grupos.length">
            <i data-lucide="hand-coins"></i>
            <p class="body-text">No hay compromisos en este período</p>
        </div>
    </div>
</template>
