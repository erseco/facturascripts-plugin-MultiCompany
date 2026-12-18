# Contrato de integración `multicompany.json` (versión 1)

Un plugin de FacturaScripts le dice a MultiCompany de quién son sus datos,
qué páginas funcionan dentro de una empresa y qué acciones propias ofrecen
mediante un archivo `multicompany.json` en su raíz.

- El archivo es opcional y **no crea ninguna dependencia**: sin MultiCompany
  nadie lo lee y el plugin funciona igual.
- La estructura está descrita en el
  [JSON Schema](multicompany.schema.json); `bin/check-declarations.php`
  comprueba un archivo sin necesidad de FacturaScripts.

```json
{
    "version": 1,
    "models": {
        "Example": "company",
        "ExampleLine": { "parent": "Example", "key": "idexample" },
        "ExampleDetail": { "parent": "ExampleLine", "key": "idline" },
        "ExampleCatalog": "shared",
        "ExampleSettings": "admin"
    },
    "controllers": {
        "ExampleDashboard": "company"
    },
    "actions": {
        "EditExample": ["custom-action"],
        "*": ["shared-action"]
    }
}
```

## `version`

Vale `1`.

- **Sin `version`:** el archivo se lee como versión 1. Así se leían en la 0.5,
  y la 0.5 ignora la clave, de modo que un plugin puede declararla ya.
