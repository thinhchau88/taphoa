<?php

declare(strict_types=1);

namespace App\Modules\Brand\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Brand\Contracts\BrandCatalog;
use App\Modules\Brand\Http\Requests\StoreBrandRequest;
use App\Modules\Brand\Http\Requests\UpdateBrandRequest;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class BrandController extends Controller
{
    public function __construct(
        private readonly BrandCatalog $brands,
    ) {}

    public function index(): View
    {
        return view('admin.brand.index', [
            'brands' => $this->brands->listAll(),
        ]);
    }

    public function create(): View
    {
        return view('admin.brand.form', [
            'brand' => null,
        ]);
    }

    public function store(StoreBrandRequest $request): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validated();

        $logoPath = $request->hasFile('logo')
            ? $request->file('logo')->store('brands', 'public') ?: null
            : null;

        $this->brands->create([
            ...$data,
            'logo_path' => $logoPath,
            'is_active' => $request->boolean('is_active', true),
        ], $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.brands.index')->with('success', 'Đã tạo thương hiệu mới.');
    }

    public function edit(int $brandId): View
    {
        $brand = $this->brands->find($brandId);
        abort_if($brand === null, 404);

        return view('admin.brand.form', [
            'brand' => $brand,
        ]);
    }

    public function update(UpdateBrandRequest $request, int $brandId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validated();

        $logoPath = $request->hasFile('logo')
            ? $request->file('logo')->store('brands', 'public') ?: null
            : null;

        $this->brands->update($brandId, [
            ...$data,
            'logo_path' => $logoPath,
            'is_active' => $request->boolean('is_active'),
        ], $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.brands.index')->with('success', 'Đã cập nhật thương hiệu.');
    }

    public function destroy(int $brandId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $this->brands->delete($brandId, $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.brands.index')->with('success', 'Đã xóa thương hiệu.');
    }
}
