<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Modules\Customer\Contracts\WishlistContract;
use App\Modules\Sales\Contracts\StorefrontCatalogQuery;
use App\Shared\Exceptions\BusinessException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class WishlistController extends Controller
{
    public function __construct(
        private readonly WishlistContract $wishlists,
        private readonly StorefrontCatalogQuery $catalog,
    ) {}

    public function index(Request $request): View
    {
        $cid = Auth::guard('customer')->id();
        $customerId = $cid !== null ? (int) $cid : null;
        $guestIds = $this->guestIds($request);

        $ids = $this->wishlists->productIds($customerId, $guestIds);
        $entries = $this->catalog->wishlistEntries($ids, $customerId);

        return view('storefront.wishlist.index', [
            'entries' => $entries,
        ]);
    }

    public function toggle(Request $request, int $productId): JsonResponse|RedirectResponse
    {
        $cid = Auth::guard('customer')->id();
        $customerId = $cid !== null ? (int) $cid : null;

        if ($customerId !== null) {
            $wishlisted = $this->wishlists->toggle($customerId, $productId);
            $count = $this->wishlists->count($customerId);
        } else {
            $guestIds = $this->guestIds($request);
            if (in_array($productId, $guestIds, true)) {
                $guestIds = array_values(array_filter($guestIds, static fn (int $id): bool => $id !== $productId));
                $wishlisted = false;
            } else {
                if (! $this->wishlists->productExistsForSaving($productId)) {
                    throw new BusinessException('Sản phẩm không tồn tại hoặc đã bị xóa.', 'wishlist.product_not_found');
                }
                array_unshift($guestIds, $productId);
                $wishlisted = true;
            }
            $request->session()->put('wishlist_product_ids', $guestIds);
            $count = count($guestIds);
        }

        $message = $wishlisted ? 'Đã thêm vào danh sách yêu thích.' : 'Đã xóa khỏi danh sách yêu thích.';

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'wishlisted' => $wishlisted,
                'count' => $count,
                'product_id' => $productId,
                'message' => $message,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    public function remove(Request $request, int $productId): JsonResponse|RedirectResponse
    {
        $cid = Auth::guard('customer')->id();
        $customerId = $cid !== null ? (int) $cid : null;

        if ($customerId !== null) {
            $this->wishlists->remove($customerId, $productId);
            $count = $this->wishlists->count($customerId);
        } else {
            $guestIds = array_values(array_filter(
                $this->guestIds($request),
                static fn (int $id): bool => $id !== $productId,
            ));
            $request->session()->put('wishlist_product_ids', $guestIds);
            $count = count($guestIds);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'wishlisted' => false,
                'count' => $count,
                'product_id' => $productId,
                'message' => 'Đã xóa khỏi danh sách yêu thích.',
            ]);
        }

        return redirect()->route('wishlist.index')->with('success', 'Đã xóa khỏi danh sách yêu thích.');
    }

    /**
     * @return list<int>
     */
    private function guestIds(Request $request): array
    {
        $raw = (array) $request->session()->get('wishlist_product_ids', []);
        $clean = [];
        foreach ($raw as $val) {
            $id = (int) $val;
            if ($id > 0 && ! in_array($id, $clean, true)) {
                $clean[] = $id;
            }
        }

        return $clean;
    }
}
