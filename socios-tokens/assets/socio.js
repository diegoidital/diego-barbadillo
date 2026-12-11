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
    h += '<div class="tk-saldo"><span class="tk-saldo-pre">Tu saldo es de</span> ' + fmt(d.saldo) + ' <small>tokens</small></div>';
    if (d.saldo <= 0) h += '<div class="tk-aviso">No te queda saldo.</div>';
    else if (d.saldo <= TKS.aviso) h += '<div class="tk-aviso">Te queda poco saldo.</div>';
    h += '</div>';

    h += '<div class="tk-tabs" role="tablist">';
    [['recargar', 'Recargar'], ['pagar', 'Pagar'], ['historial', 'Historial'], ['calendario', 'Calendario']].forEach(function (t) {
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
    h += '<section class="tk-panel" data-panel="calendario"' + (tab === 'calendario' ? '' : ' hidden') + '><div id="tk-cal"></div></section>';
    root.innerHTML = h;

    root.querySelectorAll('.tk-tab').forEach(function (b) {
      b.onclick = function () {
        tab = b.dataset.tab;
        root.querySelectorAll('.tk-tab').forEach(function (x) { var on = x === b; x.classList.toggle('on', on); x.setAttribute('aria-selected', on); });
        root.querySelectorAll('.tk-panel').forEach(function (p) { p.hidden = p.dataset.panel !== tab; });
        medir();
        if (tab === 'calendario') calendario();
      };
    });
    medir();
    if (tab === 'calendario') calendario();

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

  /* Calendario de eventos (se gestiona en Tokens → Calendario). */
  var MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
  var hoyD = new Date(), calY = hoyD.getFullYear(), calM = hoyD.getMonth() + 1, calSel = null;
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function iso(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
  function calendario() {
    var box = root.querySelector('#tk-cal'); if (!box) return;
    api('/socio/eventos?mes=' + calY + '-' + pad(calM)).then(function (r) {
      var porDia = {};
      r.eventos.forEach(function (e) {
        var d = new Date(e.fecha + 'T12:00:00'), f = new Date((e.fecha_fin || e.fecha) + 'T12:00:00');
        for (; d <= f; d.setDate(d.getDate() + 1)) (porDia[iso(d)] = porDia[iso(d)] || []).push(e);
      });
      var primero = new Date(calY, calM - 1, 1, 12), d = new Date(primero);
      d.setDate(1 - ((primero.getDay() + 6) % 7)); // lunes
      var hoy = iso(hoyD);
      var h = '<div class="tk-cal-nav"><button type="button" data-cm="-1" aria-label="Mes anterior">‹</button><strong>' + MESES[calM - 1] + ' ' + calY + '</strong><button type="button" data-cm="1" aria-label="Mes siguiente">›</button></div>';
      h += '<table class="tk-cal"><thead><tr><th>L</th><th>M</th><th>X</th><th>J</th><th>V</th><th>S</th><th>D</th></tr></thead><tbody>';
      for (var s = 0; s < 6; s++) {
        if (s > 0 && d.getMonth() !== calM - 1) break;
        h += '<tr>';
        for (var i = 0; i < 7; i++, d.setDate(d.getDate() + 1)) {
          var f = iso(d), evs = porDia[f] || [];
          var cls = (d.getMonth() !== calM - 1 ? 'fuera' : '') + (f === hoy ? ' hoy' : '') + (evs.length ? ' con' : '') + (f === calSel ? ' sel' : '');
          h += '<td class="' + cls + '"' + (evs.length ? ' data-dia="' + f + '" tabindex="0"' : '') + '><span>' + d.getDate() + '</span>' + (evs.length ? '<i class="' + (evs.some(function (x) { return x.tipo === 'pago'; }) ? 'pago' : evs.some(function (x) { return x.tipo === 'inscripcion'; }) ? 'inscripcion' : 'informativo') + '"></i>' : '') + '</td>';
        }
        h += '</tr>';
      }
      h += '</tbody></table>';
      // Lista: los del día elegido o todos los del mes.
      var lista = calSel && porDia[calSel] ? porDia[calSel] : r.eventos;
      h += '<h4 class="tk-cal-t">' + (calSel && porDia[calSel] ? new Date(calSel + 'T12:00:00').toLocaleDateString('es-ES', { weekday: 'long', day: 'numeric', month: 'long' }) : 'Eventos de ' + MESES[calM - 1].toLowerCase()) + '</h4>';
      if (!lista.length) h += '<p class="tk-cal-vacio">No hay eventos este mes.</p>';
      lista.forEach(function (e) {
        var fi = new Date(e.fecha + 'T12:00:00').toLocaleDateString('es-ES', { day: 'numeric', month: 'short' });
        var ff = e.fecha_fin ? ' – ' + new Date(e.fecha_fin + 'T12:00:00').toLocaleDateString('es-ES', { day: 'numeric', month: 'short' }) : '';
        var et = e.tipo === 'pago' ? 'De pago · ' + fmt(e.precio) + (e.precio === 100 ? ' token' : ' tokens') : (e.tipo === 'inscripcion' ? 'Gratis · hay que apuntarse' : 'Informativo');
        var acc = '';
        if (e.tipo === 'pago' || e.tipo === 'inscripcion') {
          if (e.inscrito) acc = '<span class="tk-ev-ok">✓ Apuntado</span>' + (e.tipo === 'inscripcion' && !e.pasado ? ' <button type="button" class="tk-ev-b sec" data-des="' + e.id + '">Desapuntarme</button>' : '');
          else if (!e.pasado) acc = '<button type="button" class="tk-ev-b" data-ap="' + e.id + '" data-precio="' + (e.tipo === 'pago' ? e.precio : 0) + '" data-tit="' + esc(e.titulo) + '">' + (e.tipo === 'pago' ? 'Apuntarme y pagar ' + fmt(e.precio) + ' tokens' : 'Apuntarme') + '</button>';
        }
        h += '<div class="tk-ev tk-ev-' + esc(e.tipo) + '"><div class="tk-ev-f">' + esc(fi + ff) + (e.hora ? '<br>' + esc(e.hora) : '') + '</div><div class="tk-ev-c"><strong>' + esc(e.titulo) + '</strong>' +
          '<div class="tk-ev-tipo">' + esc(et) + '</div>' +
          (e.lugar ? '<div class="tk-ev-l">' + esc(e.lugar) + '</div>' : '') + (e.descripcion ? '<div class="tk-ev-d">' + esc(e.descripcion) + '</div>' : '') +
          (acc ? '<div class="tk-ev-acc">' + acc + '</div>' : '') + '</div></div>';
      });
      box.innerHTML = h;
      box.querySelectorAll('[data-cm]').forEach(function (b) {
        b.onclick = function () { calM += +b.dataset.cm; if (calM < 1) { calM = 12; calY--; } if (calM > 12) { calM = 1; calY++; } calSel = null; calendario(); };
      });
      box.querySelectorAll('[data-ap]').forEach(function (b) {
        b.onclick = function () {
          var p = +b.dataset.precio;
          if (p && !confirm('Se descontarán ' + fmt(p) + ' tokens de tu saldo para «' + b.dataset.tit + '». ¿Continuar?')) return;
          b.disabled = true;
          api('/socio/eventos/' + b.dataset.ap + '/apuntarse', 'POST').then(function () { p ? load() : calendario(); })
            .catch(function (e) { alert(e.message || 'No se pudo completar.'); b.disabled = false; });
        };
      });
      box.querySelectorAll('[data-des]').forEach(function (b) {
        b.onclick = function () { b.disabled = true; api('/socio/eventos/' + b.dataset.des + '/apuntarse', 'DELETE').then(calendario).catch(function (e) { alert(e.message || 'Error'); b.disabled = false; }); };
      });
      box.querySelectorAll('[data-dia]').forEach(function (td) {
        td.onclick = td.onkeydown = function (ev) { if (ev.type === 'keydown' && ev.key !== 'Enter') return; calSel = calSel === td.dataset.dia ? null : td.dataset.dia; calendario(); };
      });
    }).catch(function () { box.innerHTML = '<div class="tk-msg err">No se pudo cargar el calendario.</div>'; });
  }

  function load() { api('/socio/saldo').then(render).catch(function () { root.innerHTML = '<div class="tk-msg err">No se pudo cargar el saldo.</div>'; }); }
  load();
})();
