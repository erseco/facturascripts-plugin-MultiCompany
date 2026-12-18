# Cuentas de demostración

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
