# Preparación de MultiCompany 1.0

## 18 de diciembre de 2026 · Punto de partida

Objetivo de la rama `feature/version-1.0` — facilitar el trabajo diario por
empresa con fichas compartidas y documentos propios. La publicación requiere
autorización final del mantenedor.

- [0.6](https://github.com/erseco/facturascripts-plugin-MultiCompany/releases/tag/0.6),
  preliminar del 17 de diciembre, etiqueta y `main` en
  `e67b916c4762c472ef0f1f7e336bfc290a0407b7`.
  [CI](https://github.com/erseco/facturascripts-plugin-MultiCompany/actions/runs/50182764165)
  y [publicación](https://github.com/erseco/facturascripts-plugin-MultiCompany/actions/runs/50185301565)
  correctas, incluida la comprobación de la subida beta a la forja. La página
  pública de la forja devolvió 403, por lo que queda sin confirmar la descarga.
- El fork `erseco/facturascripts` y `NeoRazorX/facturascripts` coinciden en
  `master`. Se avanzó la referencia local por avance rápido. La rama de SQLite
  y los archivos de trabajo locales se conservaron.

| Referencia de validación | Commit |
|---|---|
| Mínimo 2026.7 | `6e9bdf49e7e6743c7dfae75b675106d8b75d4f00` |
| Canal estable 2026.8 | `7271674c5c1708b844ed58ea7746173fd46b8a86` |
| 2026.85, prueba anterior de CI | `924d11727a500efd36c86b3810bcfac8dcf87b09` |
| Última etiqueta 2026.9 | `330e8ce29065dcf7ff9b0a725581dfb866c89e07` |
| Desarrollo 2026.91 | `f45623a4db67e77dddc99dab43361c71c48bfd8a` |
| SQLite experimental del fork | `45cf43b521488674543dae0af719d1d55c2ec8a6` |

El [canal estable](https://facturascripts.com/DownloadBuild/1/stable) entregó
2026.8. Las [notas de 2026.9](https://github.com/NeoRazorX/facturascripts/releases/tag/v2026.9)
la presentan como beta. Para 2026.7 y 2026.8 se comprueban los ZIP originales
por SHA-256. Composer bloquea hoy la resolución de PHPMailer 6. Se conserva
el mínimo sin desactivar las comprobaciones de Composer. La comparación de
`Core` de ambos ZIP con sus etiquetas solo difiere en dos README omitidos.

## Métricas y comprobaciones

Ejecutar `php bin/metrics.php ruta/al/ZIP`. Cuenta las líneas físicas, incluidos
comentarios y blancos, de los ficheros distribuidos. Las sustituciones usan
el alias `Core…`, las extensiones se cuentan en `Extension/Controller` y los
métodos públicos de `Lib` incluyen los de uso interno. El contrato de terceros
sigue siendo `multicompany.json` v1. El plugin no añade dependencias externas.

| ZIP | PHP | Líneas PHP | Líneas JS | Modelos sustituidos | Bibliotecas sustituidas | Extensiones | Tablas | Métodos públicos Lib | Bytes |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 0.6 publicado | 52 | 5998 | 123 | 11 | 3 | 4 | 1 | 116 | 127184 |
| 0.6 empaquetado reproducible | 52 | 5998 | 123 | 11 | 3 | 4 | 1 | 116 | 119982 |
| Empaquetado sin las cuentas públicas en README | 52 | 5998 | 123 | 11 | 3 | 4 | 1 | 116 | 118482 |
| Catálogo y fichas compartidas, antes de los selectores de documentos | 59 | 6331 | 123 | 15 | 3 | 4 | 2 | 121 | 125659 |

SHA-256 del publicado `eee86514689ae80f955f4f3b7e853dbb731159ca8d37c8044ce4a0c8ed5b9d8d`.
Dos compilaciones en husos distintos dieron el mismo ZIP. Comparados los 78
archivos descomprimidos con el publicado, coinciden byte a byte. Pasaron
`Test/release/release-check-test.sh` y `actionlint`.

El [PR 6](https://github.com/erseco/facturascripts-plugin-MultiCompany/pull/6)
también retira de la distribución la guía de contribución y traslada las
credenciales públicas del README a la documentación de desarrollo. Se
comprobó el rechazo de un ZIP con las credenciales reintroducidas. El arranque
por consola de los ZIP oficiales requiere generar antes las clases de
`Dinamic` con `Plugins::deploy()`. Las dos instalaciones limpias pasaron
las 18 pruebas de contexto con 82 aserciones cada una en MariaDB 12.3.4 y
PHP 8.4. Las pruebas usaron el código del plugin 0.6 y las dependencias de
cada distribución.

| Ciclo | Docker con HTTP | MySQL, PHP 8.3 | SQLite | Playwright | Cobertura PHP |
|---|---:|---:|---:|---:|---:|
| [0.6](https://github.com/erseco/facturascripts-plugin-MultiCompany/actions/runs/50182764165) | 519 s | 305 s | 77 s | 74 s | 92,64 % |
| [PR 6, 68b4e1c](https://github.com/erseco/facturascripts-plugin-MultiCompany/actions/runs/50267137900) | 396 s | 305 s | 79 s | 58 s | 92,64 % |

Duración del paso de ejecución en Actions, sin descargar dependencias. Los
dos trabajos MySQL usaron f45623a. Los tiempos dependen del ejecutor. En el
PR 6 pasaron 235 pruebas con 8991 aserciones en Docker y 15 en Chromium.
MySQL y SQLite ejecutaron 186 casos y omitieron los 49 que requieren HTTP.
El umbral del 90 % se comprueba en el trabajo de MySQL.

### Catálogo por empresa

Se mantiene la propiedad compartida y se añade una relación explícita.
La [decisión 0010](adr/0010-catalogo-por-empresa.md) recoge la migración.
El selector por nombre de modelo de `CodeModel::all()` descarta las
condiciones del llamador en el núcleo. El caso de regresión devolvía cuatro
clientes en lugar de dos en 2026.7. Al usar la tabla nativa con sus columnas
se respetan la asociación y las condiciones. Pasaron 3 pruebas con 123
aserciones en 2026.7 y las 6 con HTTP y 255 aserciones en f45623a sobre
MariaDB 12.3.4. Las dos ejecuciones iniciales con PHP en el anfitrión y
MariaDB en Docker agotaron el tiempo en una petición distinta cada vez.
Se mantuvo el mismo límite de 30 segundos y pasó la ejecución completa
con ambos servicios dentro de la misma red local de Docker.

La demo conserva las tres fichas comunes y crea otras tres propias por
empresa. La comprobación de idempotencia incluye los 24 vínculos. Pasaron
26 pruebas de catálogo, políticas, vistas y demo con 395 aserciones. Los
tres recorridos en Chromium vincularon y desvincularon la misma ficha como
usuario con dos empresas, y comprobaron su permanencia en la de origen.
Para la copia de desarrollo se instalaron las dependencias de interfaz
de `package.json`, necesarias para las ventanas de confirmación nativas.

## Decisiones y tareas pendientes

El aviso del núcleo ya cubre los selectores anteriores a 2026.7. Véase la
[matriz de actualización](../SECURITY.md). No se propone duplicarlo. Los tres
avisos del plugin figuran publicados sin identificador CVE en la API.
La API consultada no acredita si hay solicitudes pendientes.

1. Validar altas, asociaciones y recuperación del catálogo por empresa. Los
   modelos del núcleo no tienen empresa. Un documento o el stock no acreditan
   por sí solos la pertenencia de una ficha nueva o de un producto agotado.
2. Comprobar listas, búsquedas, modales, exportación, cambios de empresa y
   operaciones de documentos con datos sintéticos.
3. Contrastar las propuestas de núcleo y probar cada integración independiente.
4. Probar ambas demos, instalaciones y actualizaciones antes de recomendar 1.0.
   Registrar las pruebas y enlaces a PR a medida que se completen.
