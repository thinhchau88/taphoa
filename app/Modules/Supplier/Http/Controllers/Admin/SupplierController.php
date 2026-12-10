<?php

declare(strict_types=1);

namespace App\Modules\Supplier\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class SupplierController extends Controller
{
    public function __construct(
        private readonly SupplierDirectory $suppliers,
    ) {}

    public function index(Request $request): View
    {
        $search = $request->string('q')->toString();

        return view('admin.supplier.index', [
            'suppliers' => $this->suppliers->listAll($search !== '' ? $search : null),
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('admin.supplier.form', [
            'supplier' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:20', 'unique:suppliers,code'],
            'name' => ['required', 'string', 'max:200'],
            'contact_name' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'string', 'email', 'max:191'],
            'tax_code' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $this->suppliers->create([
            ...$data,
            'is_active' => $request->boolean('is_active', true),
        ], $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.suppliers.index')->with('success', 'Đã thêm nhà cung cấp mới.');
    }

    public function edit(int $supplierId): View
    {
        $supplier = $this->suppliers->find($supplierId);
        abort_if($supplier === null, 404);

        return view('admin.supplier.form', [
            'supplier' => $supplier,
        ]);
    }

    public function update(Request $request, int $supplierId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'contact_name' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'string', 'email', 'max:191'],
            'tax_code' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $this->suppliers->update($supplierId, [
            ...$data,
            'is_active' => $request->boolean('is_active'),
        ], $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.suppliers.index')->with('success', 'Đã cập nhật nhà cung cấp.');
    }

    public function destroy(int $supplierId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $this->suppliers->delete($supplierId, $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.suppliers.index')->with('success', 'Đã xóa nhà cung cấp.');
    }
}
