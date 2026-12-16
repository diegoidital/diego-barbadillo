# Auditoría técnica kaironparticular.com — seguimiento

_Actualizado: 14 de diciembre de 2026_

La auditoría (PDF, 5 páginas) tiene **4 bloques**: 1 Botones/enlaces/carrusel · 2 Responsive · 3 SEO técnico · 4 Ortografía. Este archivo sigue el estado de cada sub-ítem.

Leyenda: ✅ hecho y verificado · 🟡 pendiente (acción técnica clara) · 🔵 a fase SEO/Lorena · ⚪ decisión de negocio/cliente · ❎ sin impacto real

---

## Bloque 1 — Botones, enlaces y carrusel

### Carrusel de la home (Slider Revolution)
- ✅ Error JS `Cannot set properties of null`: NO era el carrusel; era el snippet "Force check card" de Stripe en `hello-elementor-child/functions.php` (hook `wp_footer`). Protegido con `if(el){...}`. Copia: `functions.php.bak_20261214`.
- 🟡 El carrusel en sí: cabecera en blanco ~5 s (hueco 571 px), muestra siempre la diapositiva FUNDAE, 5 diapositivas (2 vacías y 2 con el mismo ID), en móvil la 1ª es FUNDAE (home dirigida a particulares). Config de Slider Revolution: limpiar diapositivas vacías/duplicadas y poner una diapositiva de particulares la primera.
- ✅ **Botones del slider de inicio iban todos a la home.** Causa real: los 5 botones tenían el enlace bien guardado (TOEIC→/certificacion-toeic/, 360→/certificacion-360lpt/, cursos→/cursos-de-idiomas/, empresas→/kairon-empresas/, kids→/kairon-kids/) pero con tipo de acción **"Tag Link"** (`link_type='a'`); tras actualizar Slider Revolution a 6.7.51 (salida `sr7-`), esa versión publica el `<a href>` **vacío** para Tag Link (se confirmó con señuelos: el plugin vacía `image_link` en la salida). Solución: cambiar el tipo de acción a **"jQuery Link"** (`link_type='jquery'`), que navega por JS y no depende del href. Hecho en el editor de Slider Revolution (el guardado lo aplicó a los 5 botones). Verificado el TOEIC en vivo por el cliente. Pruebas DB intermedias revertidas; slider en su formato del editor. (Si en el futuro se re-guarda y vuelve a "Tag Link", reaparecería el fallo.)

