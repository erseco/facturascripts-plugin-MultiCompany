# Prueba MultiCompany en el navegador

- [Abrir solo MultiCompany](https://b656762d.facturascripts-playground.pages.dev/?blueprint=https%3A%2F%2Fraw.githubusercontent.com%2Ferseco%2Ffacturascripts-plugin-MultiCompany%2F957c295bf227851643830cb6bb1a52107134e245%2Fblueprint.json)
- [Abrir MultiCompany con cuatro complementos](https://b656762d.facturascripts-playground.pages.dev/?blueprint=https%3A%2F%2Fraw.githubusercontent.com%2Ferseco%2Ffacturascripts-plugin-MultiCompany%2F957c295bf227851643830cb6bb1a52107134e245%2Fblueprint-ecosystem.json)

Son vistas previas para evaluar estas revisiones antes de su publicación.
Los dos enlaces usan el [Playground con restauración de complementos](https://github.com/erseco/facturascripts-playground/pull/231)
mientras se revisa el cambio. La vista previa puede caducar al cerrar ese PR.
El navegador necesita poder descargar los archivos y utilizar IndexedDB y
Service Workers. Abre cada prueba en una pestaña independiente.

## Cuentas de demostración

Estas cuentas son públicas y se usan solo en instalaciones de prueba desechables.
El ZIP de producción no las crea. Si un nombre está ocupado, el aprovisionamiento
conserva la cuenta existente y elige otro nombre para la de prueba.

| Usuario | Contraseña | Empresas | Perfil |
|---|---|---|---|
| `admin` | `admin` | Todas | Administrador global |
| `mc_demo_atlantico` | `Demo1234!` | Atlántico | Usuario de empresa |
| `mc_demo_base` | `Demo1234!` | Base | Usuario de empresa |
| `mc_demo_norte` | `Demo1234!` | Norte | Usuario de empresa |
| `mc_demo_teide` | `Demo1234!` | Teide | Usuario de empresa |
| `mc_demo_multiuser` | `Demo1234!` | Atlántico y Norte | Usuario multiempresa |
| `mc_demo_restricted` | `Demo1234!` | Ninguna | Usuario sin autorización |

En el Playground la demo se aprovisiona automáticamente en el primer acceso y la
pantalla de selección muestra estas cuentas con un botón para entrar como cada
una. El cambio de cuenta usa la verificación de contraseña nativa y crea una
sesión real con los permisos de esa cuenta. `admin` debe usar el
formulario de login normal.

## Recorrido de prueba

1. Entra con la cuenta multiempresa y elige **Atlántico**. Comprueba el
   nombre y color de la empresa en la cabecera.
2. Abre los listados de clientes, proveedores y productos. Hay una ficha de
   Atlántico y otra común. El artículo `MC-ATLANTICO` tiene una compra de
   doce unidades. En la pestaña de existencias solo aparece su almacén.
3. Abre los presupuestos y pedidos de cliente. La factura de venta usa el
   cliente y producto compartidos. La compra al proveedor de Atlántico tiene
   un recibo pagado y su asiento. La venta queda pendiente de cobro.
4. Cambia a **Norte** desde la cabecera. Ahora verás `MC-NORTE`, además del
   producto común `MC-DEMO-001`. Comprueba los importes, almacenes y recibos
   de Norte y exporta la pestaña de existencias como CSV.
5. Desde el catálogo completo, abre una ficha de otra empresa y vincúlala
   a Norte. La misma ficha pasa al listado de Norte. Desvincularla conserva
   los datos y las demás asociaciones.
6. Abre un formulario en otra pestaña. Cambia de empresa en la primera y
   vuelve al formulario anterior. Si intentas guardarlo, debes abrirlo de
   nuevo en la empresa correcta. El cambio no repite la operación.
7. Vuelve al selector y entra con la cuenta sin asignaciones. No podrá
   elegir una empresa. Para reiniciar la demo, crea un Playground nuevo.

La demo personaliza la empresa inicial como Base y añade datos a su ejercicio.
No la habilites en una instalación con datos reales.

El Playground guarda los cambios en el navegador con un pequeño retraso.
Evita cerrar o recargar justo después de guardar. Para comprobar un reinicio
conservando los cambios, abre el panel lateral, cambia solo OPcache en la
pestaña de información y aplica. El Playground espera a que se escriban los
datos antes de reiniciar PHP. Cambiar la versión de PHP o del núcleo
reinicia el entorno.

## Combinación probada

| Complemento | Revisión | Comprobación |
|---|---|---|
| MultiCompany | [489e2f6](https://github.com/erseco/facturascripts-plugin-MultiCompany/commit/489e2f6724025ded6264634b5ea25bea3d2f0257) | Cambiar de empresa, consultar y vincular fichas |
| CommandPalette | [2a11377](https://github.com/erseco/facturascripts-plugin-CommandPalette/pull/18) | Mostrar «Nuevo Producto» y respetar los permisos del menú |
| QuickCreate | [4d52229](https://github.com/erseco/facturascripts-plugin-QuickCreate/pull/24) | Crear un producto desde una factura y una subcuenta en el ejercicio seleccionado |
| ServiceRenewals | [682ad68](https://github.com/erseco/facturascripts-plugin-ServiceRenewals/pull/16) | Crear una renovación y generar su presupuesto en la misma empresa |
| ModelosIGIC | [e7b1446](https://github.com/erseco/facturascripts-plugin-ModelosIGIC/pull/16) | Comprobar el ejercicio y las facturas del borrador del modelo 425 |

En el navegador se comprueban ambos catálogos, documentos, recibos, asientos,
existencias, las cuatro interfaces y la conservación de una asociación al
reiniciar. En Docker se realizan también las altas, se cambia de empresa con
formularios abiertos y se consultan los resultados en MariaDB. No se envían
correos ni declaraciones.

Para repetir la prueba del Playground con los JSON locales, ejecuta desde
`Test/e2e`, con Node.js instalado y la URL de una instancia de pruebas
que incluya la corrección del PR 231, lo siguiente.

```sh
npm install --no-audit --no-fund
npx playwright install chromium
FS_BASE_URL=https://b656762d.facturascripts-playground.pages.dev/ MC_E2E_SUITE=playground npx playwright test
```

Para probar archivos remotos, define también `MC_BLUEPRINT_BASE_URL` con
la URL de la carpeta que contiene los dos JSON, terminada en una barra.
