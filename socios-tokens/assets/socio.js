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

  function clave() { return (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random()).replace(/[^a-z0-9-]/gi, ''); }

  function recargar(tokens) {
    var btns = root.querySelectorAll('button'); btns.forEach(function (b) { b.disabled = true; });
    api('/socio/recargar', 'POST', { tokens: tokens, clave: clave() })
      .then(function (r) { msg = '<div class="tk-msg ok">Recarga de ' + fmt(tokens * 100) + ' tokens completada' + (TKS.simulado ? ' (simulada)' : '') + '.</div>'; load(); })
      .catch(function (e) { msg = '<div class="tk-msg err">' + esc(e.message || 'Error') + '</div>'; load(); });
  }

  function render(d) {
    var h = '';
    if (TKS.simulado) h += '<div class="tk-sim"><strong>Modo de pruebas:</strong> las recargas son simuladas, no se cobra dinero real.</div>';
    h += msg; msg = '';
    h += '<div>Hola, ' + esc(d.socio) + (d.numero ? ' · socio nº ' + esc(d.numero) : '') + '</div>';
    h += '<div class="tk-saldo">' + fmt(d.saldo) + ' <small>tokens</small></div>';
    if (d.saldo <= 0) h += '<div class="tk-aviso">No te queda saldo.</div>';
    else if (d.saldo <= TKS.aviso) h += '<div class="tk-aviso">Te queda poco saldo.</div>';

    h += '<h3>Recargar</h3><div class="tk-row">';
    TKS.rapidas.forEach(function (n) { h += '<button class="tk-pri" data-r="' + n + '">' + n + ' tokens</button>'; });
    h += '<input type="number" id="tk-libre" min="' + TKS.min / 100 + '" max="' + TKS.max / 100 + '" step="1" placeholder="Otra cantidad" style="width:9em"><button id="tk-libre-b">Recargar</button></div>';
    h += '<p><small>Entre ' + fmt(TKS.min) + ' y ' + fmt(TKS.max) + ' tokens. 1 token = 1 €.</small></p>';

    h += '<h3>Tu código para pagar con el móvil</h3><div class="tk-qr" id="tk-qr">' + esc(TKS.qr) + '</div>';
    h += '<p><button id="tk-qr-b">Generar código nuevo</button> <small>Hazlo si crees que alguien lo ha copiado. El pase de Apple/Google Wallet con QR llega en la fase 2.</small></p>';

    if (TKS.tarjetas.length) {
      h += '<h3>Tus tarjetas</h3><table>';
      TKS.tarjetas.forEach(function (c) {
        h += '<tr><td>' + esc(c.formato) + ' ····' + esc(c.uid) + '</td><td>' + esc(c.estado) + '</td><td>' +
          (c.estado === 'activa' ? '<button data-b="' + c.id + '">Bloquear</button>' : '') + '</td></tr>';
      });
      h += '</table>';
    }

    h += '<h3>Últimos movimientos</h3><table><tbody>';
    if (!d.movimientos.length) h += '<tr><td>Aún no hay movimientos.</td></tr>';
    d.movimientos.forEach(function (m) {
      var det = (m.detalle || []).map(function (l) { return l.cantidad + '× ' + l.nombre; }).join(', ');
      h += '<tr><td>' + esc(new Date(m.creado.replace(' ', 'T') + 'Z').toLocaleString('es-ES')) + '</td><td>' + esc(TIPOS[m.tipo] || m.tipo) +
        (det ? '<br><small>' + esc(det) + '</small>' : '') + (m.simulado == 1 ? ' <small>(prueba)</small>' : '') + '</td>' +
        '<td class="' + (m.importe < 0 ? 'neg' : 'pos') + '">' + (m.importe > 0 ? '+' : '') + fmt(m.importe) + '</td><td><small>saldo ' + fmt(m.saldo_despues) + '</small></td></tr>';
    });
    h += '</tbody></table>';
    root.innerHTML = h;

    root.querySelectorAll('[data-r]').forEach(function (b) { b.onclick = function () { recargar(+b.dataset.r); }; });
    root.querySelector('#tk-libre-b').onclick = function () { var v = +root.querySelector('#tk-libre').value; if (v) recargar(v); };
    root.querySelector('#tk-qr-b').onclick = function () {
      if (!confirm('El código anterior dejará de funcionar. ¿Continuar?')) return;
      api('/socio/qr/regenerar', 'POST').then(function (r) { TKS.qr = r.qr; root.querySelector('#tk-qr').textContent = r.qr; });
    };
    root.querySelectorAll('[data-b]').forEach(function (b) {
      b.onclick = function () {
        if (!confirm('¿Bloquear esta tarjeta? No se podrá usar para pagar.')) return;
        api('/socio/tarjeta/' + b.dataset.b + '/bloquear', 'POST').then(function () {
          TKS.tarjetas.forEach(function (c) { if (c.id == b.dataset.b) c.estado = 'bloqueada'; });
          msg = '<div class="tk-msg ok">Tarjeta bloqueada. Tu saldo está a salvo.</div>'; load();
        });
      };
    });
  }

  function load() { api('/socio/saldo').then(render).catch(function () { root.innerHTML = '<div class="tk-msg err">No se pudo cargar el saldo.</div>'; }); }
  load();
})();
