// Pagos › Cobradores: los compromisos agrupados por quién los cobra, el enlace a la planilla impresa y el campo
// «Cobrador» del formulario. Los módulos se mezclan en un solo objeto: los nombres llevan el prefijo cobrador(es).
function cobradoresModule() {
    // Con pocos compromisos los grupos arrancan abiertos; con muchos, cerrados (un índice de cobradores).
    const ABIERTOS_HASTA = 40;

    return {
        cobradoresPeriodos: [
            { id: 'hoy', texto: 'Hoy y vencidos' },
            { id: 'semana', texto: 'Semana y vencidos' },
            { id: 'todo', texto: 'Todo lo pendiente' },
            { id: 'elegir', texto: 'Elegir…' },
        ],
        cobradoresPeriodo: 'hoy',
        cobradoresDesde: '',
        cobradoresHasta: '',
        cobradoresDatos: { titulo: '', titulo_gestionados: '', grupos: [] },
        // { filtro: true|false } de los grupos que el usuario abrió o cerró a mano.
        cobradoresAbiertos: {},
        cobradoresCargando: false,
        cobradoresError: '',
        cobradoresSolicitud: 0,
        cobradoresNombres: [],

        cobradoresRangoListo() {
            if (this.cobradoresPeriodo !== 'elegir') return true;
            return Boolean(this.cobradoresDesde && this.cobradoresHasta && this.cobradoresHasta >= this.cobradoresDesde);
        },

        cobradoresConsulta() {
            const query = new URLSearchParams({ periodo: this.cobradoresPeriodo });
            if (this.cobradoresPeriodo === 'elegir') {
                query.set('desde', this.cobradoresDesde);
                query.set('hasta', this.cobradoresHasta);
            }
            return query;
        },

        async cargarCobradores() {
            this.cobradoresError = '';
            if (!this.cobradoresRangoListo()) {
                if (this.cobradoresDesde && this.cobradoresHasta) this.cobradoresError = 'La fecha «hasta» es anterior a «desde».';
                return;
            }
            const solicitud = ++this.cobradoresSolicitud;
            this.cobradoresCargando = true;
            try {
                const { data } = await this.api(`api/cobradores.php?${this.cobradoresConsulta()}`);
                if (solicitud !== this.cobradoresSolicitud) return;
                this.cobradoresDatos = data;
                this.cargarResumenesSasDe(data.grupos.flatMap((grupo) => grupo.pendientes));
                this.refrescarIconos();
            } catch (error) {
                if (solicitud === this.cobradoresSolicitud) this.cobradoresError = error.message;
            } finally {
                if (solicitud === this.cobradoresSolicitud) this.cobradoresCargando = false;
            }
        },

        elegirPeriodoCobradores(id) {
            if (id === 'elegir' && !this.cobradoresDesde) {
                this.cobradoresDesde = this.fechaIso(new Date());
                this.cobradoresHasta = this.cobradoresDesde;
            }
            this.cobradoresPeriodo = id;
            this.cargarCobradores();
        },

        cobradorAbierto(grupo) {
            if (grupo.filtro in this.cobradoresAbiertos) return this.cobradoresAbiertos[grupo.filtro];
            const total = this.cobradoresDatos.grupos.reduce((suma, g) => suma + g.pendientes.length + g.gestionados.length, 0);
            return total <= ABIERTOS_HASTA;
        },

        alternarCobrador(grupo) {
            this.cobradoresAbiertos = { ...this.cobradoresAbiertos, [grupo.filtro]: !this.cobradorAbierto(grupo) };
            this.refrescarIconos();
        },

        // "5 para cobrar · $120.000 vencido · 2 gestionados · $54.000 cobrado"
        cobradorResumen(grupo) {
            return [
                grupo.pendientes.length ? `${grupo.pendientes.length} para cobrar` : 'Nada para cobrar',
                Number(grupo.vencido) > 0 ? `${this.formatoMonto(grupo.vencido)} vencido` : '',
                grupo.gestionados.length ? `${grupo.gestionados.length} ${grupo.gestionados.length === 1 ? 'gestionado' : 'gestionados'}` : '',
                Number(grupo.cobrado) > 0 ? `${this.formatoMonto(grupo.cobrado)} cobrado` : '',
            ].filter(Boolean).join(' · ');
        },

        // En la agenda la fecha está en el título del día; acá va en cada fila.
        detallePagoCobrador(pago) {
            return [
                `Para el ${this.fechaTablaPago(pago)}`,
                pago.concepto || 'Sin concepto',
                pago.contacto_localidad || '',
                pago.creado_por_nombre ? `Cargó: ${pago.creado_por_nombre}` : '',
            ].filter(Boolean).join(' · ');
        },

        // Sin grupo, la planilla trae a todos: una hoja por cobrador.
        urlPlanillaCobradores(grupo = null) {
            const query = this.cobradoresConsulta();
            if (grupo) query.set('cobrador', grupo.filtro);
            return `planilla.php?${query}`;
        },

        // ---------- Campo «Cobrador» del compromiso ----------

        async cargarNombresCobradores() {
            try {
                const { data } = await this.api('api/cobradores.php?lista=nombres');
                this.cobradoresNombres = data;
            } catch (error) {
                // La lista queda como estaba; siempre se puede escribir el nombre con «Otro…».
            }
        },

        cobradorDelCliente() {
            const nombre = this.compromisoContacto ? this.compromisoContacto.cobrador_nombre : this.compromisoForm.cobrador_nombre;
            return nombre || '';
        },

        // El elegido va siempre en la lista, aunque todavía no se haya cargado.
        opcionesCobrador() {
            const elegido = this.compromisoForm.cobrador;
            const nombres = this.cobradoresNombres.filter((nombre) => nombre !== this.cobradorDelCliente());
            return elegido && elegido !== '@otro' && !nombres.includes(elegido) ? [elegido, ...nombres] : nombres;
        },

        cobradorParaGuardar() {
            const { cobrador, cobrador_otro: otro } = this.compromisoForm;
            return cobrador === '@otro' ? otro.trim() : cobrador;
        },
    };
}
