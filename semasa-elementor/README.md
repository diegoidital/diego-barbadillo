# La Obra Semasa – diseño de Figma en Elementor

`semasa-elementor.zip` es un plugin de WordPress que instala el diseño con widgets nativos de Elementor (probado con WordPress 7.2 y Elementor 4.4.4).

## Instalar
1. WordPress → Plugins → Añadir → Subir plugin → `semasa-elementor.zip` → Activar.
2. Herramientas → **Diseño Semasa** → *Instalar diseño*.
3. Cuando esté revisado, el plugin se puede desactivar y borrar: todo queda guardado en WordPress.

Para actualizar una instalación anterior: subir el zip nuevo, «Reemplazar el actual» y elegir «Actualizar solo el CSS global» (respeta la cabecera editada a mano) o «Actualizar cabecera, menús y CSS global». Por defecto no se toca lo ya creado.

## Qué crea
- Páginas Inicio (portada), Productos y Productos/Madera.
- Cabecera y pie (Theme Builder, todo el sitio), requieren Elementor Pro.
- Menús «Semasa principal» (familias de productos) y «Semasa servicios» (Apariencia → Menús).
- Colores, tipografías y CSS globales en Ajustes del sitio de Elementor.

## Regenerar
`generador/generar.py` crea `diseno.json`; `generador/estilos.css` es el CSS global; `generador/recursos.py` prepara las imágenes exportadas de Figma.

## Pendiente
- `logo-pie-provisional.png` y `sellos-pie-provisional.png` son recortes de baja resolución: sustituir por los originales.
- Los enlaces de páginas que aún no existen apuntan a `#`.
