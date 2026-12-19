# QuickCreate para FacturaScripts

[![codecov](https://codecov.io/gh/erseco/facturascripts-plugin-QuickCreate/branch/main/graph/badge.svg)](https://codecov.io/gh/erseco/facturascripts-plugin-QuickCreate)

<a href="https://erseco.github.io/facturascripts-playground/?blueprint=https%3A%2F%2Fraw.githubusercontent.com%2Ferseco%2Ffacturascripts-plugin-QuickCreate%2Frefs%2Fheads%2Fmain%2Fblueprint.json">
  <img src="https://raw.githubusercontent.com/erseco/facturascripts-playground/main/ogimage.png" alt="Try QuickCreate in your browser" width="220">
</a><br>
<small><a href="https://erseco.github.io/facturascripts-playground/?blueprint=https%3A%2F%2Fraw.githubusercontent.com%2Ferseco%2Ffacturascripts-plugin-QuickCreate%2Frefs%2Fheads%2Fmain%2Fblueprint.json">Try in your browser</a></small>

Plugin que permite crear productos y subcuentas contables de forma rápida sin salir del documento que estás editando.

## Creación rápida de productos

Cuando escribes en el campo de producto en presupuestos, pedidos, albaranes o facturas y no existe, aparece la opción de crearlo directamente desde el desplegable.

<p align="center">
  <img src=".github/screenshot_1.png" alt="Opción crear producto en desplegable" width="300">
</p>

Al seleccionar la opción se abre un modal donde puedes completar los datos del nuevo producto: referencia, precio, descripción, familia, fabricante, impuesto y cuentas contables.

<p align="center">
  <img src=".github/screenshot_2.png" alt="Modal crear producto" width="500">
</p>

## Creación rápida de subcuentas

En los asientos contables y en los campos de cuenta de productos, cuando buscas una subcuenta que no existe, puedes crearla directamente.

<p align="center">
  <img src=".github/screenshot_3.png" alt="Opción crear subcuenta en desplegable" width="300">
</p>

El plugin calcula automáticamente el siguiente código disponible dentro de la cuenta padre seleccionada.

<p align="center">
  <img src=".github/screenshot_4.png" alt="Modal crear subcuenta" width="500">
</p>

## Características

- **Creación sin interrupciones**: No necesitas abandonar el documento para crear nuevos productos o subcuentas
- **Código automático**: Las subcuentas se crean con el siguiente código disponible
- **Integración total**: Funciona en todos los documentos de compra y venta, y en asientos contables

## Permisos, almacenes y ejercicios

El rol debe tener acceso a `QuickCreateAction`. Para crear un producto necesita
permiso de actualización en `EditProducto`. Para crear subcuentas necesita
acceso a `EditCuenta` y permiso de actualización en `EditSubcuenta`. La búsqueda
de subcuentas exige acceso a `EditSubcuenta`.

Elige un almacén activo para registrar existencias. Si falla el guardado de
la variante, el precio de proveedor o el stock, se revierte el alta completa.
Las búsquedas y sugerencias contables utilizan el ejercicio abierto del
documento, si está indicado. No se crean ejercicios al consultar opciones.

QuickCreate funciona de forma independiente. Con MultiCompany activo,
los almacenes y ejercicios pertenecen a la empresa seleccionada. Si el
documento no indica un ejercicio, se busca el de la fecha actual en esa
empresa. Los proveedores proceden del selector nativo. Con el catálogo
de MultiCompany 1.0, se ofrecen los asociados y los nuevos productos se
vinculan a la empresa activa sin duplicar la ficha. Si cambias de empresa
en otra pestaña, vuelve a abrir el documento antes de guardar el alta.

## Instalación

1. Descarga el ZIP desde [Releases](../../releases/latest)
2. Ve a **Panel de Admin > Plugins** en FacturaScripts
3. Sube el archivo ZIP y activa el plugin

## Licencia

LGPL-3.0. Ver [LICENSE](LICENSE) para más detalles.
