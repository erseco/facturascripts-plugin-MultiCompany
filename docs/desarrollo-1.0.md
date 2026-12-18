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
