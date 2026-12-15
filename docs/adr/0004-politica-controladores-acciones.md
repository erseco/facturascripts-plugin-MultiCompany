# ADR 0004: política explícita de controladores y acciones

Estado: la lista exhaustiva de acciones queda sustituida por el ADR 0008 en la
versión 0.4. La clasificación de controladores sigue vigente.

## Contexto

La primera versión permitía cualquier controlador cuyo nombre empezara por
`Edit` o `List`, salvo una lista de excepciones. Un prefijo no es una frontera
de autorización: un plugin de terceros podría llamarse `EditFoo` sin estar
acotado por empresa.

## Decisión

- `ControllerPolicy` clasifica cada controlador como público, compartido, de
  empresa, administrativo o no soportado.
- Los controladores de empresa se derivan del `OwnershipRegistry` del modelo
  (`EditFacturaCliente` → `FacturaCliente` → propiedad directa).
- `ActionPolicy` mantiene la lista de acciones nativas y admite declaraciones
  de terceros.
- Un plugin compatible declara sus controladores y acciones en
  `multicompany.json`.
- Lo desconocido se deniega a usuarios no administradores.
- Los permisos de rol nativos se siguen aplicando.

## Consecuencias

- Un plugin nuevo no obtiene acceso solo por usar el prefijo `Edit`/`List`.
- La lista es auditable y extensible sin tocar el núcleo.
- Los administradores conservan el acceso global nativo.
