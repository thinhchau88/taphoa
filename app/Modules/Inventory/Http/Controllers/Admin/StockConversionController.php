<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Contracts\StockConversionPort;
use App\Modules\Inventory\DTOs\ConvertibleBatchOptionData;
use App\Modules\Inventory\Http\Requests\ReverseStockConversionRequest;
use App\Modules\Inventory\Http\Requests\StoreStockConversionRequest;
use App\Shared\Contracts\AuthorizableAdmin;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class StockConversionController extends Controller
{
    public function __construct(
        private readonly StockConversionPort $conversions,
    ) {}

    public function index(Request $request): View
    {
        $filters = [
            'q' => $request->string('q')->toString(),
            'type' => $request->string('type')->toString(),
            'from' => $request->string('from')->toString(),
            'to' => $request->string('to')->toString(),
        ];

        return view('admin.inventory.conversions.index', [
            'conversions' => $this->conversions->paginateConversions($filters, 20),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        return view('admin.inventory.conversions.create', [
            'variants' => $this->conversions->listConvertibleVariants(),
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        $variantId = $request->integer('variant_id');
        $sourceUnitId = $request->integer('source_unit_id');

        if ($variantId <= 0 || $sourceUnitId <= 0) {
            return ApiResponse::success(['batches' => []]);
        }

        $batches = array_map(
            static fn (ConvertibleBatchOptionData $b): array => [
                'batch_id' => $b->batchId,
                'balance_id' => $b->balanceId,
                'batch_code' => $b->batchCode,
                'expires_on' => $b->expiresOn,
                'received_at' => $b->receivedAt,
                'on_hand_quantity' => $b->onHandQuantity,
                'reserved_quantity' => $b->reservedQuantity,
                'available_quantity' => $b->availableQuantity,
                'total_cost' => $b->totalCost,
                'unit_cost' => $b->unitCost,
                'is_fefo_recommended' => $b->isFefoRecommended,
            ],
            $this->conversions->listConvertibleBatches($variantId, $sourceUnitId),
        );

        return ApiResponse::success(['batches' => $batches]);
    }

    public function store(StoreStockConversionRequest $request): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validated();

        $conversion = $this->conversions->convert(
            lines: [[
                'batch_id' => (int) $data['batch_id'],
                'source_variant_unit_id' => (int) $data['source_variant_unit_id'],
                'target_variant_unit_id' => (int) $data['target_variant_unit_id'],
                'source_quantity' => (int) $data['source_quantity'],
            ]],
            reason: (string) $data['reason'],
            actorAdminId: $actor->adminId(),
            actorName: $actor->adminName(),
            note: isset($data['note']) ? (string) $data['note'] : null,
            idempotencyKey: isset($data['idempotency_key']) ? (string) $data['idempotency_key'] : null,
        );

        return redirect()->route('admin.stock-conversions.show', $conversion->id)
            ->with('success', "Đã thực hiện chuyển đổi đơn vị kho thành công ({$conversion->code}).");
    }

    public function show(int $conversionId): View
    {
        $conversion = $this->conversions->findConversion($conversionId);
        abort_if($conversion === null, 404);

        return view('admin.inventory.conversions.show', [
            'conversion' => $conversion,
            'reverseIdempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function reverse(ReverseStockConversionRequest $request, int $conversionId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validated();

        $reversal = $this->conversions->reverse(
            conversionId: $conversionId,
            reason: (string) $data['reason'],
            actorAdminId: $actor->adminId(),
            actorName: $actor->adminName(),
            idempotencyKey: isset($data['idempotency_key']) ? (string) $data['idempotency_key'] : null,
        );

        return redirect()->route('admin.stock-conversions.show', $reversal->id)
            ->with('success', "Đã tạo phiếu hủy ngược {$reversal->code} và khôi phục chính xác tồn kho + giá vốn.");
    }
}
