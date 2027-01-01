<p align="center">
  <a href="https://github.com/leuyim/iFmup/actions/workflows/test.yml"><img src="https://github.com/leuyim/iFmup/actions/workflows/test.yml/badge.svg" alt="CI Tests"></a>
  <a href="https://packagist.org/packages/leuyim/ifmup"><img src="https://img.shields.io/packagist/v/leuyim/ifmup?color=f28d1a&logo=packagist&logoColor=white" alt="Packagist Version"></a>
  <a href="https://packagist.org/packages/leuyim/ifmup"><img src="https://img.shields.io/packagist/dt/leuyim/ifmup?color=0ea5e9" alt="Packagist Downloads"></a>
  <a href="https://www.npmjs.com/package/tinymce-ifmup"><img src="https://img.shields.io/npm/v/tinymce-ifmup?color=cb3837&logo=npm&logoColor=white" alt="npm Version"></a>
  <a href="https://github.com/leuyim/iFmup/releases/latest"><img src="https://img.shields.io/github/v/release/leuyim/iFmup?color=0ea5e9" alt="Último Release"></a>
  <img src="https://img.shields.io/badge/PHP-7.4%20--%208.4-777BB4?logo=php&logoColor=white" alt="PHP 7.4 - 8.4">
  <img src="https://img.shields.io/badge/TinyMCE-7%2B-2276D2" alt="TinyMCE 7+">
  <img src="https://img.shields.io/badge/OWASP%20Top%2010-Hardened-16a34a" alt="OWASP Top 10 Hardened">
  <img src="https://img.shields.io/badge/Idiomas-6%20(EN%2FES%2FPT%2FFR%2FDE%2FIT)-6366f1" alt="6 Idiomas">
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-MIT-blue" alt="Licencia MIT"></a>
</p>

# iFmup v4.1.0 — Gestor de Archivos y Carga Multimedia para TinyMCE 7+

*[English documentation](README.md) · Documentación en Español*

**iFmup** (File Manager & Upload) es un gestor de archivos y cargador multimedia por fragmentos ligero y endurecido en seguridad para **TinyMCE 7+**, desarrollado por **[Dim Works](https://www.dimworks.org)** ([www.dimworks.org](https://www.dimworks.org)). Es una **alternativa gratuita, MIT y self-hosted a Tiny Drive y MoxieManager**, y un **reemplazo moderno (TinyMCE 7+ / HugeMCE y PHP 8.4) de Responsive Filemanager**.

Originalmente creado dentro de **Dim Works Kernel (DWK)**, a partir de la versión **v4.0.0** se desacopla completamente para que cualquier proyecto PHP con TinyMCE 7+ pueda usarlo de forma independiente (**Standalone**), incorporando además un **adaptador inteligente** que detecta automáticamente si está corriendo dentro de Dim Works Kernel.

---

## Vista Previa

<p align="center">
  <img src="docs/screenshots/demo.gif" alt="Demostración interactiva de iFmup v4.0.0" width="900">
</p>

| Navegador y Multiselección | Subida Fragmentada y Carpetas | Resultado en TinyMCE 7 |
| :---: | :---: | :---: |
| ![Explorador de Galería](docs/screenshots/gallery-browser.png) | ![Carga por Bloques](docs/screenshots/chunked-upload.png) | ![TinyMCE 7](docs/screenshots/tinymce-modal.png) |

---

## Características principales

- **Adaptador Inteligente de Entorno (`auto` | `standalone` | `dwk`)**
  - **Modo Standalone:** Funciona en cualquier proyecto PHP 7.4–8.4 con TinyMCE 7+ configurando únicamente `config/config.php` o variables de entorno `IFMUP_*`.
  - **Modo Dim Works Kernel:** Se activa automáticamente al detectar una instalación de DWK, conservando sus rutas (`/uploads/members`, `/uploads/mce`), su base SQLite de galería general y la compatibilidad con los tokens generados por los módulos de DWK.
- **Multi-idioma (6 idiomas incluidos):** Español (`es`), English (`en`), Português (`pt`), Français (`fr`), Deutsch (`de`), Italiano (`it`), con selector en pantalla y detección automática.
- **Endurecido bajo OWASP Top 10:** Autenticación HMAC-SHA256 fail-closed, protección CSRF Double Submit Cookie en todas las acciones mutantes, aislamiento de fragmentos por usuario, validación real de MIME (`finfo`) y `getimagesize()`, rechazo de payloads PHP, CSP estricta con nonces por petición y escape HTML completo.
- **Subida por fragmentos (Chunked Upload) + Drag & Drop:** Permite subir archivos pesados de hasta 500 MB en bloques de 5 MB superando límites de `php.ini`.
- **Multimedia y Documentos:** Imágenes (`JPG`, `PNG`, `GIF`, `WEBP`, `AVIF`) con redimensión opcional y constructor de galerías múltiples; video HTML5; audio HTML5; y tarjetas para documentos (`PDF`, `DOC/DOCX`, `XLS/XLSX`, `PPT/PPTX`, `XML`, `CSV`, `TXT`, `ZIP`, `RAR`).
- **Doble registro en TinyMCE 7+:** Registra simultáneamente `ifmup` e `ibrowser` para compatibilidad total con proyectos nuevos y existentes.

---

## Instalación rápida en 1 comando (Modo Standalone)

Copia `ifmup/` a tu carpeta pública y genera `config/config.php` automáticamente con una `secret_key` aleatoria de 64 caracteres (sin sobrescribir si ya existe):

```bash
# Vía Composer
composer require leuyim/ifmup
php vendor/bin/ifmup-init --target=public/assets/tinymce/plugins/ifmup --lang=es

# O vía npm
npm install tinymce-ifmup
npx tinymce-ifmup init public/assets/tinymce/plugins/ifmup --lang=es
```

Luego genera el token en **2 líneas de PHP** (lee `IFMUP_SECRET_KEY` o `config/config.php` automáticamente):

```php
<?php
require_once __DIR__ . '/public/assets/tinymce/plugins/ifmup/lib/TokenHelper.php';
$token = IfmupToken::forUser((string)$_SESSION['user_id']);
?>
```

*(¿Prefieres solo variables de entorno? Ejecuta `php vendor/bin/ifmup-init --env-only` o `npx tinymce-ifmup keygen`.)*

### Opción C — Descarga directa
Descarga el ZIP de la última versión desde [Releases](https://github.com/leuyim/iFmup/releases/latest) y extrae la carpeta `ifmup/` dentro de `tinymce/plugins/`.

Consulta el ejemplo completo en [`examples/standalone_demo.php`](examples/standalone_demo.php). Si tu servidor entrega `.js` con `Cache-Control: immutable`, actualiza `cache_suffix: '?v=4.1.0'` en `tinymce.init(...)`.

---

## Pruebas automatizadas

```bash
php tests/security_and_smoke_test.php
```
Validadas automáticamente con GitHub Actions en **PHP 7.4, 8.1, 8.3 y 8.4**.

---

## Licencia

Licencia MIT — Desarrollado por **[Dim Works](https://www.dimworks.org)** ([www.dimworks.org](https://www.dimworks.org)).
