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
| Desarrollo 2026.91 tras sincronizar la corrección de ReciboCliente | `bcf1acc56aae543f8cbe7a6c82aae8adc1f35b37` |
| Desarrollo 2026.91 tras actualizar QR, PDF y datos de República Dominicana | `5073ee9d89385ad42649558cd465b500fdf58db7` |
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
| Selección en documentos y almacén | 65 | 6741 | 123 | 16 | 7 | 4 | 2 | 126 | 133339 |
| Existencias por almacén y demo comercial | 65 | 6743 | 123 | 16 | 7 | 4 | 2 | 126 | 133245 |
| Registros relacionados por dos claves | 65 | 6750 | 123 | 16 | 7 | 4 | 2 | 126 | 133339 |
| Selector en controladores de plantilla | 66 | 6776 | 123 | 16 | 7 | 4 | 2 | 127 | 133968 |
| Preparación de dependencias de la primera alta | 66 | 6776 | 123 | 16 | 7 | 4 | 2 | 127 | 133861 |
| Revisión estática y preparación de vistas | 66 | 6793 | 123 | 16 | 7 | 4 | 2 | 127 | 134147 |
| Protección del inventario y primera verificación del flujo | 66 | 6846 | 123 | 16 | 7 | 4 | 2 | 129 | 134926 |
| Candidata inicial con guía y selector móvil | 66 | 6846 | 123 | 16 | 7 | 4 | 2 | 129 | 129474 |
| 1.0 con los pasos del asistente | 66 | 6846 | 123 | 16 | 7 | 4 | 2 | 129 | 129586 |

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
| [PR 7, 9c9999c](https://github.com/erseco/facturascripts-plugin-MultiCompany/actions/runs/50274524581) | 524 s | 307 s | 59 s | 77 s | 92,39 % |
| [PR 8, 1849e68](https://github.com/erseco/facturascripts-plugin-MultiCompany/actions/runs/50274583123) | 414 s | 279 s | 100 s | 107 s | 92,63 % |

Duración del paso de ejecución en Actions, sin descargar dependencias. Los
trabajos MySQL usaron f45623a. Los tiempos dependen del ejecutor. En el
PR 6 pasaron 235 pruebas con 8991 aserciones en Docker y 15 en Chromium.
MySQL y SQLite ejecutaron 186 casos y omitieron los 49 que requieren HTTP.
El umbral del 90 % se comprueba en el trabajo de MySQL. Docker ejecutó
241 pruebas y 9285 aserciones en el [PR 7](https://github.com/erseco/facturascripts-plugin-MultiCompany/pull/7)
y 247 con 9447 en el [PR 8](https://github.com/erseco/facturascripts-plugin-MultiCompany/pull/8).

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

El [PR 7](https://github.com/erseco/facturascripts-plugin-MultiCompany/pull/7)
incluye el ajuste de la instalación por consola. En la primera ejecución
la demo intentó crear vínculos antes de que la primera petición HTTP
ejecutase la actualización del plugin. Ahora usa `Init::update()` antes de
crear datos. Se verificaron 24 asociaciones en una base nueva con el núcleo
aprovisionado. La prueba de Chromium pasó también en Actions.

### Selección en documentos

En `f45623a` AjaxForms abría una lista de clientes distinta del listado
principal y reutilizaba la caché del usuario al cambiar de empresa.
Se limita la consulta de las ventanas y se conserva la comprobación global
de duplicados por NIF. El último precio de venta usa solo las facturas de
la empresa activa. La selección por referencia de proveedor requiere tanto
el producto como el proveedor en el catálogo. Las cabeceras nativas ya
filtran las formas de pago y los almacenes de documentos guardados.
Para el alta, `CompanyFormBinding` completa el campo nativo de almacén.

En MariaDB con `f45623a` pasaron 21 pruebas con 1587 aserciones, incluidos
los formularios abiertos antes del cambio. Chromium comprobó los dos
recorridos de selección con el usuario de dos empresas. Se reprodujo el
problema del almacén antes del cambio también en SQLite. El [PR 2113 del
núcleo](https://github.com/NeoRazorX/facturascripts/pull/2113) permitiría
reducir la adaptación cuando llegue a una versión oficial compatible.
En la rama del núcleo pasaron las 39 pruebas seleccionadas con 388
aserciones, el análisis de PHPStan y el control de estilo.

### Existencias y documentos de ejemplo

El recorrido con dos empresas mostró que se denegaba la pestaña de
existencias antes de aplicar el filtro de almacenes. Se habilitó la vista
de lectura `StockProducto` con el filtro existente y se retiraron los
totales globales de variante y sus opciones de ordenación y filtrado
para usuarios restringidos. La prueba HTTP del CSV de existencias pasó
con 22 aserciones en f45623a. También pasaron 23 pruebas específicas
en MariaDB y 22 en SQLite, con 366 y 291 aserciones respectivamente.

La demo utiliza el numerador, las líneas, el cálculo y los recibos del
núcleo. En una instalación desechable se comprobó dos veces la presencia
de cuatro empresas, 24 asociaciones, cuatro presupuestos, cuatro pedidos,
ocho facturas, cuatro registros de stock y cuatro pagos de compra.
Retirar la demo eliminó los documentos, el stock y las asociaciones
de prueba y conservó la empresa inicial. Base recibe personalización
y datos contables, por lo que la demo solo se debe utilizar en pruebas.
Pasaron los 21 recorridos en Chromium con MariaDB y 35 pruebas con HTTP
y 716 aserciones en el ZIP oficial 2026.7.

La [CI del PR 9](https://github.com/erseco/facturascripts-plugin-MultiCompany/actions/runs/50277802440)
pasó 250 pruebas HTTP con 9620 aserciones en Docker en 527 s y 21 casos
en Chromium en 87 s. Con PHP 8.3 y MySQL sobre `f45623a` se ejecutaron
250 casos, 54 de ellos omitidos por requerir HTTP, con 1829 aserciones
y un 92,64 % de cobertura de líneas (1586 de 1712) en 246 s.

### Integración de complementos

- [CommandPalette 18](https://github.com/erseco/facturascripts-plugin-CommandPalette/pull/18),
  `2a11377`. El atajo de alta comprueba el menú nativo y el permiso de
  actualización de la ficha. Pasaron 29 pruebas de JavaScript y 16 de PHP.
- [QuickCreate 24](https://github.com/erseco/facturascripts-plugin-QuickCreate/pull/24),
  `4d52229`. Almacenes y ejercicios propios, permisos de alta y escritura
  transaccional. Pasaron 154 pruebas PHP con 413 aserciones y 83 de JS.
  La cobertura PHP local sobre `f45623a` fue del 95,28 %. En Chromium se
  verificaron el cambio de empresa y el formulario antiguo. En MariaDB se
  comprobaron las siete unidades del alta en el almacén activo y las
  subcuentas creadas en AT26. Las dos ramas pasaron su CI.
- ServiceRenewals necesita dos relaciones para llegar desde una
  notificación hasta el titular de la suscripción. Se conserva el formato
  v1 y se reutiliza el filtro del padre. Una prueba con dos empresas
  mostró la mezcla de notificaciones antes del cambio. Las comprobaciones
  posteriores cubren también escrituras, ciclos y rutas demasiado largas.
  En `f45623a` pasaron 32 pruebas y 912 aserciones con HTTP. En el mínimo
  2026.7 y en SQLite pasaron 17 de 20 pruebas en cada motor, con 349 y
  363 aserciones. Las tres omitidas en ambos casos requieren HTTP.

## Integración y compatibilidad del selector

La [CI del PR 10](https://github.com/erseco/facturascripts-plugin-MultiCompany/actions/runs/50282648291)
pasó con la relación de dos niveles. Se completaron otras dos integraciones
independientes y se validaron las cuatro juntas sobre 2026.8 en Docker.

- [ServiceRenewals 16](https://github.com/erseco/facturascripts-plugin-ServiceRenewals/pull/16),
  `682ad68`. La renovación fija la empresa de los documentos y del cron.
  La actualización conserva la suscripción y el ciclo. Solo se asigna
  automáticamente si existe una única empresa. En las demás instalaciones
  el administrador resuelve las pendientes. Pasaron 121 pruebas con 803
  aserciones, 91,14 % de cobertura en `f45623a` y la
  [CI](https://github.com/erseco/facturascripts-plugin-ServiceRenewals/actions/runs/50285329170).
- [ModelosIGIC 16](https://github.com/erseco/facturascripts-plugin-ModelosIGIC/pull/16),
  `e7b1446`. La prueba de dos empresas en un mismo trimestre contaba
  cuatro facturas en vez de dos antes de acotar las operaciones por
  ejercicio. En `bcf1acc` pasaron 160 pruebas con 1574 aserciones, incluido
  el esquema XML, 95,44 % de cobertura y la
  [CI](https://github.com/erseco/facturascripts-plugin-ModelosIGIC/actions/runs/50290726274).
  Los importes de prueba no certifican el cumplimiento tributario.
- El selector rechazaba cambios desde Modelo425 en 2026.8. Antes de
  `f637dff19` los controladores de plantilla pueden dejar vacía la semilla
  de usuario. Para el selector se crea el token con la clase nativa y la
  sesión actual y se restaura la semilla al terminar. Las demás acciones
  conservan sus propios tokens. Se eliminó una segunda bandera de carga de
  los controles de escritura porque solo se registran desde `Init::init()`,
  que ya impide una segunda carga. Pasaron 49 pruebas con 514 aserciones
  tanto en 2026.7 como en `bcf1acc` y los seis escenarios Chromium del
  conjunto en Docker 2026.8 (3 min 36 s).
- El [PR 2113](https://github.com/NeoRazorX/facturascripts/pull/2113) pasó
  la batería del núcleo sobre `f45623a` con 1759 casos, 4 omitidos y 67 600
  aserciones. El [PR 2114](https://github.com/NeoRazorX/facturascripts/pull/2114)
  prueba la hoja de cálculo de un documento nuevo sin código. Sobre
  `bcf1acc` pasaron 23 pruebas con 230 aserciones y 210 peticiones HTTP
  con 400 aserciones, sin permitir los cuatro errores de XLS conocidos.
  Son propuestas independientes. Las pruebas habituales usan el núcleo
  oficial sin esos cambios.

### Dos Playground con revisiones fijas

La revisión `957c295` fija las primeras configuraciones de ambas demos.
Con el [Playground 231](https://github.com/erseco/facturascripts-playground/pull/231)
se restauran los complementos después de recargar una base persistida. Antes
se conservaban sus datos, pero el selector respondía con 404. En el repositorio
del Playground pasaron 634 pruebas, 99,58 % de líneas, 14 casos de navegador
y la [CI](https://github.com/erseco/facturascripts-playground/actions/runs/50290908213).
Chromium abrió las dos URL remotas de estos JSON en la vista previa y conservó
una nueva asociación al reiniciar PHP y recargar la página (2 casos en 1 min
18 s). Una recarga forzada inmediata puede adelantarse a la escritura diferida
de IndexedDB. El reinicio con OPcache sí espera a que termine el guardado.

En `bcf1acc` pasaron también las pruebas de navegador del 425 y de
renovaciones. En Docker se comprobó en la base de datos que los ejercicios,
los almacenes y los documentos son de la misma empresa y que guardar desde
una pestaña antigua no genera otro borrador del 425.

### Instalaciones y actualización de los ZIP

El [PR 11](https://github.com/erseco/facturascripts-plugin-MultiCompany/pull/11)
añade las dos demostraciones. A diferencia del entorno con datos de prueba,
un núcleo vacío crea tablas al guardar la primera ficha. Al instalar el ZIP
con `Plugins::add()` se reprodujeron dos errores con la transacción abierta,
primero al crear los atributos de la variante del producto y después al
crear el contacto del cliente. El instalador de `Contacto` prepara también
clientes y proveedores. El de `Stock` prepara productos, variantes y atributos.
Se conservan las transacciones y se delega esa preparación en los dos modelos.

Se verificaron los ZIP de [0.5](https://github.com/erseco/facturascripts-plugin-MultiCompany/releases/tag/0.5)
(`166addb1eb0f5ef2aebf0d34c1c967485931ce13ab5fdb6b4da2c7dbdb838395`)
y 0.6 (huella al inicio del registro). Pasaron las tres rutas, instalación
vacía, actualización de 0.5 y actualización de 0.6, en cada entorno.

| Núcleo | Entorno |
|---|---|
| 2026.7 y 2026.8 | ZIP oficial con dependencias incluidas, PHP 8.3 y MariaDB 12.3.4 |
| 2026.91 en `bcf1acc` | PHP 8.3, MariaDB 12.3.4 |
| 2026.91 en `5073ee9` | PHP 8.3, MariaDB 12.3.4 y php-qrcode 5.0.5 |
| Imagen de desarrollo con 2026.8 | Docker, PHP 8.4 y MariaDB |

`Test/release/package-test.php` verifica la primera alta de cada tipo,
la conservación del usuario restringido y su asignación, las tres fichas
anteriores sin asociaciones arbitrarias, la recuperación manual y un segundo
`update()` conservando los enlaces. Cada instalación y su verificación usan
procesos distintos. En `bcf1acc` pasaron 23 casos con 669 aserciones y HTTP.
En SQLite se ejecutaron 20 de esos casos con 540 aserciones y se omitieron
los 3 que requieren HTTP.

### Análisis estático y revisión de las vistas

En la [CI del PR 11](https://github.com/erseco/facturascripts-plugin-MultiCompany/actions/runs/50294208173)
pasaron 252 casos en Docker con 9638 aserciones (656 s). Chromium completó 21
escenarios en solitario (97 s) y 6 con los otros complementos (40 s incluyendo
la instalación). Con PHP 8.3 y MySQL sobre `5073ee9` se cubrieron 1593 de
1721 líneas (92,56 %, 348 s). Tanto en MySQL como en SQLite (`45cf43b`,
65 s) pasaron 198 casos con 1847 aserciones y se omitieron los 54 que
necesitan HTTP. El [PR 12](https://github.com/erseco/facturascripts-plugin-MultiCompany/pull/12)
unifica el arranque en CI. Se corrigió la ruta de Compose para que funcione
también desde el directorio de Playwright.

Se probó PHPStan 2.4.0 en el núcleo desplegado `5073ee9`. El nivel 3 cubre
el código de `Controller`, `Lib`, `Model` y `Init.php` sin excepciones ni
lista de errores previos. Las extensiones dependen de la vinculación de
cierres a otra clase mediante `ExtensionsTrait`, que da acceso a sus
miembros protegidos. PHPStan evalúa esas referencias sobre la clase que
devuelve el cierre. La CI comprueba esas extensiones con modelos, HTTP
y Chromium. En el nivel 4 se dan también por imposibles ramas de compatibilidad
con 2026.7 y la vista de existencias por los tipos declarados en el núcleo.

Se retiraron una función privada de ejercicio sin llamadas, dos argumentos
sobrantes de `Session::get()`, un campo que corresponde al contacto y una
comparación redundante. Se separó la parte de la consulta que usa atributos
exclusivos de ventas o de compras. El contexto se obtiene antes de recorrer
las vistas y se comprueba la visibilidad de botones agrupados tanto al pie
como en la cabecera con los dos componentes nativos. Pasaron 71 pruebas en
2026.7 (874 aserciones) y en `f45623a` (888 aserciones), ambas con HTTP.
En SQLite se ejecutaron 68 de los 71 casos, con 759 aserciones y las tres
omisiones de HTTP. PHPCS validó los 116 archivos de la selección PHP.

### Revisión del catálogo y del inventario

En la [CI de instalación y actualización](https://github.com/erseco/facturascripts-plugin-MultiCompany/actions/runs/50296935512)
pasaron los 252 casos de Docker (9.638 aserciones, 566 s) y 21 + 6 escenarios
de navegador. El trabajo de PHP 8.3 y MySQL sobre `5073ee9` duró 200 s y cubrió
1.592 de 1.720 líneas (92,56 %). En SQLite se omitieron los 54 casos HTTP.

Al revisar una ficha como usuario, el título «comunes a todas las empresas»
no indicaba qué listado se estaba viendo. Ahora se distingue el catálogo
de la empresa, el catálogo completo y la ficha compartida. La búsqueda
por nombre en el catálogo completo y los cambios de vínculo se comprobaron
en Chromium para clientes, proveedores y productos (6 escenarios, 43 s).

En 2026.7 y en `5073ee9`, `Producto::test()` da de baja el inventario
de todas las empresas al marcar «Sin stock». Tampoco pasan por el guardado
del modelo de stock las bajas en cascada de productos o variantes. El caso
de siete unidades de otra empresa falló antes del cambio. La comprobación
por almacén conserva las unidades incluso si se quitó la asociación. En la
empresa que posee el único stock se mantiene la operación nativa.

Pasaron 34 pruebas sobre el ZIP 2026.7 con HTTP (466 aserciones), 30 sobre
SQLite (326 aserciones y tres omisiones HTTP), PHPStan y PHPCS. La primera
ejecución completa local en `5073ee9` detectó tres diferencias. El cierre
de sesión redirige desde `d0ff38772`, así que ahora se verifica el destino y
se comprueba el formulario y la nueva selección. El servidor de pruebas se
ajustó para evitar el doble búfer del cron y servir la muestra sintética
estática de la migración de 0.1. Los tres casos y el de inventario pasaron
con 198 aserciones. Se exige además la eliminación del archivo de prueba.

El ZIP de esta iteración tiene 134.926 bytes, 66 archivos PHP con 6.846
líneas, 123 líneas JS, 16 sustituciones de modelos y 7 de bibliotecas,
4 extensiones de controlador, 2 tablas y 129 métodos públicos en `Lib`.
Las dependencias de ejecución siguen siendo las del núcleo.

### Preparación de la publicación

En la [CI de PHPStan](https://github.com/erseco/facturascripts-plugin-MultiCompany/actions/runs/50297733490)
pasaron 253 casos con 9.648 aserciones en Docker (657 s), 21 escenarios
de Chromium y 6 con los complementos. En PHP 8.3 y MySQL sobre `5073ee9`
se cubrieron 1.594 de 1.720 líneas (92,67 %, 249 s de pruebas).

La publicación valida la última ejecución de CI del mismo commit en
`main`, genera las notas de la sección de la versión y muestra la huella
del ZIP. Se fijaron las acciones y el esquema del Playground por commit y se
comprobó el SHA-256 de actionlint con la lista de su publicación. El flujo
solo utiliza las credenciales de la forja en los pasos que las necesitan.
La acción de GitHub no reemplaza archivos. Los datos se comprueban después
de cada paso externo según [el procedimiento de publicación](../CONTRIBUTING.md).

Pasaron 36 casos con GitHub y la forja simulados. Al probar los paquetes
se comprobó que un JSON ilegible podía pasar por el estado de salida del
último proceso de una tubería y que se comparaba el punto de la versión
como una expresión regular. Ahora se valida el contrato del propio ZIP
y se compara la versión literal. El original se acepta. Se rechazan las
cinco copias con credenciales, código de demostración, JSON ilegible,
controlador ausente o versión incorrecta. Las reconstrucciones con hora
de Honolulu y de Tokio coinciden. No se ha ejecutado una publicación real.
Sin cambios de ejecución respecto a la iteración anterior.

### Selección en móvil y altas nativas

La [CI del PR 15](https://github.com/erseco/facturascripts-plugin-MultiCompany/actions/runs/50301371282)
pasó en Docker (254 pruebas, 9.667 aserciones, 674 s), SQLite (101 s) y
MySQL con PHP 8.3 y el núcleo `5073ee9` (162 s, 92,73 % de 1.734 líneas).
Las dos últimas ejecuciones omiten las 54 pruebas HTTP que sí ejecuta
Docker. Playwright pasó 21 y 6 pruebas (112 y 42 s). Los ZIP de ese
commit generados en Linux y macOS coinciden en los 64 dígitos del SHA-256.
La validación local con HTTP sobre ese núcleo y MariaDB pasó las 254
pruebas, 9.681 aserciones, en 18 min 29 s (92,33 %). Los 95 controladores
de la revisión nativa conservan las cuatro excepciones de Excel documentadas.

Al revisar el menú con los complementos activos, el nombre se ocultaba en
móvil y el selector quedaba fuera del área visible en una tableta. Se
permite una segunda fila en la barra y el desplegable se ajusta al ancho.
Se midieron 15 tamaños en Chromium. Las pruebas verifican el nombre activo
y el menú a 320, 390 y 768 píxeles y el cambio de empresa a 320 píxeles.

Se dio de alta un cliente, un proveedor y un producto en las fichas nativas
y se comprobó su única asociación en la base de datos. Cancelar un cambio
conservó el producto sin guardar. Al cambiar desde otra pestaña, la ficha
anterior recibió un 403 y no se creó el producto. Pasaron 23 pruebas de
navegador en 2 min 48 s y 6 con los complementos en 29,6 s en la instalación
aislada con los cuatro activos. Esta iteración solo cambia CSS, pruebas y
documentación. Se mantienen los recuentos de PHP y JavaScript de producción.

### Candidata 1.0

El [PR 16](https://github.com/erseco/facturascripts-plugin-MultiCompany/pull/16)
incluye el ajuste de móvil. Se ha revisado la guía desde la perspectiva de
una instalación vacía y de una actualización. La [arquitectura](architecture.md)
explica qué prueba permite decidir si se puede retirar cada adaptación.
Subir el mínimo a 2026.8 retiraría una diferencia en la búsqueda por palabras,
pero seguiría siendo necesario acotar las consultas de los diálogos. Las
versiones examinadas mantienen esa limitación. Se conserva 2026.7.

Se probaron las cinco versiones publicadas, siempre con una base nueva para
cada ruta y el ZIP original verificado. El instalador nativo recibió el ZIP
de 1.0. Se conservan el usuario, su condición de cuenta restringida,
su asignación y las tres fichas sin duplicados. Se verifica la recuperación. Un segundo despliegue conserva
las nuevas asociaciones. Las huellas de las cinco versiones se fijaron
en la [matriz de instalación de CI](../.github/workflows/ci.yml).

| FacturaScripts con PHP 8.3 y MariaDB 12.3.4 | Vacía | 0.1 | 0.2 | 0.4 | 0.5 | 0.6 |
|---|---|---|---|---|---|---|
| ZIP oficial 2026.7 | Pasa | Pasa | Pasa | Pasa | Pasa | Pasa |
| ZIP oficial 2026.8 | Pasa | Pasa | Pasa | Pasa | Pasa | Pasa |
| 2026.91 en `5073ee9` | Pasa | Pasa | Pasa | Pasa | Pasa | Pasa |

El paquete de 129.474 bytes se obtuvo dos veces en husos distintos.
SHA-256 `3a69a5260ce0c899e32b60eb35bd2ab8401e10177329346a5b6714597a56efe2`.
Pasaron las pruebas del flujo de publicación, ShellCheck y actionlint.
Se amplió el recuento de cobertura a todo el directorio de modelos de
producción. En la selección de pruebas con SQLite se ejecutaron las nueve
líneas nuevas computables de producto, variante y su unión. De los 64 casos,
55 pasaron con 565 aserciones y nueve quedan para HTTP.

### Prueba de los enlaces de la candidata

Las [dos configuraciones](demo.md) de `6601c80` fijan MultiCompany
en `3c372db091d4fbc6b7cfe86dca5c7b0fd166f866`. Las diferencias posteriores son
los JSON y los textos que permanecen fuera del ZIP. Se fijó también el esquema
del Playground en `cd3ab58`. La revisión de la guía de instalación incluye el
[manual de la forja](../.github/manual.md) y su [ficha](../.github/forja.md).

Se abrieron las dos URL remotas en Chromium y se consultaron los documentos,
los recibos, los asientos, las existencias y los catálogos de dos empresas.
Ambas instalaciones conservaron el vínculo creado al reiniciar PHP y recargar
(32,7 s y 37,1 s). El segundo entorno incluye los cuatro complementos de la
matriz de la guía. Se repitió la descarga del canal estable de FacturaScripts
y se obtuvo el mismo ZIP 2026.8, con SHA-256
`2f81209b39fba92eee5c64d17c07b5c5f3af8f0e2c462d96bc8f6b954a65da47`.

### Instalación por un usuario y primera factura

La [CI del PR 16](https://github.com/erseco/facturascripts-plugin-MultiCompany/actions/runs/50304492028)
pasó con 254 casos y 9.667 aserciones HTTP en Docker (664 s), 23 + 6
escenarios en Chromium (132 y 47 s), SQLite (77 s) y 92,73 % en PHP 8.3
con MySQL y el desarrollo `5073ee9` (229 s).

En la [primera ejecución del PR 17](https://github.com/erseco/facturascripts-plugin-MultiCompany/actions/runs/50306131607),
`859b2ea`, el trabajo de cobertura ya incluye todo el directorio de modelos
de producción. Se cubrieron 1.617 de 1.743 líneas (92,77 %, 328 s). Pasaron
las 254 pruebas de Docker (9.667 aserciones, 460 s), 23 + 6 escenarios
(99 y 32 s) y SQLite (89 s, 200 pruebas, 1.873 aserciones y 54 omisiones
HTTP). El SHA-256 de Linux coincidió con el ZIP de 129.474 bytes.
En la ejecución local de los 254 casos sobre MariaDB y `5073ee9` se
verificaron 9.681 aserciones. La revisión de 95 controladores hizo 3.342
peticiones y confirmó las cuatro excepciones de XLS ya documentadas.

Al ensayar una primera venta en una base mínima por consola faltaba la
tabla de secuencias. El último paso de `Wizard` prepara esos modelos. Se
completó el asistente en Chromium con bases independientes en 2026.7,
2026.8 y `5073ee9`. En las tres se instaló el ZIP sin datos de demo, se
creó un rol de facturación y se guardó una primera venta y una compra.
Se repitió la prueba de recuperación de vínculos en una actualización
de 0.6 a 1.0 sobre 2026.8. Se conservaron los seis vínculos de la primera
empresa y la segunda quedó con los tres elegidos. No había cuentas de demo.

El ZIP revisado modifica solo `README.md` y `CHANGELOG.md` para indicar
que se debe terminar el asistente. Ocupa 129.586 bytes y su SHA-256 es
`46d4e3bbf2c497bc3853a8d856ca3e2ea0e881cbb311abdd5a12dc41a5ce21a4`.
Se repitieron las 18 rutas de la matriz anterior. Se desplegó este ZIP en las
tres instalaciones del asistente y se cotejaron los 92 archivos de cada una.
Se emitieron las ventas, se registraron los cobros y pagos y se comprobaron
los seis PDF. Las facturas, los recibos y los doce asientos son de la misma
empresa en cada instalación. El debe y el haber se equilibran en 14,52 para
la venta y su cobro y en 24,20 para la compra y su pago.

Los [enlaces de la candidata](demo.md) se fijaron en el JSON de `11a2527`
con el plugin en `b425429470399967bd7e87e97f5320581d043ab4`. Las propuestas
[2113, 2114 y 2115](upstream-proposals.md) se probaron aparte. Los paquetes
oficiales no necesitan esos cambios.

## Decisiones y tareas pendientes

El aviso del núcleo ya cubre los selectores anteriores a 2026.7. Véase la
[matriz de actualización](../SECURITY.md). No se propone duplicarlo. Los tres
avisos del plugin figuran publicados sin identificador CVE en la API.
La API consultada no acredita si hay solicitudes pendientes.

1. Cotejar la última ejecución del [PR 17](https://github.com/erseco/facturascripts-plugin-MultiCompany/pull/17),
   el ZIP de Linux y los enlaces de las demos con la revisión de la guía.
   El resultado de la comprobación del último commit se registra en el PR.
2. Cuando el Playground incorpore el PR 231, volver a probar la persistencia
   en la dirección estable antes de retirar los enlaces de vista previa.
3. Obtener autorización para integrar. Esperar a la CI de `main` y comprobar
   su ZIP antes de etiquetar y publicar. El procedimiento y la recuperación
   se describen en [CONTRIBUTING.md](../CONTRIBUTING.md).