### Botones a sitio equivocado o inexistente
- ✅ `/frances/` · `/italiano/`: los 5 botones iban a `#formulario1`/`#formulario2` (inexistentes). Resuelto a mano por el cliente: todos a `#formulario1`. Verificado.
- 🟡/⚪ `/landing-english/#formulario1`: no pinta formulario porque el form de HubSpot `54b0a4c0…` está **eliminado en HubSpot** (404). El form de HubSpot no aparece (0 px) si no se aceptan cookies. Decisión en HubSpot/marketing.
- ✅ `/kairon-kids/`: "Descubre nuestros cursos" → `#clases-kids` (ancla inexistente) **corregido** a `/cursos-de-idiomas/`. "Escoge este programa" (x2) y "Contactar" (sin enlace) **corregidos** → `/cursos-de-idiomas/` y `/contacto/`. Backups `/root/elem_6554_b1_*.json`, `/root/elem_6554_b1fix2_*.json`.
- ✅/🟡 Fichas de curso: botones "Contactar" (adultos/quiénes-somos/kids) sin enlace → `/contacto/` **corregido**. "Seleccionar" de cada plan (x11, en la plantilla `single-cursos_de_idiomas.php`) sin destino → **pendiente**: mapear cada plan a su producto/pago (decisión del cliente: mapear). Requiere cruzar fichas con productos WooCommerce.
- ✅ **Compra como invitado habilitada** en las fichas de curso. Causa: la plantilla `hello-elementor-child/single-cursos_de_idiomas.php` mostraba "Adquirir curso" solo con `is_user_logged_in()` y al invitado le ponía "Iniciar sesión" (popup login); además WooCommerce tenía `guest_checkout=no`. Cambios (decisión cliente: invitado + crear cuenta en el pago): (1) plantilla → "Adquirir curso" visible para todos, botón de login de la ficha oculto (backup `single-cursos_de_idiomas.php.bak_invitado_20261215_160037`); (2) WooCommerce `guest_checkout=yes`, `signup_and_login_from_checkout=yes`, `checkout_login_reminder=yes` (backup `/root/woo_opts_backup_20261215_160037.json`). **NO se tocaron** los botones de cabecera (Campus Virtual/Salir · Iniciar sesion/Registro). Verificado en vivo como invitado: 5 botones "Adquirir curso", 0 login-popup, cabecera intacta, `/checkout/` carga sin obligar a entrar y ofrece crear cuenta.
- ✅ `/kairon-adultos/` · `/quienes-somos/`: "¿Qué curso necesitas?" → `/que-curso-necesitas/`; "Comienza ahora"/"¡Comienza ahora!" unificados a `/cursos-de-idiomas/`; "Visitar blog" → `/blog/`. **Corregido** (editor JSON por texto de botón). Backups `/root/elem_7297_b1fix2_*.json`, `/root/elem_6425_b1fix2_*.json`. Verificado en vivo (0 botones sin enlace).
- ✅ `/kairon-empresas/`: "Comienza ahora" (x3) iba a `info.kaironenglish.com/formulario-idiomas-fundae-particular` (dominio antiguo) → **corregido** a `/empresas/`. Backup `/root/elem_6663_b1_*.json`.
- ✅ **Dominio antiguo `info.kaironenglish.com` cerrado en lo publicado:** CTA del blog `/formulario-blog` (8 entradas) → `/contacto/`; `/formulario-idiomas` en preguntas-ingles y 10-adivinanzas → `/contacto/`, en que-es-fundae y transforma-tu-equipo-empresarial → `/empresas/`. Backups `/root/elem_<id>_b1*.json`. (Las revisiones/autoguardados no se tocaron.)
- ✅ Landing -11 y FUNDAE: enlaces legales a `#`. Landing-11 resuelto (pie → /aviso-legal/, /condiciones-de-uso/, /politica-de-cookies/; copia `/root/elem_22025_preLegal_20261214_101103.json`). FUNDAE dado por cambiado por el cliente.
- ✅ `#formulario2`: en `/landing-english/` (x4 botones) → `#formulario1` (la página tiene secciones `formulario1` y `formulario2`; ahora los 6 botones van a `formulario1`, que existe). Backup `/root/elem_19814_b1_*.json`. En `/empresas/` **NO se toca**: solo tiene sección `formulario2` y sus 2 botones ya van a `#formulario2` (funciona). frances/italiano: solo `formulario1`, 6 botones a #formulario1 ✓.
  - 🟡 (HubSpot) el "acepto la política de privacidad" del checkbox va dentro del form de HubSpot.
- ✅ Pie de TODAS las páginas (plantilla activa `main-footer-2` 22226): **casi todo el pie tenía los `href` vacíos en BD** y el sitio vivía de caché (al regenerar se habría quedado sin enlaces). Además 3 ítems usaban **enlaces dinámicos rotos** de Elementor (`internal-url` a posts borrados 22440/22450 y uno sin ID). Restaurados en BD los **30 enlaces** (fichas inglés/francés/italiano, certificaciones, legales, etc.) desde la versión buena, y los 3 rotos pasados a enlace estático: "Clases particulares de inglés online"→`/cursos-de-idiomas/ingles/`, "Clases de idiomas para niños"→`/kairon-kids/`, "Formación… (FUNDAE)"→`/empresas/`. Solo la **dirección postal** queda como texto (normal). Backups `/root/elem_22226_pierestore_*.json`, `/root/elem_22226_piedyn_*.json`. Verificado en vivo. (El `main-footer-2` tiene además los 7 "servicios" en 22226, pie de reserva `pie-de-pagina` 22053 sin tocar.)
- ✅/🔵 Menú y pie: Francés e Italiano. El **menú WP ya es correcto** (ítems 22287/22289 → `/cursos-de-idiomas/frances|italiano/`, las páginas buenas). Los enlaces a las landings `/frances/` `/italiano/` son páginas de campaña → su unificación es la decisión SEO de canibalización (Lorena). El menú no requiere cambio.
- ✅ Botón de WhatsApp: el duplicado NO era el plugin (su `pre_filled` estaba limpio); eran **2 enlaces `wa.me` incrustados en el pie** (`main-footer-2` 22226 y `pie-de-pagina` 22053) con el `?text=` partido/duplicado. **Corregido** (4 enlaces → mensaje canónico). Backups `/root/elem_22226_wafix_*.json`, `/root/elem_22053_wafix_*.json`. Verificado en vivo: sale limpio.
- 🟡 (HubSpot) `/clases-de-prueba/`: ofrece **Alemán**, que no existe como curso. Es un campo del **formulario de HubSpot** → se quita en HubSpot, no en WordPress.

