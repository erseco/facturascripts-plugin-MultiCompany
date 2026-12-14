# Changelog

Todas las novedades relevantes de este proyecto se documentan aquí. El formato
sigue [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/) y el proyecto
usa versiones compatibles con FacturaScripts (enteras o con un decimal).

## [Unreleased]

## [1.0] - 2026-12-14

### Añadido

- Selección obligatoria de empresa tras autenticarse, con token de sesión
  firmado y sin persistir la empresa en el usuario.
- Permisos muchos-a-muchos usuario-empresa con denegación por defecto y
  revalidación en cada petición.
- Pestaña de asignaciones en la ficha de usuario, botón de asignar todas las
  empresas y listado centralizado de asignaciones.
- Selector global de empresa en la barra de navegación.
- Branding por empresa (color, logotipo de aplicación, etiqueta y nombre) con
  validación, contraste accesible y previsualización.
- Filtrado de listados y fichas por empresa; guardas de escritura de empresa
  cruzada, ejercicio, asiento y documento padre.
- Acotado de autocompletados y selectores mediante `CodeModel`.
- Protección frente a formularios obsoletos tras cambiar de empresa.
- API restringida a claves de administrador y bloqueo fail-closed de páginas
  globales para usuarios restringidos.
- Entorno Docker de desarrollo, datos de demostración idempotentes, blueprint
  del Playground, workflows de CI, previsualización y release.
- Documentación de arquitectura, seguridad y aislamiento de datos.
