/* Área de socio: saldo, recarga (simulada en la fase 1), historial y tarjetas. */
(function () {
  var root = document.getElementById('tk-socio');
  if (!root || !window.TKS) return;
  var fmt = function (c) { return (c / 100).toLocaleString('es-ES', { minimumFractionDigits: c % 100 ? 1 : 0, maximumFractionDigits: 1 }); };
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
  var TIPOS = { recarga: 'Recarga', cobro: 'Pago', devolucion: 'Devolución', ajuste: 'Ajuste' };
  var msg = '';

  function api(path, method, body) {
    return fetch(TKS.api + path, {
      method: method || 'GET', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': TKS.nonce },
      body: body ? JSON.stringify(body) : undefined
    }).then(function (r) { return r.json().then(function (j) { if (!r.ok) throw j; return j; }); });
  }

  function clave() { return (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random()).replace(/[^a-z0-9-]/gi, ''); }

  /* QR del código de pago, dibujado en el navegador (sin servicios externos). */
  function qrSvg(texto) {
    if (typeof qrcode !== 'function') return '';
    var q = qrcode(0, 'M'); q.addData(texto); q.make();
    return q.createSvgTag({ cellSize: 6, margin: 4, scalable: true, alt: 'Código de pago' });
  }

  function recargar(tokens) {
    var btns = root.querySelectorAll('button'); btns.forEach(function (b) { b.disabled = true; });
    api('/socio/recargar', 'POST', { tokens: tokens, clave: clave() })
      .then(function (r) {
        if (r.redirect) { // pago con TPV: se envía al socio a la pasarela
          var f = document.createElement('form'); f.method = 'POST'; f.action = r.redirect.url;
          Object.keys(r.redirect.params).forEach(function (k) { var i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = r.redirect.params[k]; f.appendChild(i); });
          document.body.appendChild(f); f.submit(); return;
        }
        msg = '<div class="tk-msg ok">Recarga de ' + fmt(tokens * 100) + ' tokens completada' + (TKS.simulado ? ' (simulada)' : '') + '.</div>'; load(); })
      .catch(function (e) { msg = '<div class="tk-msg err">' + esc(e.message || 'Error') + '</div>'; load(); });
  }

  var tab = 'pagar';
  // Vuelta del TPV: ?tk_pago=ok | ko
  var vuelta = new URLSearchParams(location.search).get('tk_pago');
  if (vuelta === 'ok') { msg = '<div class="tk-msg ok">Pago recibido. El saldo se actualiza en unos segundos.</div>'; tab = 'historial'; setTimeout(function () { load(); }, 4000); }
  if (vuelta === 'ko') { msg = '<div class="tk-msg err">El pago no se ha completado. No se ha cobrado nada.</div>'; tab = 'recargar'; }
  if (vuelta) history.replaceState(null, '', location.pathname);

  function render(d) {
    var h = '';
    h += '<div class="tk-shead"><div class="tk-shola">Hola, ' + esc(d.socio) + (d.numero ? ' · socio nº ' + esc(d.numero) : '') + '</div>';
    h += '<div class="tk-saldo">' + fmt(d.saldo) + ' <small>tokens</small></div>';
    if (d.saldo <= 0) h += '<div class="tk-aviso">No te queda saldo.</div>';
    else if (d.saldo <= TKS.aviso) h += '<div class="tk-aviso">Te queda poco saldo.</div>';
    h += '</div>';

    h += '<div class="tk-tabs" role="tablist">';
    [['recargar', 'Recargar'], ['pagar', 'Pagar'], ['historial', 'Historial']].forEach(function (t) {
      h += '<button type="button" role="tab" class="tk-tab' + (tab === t[0] ? ' on' : '') + '" data-tab="' + t[0] + '" aria-selected="' + (tab === t[0]) + '">' + t[1] + '</button>';
    });
    h += '</div>';
    h += msg; msg = '';

    h += '<section class="tk-panel" data-panel="recargar"' + (tab === 'recargar' ? '' : ' hidden') + '><div class="tk-row">';
    TKS.rapidas.forEach(function (n) { h += '<button class="tk-pri" data-r="' + n + '">' + n + ' tokens</button>'; });
    h += '<input type="number" id="tk-libre" min="' + TKS.min / 100 + '" max="' + TKS.max / 100 + '" step="1" placeholder="Otra cantidad" style="width:9em"><button id="tk-libre-b">Recargar</button></div>';
    h += '<p><small>Entre ' + fmt(TKS.min) + ' y ' + fmt(TKS.max) + ' tokens.</small></p></section>';

    h += '<section class="tk-panel" data-panel="pagar"' + (tab === 'pagar' ? '' : ' hidden') + '>' +
      '<p>Enséñalo en la barra para que lo escaneen:</p><div class="tk-qr-img">' + qrSvg(TKS.qr) + '</div><div class="tk-qr tk-qr-big">' + esc(TKS.qr) + '</div>' +
      '<p><button id="tk-qr-b">Generar código nuevo</button> <small>Hazlo si crees que alguien lo ha copiado.</small></p></section>';

    h += '<section class="tk-panel" data-panel="historial"' + (tab === 'historial' ? '' : ' hidden') + '><table class="tk-hist"><tbody>';
    if (!d.movimientos.length) h += '<tr><td>Aún no hay movimientos.</td></tr>';
    d.movimientos.forEach(function (m) {
      var det = (m.detalle || []).map(function (l) { return l.cantidad + '× ' + l.nombre; }).join(', ');
      h += '<tr><td>' + esc(new Date(m.creado.replace(' ', 'T') + 'Z').toLocaleString('es-ES')) + '</td><td>' + esc(TIPOS[m.tipo] || m.tipo) +
        (m.simulado == 1 ? ' <small>(prueba)</small>' : '') +
        (det ? '<div class="tk-det"><small class="tk-det-t">' + esc(det) + '</small><button type="button" class="tk-det-b" hidden>Ver completo</button></div>' : '') + '</td>' +
        '<td class="' + (m.importe < 0 ? 'neg' : 'pos') + '">' + (m.importe > 0 ? '+' : '') + fmt(m.importe) + '</td><td class="tk-hsaldo">Saldo ' + fmt(m.saldo_despues) + '</td></tr>';
    });
    h += '</tbody></table></section>';
    root.innerHTML = h;

    root.querySelectorAll('.tk-tab').forEach(function (b) {
      b.onclick = function () {
        tab = b.dataset.tab;
        root.querySelectorAll('.tk-tab').forEach(function (x) { var on = x === b; x.classList.toggle('on', on); x.setAttribute('aria-selected', on); });
        root.querySelectorAll('.tk-panel').forEach(function (p) { p.hidden = p.dataset.panel !== tab; });
        medir();
      };
    });
    medir();

    root.querySelectorAll('[data-r]').forEach(function (b) { b.onclick = function () { recargar(+b.dataset.r); }; });
    root.querySelector('#tk-libre-b').onclick = function () { var v = +root.querySelector('#tk-libre').value; if (v) recargar(v); };
    root.querySelector('#tk-qr-b').onclick = function () {
      if (!confirm('El código anterior dejará de funcionar. ¿Continuar?')) return;
      api('/socio/qr/regenerar', 'POST').then(function (r) { TKS.qr = r.qr; root.querySelector('.tk-qr-big').textContent = r.qr; root.querySelector('.tk-qr-img').innerHTML = qrSvg(r.qr); });
    };
  }

  // Detalle de cada pago: una línea; si no cabe, botón «Ver completo». Se mide con la pestaña visible.
  function medir() {
    root.querySelectorAll('.tk-det').forEach(function (d) {
      if (d.dataset.medido || !d.offsetParent) return;
      d.dataset.medido = 1;
      var t = d.querySelector('.tk-det-t'), b = d.querySelector('.tk-det-b');
      if (t.scrollWidth > t.clientWidth + 1) {
        b.hidden = false;
        b.onclick = function () {
          var abierto = d.classList.toggle('abierto');
          b.textContent = abierto ? 'Ver menos' : 'Ver completo';
        };
      }
    });

  }

  function load() { api('/socio/saldo').then(render).catch(function () { root.innerHTML = '<div class="tk-msg err">No se pudo cargar el saldo.</div>'; }); }
  load();
})();