### Restos de plantilla visibles
- ❎ Códigos sueltos `FEB493C8-2412-…`: NO es un formulario de HubSpot ni texto visible; es el `<title>` de un **SVG** (icono exportado de Sketch) en 19 elementos publicados. Tooltip/accesibilidad, no cuerpo visible. Limpieza opcional (quitar ese `<title>`), cosmética.
- ✅ Shortcode `[elementor-template id="7172"]` en `/cursos-de-idiomas/ingles/`: **no reproducible** — 0 en la página en vivo y no existe en BD (post_content, _elementor_data, términos ni opciones). Ya quitado.
- ✅ Contadores "0+ alumnos / 0/5 reseñas" en `/empresas/` y `/landing-english/`: **resueltos** — ya muestran cifras reales (`data-to-value` = 3000 alumnos, 4.8 y 5).
- ❎ "Google star 1…5" en `/kairon-empresas/`: son el `title`/`alt` de los iconos de estrella del widget de reseñas (no texto visible). Cosmético. Cuenta atrás vacía en `/black-friday-2025/`: página que va a noindex (SEO/Lorena).
- 🟡 Mensaje "¡Hecho, !" sin el nombre tras enviar el formulario de la landing -11 (es del formulario HubSpot).

---

## Bloque 2 — Responsive (móvil/tablet; escritorio OK)
Los arreglos CSS van en el **"CSS adicional" del tema** (bloque con marcador `KAIRON-FIX`, vía `wp_update_custom_css_post`), reversible y sin tocar archivos PHP. Script: `/root/b2_css.php`. Backups: `/root/custom_css_backup_*.txt`.
- ✅ **A — Scroll lateral global**: el culpable era la fila de enlaces legales del pie (icon-list **inline**, 402 px). Regla: `flex-wrap:wrap` en móvil. Verificado: lista 328 px, `docWidth=390` en home y toeic.
- ✅ **C — `/certificacion-toeic/`** tabla de 420 px: `overflow-x:auto` en el contenedor de la tabla (`:has(table)`) + `min-width:100%` a la tabla. Verificado: contenedor deslizable (scrollW 420 > clientW 292), `docWidth=390`.
- ✅ **D — `/kairon-adultos/`** carrusel de testimonios desbordaba a 740 px (contenedores flex sin recorte en la sección `982f781`) y arrastraba al banner: `overflow-x:hidden` en esa sección en móvil. Verificado: `docWidth=390`, testimonios apilados y completos (nada cortado).
- ✅/🟡 **E — Header/tipografías** (objetivos hechos): ✅ en **tablet** se mostraban menú de escritorio (`134b9b5`) y hamburguesa (`20d4d1a`) a la vez → ocultado el de escritorio ≤1024px, queda solo la hamburguesa. ✅ **H1 hero** de kairon-adultos (`45bb5b8`) de 56→34 px en móvil. 🟡 Resto (estético, a diseño/marketing): altura del header (145 px, dos filas), enlaces de 21 px, objetivos táctiles < 32 px, H1 grande en otras páginas de servicio (acotar por widget cuando se confirmen). Nota: botón "Iniciar **sesion**" del tema sin tilde (→ "sesión").
- 🟡 **F — Imágenes**: 8 de 9 sin `srcset`; icono de WhatsApp es imagen de 2.555 px mostrada a 53 px. Pendiente (rendimiento).
- 🟡 **B — Landing FUNDAE** (aparte): la barra de admin de WordPress incrustada en el widget HTML ensancha a 426 px. Fragmento limpio preparado, **pendiente de inyectar** (al final del Bloque 2).
- 🟡 WhatsApp y "Gestionar consentimiento" fijos abajo tapan contenido (pendiente, menor).
- 🔵 Home mide 23.894 px (~29 pantallas) → longitud de página, a valorar con marketing/SEO.