- **Con una versión desconocida:** se ignoran todas las declaraciones del
  archivo, y además anulan las declaraciones iguales de otros plugins (consulta
  [Declaraciones inválidas y conflictos](#declaraciones-inválidas-y-conflictos)).
  Una versión futura nunca se interpreta con las reglas de esta.

## `models`: de quién son los datos

Nombre del modelo (la clase de `Model/`) → propiedad de sus registros.

| Valor | Significado | Requisito |
|---|---|---|
| `"company"` | Cada registro es de una empresa. | La tabla tiene `idempresa`; si no la tiene, debe tener `codejercicio`, y la empresa es la de ese ejercicio. Si no tiene ninguna de las dos, el modelo queda sin soporte. |
| `{"parent": "X", "key": "col"}` | La columna `col` apunta a la clave primaria de `X`. | Se admiten hasta dos relaciones con columnas reales. El último modelo debe tener `idempresa` o `codejercicio` y ser de empresa. Las referencias circulares quedan sin soporte. |
| `"shared"` | Datos comunes a todas las empresas. | — |
| `"admin"` | Datos de administración: solo los ven los administradores. | — |

Por ejemplo, una notificación puede referirse a un ciclo y este a una
suscripción con empresa. Desde MultiCompany 1.0, las consultas y las
escrituras siguen las dos relaciones. En 0.6 solo se sigue una. Un modelo
que necesite dos queda sin soporte en esa versión. La validación del JSON
comprueba la forma de la declaración. La comprobación de las columnas se
hace al cargar los modelos en FacturaScripts.

### Fichas compartidas y visibilidad

Declarar `shared` mantiene un modelo común. La declaración no crea una
relación de catálogo. Los vínculos de MultiCompany se reservan a los
modelos nativos `Cliente`, `Proveedor` y `Producto`. Las variantes siguen
al producto. Al crear esas fichas mediante los modelos de `Dinamic` con
empresa activa, el vínculo se guarda en la misma transacción de inserción.
Si el complemento abrió la transacción, debe deshacerla al fallar el alta.

Para ofrecer una ficha, usa las vistas y los selectores nativos compatibles.
Las llamadas generales a `Model::all()` conservan su alcance original,
necesario para localizar duplicados y recuperar fichas anteriores.
No se deben duplicar registros para resolver una búsqueda vacía. La persona
con permiso de edición puede vincular la ficha desde el catálogo completo.

### Comprobaciones de los modelos de empresa

- **Listados:** filtra por la empresa activa las vistas nativas de listado y de
  edición de los controladores `List*`/`Edit*`, también como pestañas de otras
  páginas y en las exportaciones.
- **Escrituras:** antes de guardarlo o borrarlo con la persistencia nativa
  (`save()`, `delete()`), comprueba que el registro y el padre al que apunta son
  de la empresa activa. Un formulario que intenta mover el registro a otra
  empresa, o a un padre de otra empresa, se rechaza.
- **Desplegables y autocompletados:** filtra las consultas de `CodeModel` que
  hacen las páginas de negocio.

Qué **no** hace:

- No filtra consultas propias: `DbQuery`, `DataBase::select()`, `Model::all()`
  dentro de una acción propia, SQL directo.
- No filtra datos que un plugin pinta por su cuenta en una plantilla.
- No protege escrituras SQL directas.

Las tablas de los plugins se crean la primera vez que se usa el modelo: si
hace falta, MultiCompany instancia el modelo para crear la tabla antes de leer
sus columnas.

Un modelo sin declarar no tiene soporte: no se muestra a los usuarios
restringidos, y nunca se adivina su empresa por el nombre de una columna. Un
plugin **no puede reclasificar un modelo del núcleo**: esa declaración se
ignora.

## `controllers`: qué páginas funcionan dentro de una empresa

Nombre del controlador → política.

| Valor | Usuario restringido | Administrador |
|---|---|---|
| `"company"` | Puede entrar con una empresa activa. La puerta rechaza las peticiones cuyo `idempresa`, `codejercicio`/`exercise` o `idformat` sean de otra empresa, y en las páginas `Edit*` el registro abierto (`code`) debe ser de la empresa activa. | Igual, con la empresa activa. |
| `"shared"` | Puede entrar. La puerta comprueba también que el ejercicio o el formato que se pidan sean de la empresa activa. | Igual. |
| `"admin"` | Denegado. | Puede entrar. |
| `"public"` | Puede entrar: la página no muestra datos de negocio. | Puede entrar. |
| `"unsupported"` | Denegado. | Puede entrar. |

**Deducción.** Solo hace falta declarar las páginas que no siguen la
convención: las páginas `EditFoo` y `ListFoo` construidas sobre los
controladores nativos `EditController` y `ListController` toman la política de
su modelo `Foo`:

- un modelo de empresa da `company`;
- `shared` da `shared`;
- `admin` da `admin`;
- cualquier otro caso da `unsupported`.

La deducción solo cubre las vistas estándar de esos controladores. Las
consultas propias, las acciones propias y los datos adicionales que pinte la
página son responsabilidad del plugin.

Cualquier otra página sin declarar queda como `unsupported`. Los controladores
del núcleo tienen una clasificación fija que un plugin no puede cambiar.

## `actions`: acciones propias

Nombre del controlador, o `*` para todos → lista de acciones (`action=` de la
petición) que no son las genéricas de los controladores base.

- **Usuarios restringidos:** una acción desconocida en una página de empresa se
  deniega.
- **Administradores:** conservan todas las acciones, y sus escrituras siguen
  limitadas a la empresa activa.
- **Acciones nativas reservadas:** las que trabajan sobre todas las empresas a
  la vez (`generate-accounting-entries`, `look-for-gaps`,
  `update-docs-address` y la biblioteca de adjuntos) siguen reservadas a los
  administradores aunque se declaren.

Declarar una acción solo la permite. Es la propia acción la que debe trabajar
únicamente con datos de la empresa activa.

## Consultas y acciones propias

Las consultas y acciones propias son responsabilidad del plugin, y no
requieren depender de MultiCompany. La empresa activa se lee como en el núcleo:

```php
use FacturaScripts\Core\Plugins;
use FacturaScripts\Core\Session;

// con MultiCompany, el idempresa del usuario de la sesión es la empresa activa
// de la petición (solo en memoria); sin él, su empresa predeterminada
$companyId = (int)Session::user()->idempresa;
if (Plugins::isEnabled('MultiCompany')) {
    // limita a $companyId las consultas propias de datos de empresa
}
```

- Filtra por esa empresa las consultas propias de datos de empresa.
- Comprueba que los registros que lleguen en la petición (almacén, ejercicio,
  forma de pago, documento) sean de esa empresa.
- Agrupa en una transacción las operaciones de varios pasos.

## Tareas programadas

`/cron` y la línea de órdenes se ejecutan **sin empresa activa**, aunque los
llame un navegador con una empresa seleccionada.

- **Mecanismo nativo, suficiente:** un documento toma la empresa de su almacén
  (`setWarehouse()`), y el ejercicio y la numeración de esa empresa
  (`setDate()`). La tarea debe fijar la empresa de cada registro que crea; no
  debe depender de la empresa predeterminada.
- **Con las guardas de la web:** una tarea puede ejecutarse dentro de una
  empresa concreta con
  `\FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext::runFor($idempresa, $callable)`.
  Los registros nuevos toman los valores de esa empresa y las guardas rechazan
  los de otra. El contexto anterior se restaura al terminar, también si la
  tarea lanza una excepción, y una empresa inexistente lanza una excepción en
  lugar de usar otra.

  Comprueba antes que la clase exista (`class_exists`): así el plugin sigue
  funcionando sin MultiCompany.

`runFor()` es una herramienta **privilegiada y solo de servidor**:

- Ejecuta la tarea como administrador de esa empresa, sin comprobar ningún
  usuario. Úsala solo en código de confianza (un trabajo de `Cron`, un
  *worker*), con un identificador de empresa que salga de tus propios datos:
  por ejemplo, el `idempresa` del registro que procesa la tarea.
- **Nunca** le pases un identificador que llegue de una petición (`$_GET`,
  `$_POST`, un parámetro de la API) ni la llames desde un controlador web: un
  usuario restringido saltaría así sus asignaciones de empresa.
- No acota lecturas: `Model::all()`, `DbQuery`, `DataBase::select()` y el SQL
  directo devuelven datos de todas las empresas también dentro de `runFor()`.
  Tampoco cubre lo que otros plugins hagan por su cuenta. Lo que aplica son los
  valores por defecto de la empresa al crear registros y las guardas de
  escritura de la persistencia nativa (`save()`, `delete()`).
- Quitar la empresa del navegador en `/cron` no cambia cómo se autentica ni
  autoriza el cron nativo.

## Declaraciones inválidas y conflictos

Qué invalida cada error, en tiempo de ejecución:

| Error | Qué se ignora |
|---|---|
| El archivo no es JSON, o no es un objeto (`[]`, un número…) | Todo el archivo |
| `version` distinta de `1` (`"1"`, `2`, `true`…) | Todo el archivo |
| Una sección que no es un objeto (`"models": []`) | Esa sección |
| Una sección desconocida (`"extra": {}`) | Solo esa sección; las demás valen |
| Una entrada con nombre o valor inválido | Solo esa entrada |

El JSON Schema es más estricto: rechaza el archivo entero ante cualquiera de
estos errores. Sirve para validar el archivo en la CI del plugin; MultiCompany,
al cargarlo, conserva lo que sí es válido y avisa del resto. Un objeto vacío
(`{}`) es válido como archivo y como sección. `1` y `1.0` son la misma versión,
como en JSON Schema. Dos declaraciones `{"parent", "key"}` con las mismas
propiedades en otro orden son la misma declaración.

- **Entrada inválida:** si el nombre o el valor no son válidos (estructura,
  valor desconocido, `parent` sin `key`, columna inexistente…), la entrada se
  ignora, y el modelo o la página quedan sin soporte. Nunca produce una
  consulta sin filtro.
- **Varios plugins:** una declaración idéntica en dos plugins vale. Dos
  declaraciones distintas del mismo nombre se anulan entre sí, sea cual sea el
  orden de carga, y una tercera no las restaura. Las listas de acciones se
  suman.
- **Anulación:** una entrada inválida, y cualquier entrada de un archivo con
  una versión desconocida, anula también la misma entrada de otro plugin. Un
  archivo erróneo nunca hace que gane la declaración más permisiva.
- **Diagnóstico:** los problemas aparecen en el registro al instalar o
  actualizar MultiCompany, y en su página de inicio para los administradores.

## Validación

- **En la CI del plugin:**

  ```bash
  php bin/check-declarations.php multicompany.json
  ```

  O valida el archivo contra el
  [JSON Schema](multicompany.schema.json).
- **Lo que solo se comprueba en ejecución:** que los modelos, las columnas y
  los controladores existen. Para eso, MultiCompany debe estar instalado.

## Lista para autores de plugins

1. Declara cada modelo con datos de empresa, y los comunes como `shared`.
2. Declara las páginas que no siguen la convención `EditFoo`/`ListFoo`.
3. Declara las acciones propias y revisa que cada una trabaje solo con la
   empresa activa.
4. Revisa las consultas propias: MultiCompany no las filtra.
5. En las tareas programadas, fija la empresa de cada registro.
6. Prueba el plugin con y sin MultiCompany.
