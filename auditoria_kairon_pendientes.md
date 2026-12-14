# Auditoría técnica kaironparticular.com — seguimiento

_Actualizado: 14 de diciembre de 2026_

## Estado de los puntos

### #1 — Barra de administración visible en la landing FUNDAE
- Causa: la página 22023 tenía un widget HTML con 4 documentos WordPress completos incrustados (capturados con sesión de Jorge abierta), con la barra de admin dentro.
- Preparado el fragmento limpio para el widget (sin doctype/html/head/body). **Pendiente** de inyectarlo (subir `fundae_frag.html` al servidor y ejecutar el script).

### #2 — Carrusel de la home
- Error de JavaScript (`Cannot set properties of null`): **resuelto**. No era el carrusel; era el snippet "Force check card" de Stripe en `hello-elementor-child/functions.php` (hook `wp_footer` sin comprobar que el elemento existe). Protegido con `if(el){...}`. Copia: `functions.php.bak_20261214`.
- **Pendiente**: el carrusel Slider Revolution en sí (sale en blanco ~5 s y muestra siempre la diapositiva de FUNDAE; 5 diapositivas, 2 vacías y 2 con el mismo ID).

### #3 — Botones que apuntan a formularios que no existen
- Causa raíz: el formulario de HubSpot `54b0a4c0-2ac4-4782-972a-558437cde180` está **eliminado en HubSpot** (devuelve 404 en `forms.hsforms.com/embed/v3/form/8618784/54b0a4c0.../json`). Dejaba en blanco el primer formulario.
- `/frances/` y `/italiano/`: **resuelto a mano** por el cliente — todos los botones a `#formulario1`, un solo formulario válido que sí se pinta. Verificado en vivo.
- **PENDIENTE / APUNTE**: `https://kaironparticular.com/landing-english/#formulario1` **no tiene formulario porque está eliminado de HubSpot** (usaba `54b0a4c0…` en sus dos cajas; no se pinta ninguno).

### #4 — Enlaces legales a `#` (riesgo RGPD)
- Origen: pie de página propio de las landings (widget HTML de Elementor), con "Aviso legal / Privacidad / Cookies" dejados en `#`. No era el banner ni el formulario.
- Decisión: "Privacidad" y el consentimiento → `/condiciones-de-uso/` (no existe `/politica-de-privacidad/`, da 404).
- **Landing -11** (post 22025, widget 732646f): **resuelto**. Pie → /aviso-legal/, /condiciones-de-uso/, /politica-de-cookies/. Copia: `/root/elem_22025_preLegal_20261214_101103.json`.
- **Landing FUNDAE**: el cliente lo da por cambiado.
- **Pendiente (HubSpot)**: el "acepto la política de privacidad" del checkbox de la landing -11 está dentro del formulario de HubSpot → se cambia en HubSpot (afecta a todas las landings que usan ese formulario).

### #5 — Banner de cookies con variables sin rellenar ({title}, {vendor_count})
- **Sin impacto real.** El banner VISIBLE (variante `banner-a optin`) renderiza bien todos los enlaces: Política de Cookies → /politica-de-cookies/, Condiciones de uso → /condiciones-de-uso/, Aviso legal → /aviso-legal/, y "Gestionar 1422 proveedores" con el número relleno.
- El literal `{title}` y los enlaces `#` solo existen en una **copia oculta** del banner (`cmplz-hidden`) que Complianz deja en el DOM y que nunca se muestra al visitante.
- Documentos legales correctamente asignados en Complianz (verificado por el cliente). Purgar caché no lo cambia (no es caché, es markup duplicado interno del plugin). Se corregirá solo al actualizar Complianz. **Prioridad baja / cerrado.**

### #6 a #10 — pendientes de revisar
- #6 Meta description errónea (Big Data) y botones de compartir hacia otra web (ficha Kairon Kids 3 clases).
- #7 Cuatro URLs para FUNDAE y tres para clases de inglés compiten entre sí.
- #8 Scroll lateral en móvil; `/kairon-adultos/` mide el doble del ancho.
- #9 Sin datos estructurados; NAP (nombre, dirección, teléfono) distinto según la página.
- #10 9 páginas sin meta description y 6 sin H1.
