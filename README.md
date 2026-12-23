# QuickCreate para FacturaScripts

[![Probar en Playground](https://img.shields.io/badge/Playground-Probar%20ahora-007bff)](https://erseco.github.io/facturascripts-playground/?blueprint=https%3A%2F%2Fraw.githubusercontent.com%2Ferseco%2Ffacturascripts-plugin-QuickCreate%2Frefs%2Fheads%2Fmain%2Fblueprint.json)
[![Versión](https://img.shields.io/github/v/release/erseco/facturascripts-plugin-QuickCreate?label=versi%C3%B3n)](https://github.com/erseco/facturascripts-plugin-QuickCreate/releases/latest)
[![CI](https://github.com/erseco/facturascripts-plugin-QuickCreate/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/erseco/facturascripts-plugin-QuickCreate/actions/workflows/ci.yml)
[![Cobertura](https://codecov.io/gh/erseco/facturascripts-plugin-QuickCreate/branch/main/graph/badge.svg)](https://codecov.io/gh/erseco/facturascripts-plugin-QuickCreate)
[![FacturaScripts mínimo](https://img.shields.io/badge/dynamic/regex?url=https%3A%2F%2Fraw.githubusercontent.com%2Ferseco%2Ffacturascripts-plugin-QuickCreate%2Fmain%2Ffacturascripts.ini&search=min_version%5Cs*%3D%5Cs*(%5B%5Cd.%5D%2B)&replace=%E2%89%A5%20%241&label=FacturaScripts&color=007bff)](https://facturascripts.com)

Plugin que permite crear productos y subcuentas contables de forma rápida sin salir del documento que estás editando.

## Creación rápida de productos

Cuando escribes en el campo de producto en presupuestos, pedidos, albaranes o facturas y no existe, aparece la opción de crearlo directamente desde el desplegable.

<p align="center">
  <img src=".github/screenshot-product-option.png" alt="Opción crear producto en desplegable" width="700">
</p>

Al seleccionar la opción se abre un modal donde puedes completar los datos del nuevo producto: referencia, precio, descripción, familia, fabricante, impuesto y cuentas contables.

<p align="center">
  <img src=".github/screenshot.png" alt="Modal crear producto" width="700">
</p>

## Creación rápida de subcuentas

En los asientos contables y en los campos de cuenta de productos, cuando buscas una subcuenta que no existe, puedes crearla directamente.

<p align="center">
  <img src=".github/screenshot-account-option.png" alt="Opción crear subcuenta en desplegable" width="700">
</p>

El plugin calcula automáticamente el siguiente código disponible dentro de la cuenta padre seleccionada.

<p align="center">
  <img src=".github/screenshot-account.png" alt="Modal crear subcuenta" width="700">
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
