const comprasUiHelpers = {
  /* ---------- Fechas ---------- */
  fmtFecha(d) {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const dia = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${dia}`;
  },

  fechaHoy() {
    return this.fmtFecha(new Date());
  },

  haceDias(n) {
    const d = new Date();
    d.setDate(d.getDate() - n);
    return this.fmtFecha(d);
  },

  horaActual() {
    const d = new Date();
    const h = String(d.getHours()).padStart(2, '0');
    const m = String(d.getMinutes()).padStart(2, '0');
    const s = String(d.getSeconds()).padStart(2, '0');
    return `${h}:${m}:${s}`;
  },

  // 'YYYY-MM-DD HH:mm:ss' -> 'DD/MM/YYYY h:mm AM'
  formatearFechaHora(fechaStr) {
    if (!fechaStr) return '';
    const partes = String(fechaStr).split(' ');
    if (partes.length < 2) return fechaStr;

    const [anio, mes, dia] = partes[0].split('-');
    const [hh, mm] = partes[1].split(':');

    let horas = parseInt(hh, 10);
    const ampm = horas >= 12 ? 'PM' : 'AM';
    horas = horas % 12;
    horas = horas ? horas : 12;

    return `${dia}/${mes}/${anio} ${horas}:${mm} ${ampm}`;
  },

  /* ---------- Formato ---------- */
  dinero(n) {
    return (Number(n) || 0).toFixed(2);
  },

  esc(texto) {
    return String(texto == null ? '' : texto).replace(/[&<>"']/g, c => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[c]));
  },

  claseTipo(tipo) {
    if (tipo === 'ENTRADA') return 'label-success';
    if (tipo === 'SALIDA') return 'label-important';
    return 'label-info';
  },

  etiquetaTipo(tipo) {
    return `<span class="label ${this.claseTipo(tipo)}">${this.esc(tipo)}</span>`;
  },

  referenciaTexto(m) {
    if (!m || !m.referencia_tabla) return '-';
    const t = m.referencia_tabla === 'pos_compra'
      ? 'Compra'
      : String(m.referencia_tabla).replace(/^pos_/, '');
    return `${t} #${m.referencia_id}`;
  },

  /* ---------- Bloqueo de UI (por encima de los modales) ---------- */
  bloquearUI(mensaje) {
    if (!$.blockUI) return;
    $.blockUI({
      message: '<b>' + this.esc(mensaje || 'Procesando...') + '</b>',
      baseZ: 3000,
      css: { padding: '10px', border: 'none', borderRadius: '6px' }
    });
  },

  desbloquearUI() {
    if ($.unblockUI) $.unblockUI();
  },

  /* ---------- Mensajes ---------- */
  avisar(texto) {
    apprise(texto);
  },

  confirmar(texto, alAceptar) {
    apprise(texto, { confirm: true }, ok => {
      if (ok) alAceptar();
    });
  },

  mostrarError(e) {
    this.desbloquearUI();
    const msg = (e && e.response && e.response.data && e.response.data.msg)
      || (e && e.message)
      || 'Error inesperado';
    apprise(this.esc(msg));
  },

  /* ---------- Modales ---------- */
  abrirModal(selector) {
    $(selector).modal('show');
  },

  cerrarModal(selector) {
    $(selector).modal('hide');
  },

  /* ---------- DataTables ---------- */
  opcionesDT(extra) {
    return Object.assign({
      language: typeof dt_language !== 'undefined' ? dt_language : {},
      dom: 'frtip',
      stripeClasses: [],
      pageLength: 25
    }, extra || {});
  }
};