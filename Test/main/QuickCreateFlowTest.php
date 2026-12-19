<?php

/**
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * SPDX-License-Identifier: LGPL-3.0-or-later
 */

namespace FacturaScripts\Test\Plugins\QuickCreate;

use FacturaScripts\Core\Base\ControllerPermissions;
use FacturaScripts\Core\Lib\AssetManager;
use FacturaScripts\Core\Request;
use FacturaScripts\Core\Response;
use FacturaScripts\Core\Session;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Almacen;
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
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Dinamic\Model\Variante;
use FacturaScripts\Plugins\QuickCreate\Controller\QuickCreateAction;
use FacturaScripts\Plugins\QuickCreate\Extension\Controller\EditFacturaCliente as QuickCreateExtension;
use FacturaScripts\Plugins\QuickCreate\Init;
use PHPUnit\Framework\TestCase;

final class QuickCreateFlowTest extends TestCase
{
    private array $cleanup = [];
    private $originalPermissions;

    protected function setUp(): void
    {
        $this->originalPermissions = Session::get('permissions');
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->cleanup) as $model) {
            $model->delete();
        }
        Session::set('permissions', $this->originalPermissions);
        Tools::log()->clear();
    }

    public function testAllActionsRequireTheirPermission(): void
    {
        foreach (
            [
            'create-product', 'create-account', 'get-product-options', 'search-subcuenta',
            'get-exercise-info', 'search-cuentas', 'get-next-subcuenta-code', 'create-subcuenta',
            ] as $action
        ) {
            $result = $this->call($action, [], 403, false);
            self::assertFalse($result['ok']);
        }
        self::assertFalse($this->call('unknown', [], 400)['ok']);
        $init = new Init();
        $init->init();
        $init->update();
        $init->uninstall();
        self::assertFalse((new QuickCreateAction('QuickCreateAction'))->getPageData()['showonmenu']);
    }

    public function testExtensionLoadsAssetsOnlyWithPermissions(): void
    {
        try {
            foreach (
                [
                new \FacturaScripts\Core\Controller\EditFacturaCliente('EditFacturaCliente'),
                new \FacturaScripts\Core\Controller\EditAsiento('EditAsiento'),
                ] as $page
            ) {
                $page->user = $this->createStub(User::class);
                $page->user->method('can')->willReturn(false, false, true, true, true);
                AssetManager::clear();
                (new QuickCreateExtension())->createViews()->call($page);
                self::assertSame([], AssetManager::getJs());
                (new QuickCreateExtension())->createViews()->call($page);
                self::assertNotEmpty(AssetManager::getJs());
                self::assertNotEmpty(AssetManager::getCss());
            }
            $host = new class () {
                public $user;
            };
            $host->user = new class () {
                public function can(string $page): bool
                {
                    throw new \RuntimeException('Permission service unavailable');
                }
            };
            (new QuickCreateExtension())->createViews()->call($host);
            self::assertNotEmpty(Tools::log()->read('', ['error']));
        } finally {
            AssetManager::clear();
        }
    }

    public function testProductCreationPersistsVariantAndRejectsDuplicates(): void
    {
        $family = new Familia();
        $family->descripcion = 'Quick coverage';
        self::assertTrue($family->save());
        $this->cleanup[] = $family;
        $manufacturer = new Fabricante();
        $manufacturer->nombre = 'Quick coverage';
        self::assertTrue($manufacturer->save());
        $this->cleanup[] = $manufacturer;
        $supplier = new Proveedor();
        $supplier->nombre = 'Quick coverage';
        $supplier->cifnif = substr(uniqid(), -9);
        self::assertTrue($supplier->save(), json_encode(Tools::log()->read('', ['warning', 'error'])));
        $this->cleanup[] = $supplier;
        $tax = $this->tax();
        $reference = uniqid('QC-');
        $result = $this->call('create-product', [
            'referencia' => $reference, 'descripcion' => 'Created through API', 'precio' => '12.5',
            'codfamilia' => $family->codfamilia, 'codfabricante' => $manufacturer->codfabricante,
            'codimpuesto' => $tax->codimpuesto, 'nostock' => 'TRUE', 'ventasinstock' => 'TRUE',
            'publico' => 'TRUE', 'codbarras' => '123456789', 'codproveedor' => $supplier->codproveedor,
            'preciocompra' => '10', 'dtopor' => '10', 'margen' => '20',
        ]);
        self::assertTrue($result['ok']);
        $product = Producto::find($result['data']['idproducto']);
        self::assertNotNull($product);
        $this->cleanup[] = $product;
        $variant = Variante::find($result['data']['idvariante']);
        self::assertEquals(9, $variant->coste);
        self::assertSame('123456789', $variant->codbarras);
        self::assertTrue($product->nostock);
        self::assertFalse($this->call('create-product', ['referencia' => $reference], 400)['ok']);
        self::assertFalse($this->call('create-product', [], 400)['ok']);
        self::assertFalse($this->call('create-product', ['referencia' => str_repeat('x', 100)], 500)['ok']);
        $options = $this->call('get-product-options')['data'];
        self::assertContains(
            (string)$family->codfamilia,
            array_map('strval', array_column($options['familias'], 'value'))
        );
        self::assertContains(
            (string)$manufacturer->codfabricante,
            array_map('strval', array_column($options['fabricantes'], 'value'))
        );
        self::assertContains(
            (string)$supplier->codproveedor,
            array_map('strval', array_column($options['proveedores'], 'value'))
        );
        self::assertNotEmpty($options['impuestos']);
    }

    public function testProductWithoutMarginAndWithInitialStock(): void
    {
        $warehouses = Almacen::all();
        self::assertNotEmpty($warehouses);
        $tax = $this->tax();
        foreach ([0, 5] as $cost) {
            $result = $this->call('create-product', [
                'referencia' => uniqid('QCS-'), 'descripcion' => 'Stock fixture', 'precio' => '15',
                'codimpuesto' => $tax->codimpuesto,
                'stock' => '3', 'codalmacen' => $warehouses[0]->codalmacen, 'preciocompra' => (string)$cost,
            ]);
            self::assertTrue($result['ok']);
            $product = Producto::find($result['data']['idproducto']);
            $this->cleanup[] = $product;
            $variant = Variante::find($result['data']['idvariante']);
            self::assertEquals(15, $variant->precio);
            self::assertEquals($cost, $variant->coste);
            $stock = Stock::findWhere([Where::eq('referencia', $variant->referencia)]);
            self::assertSame($warehouses[0]->codalmacen, $stock->codalmacen);
            self::assertEquals(3, $stock->cantidad);
        }
    }

    public function testReadAccessDoesNotAllowCreation(): void
    {
        foreach (['create-product', 'create-account', 'create-subcuenta'] as $action) {
            self::assertFalse($this->call($action, [], 403, 'access')['ok']);
        }
    }

    public function testInvalidOptionsDoNotLeaveAProduct(): void
    {
        $cases = [
            ['stock' => '3'],
            ['stock' => '3', 'codalmacen' => 'missing'],
            ['codproveedor' => 'missing', 'preciocompra' => '10'],
        ];
        foreach ($cases as $options) {
            $ref = uniqid('QC-');
            $result = $this->call('create-product', ['referencia' => $ref] + $options, 400);
            self::assertFalse($result['ok']);
            self::assertSame(0, Producto::count([Where::eq('referencia', $ref)]));
        }
    }

    public function testInvalidBarcodeRollsBackProductAndAutoCreatedVariant(): void
    {
        $ref = uniqid('QC-');
        $result = $this->call('create-product', [
            'referencia' => $ref, 'descripcion' => 'Invalid barcode',
            'codimpuesto' => $this->tax()->codimpuesto, 'codbarras' => str_repeat('1', 21),
        ], 500);
        self::assertFalse($result['ok']);
        self::assertSame(0, Producto::count([Where::eq('referencia', $ref)]));
        self::assertSame(0, Variante::count([Where::eq('referencia', $ref)]));
    }

    public function testRefusedStockRollsBackProductVariantAndSupplier(): void
    {
        $ref = uniqid('QC-');
        $supplier = new Proveedor();
        $supplier->nombre = 'Quick rollback';
        $supplier->cifnif = substr(uniqid(), -9);
        self::assertTrue($supplier->save());
        $this->cleanup[] = $supplier;

        // A stock extension rejects only this fixture, after the other inserts.
        $guard = new class ($ref) {
            public bool $sawSupplier = false;

            public function __construct(public string $reference)
            {
            }

            public function saveBefore(): \Closure
            {
                $guard = $this;
                return function () use ($guard): bool {
                    if ($this->referencia !== $guard->reference) {
                        return true;
                    }
                    $guard->sawSupplier = 1 === ProductoProveedor::count([Where::eq('referencia', $this->referencia)]);
                    return false;
                };
            }
        };
        Stock::addExtension($guard);
        $result = $this->call('create-product', [
            'referencia' => $ref, 'descripcion' => 'Rollback', 'precio' => '6',
            'codimpuesto' => $this->tax()->codimpuesto,
            'stock' => '2', 'codalmacen' => Almacen::all()[0]->codalmacen,
            'codproveedor' => $supplier->codproveedor, 'preciocompra' => '4',
        ], 500);
        self::assertFalse($result['ok']);
        self::assertTrue($guard->sawSupplier, 'The supplier link must exist when stock is refused');
        foreach ([Producto::class, Variante::class, ProductoProveedor::class, Stock::class] as $class) {
            self::assertSame(0, $class::count([Where::eq('referencia', $ref)]), $class);
        }
    }

    public function testAccountsAndSuggestionsUseRealExercise(): void
    {
        [$exercise, $account] = $this->account();
        $code = str_pad($account->codcuenta, $exercise->longsubcuenta - 1, '0') . '1';
        $result = $this->call('create-account', [
            'codsubcuenta' => $code, 'codejercicio' => $exercise->codejercicio,
        ]);
        self::assertTrue($result['ok']);
        $sub = Subcuenta::find($result['data']['idsubcuenta']);
        $this->cleanup[] = $sub;
        self::assertSame($account->descripcion, $sub->descripcion);
        self::assertEquals($account->idcuenta, $sub->idcuenta);
        self::assertFalse($this->call('create-account', [
            'codsubcuenta' => $code, 'codejercicio' => $exercise->codejercicio,
        ], 400)['ok']);
        $next = $this->call('get-next-subcuenta-code', ['idcuenta' => (string)$account->idcuenta]);
        self::assertSame(substr($code, 0, -1) . '2', $next['data']['codsubcuenta']);
        $result = $this->call('create-subcuenta', [
            'idcuenta' => (string)$account->idcuenta, 'codsubcuenta' => $next['data']['codsubcuenta'],
            'codejercicio' => $exercise->codejercicio, 'descripcion' => 'Distinct search label',
        ]);
        self::assertTrue($result['ok']);
        $this->cleanup[] = Subcuenta::find($result['data']['idsubcuenta']);
        self::assertFalse($this->call('create-subcuenta', [
            'idcuenta' => (string)$account->idcuenta, 'codsubcuenta' => $next['data']['codsubcuenta'],
        ], 400)['ok']);
        $queries = [$account->codcuenta, $account->codcuenta . '.1', $account->codcuenta . '.3', 'Distinct search'];
        foreach ($queries as $query) {
            $search = $this->call('search-subcuenta', ['query' => $query]);
            self::assertTrue($search['ok']);
            self::assertSame($exercise->codejercicio, $search['codejercicio']);
        }
        self::assertSame([], $this->call('search-subcuenta')['data']);
        self::assertNotEmpty($this->call('search-cuentas')['data']);
        $search = $this->call('search-cuentas', ['query' => $account->codcuenta]);
        self::assertContains((int)$account->idcuenta, array_map('intval', array_column($search['data'], 'idcuenta')));
        self::assertSame($exercise->codejercicio, $this->call('get-exercise-info')['data']['codejercicio']);
    }

    public function testAccountSearchSuggestionsAndCreationUseTheDocumentYear(): void
    {
        [$source, $parent] = $this->account();
        $year = 2090;
        while (Ejercicio::count([Where::eq('codejercicio', (string)$year)])) {
            $year++;
        }
        $target = new Ejercicio();
        $target->idempresa = $source->idempresa;
        $target->codejercicio = (string)$year;
        $target->nombre = 'QuickCreate ' . $year;
        $target->fechainicio = '01-01-' . $year;
        $target->fechafin = '31-12-' . $year;
        $target->longsubcuenta = 8;
        self::assertTrue($target->save());
        $this->cleanup[] = $target;

        $params = ['codejercicio' => $target->codejercicio, 'idcuenta' => (string)$parent->idcuenta];
        self::assertFalse($this->call('get-next-subcuenta-code', $params, 400)['ok']);
        $account = new Cuenta();
        $account->codejercicio = $target->codejercicio;
        $account->codcuenta = $parent->codcuenta;
        $account->descripcion = 'Document year';
        self::assertTrue($account->save());
        $this->cleanup[] = $account;

        $info = $this->call('get-exercise-info', $params);
        self::assertSame($target->codejercicio, $info['data']['codejercicio']);
        self::assertSame(8, (int)$info['data']['longsubcuenta']);
        $accounts = $this->call('search-cuentas', $params + ['query' => $parent->codcuenta]);
        self::assertSame((int)$account->idcuenta, (int)$accounts['data'][0]['idcuenta']);
        $next = $this->call('get-next-subcuenta-code', $params)['data'];
        self::assertSame($target->codejercicio, $next['codejercicio']);
        self::assertSame($account->codcuenta . '00001', $next['codsubcuenta']);
        $created = $this->call('create-subcuenta', $params + ['codsubcuenta' => $next['codsubcuenta']]);
        $sub = Subcuenta::find($created['data']['idsubcuenta']);
        $this->cleanup[] = $sub;
        self::assertSame($target->codejercicio, $sub->codejercicio);
        self::assertEquals($account->idcuenta, $sub->idcuenta);
        $search = $this->call('search-subcuenta', $params + ['query' => $parent->codcuenta]);
        self::assertSame($target->codejercicio, $search['codejercicio']);
        self::assertNotEmpty($search['data']);

        $target->estado = Ejercicio::EXERCISE_STATUS_CLOSED;
        self::assertTrue($target->save());
        try {
            self::assertSame([], $this->call('search-cuentas', $params)['data']);
            self::assertSame([], $this->call('search-subcuenta', $params + ['query' => '777'])['data']);
            self::assertFalse($this->call('get-exercise-info', $params, 404)['ok']);
            self::assertFalse($this->call('get-next-subcuenta-code', $params, 400)['ok']);
            self::assertFalse($this->call('create-subcuenta', $params + ['codsubcuenta' => '99900003'], 400)['ok']);
            self::assertFalse($this->call('create-account', $params + ['codsubcuenta' => '99900004'], 400)['ok']);
        } finally {
            $target->estado = Ejercicio::EXERCISE_STATUS_OPEN;
            self::assertTrue($target->save());
        }
    }

    public function testInvalidAccountRequestsDoNotCreateRecords(): void
    {
        [$exercise, $account] = $this->account();
        foreach (
            [
            ['create-account', [], 400],
            ['create-account', ['codsubcuenta' => '123', 'codejercicio' => 'missing'], 400],
            ['create-account', ['codsubcuenta' => '123', 'codejercicio' => $exercise->codejercicio], 400],
            ['create-account', [
                'codsubcuenta' => str_repeat('x', $exercise->longsubcuenta),
                'codejercicio' => $exercise->codejercicio,
            ], 400],
            ['get-next-subcuenta-code', [], 400],
            ['get-next-subcuenta-code', ['idcuenta' => '2147483647'], 404],
            ['get-next-subcuenta-code', ['idcuenta' => (string)$account->idcuenta, 'codejercicio' => 'missing'], 400],
            ['create-subcuenta', [], 400],
            ['create-subcuenta', ['idcuenta' => '2147483647', 'codsubcuenta' => '123'], 404],
            ['create-subcuenta', [
                'idcuenta' => (string)$account->idcuenta, 'codsubcuenta' => '123', 'codejercicio' => 'missing',
            ], 400],
            ['create-subcuenta', ['idcuenta' => (string)$account->idcuenta, 'codsubcuenta' => 'bad'], 500],
            ] as [$action, $data, $status]
        ) {
            self::assertFalse($this->call($action, $data, $status)['ok']);
        }
    }

    private function tax(): Impuesto
    {
        $tax = new Impuesto();
        $tax->codimpuesto = 'Q' . substr(uniqid(), -6);
        $tax->descripcion = 'Quick coverage';
        $tax->iva = 0;
        self::assertTrue($tax->save());
        $this->cleanup[] = $tax;
        return $tax;
    }

    private function account(): array
    {
        $exercise = new Ejercicio();
        self::assertTrue($exercise->loadWhere([Where::eq('estado', 'ABIERTO')]));
        $account = new Cuenta();
        for ($prefix = 850; $prefix < 1000; $prefix++) {
            $where = [Where::eq('codcuenta', (string)$prefix), Where::eq('codejercicio', $exercise->codejercicio)];
            if (!Cuenta::count($where)) {
                $account->codcuenta = (string)$prefix;
                break;
            }
        }
        $account->codejercicio = $exercise->codejercicio;
        $account->descripcion = uniqid('Quick coverage ');
        self::assertTrue($account->save());
        $this->cleanup[] = $account;
        return [$exercise, $account];
    }

    private function call(string $action, array $data = [], int $status = 200, bool|string $allowed = true): array
    {
        $user = $this->createStub(User::class);
        $user->method('can')->willReturnCallback(
            static fn ($page, $permission = 'access') => true === $allowed || $allowed === $permission
        );
        $user->nick = 'quick-test';
        $controller = new QuickCreateAction('QuickCreateAction');
        $controller->request = new Request(['request' => ['action' => $action] + $data]);
        $response = new Response();
        $permissions = new ControllerPermissions();
        $permissions->allowAccess = true;
        $controller->privateCore($response, $user, $permissions);
        $result = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(
            $status,
            $response->getHttpCode(),
            json_encode([$result, Tools::log()->read('', ['error', 'warning'])])
        );
        return $result;
    }
}
