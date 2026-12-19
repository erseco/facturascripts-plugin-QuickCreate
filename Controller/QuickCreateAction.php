<?php

/**
 * This file is part of QuickCreate plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Lesser General Public License for more details.
 *
 * You should have received a copy of the GNU Lesser General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

namespace FacturaScripts\Plugins\QuickCreate\Controller;

use FacturaScripts\Core\Base\Controller;
use FacturaScripts\Core\Lib\RegimenIVA;
use FacturaScripts\Core\Plugins;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\CodeModel;
use FacturaScripts\Dinamic\Model\Cuenta;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\Fabricante;
use FacturaScripts\Dinamic\Model\Familia;
use FacturaScripts\Dinamic\Model\Impuesto;
use FacturaScripts\Dinamic\Model\Producto;
use FacturaScripts\Dinamic\Model\ProductoProveedor;
use FacturaScripts\Dinamic\Model\Proveedor;
use FacturaScripts\Dinamic\Model\Stock;
use FacturaScripts\Dinamic\Model\Subcuenta;
use FacturaScripts\Dinamic\Model\Variante;

class QuickCreateAction extends Controller
{
    private function requestValue(string $key, $default = null): ?string
    {
        return $this->request->request->has($key)
            ? $this->request->input($key, $default)
            : $this->request->query($key, $default);
    }

    private function reject(int $status, string $message, array $params = []): void
    {
        $this->response->setHttpCode($status);
        $this->response->setContent(json_encode([
            'ok' => false,
            'message' => Tools::lang()->trans($message, $params),
        ]));
    }

    private function companyId(): ?int
    {
        return Plugins::isEnabled('MultiCompany') ? (int) $this->user->idempresa : null;
    }

    private function openExercise(string $code = ''): ?Ejercicio
    {
        $company = $this->companyId();
        $exercise = new Ejercicio();
        if ('' === $code && null !== $company) {
            $exercise->idempresa = $company;
            return $exercise->loadFromDate(Tools::date(), true, false) ? $exercise : null;
        }

        $where = [Where::eq('estado', Ejercicio::EXERCISE_STATUS_OPEN)];
        if ('' !== $code) {
            $where[] = Where::eq('codejercicio', $code);
        }
        if (null !== $company) {
            $where[] = Where::eq('idempresa', $company);
        }

        return $exercise->loadWhere($where) ? $exercise : null;
    }

    private function warehouseConditions(): array
    {
        $where = [Where::eq('activo', true)];
        $company = $this->companyId();
        if (null !== $company) {
            $where[] = Where::eq('idempresa', $company);
        }

        return $where;
    }

    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['menu'] = 'admin';
        $data['title'] = 'QuickCreate API';
        $data['showonmenu'] = false;
        return $data;
    }

    public function privateCore(&$response, $user, $permissions): void
    {
        parent::privateCore($response, $user, $permissions);

        // Disable template rendering - we'll send JSON directly
        $this->setTemplate(false);

        // Set JSON response headers
        $this->response->headers->set('Content-Type', 'application/json');

        $action = $this->requestValue('action', '');

        $company = $this->companyId();
        if (null !== $company && ($company <= 0 || (int) $this->requestValue('idempresa', $company) !== $company)) {
            $this->reject(403, 'permission-denied');
            return;
        }

        switch ($action) {
            case 'create-product':
                $this->createProduct();
                break;

            case 'create-account':
                $this->createAccount();
                break;

            case 'get-product-options':
                $this->getProductOptions();
                break;

            case 'search-subcuenta':
                $this->searchSubcuenta();
                break;

            case 'get-exercise-info':
                $this->getExerciseInfo();
                break;

            case 'search-cuentas':
                $this->searchCuentas();
                break;

            case 'get-next-subcuenta-code':
                $this->getNextSubcuentaCode();
                break;

            case 'create-subcuenta':
                $this->createSubcuenta();
                break;

            default:
                $this->reject(400, 'invalid-action');
        }
    }

    protected function createProduct(): void
    {
        if (!$this->user->can('EditProducto', 'update')) {
            $this->reject(403, 'permission-denied');
            return;
        }

        $referencia = $this->requestValue('referencia', '');
        $descripcion = $this->requestValue('descripcion', '');
        $precio = (float) $this->requestValue('precio', 0);
        $codfamilia = $this->requestValue('codfamilia', '');
        $codfabricante = $this->requestValue('codfabricante', '');
        $codimpuesto = $this->requestValue('codimpuesto', '');
        $excepcioniva = $this->requestValue('excepcioniva', '');
        $codsubcuentacom = $this->requestValue('codsubcuentacom', '');
        $codsubcuentaven = $this->requestValue('codsubcuentaven', '');
        $nostock = $this->requestValue('nostock', '') === 'TRUE';
        $ventasinstock = $this->requestValue('ventasinstock', '') === 'TRUE';
        $publico = $this->requestValue('publico', '') === 'TRUE';

        // Validate required fields
        if (empty($referencia)) {
            $this->reject(400, 'reference-required');
            return;
        }

        // Check if product already exists
        $variante = new Variante();
        if ($variante->loadWhere([new Where('referencia', $referencia)])) {
            $this->reject(400, 'reference-already-exists');
            return;
        }

        // Create product (Variante is auto-created)
        $producto = new Producto();
        $producto->referencia = $referencia;
        $producto->descripcion = $descripcion;
        $producto->precio = $precio;

        if (!empty($codfamilia)) {
            $producto->codfamilia = $codfamilia;
        }
        if (!empty($codfabricante)) {
            $producto->codfabricante = $codfabricante;
        }
        if (!empty($codimpuesto)) {
            $producto->codimpuesto = $codimpuesto;
        }
        if (!empty($excepcioniva)) {
            $producto->excepcioniva = $excepcioniva;
        }
        if (!empty($codsubcuentacom)) {
            $producto->codsubcuentacom = $codsubcuentacom;
        }
        if (!empty($codsubcuentaven)) {
            $producto->codsubcuentaven = $codsubcuentaven;
        }
        if ($nostock) {
            $producto->nostock = true;
        }
        if ($ventasinstock) {
            $producto->ventasinstock = true;
        }
        if ($publico) {
            $producto->publico = true;
        }

        $codproveedor = $this->requestValue('codproveedor', '');
        if ('' !== $codproveedor) {
            $supplier = (new CodeModel())->get(Proveedor::tableName(), 'codproveedor', $codproveedor, 'nombre');
            if ((string) $supplier->code !== $codproveedor) {
                $this->reject(400, 'quick-create-invalid-supplier');
                return;
            }
        }

        $stockQty = (float) $this->requestValue('stock', 0);
        $codalmacen = $this->requestValue('codalmacen', '');
        if ($stockQty > 0) {
            $where = $this->warehouseConditions();
            $where[] = Where::eq('codalmacen', $codalmacen);
            if ($nostock || '' === $codalmacen || !Almacen::count($where)) {
                $this->reject(400, 'quick-create-invalid-stock');
                return;
            }
        }

        $db = $this->db();
        $own = !$db->inTransaction();
        if ($own && !$db->beginTransaction()) {
            $this->reject(500, 'product-creation-error');
            return;
        }

        try {
            if (!$producto->save() || !$this->saveVariant($producto, $variante, $codproveedor)) {
                $this->reject(500, 'product-creation-error');
                return;
            }
            if ($stockQty > 0) {
                $stock = new Stock();
                $stock->referencia = $variante->referencia;
                $stock->idproducto = $producto->idproducto;
                $stock->codalmacen = $codalmacen;
                $stock->cantidad = $stockQty;
                if (!$stock->save()) {
                    $this->reject(500, 'product-creation-error');
                    return;
                }
            }

            if ($own && !$db->commit()) {
                $this->reject(500, 'product-creation-error');
                return;
            }
        } finally {
            if ($own && $db->inTransaction()) {
                $db->rollback();
            }
        }

        $this->response->setContent(json_encode([
            'ok' => true,
            'message' => Tools::lang()->trans('product-created'),
            'data' => [
                'referencia' => $variante->referencia,
                'idproducto' => $producto->idproducto,
                'idvariante' => $variante->idvariante,
                'descripcion' => $producto->descripcion,
            ],
        ]));
    }

    private function saveVariant(Producto $producto, Variante $variante, string $codproveedor): bool
    {
        if (!$variante->loadWhere([Where::eq('idproducto', $producto->idproducto)])) {
            return false;
        }

        $variante->codbarras = $this->requestValue('codbarras', '');
        $preciocompra = (float) $this->requestValue('preciocompra', 0);
        $dtopor = (float) $this->requestValue('dtopor', 0);
        $margen = (float) $this->requestValue('margen', 0);

        if ($preciocompra > 0) {
            $variante->coste = $preciocompra * (1 - $dtopor / 100);
        }
        if ($preciocompra > 0 && $margen > 0) {
            $variante->margen = $margen;
        } else {
            $variante->precio = $producto->precio;
        }
        if (!$variante->save()) {
            return false;
        }

        if ('' === $codproveedor || $preciocompra <= 0) {
            return true;
        }

        $prodProv = new ProductoProveedor();
        $prodProv->referencia = $variante->referencia;
        $prodProv->codproveedor = $codproveedor;
        $prodProv->precio = $preciocompra;
        $prodProv->dtopor = $dtopor;
        return $prodProv->save();
    }

    protected function createAccount(): void
    {
        if (!$this->user->can('EditCuenta') || !$this->user->can('EditSubcuenta', 'update')) {
            $this->reject(403, 'permission-denied');
            return;
        }

        $codsubcuenta = $this->requestValue('codsubcuenta', '');
        $descripcion = $this->requestValue('descripcion', '');
        $codejercicio = $this->requestValue('codejercicio', '');

        // Validate required fields
        if (empty($codsubcuenta) || empty($codejercicio)) {
            $this->reject(400, 'account-code-required');
            return;
        }

        $ejercicio = $this->openExercise($codejercicio);
        if (null === $ejercicio) {
            $this->reject(400, 'exercise-not-found');
            return;
        }

        // Validate code length
        if (strlen($codsubcuenta) !== $ejercicio->longsubcuenta) {
            $this->reject(400, 'account-code-wrong-length', ['%length%' => $ejercicio->longsubcuenta]);
            return;
        }

        // Check if subcuenta already exists
        $existingSubcuenta = new Subcuenta();
        if (
            $existingSubcuenta->loadWhere([
            new Where('codsubcuenta', $codsubcuenta),
            new Where('codejercicio', $codejercicio),
            ])
        ) {
            $this->reject(400, 'account-already-exists');
            return;
        }

        // Find parent cuenta
        $codcuenta = substr($codsubcuenta, 0, strlen($codsubcuenta) - 2);
        $cuenta = new Cuenta();
        $parentFound = false;

        // Try progressively shorter codes to find parent
        while (strlen($codcuenta) >= 1) {
            if (
                $cuenta->loadWhere([
                new Where('codcuenta', $codcuenta),
                new Where('codejercicio', $codejercicio),
                ])
            ) {
                $parentFound = true;
                break;
            }
            $codcuenta = substr($codcuenta, 0, -1);
        }

        if (false === $parentFound) {
            $this->reject(400, 'parent-account-not-found');
            return;
        }

        // Create subcuenta
        $subcuenta = new Subcuenta();
        $subcuenta->codsubcuenta = $codsubcuenta;
        $subcuenta->descripcion = $descripcion ?: $cuenta->descripcion;
        $subcuenta->codcuenta = $cuenta->codcuenta;
        $subcuenta->codejercicio = $codejercicio;
        $subcuenta->idcuenta = $cuenta->idcuenta;

        if (false === $subcuenta->save()) {
            $this->reject(500, 'account-creation-error');
            return;
        }

        $this->response->setContent(json_encode([
            'ok' => true,
            'message' => Tools::lang()->trans('account-created'),
            'data' => [
                'codsubcuenta' => $subcuenta->codsubcuenta,
                'idsubcuenta' => $subcuenta->idsubcuenta,
                'descripcion' => $subcuenta->descripcion,
                'codejercicio' => $subcuenta->codejercicio,
            ],
        ]));
    }

    protected function getProductOptions(): void
    {
        if (false === $this->user->can('EditProducto')) {
            $this->reject(403, 'permission-denied');
            return;
        }

        // Get families
        $familiaModel = new Familia();
        $familias = [];
        foreach ($familiaModel->all([], ['descripcion' => 'ASC']) as $familia) {
            $familias[] = [
                'value' => $familia->codfamilia,
                'label' => $familia->descripcion,
            ];
        }

        // Get manufacturers
        $fabricanteModel = new Fabricante();
        $fabricantes = [];
        foreach ($fabricanteModel->all([], ['nombre' => 'ASC']) as $fabricante) {
            $fabricantes[] = [
                'value' => $fabricante->codfabricante,
                'label' => $fabricante->nombre,
            ];
        }

        // Get taxes
        $impuestoModel = new Impuesto();
        $impuestos = [];
        $defaultTax = Tools::settings('default', 'codimpuesto', '');
        foreach ($impuestoModel->all([], ['descripcion' => 'ASC']) as $impuesto) {
            $impuestos[] = [
                'value' => $impuesto->codimpuesto,
                'label' => $impuesto->descripcion,
            ];
        }

        // Get VAT exceptions
        $excepciones = [];
        foreach (RegimenIVA::allExceptions() as $key => $value) {
            $excepciones[] = [
                'value' => $key,
                'label' => Tools::lang()->trans($value),
            ];
        }

        // Get suppliers
        $proveedores = [];
        foreach (CodeModel::all(Proveedor::tableName(), 'codproveedor', 'nombre', false) as $prov) {
            $proveedores[] = ['value' => $prov->code, 'label' => $prov->description];
        }

        $almacenModel = new Almacen();
        $almacenes = [];
        $defaultAlmacen = $this->user->codalmacen ?? '';
        foreach ($almacenModel->all($this->warehouseConditions(), ['nombre' => 'ASC'], 0, 0) as $alm) {
            $almacenes[] = [
                'value' => $alm->codalmacen,
                'label' => $alm->nombre,
                'default' => ($alm->codalmacen === $defaultAlmacen),
            ];
        }

        $this->response->setContent(json_encode([
            'ok' => true,
            'data' => [
                'idempresa' => $this->companyId(),
                'familias' => $familias,
                'fabricantes' => $fabricantes,
                'impuestos' => $impuestos,
                'excepciones' => $excepciones,
                'defaultTax' => $defaultTax,
                'proveedores' => $proveedores,
                'almacenes' => $almacenes,
            ],
        ]));
    }

    protected function searchSubcuenta(): void
    {
        if (!$this->user->can('EditSubcuenta')) {
            $this->reject(403, 'permission-denied');
            return;
        }

        $query = trim($this->requestValue('query', ''));
        if (empty($query)) {
            $this->response->setContent(json_encode([
                'ok' => true,
                'data' => [],
            ]));
            return;
        }

        $ejercicio = $this->openExercise(trim($this->requestValue('codejercicio', '')));
        if (null === $ejercicio) {
            $this->response->setContent(json_encode([
                'ok' => true,
                'data' => [],
            ]));
            return;
        }

        // Transform dot notation (e.g., "570.1" -> "5700000001")
        $transformedQuery = $this->transformCodsubcuenta($query, $ejercicio->longsubcuenta);

        // Search subcuentas
        $subcuenta = new Subcuenta();
        $where = [
            new Where('codejercicio', $ejercicio->codejercicio),
        ];

        // Search by code or description
        $whereCode = array_merge($where, [
            new Where('codsubcuenta', $transformedQuery . '%', 'LIKE'),
        ]);
        $whereDesc = array_merge($where, [
            new Where('descripcion', '%' . $query . '%', 'LIKE'),
        ]);

        $results = [];
        $foundCodes = [];

        // First search by code
        foreach ($subcuenta->all($whereCode, ['codsubcuenta' => 'ASC'], 0, 15) as $sub) {
            $results[] = [
                'codsubcuenta' => $sub->codsubcuenta,
                'descripcion' => $sub->descripcion,
                'idsubcuenta' => $sub->idsubcuenta,
            ];
            $foundCodes[] = $sub->codsubcuenta;
        }

        // Then search by description if we have room
        if (count($results) < 20) {
            $remaining = 20 - count($results);
            foreach ($subcuenta->all($whereDesc, ['descripcion' => 'ASC'], 0, $remaining) as $sub) {
                if (!in_array($sub->codsubcuenta, $foundCodes)) {
                    $results[] = [
                        'codsubcuenta' => $sub->codsubcuenta,
                        'descripcion' => $sub->descripcion,
                        'idsubcuenta' => $sub->idsubcuenta,
                    ];
                }
            }
        }

        // Calculate suggested code if query looks like a parent code prefix
        // Accept: "629" (2-4 digits) or "629.4" (digits.digits dot notation)
        $suggestedCode = '';
        if (preg_match('/^\d{2,4}$/', $query)) {
            // Simple prefix like "629"
            $suggestedCode = $this->getNextFreeSubcuentaCode($query, $ejercicio->codejercicio);
        } elseif (preg_match('/^\d{2,4}\.\d+$/', $query)) {
            // Dot notation like "629.4" - transform and use as suggested code if parent exists
            $suggestedCode = $this->getSuggestedCodeFromDotNotation($query, $ejercicio);
        }

        $this->response->setContent(json_encode([
            'ok' => true,
            'data' => $results,
            'suggestedCode' => $suggestedCode,
            'codejercicio' => $ejercicio->codejercicio,
            'longsubcuenta' => $ejercicio->longsubcuenta,
        ]));
    }

    protected function transformCodsubcuenta(string $code, int $longsubcuenta): string
    {
        $code = trim($code);
        if (strpos($code, '.') === false) {
            return $code;
        }

        $parts = explode('.', $code);
        if (count($parts) !== 2) {
            return $code;
        }

        $paddingLength = $longsubcuenta - strlen($parts[1]);
        return str_pad($parts[0], $paddingLength, '0', STR_PAD_RIGHT) . $parts[1];
    }

    /**
     * Get suggested code from dot notation (e.g., "629.4" -> "6290000004")
     * Returns the transformed code if the parent cuenta exists, empty string otherwise
     */
    protected function getSuggestedCodeFromDotNotation(string $query, Ejercicio $ejercicio): string
    {
        $parts = explode('.', $query);
        if (count($parts) !== 2) {
            return '';
        }

        $prefix = $parts[0];

        // Check if parent cuenta exists
        $cuenta = new Cuenta();
        $where = [
            new Where('codcuenta', $prefix),
            new Where('codejercicio', $ejercicio->codejercicio),
        ];
        if (false === $cuenta->loadWhere($where)) {
            return '';
        }

        // Transform to full subcuenta code
        $transformedCode = $this->transformCodsubcuenta($query, $ejercicio->longsubcuenta);

        // Check if this subcuenta already exists
        $subcuenta = new Subcuenta();
        $whereSubcuenta = [
            new Where('codsubcuenta', $transformedCode),
            new Where('codejercicio', $ejercicio->codejercicio),
        ];
        if ($subcuenta->loadWhere($whereSubcuenta)) {
            // Already exists, don't suggest it
            return '';
        }

        return $transformedCode;
    }

    protected function getNextFreeSubcuentaCode(string $prefix, string $codejercicio): string
    {
        $ejercicio = new Ejercicio();
        if (false === $ejercicio->load($codejercicio)) {
            return '';
        }

        // Find parent cuenta
        $cuenta = new Cuenta();
        $where = [
            new Where('codcuenta', $prefix),
            new Where('codejercicio', $codejercicio),
        ];
        if (false === $cuenta->loadWhere($where)) {
            return '';
        }

        // Try numbers 1, 2, 3... until 999
        $subcuenta = new Subcuenta();
        for ($i = 1; $i <= 999; $i++) {
            $suffix = (string) $i;
            $paddedPrefix = str_pad($prefix, $ejercicio->longsubcuenta - strlen($suffix), '0', STR_PAD_RIGHT);
            $newCode = $paddedPrefix . $suffix;

            $where = [
                new Where('codsubcuenta', $newCode),
                new Where('codejercicio', $codejercicio),
            ];
            if (false === $subcuenta->loadWhere($where)) {
                return $newCode;
            }
        }

        return '';
    }

    protected function getExerciseInfo(): void
    {
        if (!$this->user->can('EditSubcuenta')) {
            $this->reject(403, 'permission-denied');
            return;
        }

        $ejercicio = $this->openExercise(trim($this->requestValue('codejercicio', '')));
        if (null === $ejercicio) {
            $this->reject(404, 'exercise-not-found');
            return;
        }

        $this->response->setContent(json_encode([
            'ok' => true,
            'data' => [
                'codejercicio' => $ejercicio->codejercicio,
                'longsubcuenta' => $ejercicio->longsubcuenta,
                'nombre' => $ejercicio->nombre,
            ],
        ]));
    }

    protected function searchCuentas(): void
    {
        if (false === $this->user->can('EditCuenta')) {
            $this->reject(403, 'permission-denied');
            return;
        }

        $query = trim($this->requestValue('query', ''));

        $ejercicio = $this->openExercise(trim($this->requestValue('codejercicio', '')));
        if (null === $ejercicio) {
            $this->response->setContent(json_encode([
                'ok' => true,
                'data' => [],
            ]));
            return;
        }

        // Search cuentas
        $cuenta = new Cuenta();
        $where = [
            new Where('codejercicio', $ejercicio->codejercicio),
        ];

        if (!empty($query)) {
            $where[] = Where::sub([
                Where::like('codcuenta', $query . '%'),
                Where::orLike('descripcion', '%' . $query . '%'),
            ]);
        }

        $results = [];
        foreach ($cuenta->all($where, ['codcuenta' => 'ASC'], 0, 50) as $c) {
            $results[] = [
                'idcuenta' => $c->idcuenta,
                'codcuenta' => $c->codcuenta,
                'descripcion' => $c->descripcion,
            ];
        }

        $this->response->setContent(json_encode([
            'ok' => true,
            'data' => $results,
            'codejercicio' => $ejercicio->codejercicio,
        ]));
    }

    /** Resolve the natural account key in the document's open fiscal year. */
    private function targetAccount(int $idcuenta): ?Cuenta
    {
        $cuenta = new Cuenta();
        if (!$cuenta->load($idcuenta)) {
            $this->reject(404, 'parent-account-not-found');
            return null;
        }

        $codejercicio = trim($this->requestValue('codejercicio', ''));
        $targetCodejercicio = $codejercicio ?: $cuenta->codejercicio;
        if (!$this->openExercise($targetCodejercicio)) {
            $this->reject(400, 'exercise-not-found');
            return null;
        }
        if ($targetCodejercicio === $cuenta->codejercicio) {
            return $cuenta;
        }

        $company = $this->companyId();
        if (
            null !== $company && !Ejercicio::count([
                Where::eq('idempresa', $company), Where::eq('codejercicio', $cuenta->codejercicio),
            ])
        ) {
            $this->reject(404, 'parent-account-not-found');
            return null;
        }

        $target = Cuenta::findWhere([
            Where::eq('codcuenta', $cuenta->codcuenta), Where::eq('codejercicio', $targetCodejercicio),
        ]);
        if (null === $target) {
            $this->reject(400, 'parent-account-not-found-in-exercise');
        }

        return $target;
    }

    protected function getNextSubcuentaCode(): void
    {
        if (false === $this->user->can('EditCuenta')) {
            $this->reject(403, 'permission-denied');
            return;
        }

        $idcuenta = (int) $this->requestValue('idcuenta', 0);

        if ($idcuenta <= 0) {
            $this->reject(400, 'parent-account-not-found');
            return;
        }

        $cuenta = $this->targetAccount($idcuenta);
        if (null === $cuenta) {
            return;
        }
        $targetCodejercicio = $cuenta->codejercicio;

        $nextCode = $this->getNextFreeSubcuentaCode($cuenta->codcuenta, $targetCodejercicio);

        $this->response->setContent(json_encode([
            'ok' => true,
            'data' => [
                'codsubcuenta' => $nextCode,
                'codcuenta' => $cuenta->codcuenta,
                'descripcion' => $cuenta->descripcion,
                'codejercicio' => $targetCodejercicio,
            ],
        ]));
    }

    protected function createSubcuenta(): void
    {
        if (!$this->user->can('EditCuenta') || !$this->user->can('EditSubcuenta', 'update')) {
            $this->reject(403, 'permission-denied');
            return;
        }

        $idcuenta = (int) $this->requestValue('idcuenta', 0);
        $codsubcuenta = trim($this->requestValue('codsubcuenta', ''));
        $descripcion = trim($this->requestValue('descripcion', ''));

        if ($idcuenta <= 0 || empty($codsubcuenta)) {
            $this->reject(400, 'account-code-required');
            return;
        }

        $cuentaInEjercicio = $this->targetAccount($idcuenta);
        if (null === $cuentaInEjercicio) {
            return;
        }
        $targetCodejercicio = $cuentaInEjercicio->codejercicio;

        // Check if subcuenta already exists in target exercise
        $existingSubcuenta = new Subcuenta();
        if (
            $existingSubcuenta->loadWhere([
            new Where('codsubcuenta', $codsubcuenta),
            new Where('codejercicio', $targetCodejercicio),
            ])
        ) {
            $this->reject(400, 'account-already-exists');
            return;
        }

        // Create subcuenta
        $subcuenta = new Subcuenta();
        $subcuenta->codsubcuenta = $codsubcuenta;
        $subcuenta->descripcion = $descripcion ?: $cuentaInEjercicio->descripcion;
        $subcuenta->codcuenta = $cuentaInEjercicio->codcuenta;
        $subcuenta->codejercicio = $targetCodejercicio;
        $subcuenta->idcuenta = $cuentaInEjercicio->idcuenta;

        if (false === $subcuenta->save()) {
            $this->reject(500, 'account-creation-error');
            return;
        }

        $this->response->setContent(json_encode([
            'ok' => true,
            'message' => Tools::lang()->trans('account-created'),
            'data' => [
                'codsubcuenta' => $subcuenta->codsubcuenta,
                'idsubcuenta' => $subcuenta->idsubcuenta,
                'descripcion' => $subcuenta->descripcion,
                'codejercicio' => $subcuenta->codejercicio,
            ],
        ]));
    }
}
