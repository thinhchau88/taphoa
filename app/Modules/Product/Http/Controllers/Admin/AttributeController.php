<?php

declare(strict_types=1);

namespace App\Modules\Product\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Product\Contracts\AttributeCatalog;
use App\Modules\Product\Http\Requests\StoreAttributeRequest;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class AttributeController extends Controller
{
    public function __construct(
        private readonly AttributeCatalog $attributes,
    ) {}

    public function index(): View
    {
        return view('admin.attribute.index', [
            'attributes' => $this->attributes->listAll(),
        ]);
    }

    public function store(StoreAttributeRequest $request): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validated();

        $this->attributes->createAttribute([
            ...$data,
            'is_variant_defining' => $request->boolean('is_variant_defining', true),
            'is_filterable' => $request->boolean('is_filterable'),
            'is_visible' => $request->boolean('is_visible', true),
        ], $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.attributes.index')->with('success', 'Đã tạo thuộc tính mới.');
    }

    public function addValue(Request $request, int $attributeId): RedirectResponse
    {
        $data = $request->validate([
            'value' => ['required', 'string', 'max:150'],
            'color_hex' => ['nullable', 'string', 'size:7'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        $this->attributes->addValue(
            attributeId: $attributeId,
            value: (string) $data['value'],
            colorHex: isset($data['color_hex']) ? (string) $data['color_hex'] : null,
            sortOrder: (int) ($data['sort_order'] ?? 0),
        );

        return redirect()->route('admin.attributes.index')->with('success', 'Đã thêm giá trị thuộc tính.');
    }

    public function removeValue(int $attributeId, int $valueId): RedirectResponse
    {
        $this->attributes->removeValue($attributeId, $valueId);

        return redirect()->route('admin.attributes.index')->with('success', 'Đã xóa giá trị thuộc tính.');
    }

    public function destroy(int $attributeId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $this->attributes->deleteAttribute($attributeId, $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.attributes.index')->with('success', 'Đã xóa thuộc tính.');
    }
}
