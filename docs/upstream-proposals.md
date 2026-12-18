# Propuestas para el núcleo de FacturaScripts

Revisión del 18 de diciembre de 2026 sobre
[`5073ee9`](https://github.com/NeoRazorX/facturascripts/tree/5073ee9d89385ad42649558cd465b500fdf58db7).
Las cinco propuestas iniciales siguen sin estar disponibles en esta revisión.
El plugin funciona con la distribución oficial desde 2026.7.

## 1. `RowActions::removeButton()` y `RowFooter::removeButton()`

**Ahora.** `RowActions` y `RowFooter` tienen `addButton()` y
`addButtonGroup()`, pero no una forma de quitar un botón. Para ocultar a un
usuario restringido las acciones que la puerta le denegaría (biblioteca de
adjuntos, `generate-accounting-entries`, `look-for-gaps`,
`update-docs-address`), `CompanyScope::removeButtons()` entra en la propiedad
protegida `children` con `ReflectionProperty` y filtra el árbol a mano, también
dentro de los grupos.

El [PR 1883](https://github.com/NeoRazorX/facturascripts/pull/1883)
plantea otra forma de retirar botones. Antes de sustituir el recorrido actual
hay que comprobar también los grupos anidados y las filas de pie.

**Propuesta.**

```php
// Core/Lib/Widget/RowActions.php y RowFooter.php
public function removeButton(string $action): void
// quita el botón y, en los grupos, el botón hijo con esa acción;
// un grupo que se queda vacío desaparece
```

**Qué sobra en el plugin.** `CompanyScope::removeButtons()` (unas 25 líneas)
y su dependencia de la estructura interna de `children`, que puede cambiar sin
aviso entre versiones del núcleo.

**Prueba.** Una vista con un botón suelto y otro dentro de un grupo: tras
`removeButton()` ninguno se pinta y el grupo vacío no queda.

## 2. `update-docs-address` en una transacción y con filtro ampliable

**Ahora.** `EditCliente::updateDocsAddressAction()` reescribe la dirección de
todos los documentos editables del cliente, de todas las empresas, guardando
uno a uno sin transacción. Si un guardado falla, los anteriores quedan
guardados y se avisa de «aplicado con errores». MultiCompany no puede acotar la
consulta, así que trata la acción como administrativa:
`ActionPolicy::spansOtherCompanies()` cuenta antes los documentos de otras
empresas y la deniega si hay alguno, para que la guarda de escritura no la
detenga a medias.

**Propuesta.**

- Envolver el bucle en `beginTransaction()` / `commit()`, con `rollback()` en
  el primer fallo: todo o nada.
- Construir los filtros en un método protegido
  (`updateDocsAddressWhere(): array`), que una extensión pueda ampliar con
  `Where::eq('idempresa', …)`.

**Qué sobra en el plugin.** La rama `update-docs-address` de
`spansOtherCompanies()` y la entrada de `ADMIN_ACTIONS`: un usuario restringido
podría usar la acción en su empresa.

**Prueba.** Un cliente con documentos editables en dos empresas y un guardado
que falla: no cambia ningún documento; con el filtro ampliado solo cambian los
de la empresa activa.

## 3. Generación masiva de asientos con filtro ampliable

**Ahora.** `ListBusinessActionTrait::generateAccountingEntriesAction()` ya es
transaccional, pero toma las facturas pendientes de todas las empresas con
filtros fijos (`idasiento` nulo, último año, total distinto de cero) y solo
descarta las ajenas con `checkOwnerData()`, que mira el usuario, no la empresa.
MultiCompany la deniega a los usuarios restringidos si hay facturas pendientes
de otra empresa (`spansOtherCompanies()`), porque si no la guarda de escritura
la pararía a mitad y se desharía todo.

**Propuesta.** Sacar los filtros a un método protegido
(`generateAccountingEntriesWhere($model): array`) que una extensión pueda
ampliar, igual que en la propuesta 2.

**Qué sobra en el plugin.** La rama `generate-accounting-entries` de
`spansOtherCompanies()` y su entrada en `ADMIN_ACTIONS`.

**Prueba.** Facturas pendientes en dos empresas: con el filtro de la empresa
activa solo se contabilizan las suyas y las otras siguen sin asiento.

## 4. Regenerar `idasiento` sin perder el asiento anterior

**Ahora.** `InvoiceTrait::onChangeTotal()` borra el asiento de la factura y
después genera uno nuevo. Si el borrado funciona y la generación falla (por
ejemplo, porque falta una subcuenta en el ejercicio o porque una guarda de
empresa rechaza el asiento nuevo), la factura se queda sin asiento y el error
se ve como un aviso. MultiCompany comprueba aparte que el asiento nuevo sea del
mismo ejercicio y empresa (`CompanyWritePolicy`, ramas de `idasiento`), y su
rechazo deja la factura en ese estado intermedio.

**Propuesta.** Generar primero el asiento nuevo y borrar el anterior solo si el
nuevo se ha guardado, todo dentro de una transacción. Si falla, la factura
conserva su `idasiento` anterior y el guardado devuelve `false`.

**Qué sobra en el plugin.** Nada de código, pero desaparece un caso en el que
una denegación de MultiCompany deja contabilidad a medias.

**Prueba.** Una factura contabilizada cuyo cambio de total no puede generar
asiento: el asiento anterior sigue existiendo y la factura lo conserva.

## 5. Contexto de empresa explícito para las tareas programadas

**Ahora.** El núcleo no tiene un concepto de «empresa en la que corre una
tarea». Un documento toma la empresa de su almacén (`setWarehouse()`) y de ella
el ejercicio y la numeración, que basta para las tareas que solo crean
documentos. MultiCompany añade:

- `CompanyGate::detachUnattended()`: el cron web corre sin la empresa del
  navegador;
- `CompanyContext::runFor()`: una tarea puede correr en una empresa concreta
  con las guardas de la web.

**Propuesta.** Un parámetro opcional de empresa en `WorkQueue` y `CronJob`
(`idempresa` en el trabajo) que el núcleo publique durante la ejecución, por
ejemplo con `Session::set('idempresa', …)` y su restauración al terminar.
Los plugins de empresa leerían esa clave en lugar de su propio contexto.

**Qué sobra en el plugin.** `detachUnattended()` y gran parte de `runFor()`
(unas 40 líneas), y los plugins hermanos no necesitarían conocer
MultiCompany para programar tareas de una empresa.

**Prueba.** Dos trabajos encolados, uno por empresa, crean cada uno su factura
con la serie, el ejercicio y la numeración de su empresa, y un fallo en el
primero no cambia la empresa del segundo.

## 6. Selectores de artículos de ventas y compras

Los dos controladores de AjaxForms llaman directamente a los modales del
núcleo. Las consultas de productos se construyen en SQL y se paginan antes
de entregar el resultado a las extensiones. Filtrar después puede dejar
una página vacía aunque existan artículos válidos.

El [PR 2113](https://github.com/NeoRazorX/facturascripts/pull/2113) propone
usar las clases dinámicas y recibir condiciones `Where` antes de paginar.
El cambio es genérico y la lista de condiciones queda vacía por defecto.
Está pendiente de revisión. MultiCompany conserva la adaptación local de
los controladores y las consultas para las versiones oficiales.

Al incorporar el punto de extensión, se podrán retirar las adaptaciones de
renderizado y búsqueda de producto cuando lo admita la versión mínima. Se
necesitará seguir acotando el historial de precios por empresa, las referencias
de proveedores y la caché de clientes recientes. Las pruebas deben conservar
los filtros de familia, fabricante, referencias, permisos de agente y almacén,
tanto al abrir el documento como al buscar desde una ventana ya abierta.

La propuesta se probó en la revisión `15a8afb` del fork, basada en
`f45623a`. La ejecución completa del núcleo registró 1.759 pruebas,
67.600 aserciones y cuatro omisiones. Pasaron también PHPCS y PHPStan.

Se comprobó además la propuesta en `5073ee9` con un complemento de
prueba que solo implementa `productFilters()`. El formulario inicial y la
búsqueda de artículos de ambos tipos de presupuesto devolvieron dos
referencias sin el complemento, una después de activarlo y dos al retirarlo.

## 7. Exportación a XLS de un documento sin numerar

Una factura nueva puede devolver una descripción nula. El exportador exige
un título de texto, aunque ya dispone de un nombre por defecto para títulos
vacíos. El [PR 2114](https://github.com/NeoRazorX/facturascripts/pull/2114)
convierte ese valor a texto en la llamada existente y añade una prueba que
comprueba la hoja del libro generado.

La prueba falló en `bcf1acc`. Con `645101a` pasaron 23 casos y 230
aserciones del núcleo, PHPCS y PHPStan. Se verificaron también las
[vistas y exportaciones HTTP](native-audit.md#errores-conocidos-del-núcleo).
La propuesta sigue independiente del plugin. Instalar MultiCompany no
sustituye el exportador XLS de FacturaScripts.

## 8. Adjuntos al borrar asientos dentro de una transacción

El [PR 2115](https://github.com/NeoRazorX/facturascripts/pull/2115) resuelve
un caso de inicialización diferida en el desarrollo 2026.91. En una base
mínima sin complementos, al retirar una factura con asiento se intentaba
crear la tabla de relaciones de adjuntos durante la transacción. También
falló al borrar directamente un asiento dentro de la transacción del
llamador. El asistente habitual prepara esa tabla al finalizar.

La propuesta reutiliza una misma consulta en el borrado y la regeneración.
Si la tabla todavía no existe, el asiento no puede tener vínculos. La
operación respeta la transacción del llamador y conserva los archivos.
Sobre `5073ee9`, con la corrección `0462449`, pasaron las pruebas del
núcleo con 1.762 casos, 67.617 aserciones y cuatro omisiones, además de
PHPCS y PHPStan. Se probaron juntos los tres cambios en una copia de ese
núcleo, con 26 pruebas y 234 aserciones. Los ZIP oficiales y las pruebas
del plugin se verificaron por separado sin las tres modificaciones.

## Métricas históricas de código de producción

Código PHP de `Lib`, `Controller`, `Model`, `Extension` e `Init.php`, sin el
código de demostración. «Código» excluye líneas vacías y comentarios.

| Versión | Ficheros | Líneas | Código |
|---|---|---|---|
| 0.4 | 48 | 5193 | 3619 |
| 0.5 | 49 | 5543 | 3845 |
| 0.6 | 52 | 5940 | 4104 |

La 0.6 añade unas 260 líneas de código. Se reparten entre:

- acotar las listas de opciones, el selector de subcuentas, los formatos y el
  menú (las correcciones de seguridad);
- validar y diagnosticar el contrato `multicompany.json`;
- el contexto de las tareas programadas.

Las propuestas 1, 2, 3 y 5 quitarían unas 110 líneas.

La [comparativa desde el ZIP publicado](desarrollo-1.0.md) usa un recuento
reproducible que incluye el código de ejecución distribuido en otras rutas.
