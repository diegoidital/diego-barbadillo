# 👋 Bienvenido/a a Idital en GitHub

Este es el espacio común del equipo para guardar y compartir **plugins, skills y plantillas** que creamos en Idital. Todo lo que hay aquí está disponible para cualquier miembro de la organización.

> 🔒 Este texto solo lo ven los miembros de la organización.

---

## 📚 Repositorios principales

| Repo | Qué contiene |
|---|---|
| [`idital-seo`](https://github.com/Idital/idital-seo) | Plugin SEO: auditorías, keywords, contenidos, informes y plan de acción |
| [`idital-mantenimiento`](https://github.com/Idital/idital-mantenimiento) | Plugin de mantenimiento WordPress: informes y registro en Notion |
| [`claude-plugins`](https://github.com/Idital/claude-plugins) | Catálogo que reúne todos los plugins para instalarlos desde un solo sitio |

Cada repo tiene su propio README. Al crear un plugin nuevo, añádelo también al catálogo `claude-plugins`.

---

## 🤖 Usar los plugins con Claude

**1. Conecta tu GitHub a Claude (una sola vez)**
Entra en https://claude.ai/connect-github con tu cuenta de GitHub. Si GitHub te muestra la organización **Idital**, pulsa **Grant**.

**2. Instala los plugins en Claude Code**

Todos los plugins están en un único catálogo, [`claude-plugins`](https://github.com/Idital/claude-plugins):
```
/plugin marketplace add Idital/claude-plugins
/plugin install idital-seo@idital
/plugin install idital-mantenimiento@idital
```

Para recibir las últimas versiones de todos: `/plugin marketplace update idital`.

**3. Trabajar en los repos desde Claude Code en la web**
Al abrir una sesión en https://claude.ai/code, elige el repo de Idital en el selector.

---

## 📦 Qué se guarda aquí

| Tipo | Ejemplos |
|---|---|
| **Plugins** | Plugins de Claude, plugins de WordPress, utilidades |
| **Skills** | Skills de Claude y otras herramientas de IA |
| **Plantillas** | Informes de mantenimiento, informes de seguridad, documentos tipo |

❌ **No se guarda aquí:** proyectos personales, webs completas de clientes, informes de clientes (van a Drive), copias de seguridad ni contraseñas.

---

## 🏷️ Cómo nombrar los repositorios

Usa minúsculas y guiones, con un prefijo que indique el tipo:

- `idital-…` → plugins de Claude (`idital-seo`, `idital-mantenimiento`)
- `plugin-…` → plugins de WordPress (`plugin-formulario-contacto`)
- `plantilla-…` → plantillas (`plantilla-informe-seguridad`)

Añade también una **descripción corta** al repo para saber de un vistazo qué hace.

---

## ➕ Cómo añadir algo nuevo

**Si ya está en tu cuenta personal:**
1. Si el repo es público, primero pásalo a privado: *Settings → General → Danger Zone → Change visibility*.
2. *Settings → General → Danger Zone → Transfer ownership* → elige **Idital**.
3. Actualiza tu copia local:
   ```bash
   git remote set-url origin https://github.com/Idital/NOMBRE-DEL-REPO.git
   ```

**Si es nuevo:**
1. En https://github.com/Idital pulsa **New repository** (o pídeselo a Claude).
2. Elige **siempre `Private`**.
3. Incluye un `README.md` que explique qué es, cómo se usa y quién lo mantiene.

---

## ⚠️ Normas básicas

- 🔒 **Todo privado.** Nunca crees ni cambies un repo a público.
- 🔑 **Nada de secretos.** No subas contraseñas, claves API, claves JSON de Google, accesos FTP ni datos de clientes.
- 📝 **Documenta.** Cada repo debe tener un README mínimo.
- 🔢 **Versiona.** Al publicar cambios en un plugin, sube `version` en su `.claude-plugin/plugin.json`.
- 🛡️ **2FA obligatoria** en tu cuenta de GitHub para formar parte de la organización.

---

## 🗄️ Archivado

- `idital` → sustituido por `idital-seo` e `idital-mantenimiento`. Solo lectura.

---

## 🙋 Dudas

Si tienes dudas sobre si algo debe ir aquí, o necesitas permisos de escritura en un repo, habla con los administradores de la organización.
