MultiCompany permite decidir con qué empresas puede trabajar cada usuario en una misma instalación de FacturaScripts. Al iniciar sesión, cada persona elige una de sus empresas autorizadas. Si necesita cambiar de empresa durante la jornada, puede hacerlo desde la barra de navegación sin cerrar sesión.

Puedes asignar un color, un logotipo y un nombre de aplicación a cada empresa. Así, antes de emitir una factura o registrar un asiento, puedes reconocer de un vistazo en qué empresa estás trabajando.

Desde la ficha de cada usuario, en la pestaña Empresas, decides a cuáles tiene acceso. Los administradores pueden trabajar con todas. Los demás usuarios necesitan al menos una asignación para empezar a trabajar.

El plugin filtra los listados y comprueba la empresa al abrir y guardar registros como facturas, asientos y almacenes. Los clientes, proveedores y productos siguen siendo comunes a todas las empresas. Si necesitas mantener también esos datos separados, utiliza instalaciones independientes.

La versión 0.2 es una beta de seguridad y compatibilidad: si vienes de 0.1, actualiza y vuelve a seleccionar empresa. La 1.0 está en desarrollo.

El perfil contable puede emitir facturas, registrar compras, cobrar y pagar recibos, consultar los asientos, exportar el mayor de una subcuenta en CSV y consultar informes por empresa: balance de comprobación (saldo inicial, movimientos y saldo final) y resumen de impuestos, con exportación a PDF y CSV. Los informes de balance de situación y pérdidas y ganancias no se incluyen porque no hay una implementación nativa fiable: no son cuentas anuales oficiales ni declaraciones fiscales. La presentación oficial de impuestos, la conciliación bancaria avanzada y el cierre/apertura de ejercicios quedan fuera de este flujo. Las fichas con totales globales de riesgo o existencias tienen restricciones. Los logotipos de aplicación son públicos.

No es una solución completa de aislamiento multi-tenant: los datos maestros se comparten y los adjuntos de negocio no están separados por empresa. Para inquilinos que no confían entre sí, usa instalaciones independientes.

Requiere FacturaScripts 2026.65 o superior y PHP 8.1 o superior. Licencia LGPL 3 o posterior.
