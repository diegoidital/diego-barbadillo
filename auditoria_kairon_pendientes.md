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

### #6 — Datos de demo "Big Data" en las fichas de curso
- Causa: la plantilla de fichas `hello-elementor-child/single-cursos_de_idiomas.php` traía los botones de compartir (Facebook/Twitter/LinkedIn) y el `data-social-share-config` **hardcodeados** al curso externo `https://kairon.etic.com.mx/courses/learn-big-data-the-hadoop-ecosystem-masterclass/`. Afectaba a TODAS las fichas.
- **Resuelto**: líneas 174/176/179/182 pasadas a dinámicas con `get_permalink()` / `get_the_title()` (e imagen con `get_the_post_thumbnail_url()`). Verificado en vivo: comparten la URL real de cada ficha, 0 rastro de `kairon.etic.com.mx`. Copia: `single-cursos_de_idiomas.php.bak_share_20261214_115417`.
- Meta description errónea (texto Big Data en inglés) en `/cursos-de-idiomas/ingles/kairon-kids-3-semanas-ingles/`: salía del `post_excerpt` de demo del curso (ID 7163; única ficha afectada de 30). **Resuelto**: extracto vaciado (queda solo la meta de Yoast). Backup: `/root/excerpt_7163_backup_20261214_120345.txt`.
- **Pendiente (HubSpot / otro punto)**: mensaje de WhatsApp duplicado ("¡Hola! Acabo de ver en la¡Hola! Acabo de ver…").

### #7 — URLs que compiten entre sí (canibalización SEO)
- **Diagnóstico (verificado en vivo):** todas las URLs están `index, follow` con canonical propio → compiten de verdad. Grupos:
  - Inglés: `/cursos-de-idiomas/ingles/` (principal natural, title "Clases Particulares de Inglés Online") vs `/landing-english/` y `/clases-particulares-de-ingles-online-11/`.
  - Francés/Italiano: `/cursos-de-idiomas/frances|italiano/` vs `/frances/` y `/italiano/` (landings de campaña).
  - FUNDAE/empresas: `/empresas/`, `/kairon-empresas/`, `/cursos-de-ingles-bonificados-fundae-para-empresas/` (+ subdominio `academia.kaironparticular.com`).
  - `/black-friday-2025/`: promo caducada, aún indexable (title "Landing Black").
  - `/shop/`: ya resuelto (301 → `/cursos-de-idiomas/`); el sitemap lo lista pero la redirección funciona.
- **Recomendación (para fase SEO):** elegir una página canónica por intención y poner `noindex,follow` (reversible, no borra ni redirige) en las landings de campaña que duplican, para que sigan vivas para anuncios/HubSpot pero dejen de canibalizar. `/black-friday-2025/` → noindex.
- **Decisión del cliente:** NO se aplica ahora. Se deja como está y **se pasa a Lorena para el trabajo de SEO** (incluye decidir la principal de FUNDAE/empresas).

### #8 — Scroll lateral / "doble ancho" en móvil
- **Causa raíz probada:** el banner de cookies de **Complianz** se pinta en móvil como grid de 3 columnas (~226 px × 3 = **740 px**). Su CSS móvil (1 columna) llega tarde porque Complianz carga ese CSS por JavaScript de forma asíncrona: el banner nace ancho, dispara el "shrink-to-fit" del navegador (viewport → 740 px) y queda fijado. Efecto dominó: Elementor pasa a 2 columnas al "ver" 740 px y la página se ve a mitad de tamaño.
- **Evidencia:** sin JS → 390 px; con JS → 740 px; bloqueando Complianz → 390 px; ocultando el banner → 390 px. Parches CSS externos (acotar ancho, forzar 1 columna, overflow:hidden, precargar el CSS del banner en head) NO reducen el viewport una vez fijado. Solo `display:none` lo evita (no válido legalmente).
- **No se arregla con CSS añadido por fuera.** El fix debe estar en Complianz (que el banner nazca responsive). Complianz GDPR Premium **7.5.6.1**, banner_version 48.
- **Recomendación (mantenimiento):** actualizar Complianz a la última versión y regenerar el banner (corrige también el `{title}` del #5), o reducir el ancho del banner en Complianz → Apariencia y volver a guardar. Con copia de seguridad previa.
- **Estado:** diagnosticado; fix vía Complianz en la próxima actualización de plugins.

### #9 — Datos estructurados y NAP
- **Datos estructurados (estado actual, verificado):** Yoast ya emite en todas las páginas `Organization`, `WebSite`, `WebPage`, `BreadcrumbList`, `ImageObject`; además `FAQPage` en `/empresas/` y `CollectionPage` en inglés. La afirmación del PDF ("no se detectan Organization/BreadcrumbList/FAQPage") está **desactualizada**.
- **Lo que falta:** la `Organization` es mínima (solo `name`, `url`, `logo`) → sin `telephone`, `address`, `email` ni `sameAs`. No hay schema `Course` en las 30 fichas de curso.
- **NAP (contacto) — coherente:** tel `91 903 29 25`, WhatsApp `654 15 38 72`, email `hola@kaironparticular.com`, iguales en portada/contacto/aviso-legal/quiénes-somos. Matices: `/empresas/` no muestra contacto; el aviso legal aún cita el dominio antiguo `kaironenglish.com`.
- **Estado:** diagnosticado. Enriquecer `Organization` (NAP + sameAs) y añadir `Course` a las fichas es trabajo de **datos estructurados/SEO** → a Lorena (hay skill de Idital para el JSON-LD local). La dirección/teléfono oficiales a publicar son decisión de negocio.

### #10 — Metadatos y encabezados (meta description / H1)
- **Sin meta description (verificado hoy):** `/frances/`, `/italiano/`, `/landing-english/`, `/empresas/`, `/que-curso-necesitas/`, landing FUNDAE (`/cursos-de-ingles-bonificados-fundae-para-empresas/`). Ya corregida: landing-11. `/shop/` es 301 (no cuenta).
- **Sin H1 (0 etiquetas `<h1>`):** portada `/`, `/clases-de-prueba/`, `/que-curso-necesitas/`, `/blog/`. Ya corregidas: `/certificacion-toeic/` y `/certificacion-360lpt/` (1 H1 cada una).
- **Estado:** diagnosticado. On-page SEO: redactar 6 meta descriptions y marcar como H1 el encabezado principal (Elementor) en 4 páginas → fase SEO de Lorena (skill `seo-onpage`). La aplicación de los H1 toca diseño (confirmar antes). Claude puede redactar las meta descriptions como entregable.
