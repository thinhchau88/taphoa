<?php

declare(strict_types=1);

namespace App\Modules\Customer\Services;

use App\Modules\Customer\Contracts\WishlistContract;
use App\Modules\Customer\Models\Wishlist;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;

final class WishlistService implements WishlistContract
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly BusinessTime $time,
    ) {}

    /**
     * @param  list<int>  $guestProductIds
     * @return list<int>
     */
    public function productIds(?int $customerId, array $guestProductIds = []): array
    {
        if ($customerId !== null) {
            return Wishlist::query()
                ->where('customer_id', $customerId)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->pluck('product_id')
                ->map(static fn ($id): int => (int) $id)
                ->values()
                ->all();
        }

        return $this->normalizeIds($guestProductIds);
    }

    /**
     * @param  list<int>  $guestProductIds
     */
    public function count(?int $customerId, array $guestProductIds = []): int
    {
        if ($customerId !== null) {
            return Wishlist::query()->where('customer_id', $customerId)->count();
        }

        return count($this->normalizeIds($guestProductIds));
    }

    public function add(int $customerId, int $productId): void
    {
        if (! $this->productExistsForSaving($productId)) {
            throw new BusinessException('Sản phẩm không tồn tại hoặc đã bị xóa.', 'wishlist.product_not_found');
        }

        $exists = Wishlist::query()
            ->where('customer_id', $customerId)
            ->where('product_id', $productId)
            ->exists();

        if ($exists) {
            return;
        }

        try {
            Wishlist::query()->create([
                'customer_id' => $customerId,
                'product_id' => $productId,
                'created_at' => $this->time->now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Idempotent concurrent save.
        }
    }

    public function remove(int $customerId, int $productId): void
    {
        Wishlist::query()
            ->where('customer_id', $customerId)
            ->where('product_id', $productId)
            ->delete();
    }

    public function toggle(int $customerId, int $productId): bool
    {
        $deleted = Wishlist::query()
            ->where('customer_id', $customerId)
            ->where('product_id', $productId)
            ->delete();

        if ($deleted > 0) {
            return false;
        }

        $this->add($customerId, $productId);

        return true;
    }

    public function productExistsForSaving(int $productId): bool
    {
        if ($productId <= 0) {
            return false;
        }

        return $this->db->table('products')
            ->where('id', $productId)
            ->whereNull('deleted_at')
            ->exists();
    }

    /**
     * @param  list<int>  $guestProductIds
     */
    public function mergeGuestIntoCustomer(array $guestProductIds, int $customerId): void
    {
        $ids = $this->normalizeIds($guestProductIds);
        if ($ids === []) {
            return;
        }

        $validIds = $this->db->table('products')
            ->whereIn('id', $ids)
            ->whereNull('deleted_at')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($validIds === []) {
            return;
        }

        $this->db->transaction(function () use ($validIds, $customerId): void {
            $existing = Wishlist::query()
                ->where('customer_id', $customerId)
                ->whereIn('product_id', $validIds)
                ->pluck('product_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $existingMap = array_fill_keys($existing, true);
            $now = $this->time->now();

            foreach ($validIds as $productId) {
                if (isset($existingMap[$productId])) {
                    continue;
                }
                try {
                    Wishlist::query()->create([
                        'customer_id' => $customerId,
                        'product_id' => $productId,
                        'created_at' => $now,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    // Concurrent merge safety.
                }
            }
        });
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function normalizeIds(array $ids): array
    {
        $clean = [];
        foreach ($ids as $raw) {
            $id = (int) $raw;
            if ($id > 0 && ! in_array($id, $clean, true)) {
                $clean[] = $id;
            }
        }

        return $clean;
    }
}
