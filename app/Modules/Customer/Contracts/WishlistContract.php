<?php

declare(strict_types=1);

namespace App\Modules\Customer\Contracts;

interface WishlistContract
{
    /**
     * Ordered list of saved product IDs (newest first).
     *
     * @param  list<int>  $guestProductIds
     * @return list<int>
     */
    public function productIds(?int $customerId, array $guestProductIds = []): array;

    /**
     * Cheap count of saved items (O(1) query for authenticated customers, 0 DB queries for guests).
     *
     * @param  list<int>  $guestProductIds
     */
    public function count(?int $customerId, array $guestProductIds = []): int;

    public function add(int $customerId, int $productId): void;

    public function remove(int $customerId, int $productId): void;

    /**
     * Toggle a product in an authenticated customer's wishlist.
     *
     * @return bool true if now wishlisted, false if removed
     */
    public function toggle(int $customerId, int $productId): bool;

    /**
     * Verify whether a product ID is eligible to be newly saved to a wishlist (exists & not soft-deleted).
     */
    public function productExistsForSaving(int $productId): bool;

    /**
     * Merge guest session wishlist IDs into an authenticated customer's DB wishlist without duplicates
     * and without removing any existing customer wishlist entries.
     *
     * @param  list<int>  $guestProductIds
     */
    public function mergeGuestIntoCustomer(array $guestProductIds, int $customerId): void;
}
