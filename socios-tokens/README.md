# Socios Tokens (fase 1)

Plugin de WordPress para el monedero de tokens de la asociación (1 token = 1 €).
Fase 1: **recargas simuladas**, sin cobro real. Opción B de la propuesta: va en una instalación de WordPress aparte (p. ej. `socios.asociacion.es`).

## Qué incluye

- **Monedero**: tablas propias (`wp_tk_*`). Importes en céntimos. Cada movimiento se registra y nunca se modifica; el saldo se actualiza en una transacción con bloqueo de fila, así que dos cobros simultáneos no dejan un saldo incorrecto. Cada operación lleva una clave única: repetirla (doble toque, reintento por corte de red) no cobra dos veces.
- **Área de socio** (`[tk_area_socio]`): saldo, recarga simulada (botones rápidos y cantidad libre con mínimo y máximo), historial, código para pagar con el móvil (regenerable) y bloqueo de tarjetas.
- **Terminal de cobro web** (`[tk_terminal]`): carta, pedido, identificación del socio, confirmación con nombre y saldo antes de cobrar, y cierre de turno. En Chrome para Android con NFC (la tablet) lee la tarjeta por NFC y el QR con la cámara; en un ordenador, el código se escribe o se pega.
- **Panel** (menú *Tokens*): resumen con saldo pendiente total, productos, tarjetas (vincular, bloquear), movimientos (devoluciones y ajustes con motivo), terminales (token para la app Android), ajustes y puesta a cero de saldos al terminar las pruebas.
- **API REST** `/wp-json/tk/v1/` para la futura app Android: cabeceras `X-TK-Terminal` (token del terminal), `X-TK-Operador` (id de usuario) y `X-TK-Pin`.

| Endpoint | Uso |
|---|---|
| `GET terminal/catalogo` | Productos activos |
| `POST terminal/consultar` `{codigo}` | Titular y saldo antes de cobrar |
| `POST terminal/cobrar` `{codigo, productos:[{id,cantidad}], clave}` | Cobro (el precio lo pone el servidor) |
| `GET terminal/turno?desde=` | Resumen de turno del operador |
| `GET socio/saldo` · `POST socio/recargar` `{tokens, clave}` | Área de socio |

## Puesta en marcha para pruebas

1. Subir `socios-tokens` a `wp-content/plugins/` y activarlo.
2. Crear una página con `[tk_socios]`: el socio ve su saldo, la recarga y el historial; quien tiene permiso de cobro ve el terminal. (`[tk_area_socio]` y `[tk_terminal]` siguen disponibles por separado.)
3. *Monedero → Productos*: añadir la carta.
4. Dar el rol **Operador de cobro** a quien cobre y fijar su PIN en su perfil.
5. Para probar sin tarjetas: el socio recarga desde su área y copia su código; el operador lo pega en el terminal.

## Pendiente

- **Fase 1, al llegar el material**: validación cifrada del NTAG 424 DNA (SUN/SDM). Ahora mismo la tarjeta se identifica solo por su UID, que se puede copiar: **no usar con dinero real así**. Pruebas en la tablet y app Android.
- **Fase 2**: pasarela real (Redsys/Bizum o Stripe vía WooCommerce, abono solo con la notificación firmada del banco), pases de Apple y Google Wallet, avisos al móvil, informes y exportación con IVA.