### "Doble ancho" en móvil (era el antiguo #8)
- **Causa raíz probada:** el banner de cookies de Complianz (modo **TCF/IAB**) se pinta en móvil como grid de 3 columnas (~226×3 = **740 px**) → infla el viewport y queda "pegado" (Chromium no lo recalcula salvo quitar el banner del DOM). El cambio center→bottom no lo arregla (en móvil ya es barra inferior) y se **revirtió** a `center`. Ningún parche CSS externo lo corrige de forma fiable.
- ✅ **RESUELTO (15 dic):** desactivado el modo TCF/IAB. Causa exacta: `cmplz_options['uses_ad_cookies_personalized']` = `'tcf'` (con `uses_ad_cookies='yes'`). Cambiado a `'no'` → `cmplz_tcf_active()` pasa de true a false. Verificado en iPhone: el documento mide **390px = viewport** (antes ~740). Backup completo de `cmplz_options`: `/root/cmplz_options_backup_20261215_094820.txt`. Reversible con `cmplz_tcf_off.php REVERT`. (El cambio center→bottom previo se había revertido; posición sigue `center`.)

---

## Bloque 3 — SEO técnico
- 🔵 Indexación/canibalización: `/black-friday-2025/` (promo caducada, indexable, "Landing Black"), `/shop/` (✅ ya 301 → `/cursos-de-idiomas/`), landings de campaña que compiten, 4 URLs FUNDAE para la misma búsqueda, 3 URLs de inglés (una con "-11"), 26 fichas sin cambios desde enero 2025 y casi duplicadas. **Decisión del cliente: se deja como está y pasa a Lorena (SEO).**
- 🔵/⚪ Metadatos y encabezados → Bloque "antiguo #10": faltan 6 meta descriptions y 4 H1 (ver abajo). Claude puede redactar las meta descriptions; aplicar H1 toca diseño.
- 🔵 Datos estructurados (antiguo #9): Yoast ya emite Organization/WebSite/WebPage/BreadcrumbList/ImageObject (+ FAQPage en /empresas/). Falta enriquecer `Organization` con NAP+sameAs y añadir `Course` a las fichas. A Lorena (skill JSON-LD).
- ⚪ Contenido: el blog no publica desde 29 abr 2024 y sin autor; la ficha Kids tiene tres precios distintos; la garantía aparece como "14 días" y como "14 días o 4 clases". Decisión de negocio/contenido.

### Metadatos — detalle (verificado)
- 🟡/🔵 Sin meta description: `/frances/`, `/italiano/`, `/landing-english/`, `/empresas/`, `/que-curso-necesitas/`, landing FUNDAE. ✅ Ya: landing-11. (`/shop/` es 301.)
- ⚪ Meta description errónea: ✅ ficha Kids 3 clases (texto Big Data) resuelta (extracto 7163 vaciado; backup `/root/excerpt_7163_backup_20261214_120345.txt`). Falta `/certificacion-360lpt/` (dice A1-C2 en meta y A1-C1 en texto).
- 🟡/🔵 Sin H1: portada `/`, `/clases-de-prueba/`, `/que-curso-necesitas/`, `/blog/`. En `/landing-english/`, `/frances/`, `/empresas/` el H1 es la etiqueta pequeña de 12-14 px. Jerarquía rota (H2/H4 antes del H1) en `/kairon-kids/`, `/kairon-empresas/`, `/contacto/`, `/quienes-somos/`. ✅ Ya: `/certificacion-toeic/` y `/certificacion-360lpt/`.
- 🟡 Imágenes con `alt` vacío en la mayoría (banderas, iconos, banners, logo).

### Big Data en fichas (antiguo #6) — ✅ resuelto
- Botones de compartir hardcodeados al curso externo `kairon.etic.com.mx/...big-data...` en `single-cursos_de_idiomas.php` (líneas 174/176/179/182) → dinámicos con `get_permalink()`/`get_the_title()`. Copia `...bak_share_20261214_115417`.

---

## Bloque 4 — Ortografía (texto; cambios en widgets de Elementor) — ✅ APLICADO (15 dic)
- ✅ **29 correcciones** en 9 páginas (backups `/root/elem_<id>_b4_20261215_093754.json`). Verificado en vivo (todas limpias). Detalle aplicado:
  - preguntas-frecuentes: será/tendré/algún/¿Cómo (x2)/¡Sí!/dirás.
  - faqs-clases-online, empresas, landing-english: "el el tratamiento" → "el tratamiento".
  - empresas: "el **inglés** que usas", "trabajar tu **inglés**" (eran "francés"; corrección de contenido marcada por la auditoría).
  - kairon-adultos: se adapta a ti / confirmación / Tú tienes el control / Contraté los servicios.
  - quienes-somos: Contraté los servicios.
  - kairon-kids: "formación **continua**" (adjetivo, sin tilde; la tabla decía "continúa" que es el verbo) · "**del** área" (x2).
  - kairon-empresas: expande **tus** objetivos / infografía / saber **cómo** funciona.
  - aviso-legal: terceros / en la red / se reserva el derecho / kaironenglish.com → kaironparticular.com (x3).
- ✅ Menú WP: el ítem ya era "**Francés**" con tilde (22287). Nada que tocar.
- ✅ Dominio antiguo en **páginas legales** (lo aprobado "Sí, en todas"): kaironenglish.com → kaironparticular.com en aviso-legal, cookies, devoluciones y plantillas legales (6984, 22145). 45 reemplazos (`_elementor_data` + `post_content`). Backups `*_dom_20261215_094219.*`. Verificado en vivo.
- ⚪ `/quienes-somos/`: los 3 testimonios firmados como "Ángela Piedrola" → poner el nombre real de cada alumno. **Decisión de contenido del cliente** (nombres reales).
- 🟡 **Dominio antiguo en el BLOG**: `kaironenglish.com` aparece en ~122 entradas (menciones/enlaces antiguos). **No tocado** (fuera del alcance aprobado, que eran las legales). Tarea aparte: barrido de enlaces/menciones del dominio antiguo en el blog.

---

### (Histórico) Tabla original "pone → debe poner"

| Dónde | Pone | Debe poner |
|---|---|---|
| `/que-curso-necesitas/` y menú | Frances | Francés |
| `/preguntas-frecuentes/` | sera · tendre · algun · ¿Como · ¡Si! · diras | será · tendré · algún · ¿Cómo · ¡Sí! · dirás |
| FAQ, `/empresas/`, `/landing-english/` | el el tratamiento · metodología (ok) | el tratamiento · metodología |
| `/kairon-adultos/` | se adaptada a ti · confimación · Tu tienes | se adapta a ti · confirmación · Tú tienes |
| `/kairon-adultos/`, `/quienes-somos/` | Contrate los servicios | Contraté los servicios |
| `/certificacion-toeic/`, `/certificacion-360lpt/` | estas listo · recomendara · marcara · ¿Donde · Seleccion | estás listo · recomendará · marcará · ¿Dónde · Selección |
| `/kairon-kids/` | contínua · la área · mesSin · 116.89 € | continúa · el área · mes Sin · 116,89 € |
| `/kairon-empresas/` | expande tu objetivos · infografia · como funciona | expande tus objetivos · infografía · cómo funciona |
| `/empresas/` (página de inglés) | el francés que usas… · trabajar tu francés | el inglés que usas… · trabajar tu inglés |
| `/quienes-somos/` | Tres testimonios firmados como "Ángela Piedrola" | El nombre de cada alumno |
| `/aviso-legal/` | terceos · l red · ser reserva · kaironenglish.com | terceros · la red · se reserva · kaironparticular.com |

Nota: `kaironenglish.com` en `/aviso-legal/` coincide con el dominio antiguo del `/kairon-empresas/` "Comienza ahora" → revisar todas las apariciones de `kaironenglish.com`.
