/* Área de socio: saldo, recarga (simulada en la fase 1), historial y tarjetas. */
(function () {
  var root = document.getElementById('tk-socio');
  if (!root || !window.TKS) return;
  var fmt = function (c) { return (c / 100).toLocaleString('es-ES', { minimumFractionDigits: c % 100 ? 2 : 0, maximumFractionDigits: 2 }); };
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

  /* Carrusel táctil: se desliza con el dedo; puntos y flechas para quien no deslice. */
  function navSlides(n) {
    var h = '<div class="tk-slide-nav"><button type="button" class="tk-slide-b" data-sl="-1" aria-label="Anterior">‹</button><span class="tk-dots">';
    for (var i = 0; i < n; i++) h += '<i' + (i ? '' : ' class="on"') + '></i>';
    return h + '</span><button type="button" class="tk-slide-b" data-sl="1" aria-label="Siguiente">›</button></div>';
  }
  function slider(w) {
    var sl = w.querySelector('.tk-slide'); if (!sl) return;
    var dots = w.querySelectorAll('.tk-dots i');
    function paso() { var c = sl.children[0]; return c ? c.getBoundingClientRect().width + (parseFloat(getComputedStyle(sl).columnGap) || 0) : sl.clientWidth; }
    sl.addEventListener('scroll', function () {
      var k = Math.round(sl.scrollLeft / paso());
      dots.forEach(function (d, j) { d.classList.toggle('on', j === k); });
    }, { passive: true });
    w.querySelectorAll('[data-sl]').forEach(function (b) {
      b.onclick = function () { sl.scrollBy({ left: +b.dataset.sl * paso(), behavior: 'smooth' }); };
    });
  }
  /* Deslizar a izquierda o derecha sobre un elemento (p. ej. cambiar de mes). */
  function swipe(el, fn) {
    var x0 = null, y0 = 0;
    el.addEventListener('touchstart', function (ev) { x0 = ev.touches[0].clientX; y0 = ev.touches[0].clientY; }, { passive: true });
    el.addEventListener('touchend', function (ev) {
      if (x0 === null) return;
      var dx = ev.changedTouches[0].clientX - x0, dy = ev.changedTouches[0].clientY - y0; x0 = null;
      if (Math.abs(dx) > 60 && Math.abs(dx) > 2 * Math.abs(dy)) fn(dx < 0 ? 1 : -1);
    }, { passive: true });
  }

  function clave() { return (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random()).replace(/[^a-z0-9-]/gi, ''); }

  /* QR del código de pago, dibujado en el navegador (sin servicios externos). */
  /* Imagen del QR para descargarla y guardarla en el móvil. */
  function qrDescarga(texto, nombre) {
    if (typeof qrcode !== 'function') return '';
    var q = qrcode(0, 'M'); q.addData(texto); q.make();
    return '<a class="tk-qr-dl" download="' + esc(nombre || 'qr') + '.gif" href="' + q.createDataURL(10, 4) + '">Descargar QR</a>';
  }

  /* Botones para guardar el QR en Apple Wallet o Google Wallet (plugin aparte). */
  function walletHtml(codigo) {
    var w = TKS.wallet; if (!w || !(w.apple || w.google)) return '';
    var q = '?_wpnonce=' + encodeURIComponent(TKS.nonce), h = '<p class="tk-wallet">';
    if (w.apple) h += '<a href="' + w.url + '/apple/' + encodeURIComponent(codigo) + q + '">Añadir a Apple Wallet</a>';
    if (w.google) h += '<a href="' + w.url + '/google/' + encodeURIComponent(codigo) + q + '" target="_blank" rel="noopener">Añadir a Google Wallet</a>';
    return h + '</p>';
  }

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
        msg = '<div class="tk-msg ok">Recarga de ' + fmt(tokens * 100) + ' € completada' + (TKS.simulado ? ' (simulada)' : '') + '.</div>'; load(); })
      .catch(function (e) { msg = '<div class="tk-msg err">' + esc(e.message || 'Error') + '</div>'; load(); });
  }

  var TABS = TKS.tabs || ['recargar', 'pagar', 'misqr', 'historial', 'calendario', 'comidas'];
  function on(t) { return TABS.indexOf(t) > -1; }
  var hayCal = on('calendario') || on('comidas'); // Comidas va dentro de la pestaña Calendario
  var tab = on('pagar') ? 'pagar' : (TABS.filter(function (t) { return t !== 'comidas'; })[0] || (hayCal ? 'calendario' : ''));
  // Vuelta del TPV: ?tk_pago=ok | ko
  var vuelta = new URLSearchParams(location.search).get('tk_pago');
  if (vuelta === 'ok') { msg = '<div class="tk-msg ok">Pago recibido. El saldo se actualiza en unos segundos.</div>'; tab = on('historial') ? 'historial' : tab; setTimeout(function () { load(); }, 4000); }
  if (vuelta === 'ko') { msg = '<div class="tk-msg err">El pago no se ha completado. No se ha cobrado nada.</div>'; tab = on('recargar') ? 'recargar' : tab; }
  if (vuelta) history.replaceState(null, '', location.pathname);

  function render(d) {
    var h = '';
    h += '<div class="tk-shead"><div class="tk-shola">Hola, ' + esc(d.socio) + (d.numero ? ' · socio nº ' + esc(d.numero) : '') + '</div>';
    h += '<div class="tk-saldo"><span class="tk-saldo-pre">Tu saldo es de</span> ' + fmt(d.saldo) + ' <small>€</small></div>';
    if (d.saldo <= 0) h += '<div class="tk-aviso">No te queda saldo.</div>';
    else if (d.saldo <= TKS.aviso) h += '<div class="tk-aviso">Te queda poco saldo.</div>';
    h += '</div>';

    h += '<div class="tk-tabs" role="tablist">';
    [['recargar', 'Recargar'], ['pagar', 'Pagar'], ['misqr', 'Mis QR'], ['historial', 'Historial'], ['calendario', on('calendario') ? 'Calendario' : 'Comidas']].forEach(function (t) {
      if (t[0] === 'calendario' ? !hayCal : !on(t[0])) return;
      h += '<button type="button" role="tab" class="tk-tab' + (tab === t[0] ? ' on' : '') + '" data-tab="' + t[0] + '" aria-selected="' + (tab === t[0]) + '">' + t[1] + '</button>';
    });
    h += '</div>';
    h += msg; msg = '';

    h += '<section class="tk-panel" data-panel="recargar"' + (tab === 'recargar' ? '' : ' hidden') + '><div class="tk-row">';
    TKS.rapidas.forEach(function (n) { h += '<button class="tk-pri" data-r="' + n + '">' + n + ' €</button>'; });
    h += '<input type="number" id="tk-libre" min="' + TKS.min / 100 + '" max="' + TKS.max / 100 + '" step="1" placeholder="Otra cantidad" style="width:9em"><button id="tk-libre-b">Recargar</button></div>';
    h += '<p><small>Entre ' + fmt(TKS.min) + ' y ' + fmt(TKS.max) + ' €.</small></p></section>';

    h += '<section class="tk-panel" data-panel="pagar"' + (tab === 'pagar' ? '' : ' hidden') + '>' +
      '<p>Enséñalo en la barra para que lo escaneen:</p><div class="tk-qr-img">' + qrSvg(TKS.qr) + '</div><div class="tk-qr tk-qr-big">' + esc(TKS.qr) + '</div>' +
      '<p class="tk-qr-dl-p">' + qrDescarga(TKS.qr, 'mi-qr-de-pago') + '</p><div class="tk-wal-p">' + walletHtml(TKS.qr) + '</div><p class="tk-qr-gen"><button id="tk-qr-b">Generar código nuevo</button><small>Hazlo si crees que alguien lo ha copiado.</small></p></section>';
    h += '<section class="tk-panel" data-panel="misqr"' + (tab === 'misqr' ? '' : ' hidden') + '><div id="tk-entr"></div></section>';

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
    h += '<section class="tk-panel" data-panel="calendario"' + (tab === 'calendario' ? '' : ' hidden') + '>' + (on('comidas') ? '<div id="tk-com"></div>' : '') + (on('calendario') ? '<div id="tk-cal"></div>' : '') + '</section>';
    root.innerHTML = h;

    root.querySelectorAll('.tk-tab').forEach(function (b) {
      b.onclick = function () {
        tab = b.dataset.tab;
        root.querySelectorAll('.tk-tab').forEach(function (x) { var on = x === b; x.classList.toggle('on', on); x.setAttribute('aria-selected', on); });
        root.querySelectorAll('.tk-panel').forEach(function (p) { p.hidden = p.dataset.panel !== tab; });
        medir();
        if (tab === 'calendario') { calendario(); comidas(); }
      };
    });
    medir();
    if (tab === 'calendario') { calendario(); comidas(); }
    entradas();

    root.querySelectorAll('[data-r]').forEach(function (b) { b.onclick = function () { recargar(+b.dataset.r); }; });
    root.querySelector('#tk-libre-b').onclick = function () { var v = +root.querySelector('#tk-libre').value; if (v) recargar(v); };
    root.querySelector('#tk-qr-b').onclick = function () {
      if (!confirm('El código anterior dejará de funcionar. ¿Continuar?')) return;
      api('/socio/qr/regenerar', 'POST').then(function (r) { TKS.qr = r.qr; root.querySelector('.tk-qr-big').textContent = r.qr; root.querySelector('.tk-qr-img').innerHTML = qrSvg(r.qr); root.querySelector('.tk-qr-dl-p').innerHTML = qrDescarga(r.qr, 'mi-qr-de-pago'); root.querySelector('.tk-wal-p').innerHTML = walletHtml(r.qr); });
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

  /* Calendario de eventos (se gestiona en Monedero → Calendario). */
  var MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
  var hoyD = new Date(), calY = hoyD.getFullYear(), calM = hoyD.getMonth() + 1;
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function iso(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
  function fechaTxt(e, largo) {
    if (!e.fecha) return e.comprado ? 'Comprada el ' + e.comprado : '';
    var o = largo ? { weekday: 'long', day: 'numeric', month: 'long' } : { day: 'numeric', month: 'short' };
    var t = new Date(e.fecha + 'T12:00:00').toLocaleDateString('es-ES', o);
    if (e.fecha_fin) t += ' – ' + new Date(e.fecha_fin + 'T12:00:00').toLocaleDateString('es-ES', o);
    return t.charAt(0).toUpperCase() + t.slice(1);
  }
  // Para el socio solo hay dos categorías: «Apuntarse» (de pago o gratis) e «Informativo».
  function apuntarse(e) { return e.tipo === 'pago' || e.tipo === 'inscripcion' || e.tipo === 'comida'; }
  function dePago(e) { return e.tipo === 'pago' || e.tipo === 'comida'; }
  function clase(e) { return e.tipo === 'comida' ? 'comida' : apuntarse(e) ? 'apuntarse' : 'informativo'; }
  function tipoTxt(e) { return e.tipo === 'comida' ? 'Comida' : apuntarse(e) ? 'Apuntarse' : 'Informativo'; }
  function precioTxt(e) { return dePago(e) ? (e.tipo === 'comida' ? 'Precio: ' : 'De pago: ') + fmt(e.precio) + ' €' : 'Gratis'; }

  /* Ticket con QR: se enseña en la entrada del evento o al recoger la comida. */
  /* Varios QR del mismo producto: se pasan deslizando en horizontal. */
  function ticketHtml(e) {
    var n = e.tickets.length, h = '<p class="tk-ticket-ayuda">' + (e.tipo === 'comida' ? (n > 1 ? 'Enseña un QR por cada comida. Desliza para ver los demás.' : 'Enséñalo para recoger la comida.') : 'Enséñalo en la entrada.') + '</p><div class="tk-slide">';
    e.tickets.forEach(function (t, i) {
      h += '<div class="tk-ticket-qr">' + (n > 1 ? '<p class="tk-ticket-n">' + (i + 1) + ' de ' + n + '</p>' : '') +
        (t.validado ? '<p class="tk-ev-tipo">Usado el ' + esc(t.validado) + '</p>' : '') +
        '<div class="tk-qr-img' + (t.validado ? ' usado' : '') + '">' + qrSvg(t.codigo) + '</div>' +
        (t.validado ? '' : qrDescarga(t.codigo, (e.titulo || 'ticket').replace(/[^a-z0-9áéíóúñ]+/gi, '-') + (n > 1 ? '-' + (i + 1) : '')) + walletHtml(t.codigo)) + '</div>';
    });
    h += '</div>';
    if (n > 1) h += navSlides(n);
    return h;
  }
  function comprarHtml(e, otra) {
    if (e.max === 0) return '<p class="tk-ev-tipo">Ya tienes el máximo de esta comida.</p>';
    return '<div class="tk-cant"><span>' + (otra ? 'Comprar más:' : 'Cantidad:') + '</span><button type="button" data-cant="-1" aria-label="Una menos">−</button><strong id="tk-cant-n">1</strong><button type="button" data-cant="1" aria-label="Una más">+</button></div>' +
      '<button type="button" class="tk-ev-b" data-ap>Comprar por ' + fmt(e.precio) + ' €</button>';
  }

  /* Ventana con el detalle del evento, la inscripción y el QR para pagar en la barra. */
  function popup(e) {
    cerrarPopup();
    var acc = '';
    if (apuntarse(e)) {
      if (e.inscrito) acc = '<p class="tk-ev-ok"><span class="tk-tick">✓</span> ' + (e.tipo === 'comida' ? (e.tickets.length > 1 ? e.tickets.length + ' comidas compradas' : 'Comida comprada') : 'Estás apuntado') + '</p>' +
        (e.tickets.length ? ticketHtml(e) : '') +
        (e.tipo === 'comida' && !e.pasado && !e.soloTicket ? comprarHtml(e, true) : '') +
        (e.tipo === 'inscripcion' && !e.pasado && !e.tickets.some(function (t) { return t.validado; }) ? '<button type="button" class="tk-ev-b sec" data-des>Desapuntarme</button>' : '');
      else if (e.pasado) acc = '<p class="tk-ev-tipo">' + (e.tipo === 'comida' ? 'Esta comida ya ha pasado.' : 'Este evento ya ha pasado.') + '</p>';
      else if (e.tipo === 'comida') acc = comprarHtml(e, false);
      else if (e.tipo === 'pago') acc = '<button type="button" class="tk-ev-b" data-ap>Apuntarme y pagar ' + fmt(e.precio) + ' €</button>';
      else acc = '<button type="button" class="tk-ev-b" data-ap>Apuntarme</button>';
    }
    var w = document.createElement('div');
    w.className = 'tk tk-modal';
    w.innerHTML = '<div class="tk-pop tk-ev-' + clase(e) + '" role="dialog" aria-modal="true" aria-label="' + esc(e.titulo) + '">' +
      '<button type="button" class="tk-pop-x" aria-label="Cerrar">×</button>' +
      '<div class="tk-ev-tipo">' + esc(tipoTxt(e)) + '</div><h3>' + esc(e.titulo) + '</h3>' +
      '<p class="tk-pop-f">' + esc(fechaTxt(e, true)) + (e.hora ? ' · ' + esc(e.hora) : '') + '</p>' +
      (e.lugar ? '<p class="tk-ev-l">📍 ' + esc(e.lugar) + '</p>' : '') +
      (e.descripcion ? '<p class="tk-ev-d">' + esc(e.descripcion) + '</p>' : '') +
      (apuntarse(e) && e.precio != null ? '<p class="tk-pop-precio">' + esc(precioTxt(e)) + '</p>' : '') +
      '<div class="tk-pop-msg"></div><div class="tk-pop-acc">' + acc + '</div></div>';
    document.body.appendChild(w);
    var msgBox = w.querySelector('.tk-pop-msg');
    w.onclick = function (ev) { if (ev.target === w) cerrarPopup(); };
    w.querySelector('.tk-pop-x').onclick = cerrarPopup;
    w.querySelector('.tk-pop-x').focus();
    var ap = w.querySelector('[data-ap]'), cant = 1;
    w.querySelectorAll('[data-cant]').forEach(function (b) {
      b.onclick = function () {
        cant = Math.max(1, Math.min(e.max || 20, cant + +b.dataset.cant));
        w.querySelector('#tk-cant-n').textContent = cant;
        ap.textContent = 'Comprar por ' + fmt(e.precio * cant) + ' €';
      };
    });
    slider(w);
    var claveCompra = clave(); // la misma en reintentos: no se cobra dos veces
    if (ap) ap.onclick = function () {
      var importe = e.precio * (e.tipo === 'comida' ? cant : 1);
      if (dePago(e) && !confirm('Se descontarán ' + fmt(importe) + ' € de tu saldo' + (cant > 1 ? ' por ' + cant + ' comidas' : '') + '. ¿Continuar?')) return;
      ap.disabled = true;
      api('/socio/eventos/' + e.id + '/apuntarse', 'POST', { cantidad: cant, clave: claveCompra }).then(function (r) {
        e.inscrito = true; if (e.max != null) e.max = Math.max(0, e.max - cant);
        e.tickets = (e.tickets || []).concat((r.tickets || []).map(function (c) { return { codigo: c, validado: null }; }));
        if (dePago(e)) load(); else calendario();
        popup(e); // se queda abierta con el QR del ticket
      }).catch(function (er) { msgBox.innerHTML = '<div class="tk-msg err">' + esc(er.message || 'No se pudo completar.') + '</div>'; ap.disabled = false; });
    };
    var des = w.querySelector('[data-des]');
    if (des) des.onclick = function () {
      des.disabled = true;
      api('/socio/eventos/' + e.id + '/apuntarse', 'DELETE').then(function () { cerrarPopup(); calendario(); })
        .catch(function (er) { msgBox.innerHTML = '<div class="tk-msg err">' + esc(er.message || 'Error') + '</div>'; des.disabled = false; });
    };
  }
  function cerrarPopup() { var m = document.querySelector('.tk-modal'); if (m) m.remove(); }
  document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') cerrarPopup(); });

  var listaAbierta = false, filtro = null;
  // Cada evento tiene un color: verde si ya está apuntado, dorado si hay que apuntarse, azul si es informativo.
  function grupo(e) { return e.inscrito ? 'apuntado' : clase(e); }
  function calendario() {
    var box = root.querySelector('#tk-cal'); if (!box) return;
    api('/socio/eventos?mes=' + calY + '-' + pad(calM)).then(function (r) {
      var porDia = {}, porId = {}, vis = r.eventos.filter(function (e) { return !filtro || grupo(e) === filtro; });
      r.eventos.forEach(function (e) {
        porId[e.id] = e;
        if (filtro && grupo(e) !== filtro) return;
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
          h += '<td class="' + (d.getMonth() !== calM - 1 ? 'fuera' : '') + (f === hoy ? ' hoy' : '') + '"><span class="tk-cal-n">' + d.getDate() + '</span>';
          evs.forEach(function (e) {
            h += '<button type="button" class="tk-cal-ev tk-cal-' + clase(e) + (e.inscrito ? ' tk-cal-ok' : '') + '" data-ev="' + e.id + '" title="' + esc((e.inscrito ? 'Apuntado: ' : '') + e.titulo) + '">' + (e.inscrito ? '<span class="tk-tick">✓</span> ' : '') + esc(e.titulo) + '</button>';
          });
          h += '</td>';
        }
        h += '</tr>';
      }
      h += '</tbody></table>';
      h += '<div class="tk-cal-ley">' + [['apuntarse', 'Necesario apuntarse'], ['comida', 'Comidas'], ['informativo', 'Informativo'], ['apuntado', 'Apuntado']].map(function (g) {
        return '<button type="button" class="tk-ley-b' + (filtro === g[0] ? ' on' : '') + (filtro && filtro !== g[0] ? ' off' : '') + '" data-filtro="' + g[0] + '" aria-pressed="' + (filtro === g[0]) + '"><span class="' + g[0] + '"></span>' + g[1] + '</button>';
      }).join('') + (filtro ? '<button type="button" class="tk-ley-todos" data-filtro="">Ver todos</button>' : '') + '</div>';
      // Lista del mes (útil en el móvil, donde las casillas son pequeñas).
      h += '<button type="button" class="tk-cal-t' + (listaAbierta ? ' abierta' : '') + '" aria-expanded="' + listaAbierta + '"><span>Eventos de ' + MESES[calM - 1].toLowerCase() + ' (' + vis.length + ')</span><span class="tk-cat-f" aria-hidden="true">▾</span></button><div class="tk-cal-lista"' + (listaAbierta ? '' : ' hidden') + '>';
      if (!vis.length) h += '<p class="tk-cal-vacio">' + (filtro ? 'No hay eventos de este tipo este mes.' : 'No hay eventos este mes.') + '</p>';
 r.eventos.forEach(function (e) {
        if (filtro && grupo(e) !== filtro) return;
        h += '<button type="button" class="tk-ev tk-ev-' + clase(e) + (e.inscrito ? ' tk-ev-inscrito' : '') + '" data-ev="' + e.id + '"><span class="tk-ev-f">' + esc(fechaTxt(e)) + (e.hora ? ', ' + esc(e.hora) : '') + '</span><span class="tk-ev-c"><strong>' + esc(e.titulo) + '</strong>' +
          '<span class="tk-ev-tipo">' + (e.inscrito ? '<span class="tk-tick">✓</span> Apuntado' : esc(tipoTxt(e))) + '</span>' + (e.lugar ? '<span class="tk-ev-l">' + esc(e.lugar) + '</span>' : '') + '</span></button>';
      });
      h += '</div>';
      box.innerHTML = h;
      var bt = box.querySelector('.tk-cal-t');
      bt.onclick = function () {
        listaAbierta = !listaAbierta;
        box.querySelector('.tk-cal-lista').hidden = !listaAbierta;
        bt.classList.toggle('abierta', listaAbierta); bt.setAttribute('aria-expanded', listaAbierta);
      };
      box.querySelectorAll('[data-cm]').forEach(function (b) {
        b.onclick = function () { calM += +b.dataset.cm; if (calM < 1) { calM = 12; calY--; } if (calM > 12) { calM = 1; calY++; } calendario(); };
      });
      // En el móvil los eventos son puntos: se toca el día entero.
      box.querySelectorAll('.tk-cal td').forEach(function (td) {
        var evs = td.querySelectorAll('[data-ev]'); if (!evs.length) return;
        td.classList.add('tk-cal-con');
        td.onclick = function (ev) {
          if (window.innerWidth > 600 && ev.target.closest('[data-ev]')) return;
          ev.stopPropagation();
          if (evs.length === 1) return popup(porId[evs[0].dataset.ev]);
          var w = document.createElement('div'); w.className = 'tk tk-modal';
          w.innerHTML = '<div class="tk-pop" role="dialog" aria-modal="true"><button type="button" class="tk-pop-x" aria-label="Cerrar">×</button><h3>' + esc(td.querySelector('.tk-cal-n').textContent) + ' de ' + MESES[calM - 1].toLowerCase() + '</h3>' +
            Array.prototype.map.call(evs, function (b) { var e = porId[b.dataset.ev]; return '<button type="button" class="tk-ev tk-ev-' + clase(e) + (e.inscrito ? ' tk-ev-ok' : '') + '" data-dia="' + e.id + '"><span class="tk-ev-c"><strong>' + (e.inscrito ? '<span class="tk-tick">✓</span> ' : '') + esc(e.titulo) + '</strong>' + (e.hora ? '<span class="tk-ev-tipo">' + esc(e.hora) + '</span>' : '') + '</span></button>'; }).join('') + '</div>';
          cerrarPopup(); document.body.appendChild(w);
          w.onclick = function (x) { if (x.target === w) cerrarPopup(); };
          w.querySelector('.tk-pop-x').onclick = cerrarPopup;
          w.querySelectorAll('[data-dia]').forEach(function (b) { b.onclick = function () { popup(porId[b.dataset.dia]); }; });
        };
      });
      var tabla = box.querySelector('.tk-cal');
      if (tabla) swipe(tabla, function (d) { calM += d; if (calM < 1) { calM = 12; calY--; } if (calM > 12) { calM = 1; calY++; } calendario(); });
      box.querySelectorAll('[data-filtro]').forEach(function (b) {
        b.onclick = function () { filtro = b.dataset.filtro && filtro !== b.dataset.filtro ? b.dataset.filtro : null; calendario(); };
      });
      box.querySelectorAll('[data-ev]').forEach(function (b) { b.onclick = function () { popup(porId[b.dataset.ev]); }; });
    }).catch(function () { box.innerHTML = '<div class="tk-msg err">No se pudo cargar el calendario.</div>'; });
  }

  /* Comidas a la venta en la app (no son eventos del calendario): un QR por unidad. */
  var comCant = {};
  function comidas() {
    var box = root.querySelector('#tk-com'); if (!box) return;
    api('/socio/comidas').then(function (r) {
      if (!r.comidas.length) { box.innerHTML = on('calendario') ? '' : '<p class="tk-cal-vacio">Ahora mismo no hay comidas a la venta.</p>'; return; }
      var h = '<h3 class="tk-com-t">Comidas</h3><div class="tk-com tk-slide">';
      r.comidas.forEach(function (c) {
        var n = Math.min(comCant[c.id] || 1, Math.max(c.max, 1));
        h += '<div class="tk-com-i" data-c="' + c.id + '"><div class="tk-com-cab"><strong>' + esc(c.nombre) + '</strong><span>' + fmt(c.precio) + ' €</span></div>' +
          (c.tengo ? '<p class="tk-com-ok"><span class="tk-tick">✓</span> Tienes ' + c.tengo + ' QR sin usar · <button type="button" class="tk-link" data-verqr="' + c.id + '">Ver</button></p>' : '') +
          (c.max > 0 ? '<div class="tk-cant"><button type="button" data-cc="-1" aria-label="Una menos">−</button><strong>' + n + '</strong><button type="button" data-cc="1" aria-label="Una más">+</button></div>' +
            '<button type="button" class="tk-ev-b" data-comprar>Comprar por ' + fmt(c.precio * n) + ' €</button>'
            : '<p class="tk-ev-tipo">Ya tienes el máximo de esta comida.</p>') +
          '<div class="tk-pop-msg"></div></div>';
      });
      box.innerHTML = h + '</div>' + (r.comidas.length > 1 ? '<div class="tk-solo-movil">' + navSlides(r.comidas.length) + '</div>' : '');
      slider(box);
      r.comidas.forEach(function (c) {
        var el = box.querySelector('[data-c="' + c.id + '"]'), clv = clave();
        el.querySelectorAll('[data-cc]').forEach(function (b) {
          b.onclick = function () {
            comCant[c.id] = Math.max(1, Math.min(c.max, (comCant[c.id] || 1) + +b.dataset.cc));
            el.querySelector('.tk-cant strong').textContent = comCant[c.id];
            el.querySelector('[data-comprar]').textContent = 'Comprar por ' + fmt(c.precio * comCant[c.id]) + ' €';
          };
        });
        var vq = el.querySelector('[data-verqr]');
        if (vq) vq.onclick = function () { verQr(c); };
        var bt = el.querySelector('[data-comprar]');
        if (bt) bt.onclick = function () {
          var n = comCant[c.id] || 1;
          if (!confirm('Se descontarán ' + fmt(c.precio * n) + ' € de tu saldo por ' + n + '× ' + c.nombre + '. ¿Continuar?')) return;
          bt.disabled = true;
          api('/socio/comidas/' + c.id + '/comprar', 'POST', { cantidad: n, clave: clv }).then(function (res) {
            comCant[c.id] = 1;
            popup({ tipo: 'comida', titulo: c.nombre, inscrito: true, soloTicket: true, precio: null,
              tickets: (res.tickets || []).map(function (k) { return { codigo: k, validado: null }; }) });
            load();
          }).catch(function (er) { el.querySelector('.tk-pop-msg').innerHTML = '<div class="tk-msg err">' + esc(er.message || 'No se pudo comprar.') + '</div>'; bt.disabled = false; });
        };
      });
    }).catch(function () { box.innerHTML = ''; });
  }
  // Abre los QR sin usar de una comida comprada en la app.
  function verQr(c) {
    api('/socio/entradas').then(function (r) {
      var t = r.entradas.filter(function (x) { return !+x.id && (+x.producto_id === +c.id || x.titulo === c.nombre) && !x.validado; });
      if (t.length) popup({ tipo: 'comida', titulo: c.nombre, inscrito: true, soloTicket: true, tickets: t.map(function (x) { return { codigo: x.codigo, validado: null }; }) });
    });
  }

  /* Mis entradas y comidas: cada una abre su ticket con QR. */
  function entradas() {
    var box = root.querySelector('#tk-entr'); if (!box) return;
    api('/socio/entradas').then(function (r) {
      if (!r.entradas.length) { box.innerHTML = '<p class="tk-cal-vacio">Aquí aparecerán los QR de los eventos a los que te apuntes y de las comidas que compres.</p>'; return; }
      // Un solo elemento por comida o evento, con todos sus QR dentro.
      var grupos = [], idx = {};
      r.entradas.forEach(function (t) {
        var k = +t.id ? 'e' + t.id : 'p' + (+t.producto_id || t.titulo);
        if (!(k in idx)) { idx[k] = grupos.length; grupos.push(Object.assign({}, t, { inscrito: true, soloTicket: true, tickets: [] })); }
        grupos[idx[k]].tickets.push({ codigo: t.codigo, validado: t.validado });
      });
      grupos.forEach(function (g) { g.tickets.sort(function (x, y) { return !!x.validado - !!y.validado; }); }); // sin usar, primero
      var h = '';
      grupos.forEach(function (g, i) {
        var libres = g.tickets.filter(function (t) { return !t.validado; }).length, n = g.tickets.length;
        h += '<button type="button" class="tk-ev tk-ev-' + (g.tipo === 'comida' ? 'comida' : 'apuntarse') + (libres ? '' : ' tk-ev-usado') + '" data-t="' + i + '"><span class="tk-ev-f">' + esc(fechaTxt(g)) + (g.hora ? ', ' + esc(g.hora) : '') +
          '</span><span class="tk-ev-c"><strong>' + (n > 1 ? n + '× ' : '') + esc(g.titulo) + '</strong><span class="tk-ev-tipo">' +
          (!libres ? (n > 1 ? 'Usados' : 'Usado') : n > 1 ? 'Ver ' + libres + ' QR' + (libres < n ? ' · ' + (n - libres) + ' usado' + (n - libres > 1 ? 's' : '') : '') : 'Ver QR') + '</span></span></button>';
      });
      box.innerHTML = h;
      box.querySelectorAll('[data-t]').forEach(function (b) { b.onclick = function () { popup(grupos[b.dataset.t]); }; });
    }).catch(function () { box.innerHTML = ''; });
  }

  function load() { api('/socio/saldo').then(render).catch(function () { root.innerHTML = '<div class="tk-msg err">No se pudo cargar el saldo.</div>'; }); }
  load();
})();
