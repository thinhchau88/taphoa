<?php

declare(strict_types=1);

namespace App\Modules\Customer\Services;

use App\Modules\Admin\Contracts\AdminDirectory;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Customer\DTOs\CustomerData;
use App\Modules\Customer\DTOs\CustomerGroupData;
use App\Modules\Customer\DTOs\CustomerGroupHistoryData;
use App\Modules\Customer\Enums\CustomerStatus;
use App\Modules\Customer\Events\CustomerGroupChanged;
use App\Modules\Customer\Events\CustomerRegistered;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerAddress;
use App\Modules\Customer\Models\CustomerGroup;
use App\Modules\Customer\Models\CustomerGroupHistory;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Sequences\SequenceGenerator;
use App\Shared\Support\BusinessTime;
use App\Shared\Support\TextFolder;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Event;

final class CustomerService implements CustomerAccountService, CustomerDirectory
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly SequenceGenerator $sequences,
        private readonly AuditLogger $audit,
        private readonly BusinessTime $time,
        private readonly AdminDirectory $admins,
    ) {}

    public function find(int $customerId): ?CustomerData
    {
        $customer = Customer::query()->with('group')->find($customerId);

        return $customer ? $this->toCustomerData($customer) : null;
    }

    public function findByIdentifier(string $identifier): ?CustomerData
    {
        $trimmed = trim($identifier);
        if ($trimmed === '') {
            return null;
        }

        $customer = Customer::query()
            ->with('group')
            ->where('is_walk_in', false)
            ->where(function ($query) use ($trimmed): void {
                $query->where('phone', $trimmed)->orWhere('email', mb_strtolower($trimmed));
            })
            ->first();

        return $customer ? $this->toCustomerData($customer) : null;
    }

    public function walkIn(): CustomerData
    {
        $customer = Customer::query()->with('group')->where('is_walk_in', true)->firstOrFail();

        return $this->toCustomerData($customer);
    }

    public function recordLogin(int $customerId): void
    {
        Customer::query()
            ->where('id', $customerId)
            ->update(['last_login_at' => $this->time->now()]);
    }

    /**
     * @return list<CustomerData>
     */
    public function listAll(?string $search = null, ?int $limit = null): array
    {
        $query = Customer::query()
            ->with('group')
            ->where('is_walk_in', false)
            ->orderByDesc('id');

        if ($search !== null && trim($search) !== '') {
            $folded = TextFolder::fold($search);
            $raw = trim($search);
            $query->where(function ($q) use ($folded, $raw): void {
                $q->where('search_name', 'like', "%{$folded}%")
                    ->orWhere('phone', 'like', "%{$raw}%")
                    ->orWhere('email', 'like', "%{$raw}%")
                    ->orWhere('code', 'like', "%{$raw}%");
            });
        }

        if ($limit !== null) {
            $query->limit(max(1, $limit));
        }

        return $query->get()
            ->map(fn (Customer $customer): CustomerData => $this->toCustomerData($customer))
            ->values()
            ->all();
    }

    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = Customer::query()
            ->with('group')
            ->where('is_walk_in', false)
            ->orderByDesc('id');

        $search = isset($filters['q']) ? trim((string) $filters['q']) : '';
        if ($search !== '') {
            $folded = TextFolder::fold($search);
            $addressIds = $filters['address_customer_ids'] ?? [];
            $query->where(function ($q) use ($folded, $search, $addressIds): void {
                $q->where('search_name', 'like', "%{$folded}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhereIn('id', CustomerAddress::query()
                        ->select('customer_id')
                        ->where(function ($a) use ($search): void {
                            $a->where('address_line', 'like', "%{$search}%")
                                ->orWhere('ward', 'like', "%{$search}%")
                                ->orWhere('district', 'like', "%{$search}%")
                                ->orWhere('province', 'like', "%{$search}%");
                        }));
                if ($addressIds !== []) {
                    $q->orWhereIn('id', $addressIds);
                }
            });
        }

        if (! empty($filters['group_id'])) {
            $query->where('customer_group_id', (int) $filters['group_id']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        return $query->paginate(max(1, min($perPage, 100)))
            ->withQueryString()
            ->through(fn (Customer $customer): CustomerData => $this->toCustomerData($customer));
    }

    /**
     * @return list<CustomerGroupData>
     */
    public function listGroups(): array
    {
        return CustomerGroup::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (CustomerGroup $group): CustomerGroupData => $this->toGroupData($group))
            ->values()
            ->all();
    }

    public function findGroup(int $groupId): ?CustomerGroupData
    {
        $group = CustomerGroup::query()->find($groupId);

        return $group ? $this->toGroupData($group) : null;
    }

    public function registrationDefaultGroup(): CustomerGroupData
    {
        $group = CustomerGroup::query()
            ->where('is_registration_default', true)
            ->first()
            ?? CustomerGroup::query()->where('code', CustomerGroup::CODE_RETAIL)->firstOrFail();

        return $this->toGroupData($group);
    }

    /**
     * @return list<CustomerGroupHistoryData>
     */
    public function groupHistory(int $customerId): array
    {
        $rows = CustomerGroupHistory::query()
            ->with(['fromGroup:id,name', 'toGroup:id,name'])
            ->where('customer_id', $customerId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $adminNames = [];

        return $rows->map(function (CustomerGroupHistory $row) use (&$adminNames): CustomerGroupHistoryData {
            $adminName = null;
            if ($row->changed_by_admin_id !== null) {
                if (! array_key_exists($row->changed_by_admin_id, $adminNames)) {
                    $adminNames[$row->changed_by_admin_id] = $this->admins->find($row->changed_by_admin_id)?->name;
                }
                $adminName = $adminNames[$row->changed_by_admin_id];
            }

            return new CustomerGroupHistoryData(
                id: $row->id,
                customerId: $row->customer_id,
                fromGroupId: $row->from_group_id,
                fromGroupName: $row->fromGroup?->name,
                toGroupId: $row->to_group_id,
                toGroupName: $row->toGroup->name,
                changedByAdminId: $row->changed_by_admin_id,
                changedByAdminName: $adminName,
                reason: $row->reason,
                createdAt: $row->created_at,
            );
        })->values()->all();
    }

    public function register(
        string $name,
        string $phone,
        ?string $email,
        string $password,
    ): CustomerData {
        $normalizedPhone = trim($phone);
        $normalizedEmail = $email !== null && trim($email) !== '' ? mb_strtolower(trim($email)) : null;

        $customer = $this->db->transaction(function () use ($name, $normalizedPhone, $normalizedEmail, $password): Customer {
            if (Customer::withTrashed()->where('phone', $normalizedPhone)->exists()) {
                throw new BusinessException('Số điện thoại đã được đăng ký.', 'customer.duplicate_phone');
            }

            if ($normalizedEmail !== null && Customer::withTrashed()->where('email', $normalizedEmail)->exists()) {
                throw new BusinessException('Email đã được đăng ký.', 'customer.duplicate_email');
            }

            // New customers always default to the registration default group (RETAIL).
            $defaultGroup = CustomerGroup::query()
                ->where('is_registration_default', true)
                ->first()
                ?? CustomerGroup::query()->where('code', CustomerGroup::CODE_RETAIL)->firstOrFail();

            $code = $this->sequences->next('CUSTOMER', 'KH');

            $customer = Customer::query()->create([
                'code' => $code,
                'customer_group_id' => $defaultGroup->id,
                'name' => trim($name),
                'search_name' => TextFolder::fold($name),
                'phone' => $normalizedPhone,
                'email' => $normalizedEmail,
                'password' => $password,
                'is_walk_in' => false,
                'credit_enabled' => false,
                'status' => CustomerStatus::ACTIVE,
            ]);

            CustomerGroupHistory::query()->create([
                'customer_id' => $customer->id,
                'from_group_id' => null,
                'to_group_id' => $defaultGroup->id,
                'changed_by_admin_id' => null,
                'reason' => 'Đăng ký tài khoản mới',
                'created_at' => $this->time->now(),
            ]);

            return $customer;
        });

        Event::dispatch(new CustomerRegistered($customer->id, $customer->customer_group_id));

        $customer->load('group');

        return $this->toCustomerData($customer);
    }

    public function updateProfile(
        int $customerId,
        string $name,
        string $phone,
        ?string $email,
    ): CustomerData {
        $normalizedPhone = trim($phone);
        $normalizedEmail = $email !== null && trim($email) !== '' ? mb_strtolower(trim($email)) : null;

        $customer = $this->db->transaction(function () use ($customerId, $name, $normalizedPhone, $normalizedEmail): Customer {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customerId);

            if (Customer::withTrashed()->where('phone', $normalizedPhone)->where('id', '!=', $customer->id)->exists()) {
                throw new BusinessException('Số điện thoại đã được sử dụng bởi tài khoản khác.', 'customer.duplicate_phone');
            }

            if ($normalizedEmail !== null && Customer::withTrashed()->where('email', $normalizedEmail)->where('id', '!=', $customer->id)->exists()) {
                throw new BusinessException('Email đã được sử dụng bởi tài khoản khác.', 'customer.duplicate_email');
            }

            $customer->name = trim($name);
            $customer->search_name = TextFolder::fold($name);
            $customer->phone = $normalizedPhone;
            $customer->email = $normalizedEmail;
            $customer->save();

            return $customer;
        });

        $customer->load('group');

        return $this->toCustomerData($customer);
    }

    public function changePassword(int $customerId, string $newPassword): void
    {
        $this->db->transaction(function () use ($customerId, $newPassword): void {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customerId);
            $customer->password = $newPassword;
            $customer->password_changed_at = $this->time->now();
            $customer->save();
        });
    }

    public function changeGroup(
        int $customerId,
        int $toGroupId,
        int $changedByAdminId,
        string $changedByAdminName,
        string $reason,
    ): CustomerData {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new BusinessException('Vui lòng nhập lý do thay đổi nhóm khách hàng.', 'customer.group_change_reason_required');
        }

        [$customer, $fromGroupId] = $this->db->transaction(function () use ($customerId, $toGroupId, $changedByAdminId, $changedByAdminName, $trimmedReason): array {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customerId);

            if ($customer->is_walk_in) {
                throw new BusinessException('Không thể thay đổi nhóm của khách lẻ tại quầy.', 'customer.walk_in_group_immutable');
            }

            $targetGroup = CustomerGroup::query()->where('is_active', true)->findOrFail($toGroupId);

            if ($customer->customer_group_id === $targetGroup->id) {
                throw new BusinessException('Khách hàng đã thuộc nhóm này.', 'customer.group_unchanged');
            }

            $fromGroupId = $customer->customer_group_id;
            $customer->customer_group_id = $targetGroup->id;
            $customer->save();

            $now = $this->time->now();

            CustomerGroupHistory::query()->create([
                'customer_id' => $customer->id,
                'from_group_id' => $fromGroupId,
                'to_group_id' => $targetGroup->id,
                'changed_by_admin_id' => $changedByAdminId,
                'reason' => $trimmedReason,
                'created_at' => $now,
            ]);

            $this->audit->record(
                module: 'Customer',
                action: 'customer.group_changed',
                auditableType: 'CUSTOMER',
                auditableId: $customer->id,
                old: ['customer_group_id' => $fromGroupId],
                new: ['customer_group_id' => $targetGroup->id],
                reason: $trimmedReason,
                actor: [
                    'type' => AuditLogger::ACTOR_ADMIN,
                    'id' => $changedByAdminId,
                    'name' => $changedByAdminName,
                ],
            );

            return [$customer, $fromGroupId];
        });

        Event::dispatch(new CustomerGroupChanged(
            customerId: $customer->id,
            fromGroupId: $fromGroupId,
            toGroupId: $toGroupId,
            changedByAdminId: $changedByAdminId,
        ));

        $customer->load('group');

        return $this->toCustomerData($customer);
    }

    public function setStatus(
        int $customerId,
        CustomerStatus $status,
        int $actorAdminId,
        string $actorAdminName,
    ): CustomerData {
        $customer = $this->db->transaction(function () use ($customerId, $status, $actorAdminId, $actorAdminName): Customer {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customerId);

            if ($customer->is_walk_in) {
                throw new BusinessException('Không thể khóa tài khoản khách lẻ tại quầy.', 'customer.walk_in_protected');
            }

            $oldStatus = $customer->status->value;
            $customer->status = $status;
            $customer->save();

            $this->audit->record(
                module: 'Customer',
                action: 'customer.status_changed',
                auditableType: 'CUSTOMER',
                auditableId: $customer->id,
                old: ['status' => $oldStatus],
                new: ['status' => $status->value],
                actor: [
                    'type' => AuditLogger::ACTOR_ADMIN,
                    'id' => $actorAdminId,
                    'name' => $actorAdminName,
                ],
            );

            return $customer;
        });

        $customer->load('group');

        return $this->toCustomerData($customer);
    }

    public function setCreditEnabled(
        int $customerId,
        bool $enabled,
        int $actorAdminId,
        string $actorAdminName,
    ): CustomerData {
        $customer = $this->db->transaction(function () use ($customerId, $enabled, $actorAdminId, $actorAdminName): Customer {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customerId);

            if ($customer->is_walk_in && $enabled) {
                throw new BusinessException('Không thể bật công nợ cho khách lẻ tại quầy.', 'customer.walk_in_credit_forbidden');
            }

            $old = $customer->credit_enabled;
            $customer->credit_enabled = $enabled;
            $customer->save();

            $this->audit->record(
                module: 'Customer',
                action: $enabled ? 'customer.credit_enabled' : 'customer.credit_disabled',
                auditableType: 'CUSTOMER',
                auditableId: $customer->id,
                old: ['credit_enabled' => $old],
                new: ['credit_enabled' => $enabled],
                actor: [
                    'type' => AuditLogger::ACTOR_ADMIN,
                    'id' => $actorAdminId,
                    'name' => $actorAdminName,
                ],
            );

            return $customer;
        });

        $customer->load('group');

        return $this->toCustomerData($customer);
    }

    public function createGroup(
        string $code,
        string $name,
        ?string $description,
        int $defaultPriceListId,
        int $sortOrder = 0,
        ?int $actorAdminId = null,
        ?string $actorAdminName = null,
    ): CustomerGroupData {
        $normalizedCode = strtoupper(trim($code));

        $group = $this->db->transaction(function () use ($normalizedCode, $name, $description, $defaultPriceListId, $sortOrder, $actorAdminId, $actorAdminName): CustomerGroup {
            if (CustomerGroup::query()->where('code', $normalizedCode)->exists()) {
                throw new BusinessException('Mã nhóm khách hàng đã tồn tại.', 'customer_group.duplicate_code');
            }

            $group = CustomerGroup::query()->create([
                'code' => $normalizedCode,
                'name' => trim($name),
                'description' => $description !== null ? trim($description) : null,
                'default_price_list_id' => $defaultPriceListId,
                'is_registration_default' => false,
                'is_system' => false,
                'is_active' => true,
                'sort_order' => $sortOrder,
            ]);

            $this->audit->record(
                module: 'Customer',
                action: 'customer_group.created',
                auditableType: 'CUSTOMER_GROUP',
                auditableId: $group->id,
                new: ['code' => $group->code, 'name' => $group->name, 'default_price_list_id' => $defaultPriceListId],
                actor: $actorAdminId !== null
                    ? ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $actorAdminId, 'name' => $actorAdminName]
                    : ['type' => AuditLogger::ACTOR_SYSTEM],
            );

            return $group;
        });

        return $this->toGroupData($group);
    }

    public function updateGroup(
        int $groupId,
        string $name,
        ?string $description,
        int $defaultPriceListId,
        bool $isActive,
        int $sortOrder = 0,
        ?int $actorAdminId = null,
        ?string $actorAdminName = null,
    ): CustomerGroupData {
        $group = $this->db->transaction(function () use ($groupId, $name, $description, $defaultPriceListId, $isActive, $sortOrder, $actorAdminId, $actorAdminName): CustomerGroup {
            $group = CustomerGroup::query()->lockForUpdate()->findOrFail($groupId);
            $old = ['name' => $group->name, 'default_price_list_id' => $group->default_price_list_id, 'is_active' => $group->is_active];

            $group->name = trim($name);
            $group->description = $description !== null ? trim($description) : null;
            $group->default_price_list_id = $defaultPriceListId;
            $group->is_active = $group->is_system ? true : $isActive;
            $group->sort_order = $sortOrder;
            $group->save();

            $this->audit->record(
                module: 'Customer',
                action: 'customer_group.updated',
                auditableType: 'CUSTOMER_GROUP',
                auditableId: $group->id,
                old: $old,
                new: ['name' => $group->name, 'default_price_list_id' => $defaultPriceListId, 'is_active' => $group->is_active],
                actor: $actorAdminId !== null
                    ? ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $actorAdminId, 'name' => $actorAdminName]
                    : ['type' => AuditLogger::ACTOR_SYSTEM],
            );

            return $group;
        });

        return $this->toGroupData($group);
    }

    private function toGroupData(CustomerGroup $group): CustomerGroupData
    {
        return new CustomerGroupData(
            id: $group->id,
            code: $group->code,
            name: $group->name,
            defaultPriceListId: $group->default_price_list_id,
            isRegistrationDefault: $group->is_registration_default,
        );
    }

    private function toCustomerData(Customer $customer): CustomerData
    {
        return new CustomerData(
            id: $customer->id,
            code: $customer->code,
            customerGroupId: $customer->customer_group_id,
            customerGroupCode: $customer->group->code,
            customerGroupName: $customer->group->name,
            priceListId: $customer->price_list_id,
            defaultPriceListId: $customer->group->default_price_list_id,
            name: $customer->name,
            phone: $customer->phone,
            email: $customer->email,
            isWalkIn: $customer->is_walk_in,
            creditEnabled: $customer->credit_enabled,
            status: $customer->status,
            lastLoginAt: $customer->last_login_at,
        );
    }
}
