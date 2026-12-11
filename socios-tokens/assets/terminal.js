/*
 * Terminal de cobro web. Funciona en cualquier navegador; en Chrome para Android
 * con NFC (como la tablet) puede leer la tarjeta con Web NFC y el QR con la cámara.
 * Sin esos lectores, el código de la tarjeta o del QR se escribe o se pega.
 */
(function () {
  var root = document.getElementById('tk-terminal');
  if (!root || !window.TKT) return;
  var fmt = function (c) { return (c / 100).toLocaleString('es-ES', { minimumFractionDigits: c % 100 ? 1 : 0, maximumFractionDigits: 1 }); };
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
  var productos = [], carrito = {}, operador = '', inicioTurno = new Date().toISOString(), clave = null, ocupado = false,
    codigoSocio = '', consultado = false; // se conservan al cambiar el pedido

  function api(path, method, body) {
    return fetch(TKT.api + path, {
      method: method || 'GET', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': TKT.nonce },
      body: body ? JSON.stringify(body) : undefined
    }).then(function (r) { return r.json().then(function (j) { if (!r.ok) throw j; return j; }); });
  }
  function nuevaClave() { return (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random()).replace(/[^a-z0-9-]/gi, ''); }
  function total() { return productos.reduce(function (s, p) { return s + (carrito[p.id] || 0) * p.precio; }, 0); }

  var abiertas = {}; // categorías desplegadas: se mantienen al añadir productos

  function pintar() {
    var h = '<div class="tk-opbar"><div>Operador: <strong>' + esc(operador) + '</strong></div><button id="tk-turno" title="Resumen de lo cobrado por este operador desde que abrió la página">Cierre de turno</button></div>';
    h += '<div class="tk-term"><div class="tk-carta">';
    // Agrupar por categoría, en el orden de Tokens → Ajustes.
    var grupos = {}, orden = (TKT.categorias || []).slice();
    productos.forEach(function (p) {
      var c = p.categoria || 'Otros';
      if (!grupos[c]) { grupos[c] = []; if (orden.indexOf(c) < 0) orden.push(c); }
      grupos[c].push(p);
    });
    orden.forEach(function (c) {
      if (!grupos[c]) return;
      var enPedido = grupos[c].reduce(function (s, p) { return s + (carrito[p.id] || 0); }, 0);
      var abierta = !!abiertas[c];
      h += '<button type="button" class="tk-cat' + (abierta ? ' abierta' : '') + '" data-cat="' + esc(c) + '" aria-expanded="' + abierta + '">' +
        '<span class="tk-cat-t">' + esc(c).replace(/\//g, '/<wbr>') + (enPedido ? ' <em class="tk-cat-n">' + enPedido + '</em>' : '') + '</span><span class="tk-cat-f" aria-hidden="true">▾</span></button>' +
        '<div class="tk-grid"' + (abierta ? '' : ' hidden') + '>';
      grupos[c].forEach(function (p) {
        h += '<button data-p="' + p.id + '"><strong>' + esc(p.nombre) + '</strong><small>' + fmt(p.precio) + (p.precio === 100 ? ' token' : ' tokens') + '</small>' +
          (carrito[p.id] ? '<small>× ' + carrito[p.id] + '</small>' : '') + '</button>';
      });
      h += '</div>';
    });
    if (!productos.length) h += '<p>No hay productos.<br>Añádelos en:<br>Tokens → Productos</p>';
    h += '</div><div class="tk-cobro"><table class="tk-pedido">';
    productos.forEach(function (p) {
      var n = carrito[p.id];
      if (n) h += '<tr><td>' + n + '× ' + esc(p.nombre) + '</td><td>' + fmt(n * p.precio) + '</td><td class="tk-ops">' +
        (n > 1 ? '<button class="tk-menos" data-m="' + p.id + '" aria-label="Quitar uno">−</button>' : '') +
        '<button class="tk-x" data-q="' + p.id + '" aria-label="Quitar ' + esc(p.nombre) + '">×</button></td></tr>';
    });
    h += '</table>';
    h += '<div class="tk-totalrow"><div class="tk-total">' + fmt(total()) + ' tokens</div>' +
      (total() ? '<button id="tk-limpiar">Vaciar</button>' : '') + '</div>';
    h += '<h3>Tarjeta o QR del socio</h3><div class="tk-row"><input id="tk-cod" placeholder="Código de tarjeta o QR" style="flex:1" autocomplete="off" value="' + esc(codigoSocio) + '"></div>';
    h += '<div class="tk-row" style="margin-top:.5em">';
    if ('NDEFReader' in window) h += '<button id="tk-nfc">Leer tarjeta (NFC)</button>';
    if ('BarcodeDetector' in window && navigator.mediaDevices) h += '<button id="tk-cam">Escanear QR</button>';
    h += '</div><video id="tk-video" hidden playsinline></video>';
    h += '<div id="tk-res"></div>';
    h += '<p class="tk-row tk-acciones"><button class="tk-pri" id="tk-cobrar"' + (total() ? '' : ' disabled') + '>Cobrar</button></p>';

    h += '</div></div>';
    root.innerHTML = h;
    root.querySelectorAll(".tk-cat").forEach(function (b) {
      b.onclick = function () {
        var c = b.dataset.cat, g = b.nextElementSibling;
        abiertas[c] = !abiertas[c];
        g.hidden = !abiertas[c];
        b.classList.toggle("abierta", abiertas[c]);
        b.setAttribute("aria-expanded", abiertas[c]);
      };
    });

    root.querySelectorAll('[data-p]').forEach(function (b) { b.onclick = function () { carrito[b.dataset.p] = (carrito[b.dataset.p] || 0) + 1; clave = null; pintar(); }; });
    root.querySelectorAll('[data-m]').forEach(function (b) { b.onclick = function () { carrito[b.dataset.m]--; clave = null; pintar(); }; });
    root.querySelectorAll('[data-q]').forEach(function (b) { b.onclick = function () { delete carrito[b.dataset.q]; clave = null; pintar(); }; });
    var limpiar = root.querySelector('#tk-limpiar');
    if (limpiar) limpiar.onclick = function () { carrito = {}; clave = null; pintar(); };
    root.querySelector('#tk-cobrar').onclick = function () { consultar(root.querySelector('#tk-cod').value); };
    root.querySelector('#tk-cod').onkeydown = function (e) { if (e.key === 'Enter') consultar(this.value); };
    root.querySelector('#tk-cod').oninput = function () {
      codigoSocio = this.value; consultado = false; resultado('');
      var b = root.querySelector('#tk-cobrar'); b.textContent = 'Cobrar'; b.disabled = !total();
      b.onclick = function () { consultar(root.querySelector('#tk-cod').value); };
    };
    root.querySelector('#tk-turno').onclick = turno;
    var nfc = root.querySelector('#tk-nfc'); if (nfc) nfc.onclick = leerNFC;
    var cam = root.querySelector('#tk-cam'); if (cam) cam.onclick = escanear;
    if (consultado && codigoSocio && total()) consultar(codigoSocio);
  }

  function resultado(html) { root.querySelector('#tk-res').innerHTML = html; }

  /* Paso 1: mostrar titular y saldo para que el operador lo compruebe. */
  function consultar(codigo) {
    codigo = (codigo || '').trim();
    if (!codigo || !total() || ocupado) return;
    root.querySelector('#tk-cod').value = codigo;
    codigoSocio = codigo; consultado = true;
    api('/terminal/consultar', 'POST', { codigo: codigo }).then(function (s) {
      var ok = s.saldo >= total();
      var nombre = esc(s.socio) + (s.numero ? ' · nº ' + esc(s.numero) : '');
      if (ok) {
        resultado('<div class="tk-msg ok"><strong>' + nombre + '</strong><br>Saldo: ' + fmt(s.saldo) + ' tokens</div>');
      } else {
        resultado('<div class="tk-msg err"><strong>Saldo insuficiente</strong>' +
          '<br>Socio: ' + nombre +
          '<br>Saldo: ' + fmt(s.saldo) + ' tokens' +
          '<br>A cobrar: ' + fmt(total()) + ' tokens' +
          '<br>Faltante: <strong>' + fmt(total() - s.saldo) + ' tokens</strong></div>');
      }
      // Un solo botón: primero identifica al socio; si hay saldo, el mismo botón confirma el cobro.
      var b = root.querySelector('#tk-cobrar');
      if (b) {
        b.textContent = ok ? 'Confirmar cobro de ' + fmt(total()) + ' tokens' : 'Cobrar';
        b.disabled = !ok;
        b.onclick = ok ? function () { cobrar(codigo); } : function () { consultar(root.querySelector('#tk-cod').value); };
      }
    }).catch(function (e) { resultado('<div class="tk-msg err">' + esc(e.message || 'Error') + '</div>'); });
  }

  /* Paso 2: cobrar. La misma clave se reutiliza en reintentos para no cobrar dos veces. */
  function cobrar(codigo) {
    if (ocupado) return; ocupado = true;
    clave = clave || nuevaClave();
    var items = Object.keys(carrito).map(function (id) { return { id: +id, cantidad: carrito[id] }; });
    resultado('<div class="tk-msg">Cobrando…</div>');
    api('/terminal/cobrar', 'POST', { codigo: codigo, productos: items, clave: clave }).then(function (r) {
      ocupado = false; carrito = {}; clave = null; codigoSocio = ''; consultado = false; pintar();
      resultado('<div class="tk-pagado">Pagado</div><div>' + esc(r.socio) + ' · ' + fmt(r.total) + ' tokens<br>Saldo restante: <strong>' + fmt(r.saldo) + '</strong></div>');
    }).catch(function (e) {
      ocupado = false;
      resultado('<div class="tk-msg err">' + esc(e.message || 'Error de conexión. Pulsa de nuevo: no se cobrará dos veces.') + '</div>' +
        '<button class="tk-pri" id="tk-retry">Reintentar</button>');
      root.querySelector('#tk-retry').onclick = function () { cobrar(codigo); };
    });
  }

  function leerNFC() {
    try {
      var r = new NDEFReader(), ctrl = new AbortController();
      resultado('<div class="tk-msg">Acerca la tarjeta…</div>');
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
      var h = '<div class="tk-msg ok"><strong>Cierre de turno</strong><br>' + t.operaciones + ' operaciones · ' + fmt(t.total) + ' tokens<br>';
      t.productos.forEach(function (p) { h += p.cantidad + '× ' + esc(p.nombre) + ' = ' + fmt(p.importe) + '<br>'; });
      resultado(h + '</div>');
    });
  }

  api('/terminal/catalogo').then(function (c) { productos = c.productos; operador = c.operador; pintar(); })
    .catch(function () { root.innerHTML = '<div class="tk-msg err">No se pudo cargar la carta.</div>'; });
})();
