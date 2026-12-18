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
