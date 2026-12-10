<?php

declare(strict_types=1);

namespace App\Modules\Supplier\Services;

use App\Modules\Supplier\Contracts\SupplierDirectory;
use App\Modules\Supplier\DTOs\SupplierData;
use App\Modules\Supplier\Models\Supplier;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Sequences\SequenceGenerator;
use App\Shared\Support\TextFolder;
use Illuminate\Database\ConnectionInterface;

final class SupplierService implements SupplierDirectory
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly SequenceGenerator $sequences,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return list<SupplierData>
     */
    public function listAll(?string $search = null): array
    {
        $query = Supplier::query()->orderBy('name');

        if ($search !== null && trim($search) !== '') {
            $raw = trim($search);
            $folded = TextFolder::fold($raw);
            $query->where(function ($q) use ($raw, $folded): void {
                $q->where('search_name', 'like', "%{$folded}%")
                    ->orWhere('code', 'like', "%{$raw}%")
                    ->orWhere('phone', 'like', "%{$raw}%");
            });
        }

        return $query->get()->map(fn (Supplier $s): SupplierData => $this->toData($s))->values()->all();
    }

    /**
     * @return list<SupplierData>
     */
    public function listActive(): array
    {
        return Supplier::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Supplier $s): SupplierData => $this->toData($s))
            ->values()
            ->all();
    }

    public function find(int $supplierId): ?SupplierData
    {
        $supplier = Supplier::query()->find($supplierId);

        return $supplier ? $this->toData($supplier) : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): SupplierData
    {
        $supplier = $this->db->transaction(function () use ($attributes, $actorAdminId, $actorName): Supplier {
            $code = isset($attributes['code']) && trim((string) $attributes['code']) !== ''
                ? strtoupper(trim((string) $attributes['code']))
                : $this->sequences->next('SUPPLIER', 'NCC');

            if (Supplier::withTrashed()->where('code', $code)->exists()) {
                throw new BusinessException('Mã nhà cung cấp đã tồn tại.', 'supplier.duplicate_code');
            }

            $name = trim((string) $attributes['name']);
            $supplier = Supplier::query()->create([
                'code' => $code,
                'name' => $name,
                'search_name' => TextFolder::fold($name),
                'contact_name' => isset($attributes['contact_name']) ? (string) $attributes['contact_name'] : null,
                'phone' => isset($attributes['phone']) ? (string) $attributes['phone'] : null,
                'email' => isset($attributes['email']) ? (string) $attributes['email'] : null,
                'tax_code' => isset($attributes['tax_code']) ? (string) $attributes['tax_code'] : null,
                'address' => isset($attributes['address']) ? (string) $attributes['address'] : null,
                'note' => isset($attributes['note']) ? (string) $attributes['note'] : null,
                'is_active' => (bool) ($attributes['is_active'] ?? true),
            ]);

            $this->audit->record(
                module: 'Supplier',
                action: 'supplier.created',
                auditableType: 'SUPPLIER',
                auditableId: $supplier->id,
                new: ['code' => $supplier->code, 'name' => $supplier->name],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $supplier;
        });

        return $this->toData($supplier);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(int $supplierId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): SupplierData
    {
        $supplier = $this->db->transaction(function () use ($supplierId, $attributes, $actorAdminId, $actorName): Supplier {
            $supplier = Supplier::query()->lockForUpdate()->findOrFail($supplierId);
            $old = ['name' => $supplier->name, 'is_active' => $supplier->is_active];

            $name = trim((string) $attributes['name']);
            $supplier->name = $name;
            $supplier->search_name = TextFolder::fold($name);
            $supplier->contact_name = isset($attributes['contact_name']) ? (string) $attributes['contact_name'] : null;
            $supplier->phone = isset($attributes['phone']) ? (string) $attributes['phone'] : null;
            $supplier->email = isset($attributes['email']) ? (string) $attributes['email'] : null;
            $supplier->tax_code = isset($attributes['tax_code']) ? (string) $attributes['tax_code'] : null;
            $supplier->address = isset($attributes['address']) ? (string) $attributes['address'] : null;
            $supplier->note = isset($attributes['note']) ? (string) $attributes['note'] : null;
            $supplier->is_active = (bool) ($attributes['is_active'] ?? true);
            $supplier->save();

            $this->audit->record(
                module: 'Supplier',
                action: 'supplier.updated',
                auditableType: 'SUPPLIER',
                auditableId: $supplier->id,
                old: $old,
                new: ['name' => $supplier->name, 'is_active' => $supplier->is_active],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $supplier;
        });

        return $this->toData($supplier);
    }

    public function delete(int $supplierId, ?int $actorAdminId = null, ?string $actorName = null): void
    {
        $this->db->transaction(function () use ($supplierId, $actorAdminId, $actorName): void {
            $supplier = Supplier::query()->lockForUpdate()->findOrFail($supplierId);

            if ($this->db->table('purchase_orders')->where('supplier_id', $supplier->id)->exists()) {
                throw new BusinessException('Nhà cung cấp đã có đơn mua hàng, hãy chuyển sang ngừng hoạt động.', 'supplier.in_use');
            }

            $old = ['code' => $supplier->code, 'name' => $supplier->name];
            $supplier->delete();

            $this->audit->record(
                module: 'Supplier',
                action: 'supplier.deleted',
                auditableType: 'SUPPLIER',
                auditableId: $supplierId,
                old: $old,
                actor: $this->actor($actorAdminId, $actorName),
            );
        });
    }

    private function toData(Supplier $supplier): SupplierData
    {
        return new SupplierData(
            id: $supplier->id,
            code: $supplier->code,
            name: $supplier->name,
            contactName: $supplier->contact_name,
            phone: $supplier->phone,
            email: $supplier->email,
            taxCode: $supplier->tax_code,
            address: $supplier->address,
            note: $supplier->note,
            isActive: $supplier->is_active,
        );
    }

    /**
     * @return array{type?: string, id?: int|null, name?: string|null}
     */
    private function actor(?int $adminId, ?string $name): array
    {
        if ($adminId === null) {
            return ['type' => AuditLogger::ACTOR_SYSTEM];
        }

        return [
            'type' => AuditLogger::ACTOR_ADMIN,
            'id' => $adminId,
            'name' => $name,
        ];
    }
}
