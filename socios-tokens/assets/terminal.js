/*
 * Terminal de cobro web. Funciona en cualquier navegador; en Chrome para Android
 * con NFC (como la tablet) puede leer la tarjeta con Web NFC y el QR con la cámara.
 * Sin esos lectores, el código de la tarjeta o del QR se escribe o se pega.
 */
(function () {
  var root = document.getElementById('tk-terminal');
  if (!root || !window.TKT) return;
  var fmt = function (c) { return (c / 100).toLocaleString('es-ES', { minimumFractionDigits: c % 100 ? 2 : 0, maximumFractionDigits: 2 }); };
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
  var productos = [], carrito = {}, operador = '', inicioTurno = new Date().toISOString(), clave = null, ocupado = false,
    socio = null, aviso = '', pagado = null, ultimaPagina = ''; // socio identificado: { codigo, socio, numero, saldo, perfil }

  function api(path, method, body) {
    return fetch(TKT.api + path, {
      method: method || 'GET', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': TKT.nonce },
      body: body ? JSON.stringify(body) : undefined
    }).then(function (r) { return r.json().then(function (j) { if (!r.ok) throw j; return j; }); });
  }
  function nuevaClave() { return (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random()).replace(/[^a-z0-9-]/gi, ''); }
  function permitido(p) { return !socio || !p.publico || p.publico === 'ambos' || p.publico === socio.perfil; }
  function carta() { return productos.filter(permitido); }
  function total() { return carta().reduce(function (s, p) { return s + (carrito[p.id] || 0) * p.precio; }, 0); }

  var abiertas = {}; // categorías desplegadas: se mantienen al añadir productos

  function pintar() {
    var h = '<div class="tk-opbar"><div>Operador: <strong>' + esc(operador) + '</strong></div><button id="tk-turno" title="Resumen de lo cobrado por este operador desde que abrió la página">Cierre de turno</button></div>';
    h += pagado ? pantallaPagado() : socio ? pantallaCarta() : pantallaSocio();
    root.innerHTML = h;
    var pagina = pagado ? 'ok' : socio ? 'carta' : 'socio';
    if (pagina !== ultimaPagina) { window.scrollTo(0, 0); ultimaPagina = pagina; } // cada paso empieza arriba
    root.querySelector('#tk-turno').onclick = turno;
    if (pagado) {
      root.querySelector('#tk-nuevo').onclick = function () { pagado = null; aviso = ''; pintar(); };
      return;
    }
    if (!socio) {
      var cod = root.querySelector('#tk-cod');
      root.querySelector('#tk-ident').onclick = function () { consultar(cod.value); };
      cod.onkeydown = function (e) { if (e.key === 'Enter') consultar(this.value); };
      var nfc = root.querySelector('#tk-nfc'); if (nfc) nfc.onclick = leerNFC;
      var cam = root.querySelector('#tk-cam'); if (cam) cam.onclick = escanear;
      cod.focus();
      return;
    }
    root.querySelectorAll('.tk-cat').forEach(function (b) {
      b.onclick = function () {
        var c = b.dataset.cat, g = b.nextElementSibling;
        abiertas[c] = !abiertas[c];
        g.hidden = !abiertas[c];
        b.classList.toggle('abierta', abiertas[c]);
        b.setAttribute('aria-expanded', abiertas[c]);
      };
    });
    root.querySelectorAll('[data-p]').forEach(function (b) { b.onclick = function () { carrito[b.dataset.p] = (carrito[b.dataset.p] || 0) + 1; clave = null; aviso = ''; pintar(); }; });
    root.querySelectorAll('[data-m]').forEach(function (b) { b.onclick = function () { carrito[b.dataset.m]--; clave = null; pintar(); }; });
    root.querySelectorAll('[data-q]').forEach(function (b) { b.onclick = function () { delete carrito[b.dataset.q]; clave = null; pintar(); }; });
    var limpiar = root.querySelector('#tk-limpiar');
    if (limpiar) limpiar.onclick = function () { carrito = {}; clave = null; pintar(); };
    root.querySelector('#tk-otro').onclick = function () { socio = null; carrito = {}; clave = null; aviso = ''; pintar(); };
    root.querySelector('#tk-cobrar').onclick = cobrar;
  }

  /* Paso 1: identificar al socio con la pulsera, la tarjeta o el QR. */
  function pantallaSocio() {
    var h = '<div class="tk-ident"><h3>Escanea la pulsera o el QR del socio</h3><p class="tk-ident-sub">También valida los tickets de eventos y comidas.</p>' +
      '<div class="tk-row"><input id="tk-cod" placeholder="Código de pulsera o QR" style="flex:1" autocomplete="off"></div>' +
      '<div class="tk-row" style="margin-top:.5em">';
    if ('NDEFReader' in window) h += '<button id="tk-nfc">Leer pulsera (NFC)</button>';
    if ('BarcodeDetector' in window && navigator.mediaDevices) h += '<button id="tk-cam">Escanear QR</button>';
    h += '<button class="tk-pri" id="tk-ident">Continuar</button></div><video id="tk-video" hidden playsinline></video>' +
      '<div id="tk-res">' + aviso + '</div></div>';
    return h;
  }

  /* Paso 2: carta del perfil del socio, pedido y cobro. */
  function pantallaCarta() {
    var lista = carta(), t = total(), falta = t - socio.saldo;
    var h = '<div class="tk-socio-sel"><div><div class="tk-socio-nom">' + esc(socio.socio) + '</div>' +
      (socio.numero ? '<span class="tk-socio-num">Socio nº ' + esc(socio.numero) + '</span>' : '') +
      '<span class="tk-perfil tk-perfil-' + socio.perfil + '">' + (socio.perfil === 'infantil' ? 'Infantil' : 'Adulto') + '</span>' +
      '<div class="tk-socio-saldo">Saldo: <strong>' + fmt(socio.saldo) + ' €</strong></div></div><button id="tk-otro">Cambiar socio</button></div>';
    h += '<div class="tk-carta">';
    var grupos = {}, orden = (TKT.categorias || []).slice();
    lista.forEach(function (p) {
      var c = p.categoria || 'Otros';
      if (!grupos[c]) { grupos[c] = []; if (orden.indexOf(c) < 0) orden.push(c); }
      grupos[c].push(p);
    });
    orden.forEach(function (c) {
      if (!grupos[c]) return;
      var abierta = !!abiertas[c];
      h += '<button type="button" class="tk-cat' + (abierta ? ' abierta' : '') + '" data-cat="' + esc(c) + '" aria-expanded="' + abierta + '">' +
        '<span class="tk-cat-t">' + esc(c).replace(/\//g, '/<wbr>') + '</span><span class="tk-cat-f" aria-hidden="true">▾</span></button>' +
        '<div class="tk-grid"' + (abierta ? '' : ' hidden') + '>';
      grupos[c].forEach(function (p) {
        var q = socio.restantes[p.id], tope = q != null && (carrito[p.id] || 0) >= q;
        h += '<button data-p="' + p.id + '"' + (tope ? ' disabled' : '') + '><strong>' + esc(p.nombre) + '</strong><small>' + fmt(p.precio) + ' €' + '</small>' +
          (carrito[p.id] ? '<small>× ' + carrito[p.id] + '</small>' : '') +
          (q != null ? '<small class="tk-quedan">' + (q ? 'Máx. ' + q : 'Máximo alcanzado') + '</small>' : '') + '</button>';
      });
      h += '</div>';
    });
    if (!lista.length) h += '<p>No hay productos para socios ' + (socio.perfil === 'infantil' ? 'infantiles' : 'adultos') + '.<br>Añádelos en:<br>Productos → Carta</p>';
    h += '</div><div class="tk-cobro">';
    if (t) {
      h += '<h3 class="tk-pedido-t">Pedido</h3><table class="tk-pedido">';
      lista.forEach(function (p) {
        var n = carrito[p.id];
        if (n) h += '<tr><td>' + n + '× ' + esc(p.nombre) + '</td><td>' + fmt(n * p.precio) + '</td><td class="tk-ops">' +
          (n > 1 ? '<button class="tk-menos" data-m="' + p.id + '" aria-label="Quitar uno">−</button>' : '') +
          '<button class="tk-x" data-q="' + p.id + '" aria-label="Quitar ' + esc(p.nombre) + '">×</button></td></tr>';
      });
      h += '</table>';
      h += '<div class="tk-totalrow"><div class="tk-total">' + fmt(t) + ' €</div><button id="tk-limpiar">Vaciar</button></div>';
    } else {
      h += '<p class="tk-pedido-vacio">Añade productos de la carta.</p>';
    }
    if (falta > 0) {
      h += '<div class="tk-msg err"><strong>Saldo insuficiente</strong><br>Saldo: ' + fmt(socio.saldo) + ' €<br>A cobrar: ' + fmt(t) +
        ' €<br>Faltante: <strong>' + fmt(falta) + ' €</strong></div>';
    }
    h += '<div id="tk-res">' + aviso + '</div>';
    h += '<button class="tk-pri tk-pagar" id="tk-cobrar"' + (t && falta <= 0 ? '' : ' disabled') + '>' + (t ? 'Pagar ' + fmt(t) + ' €' : 'Pagar') + '</button>';
    return h + '</div>';
  }

  /* Página de cobro correcto, con botón grande para el siguiente socio. */
  function pantallaPagado() {
    var r = pagado, h = '<div class="tk-ok-page"><div class="tk-ok-ico" aria-hidden="true">✓</div><h2>Cobro realizado</h2>' +
      '<p class="tk-ok-nom">' + esc(r.socio) + '</p><p class="tk-ok-imp">' + fmt(r.total) + ' €</p><ul class="tk-ok-lin">';
    (r.lineas || []).forEach(function (l) { h += '<li>' + l.cantidad + '× ' + esc(l.nombre) + '<span>' + fmt(l.cantidad * l.precio) + ' €</span></li>'; });
    return h + '</ul><p class="tk-ok-saldo">Saldo restante: <strong>' + fmt(r.saldo) + ' €</strong></p>' +
      '<button class="tk-pri tk-nuevo" id="tk-nuevo">Escanear nuevo socio</button></div>';
  }

  function resultado(html) { var r = root.querySelector('#tk-res'); if (r) r.innerHTML = html; }

  function consultar(codigo) {
    codigo = (codigo || '').trim();
    if (!codigo || ocupado) return;
    if (/^TKE[0-9A-F]{24}$/i.test(codigo)) return validarEntrada(codigo);
    resultado('<div class="tk-msg">Buscando socio…</div>');
    api('/terminal/consultar', 'POST', { codigo: codigo }).then(function (s) {
      socio = { codigo: codigo, socio: s.socio, numero: s.numero, saldo: s.saldo, perfil: s.perfil || 'adulto', restantes: s.restantes || {} };
      carrito = {}; clave = null; aviso = ''; pintar();
    }).catch(function (e) { resultado('<div class="tk-msg err">' + esc(e.message || 'Error') + '</div>'); });
  }

  /* Ticket de un evento o de una comida: cada QR vale una sola vez. */
  function validarEntrada(codigo) {
    resultado('<div class="tk-msg">Comprobando ticket…</div>');
    api('/terminal/entrada', 'POST', { codigo: codigo }).then(function (r) {
      var que = r.tipo === 'comida' ? 'Comida' : 'Entrada';
      aviso = r.valido
        ? '<div class="tk-ticket ok"><strong>' + que + ' válida</strong><span>' + esc(r.evento) + '</span><span>' + esc(r.socio) + (r.perfil === 'infantil' ? ' · Infantil' : '') + '</span></div>'
        : '<div class="tk-ticket err"><strong>' + que + ' no válida</strong><span>' + esc(r.motivo) + '</span><span>' + esc(r.evento) + ' · ' + esc(r.socio) + '</span></div>';
      socio = null; pintar();
    }).catch(function (e) { aviso = '<div class="tk-ticket err"><strong>Ticket no válido</strong><span>' + esc(e.message || 'Error') + '</span></div>'; socio = null; pintar(); });
  }

  /* Cobro. La misma clave se reutiliza en reintentos para no cobrar dos veces. */
  function cobrar() {
    if (ocupado || !socio || !total()) return; ocupado = true;
    clave = clave || nuevaClave();
    var items = carta().filter(function (p) { return carrito[p.id]; }).map(function (p) { return { id: p.id, cantidad: carrito[p.id] }; });
    var b = root.querySelector('#tk-cobrar'); b.disabled = true; b.textContent = 'Pagando…';
    api('/terminal/cobrar', 'POST', { codigo: socio.codigo, productos: items, clave: clave }).then(function (r) {
      if (!r || !r.pagado) throw { message: 'El cobro no se ha completado. No se ha descontado nada.' };
      ocupado = false; carrito = {}; clave = null; socio = null; aviso = '';
      pagado = r; pintar();
    }).catch(function (e) {
      ocupado = false;
      aviso = '<div class="tk-msg err">' + esc(e.message || 'Error de conexión. Pulsa de nuevo: no se cobrará dos veces.') + '</div>';
      pintar();
    });
  }

  function leerNFC() {
    try {
      var r = new NDEFReader(), ctrl = new AbortController();
      resultado('<div class="tk-msg">Acerca la pulsera…</div>');
      r.scan({ signal: ctrl.signal }).then(function () {
        r.onreading = function (ev) { ctrl.abort(); consultar((ev.serialNumber || '').replace(/:/g, '')); };
      }).catch(function (e) { resultado('<div class="tk-msg err">NFC: ' + esc(e.message) + '</div>'); });
    } catch (e) { resultado('<div class="tk-msg err">NFC no disponible.</div>'); }
  }

  function escanear() {
    var v = root.querySelector('#tk-video'), det = new BarcodeDetector({ formats: ['qr_code'] }), stream;
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (s) {
      stream = s; v.srcObject = s; v.hidden = false; v.play();
      var paso = function () {
        det.detect(v).then(function (c) {
          if (c.length) { stream.getTracks().forEach(function (t) { t.stop(); }); v.hidden = true; consultar(c[0].rawValue); }
          else if (!v.hidden) requestAnimationFrame(paso);
        }).catch(function () { requestAnimationFrame(paso); });
      };
      paso();
    }).catch(function (e) { resultado('<div class="tk-msg err">Cámara: ' + esc(e.message) + '</div>'); });
  }

  function turno() {
    api('/terminal/turno?desde=' + encodeURIComponent(inicioTurno)).then(function (t) {
      var h = '<div class="tk-msg ok"><strong>Cierre de turno</strong><br>' + t.operaciones + ' operaciones · ' + fmt(t.total) + ' €<br>';
      t.productos.forEach(function (p) { h += p.cantidad + '× ' + esc(p.nombre) + ' = ' + fmt(p.importe) + '<br>'; });
      resultado(h + '</div>');
    });
  }

  api('/terminal/catalogo').then(function (c) { productos = c.productos; operador = c.operador; pintar(); })
    .catch(function () { root.innerHTML = '<div class="tk-msg err">No se pudo cargar la carta.</div>'; });
})();
