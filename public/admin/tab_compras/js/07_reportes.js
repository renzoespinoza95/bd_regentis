const reportesMethods = {
  abrirReporteFechas() {
    this.filtro = { fecha_ini: this.haceDias(30), fecha_fin: this.fechaHoy() };
    this.abrirModal('#modalReporteFechas');
  },

  validarFiltroReporte() {
    const { fecha_ini, fecha_fin } = this.filtro;
    if (!fecha_ini || !fecha_fin) {
      this.avisar('Seleccione la fecha de inicio y la de término');
      return false;
    }
    if (fecha_ini > fecha_fin) {
      this.avisar('La fecha de inicio no puede ser mayor a la de término');
      return false;
    }
    return true;
  },

  imprimirReporte() {
    if (!this.validarFiltroReporte()) return;
    const { fecha_ini, fecha_fin } = this.filtro;
    window.open(`${this.apphost}/compras/reporte/imprimir?ini=${fecha_ini}&fin=${fecha_fin}`, '_blank');
  },

  descargarExcel() {
    if (!this.validarFiltroReporte()) return;
    const { fecha_ini, fecha_fin } = this.filtro;
    window.location = `${this.apphost}/compras/reporte/excel?ini=${fecha_ini}&fin=${fecha_fin}`;
  }
};