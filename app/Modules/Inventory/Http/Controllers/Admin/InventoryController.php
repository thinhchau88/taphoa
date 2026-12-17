<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Product\Contracts\ProductCatalog;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class InventoryController extends Controller
{
    public function __construct(
        private readonly StockQuery $stocks,
        private readonly ProductCatalog $products,
    ) {}

    public function index(): View
    {
        return view('admin.inventory.index', [
            'stocks' => $this->stocks->listStocks(),
            'sellableUnits' => $this->products->listAllSellableUnits(),
        ]);
    }

    public function batches(Request $request): View
    {
        $unitId = $request->filled('variant_unit_id') ? $request->integer('variant_unit_id') : null;

        return view('admin.inventory.batches', [
            'balances' => $this->stocks->listBatchBalances($unitId),
            'sellableUnits' => $this->products->listAllSellableUnits(),
            'selectedUnitId' => $unitId,
        ]);
    }

    public function transactions(Request $request): View
    {
        $unitId = $request->filled('variant_unit_id') ? $request->integer('variant_unit_id') : null;
        $search = $request->string('q')->trim()->toString();
        $dateFrom = $request->string('date_from')->trim()->toString();
        $dateTo = $request->string('date_to')->trim()->toString();

        return view('admin.inventory.transactions', [
            'transactions' => $this->stocks->listTransactions(
                variantUnitId: $unitId,
                limit: 150,
                search: $search !== '' ? $search : null,
                dateFrom: $dateFrom !== '' ? $dateFrom : null,
                dateTo: $dateTo !== '' ? $dateTo : null,
            ),
            'sellableUnits' => $this->products->listAllSellableUnits(),
            'selectedUnitId' => $unitId,
            'filters' => [
                'q' => $search,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
        ]);
    }

    public function alerts(): View
    {
        return view('admin.inventory.alerts', [
            'lowStocks' => $this->stocks->lowStockAlerts(10),
            'expiryAlerts' => $this->stocks->expiryAlerts(30),
            'sellableUnits' => $this->products->listAllSellableUnits(),
        ]);
    }
}
