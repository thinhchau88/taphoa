<?php

declare(strict_types=1);

namespace Tests\Feature\Promotion;

use App\Modules\Admin\Enums\AdminStatus;
use App\Modules\Admin\Models\Admin;
use App\Modules\Cart\Contracts\CartServiceContract;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerGroup;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Order\Models\Order;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Promotion\Contracts\PromotionAdmin;
use App\Modules\Promotion\Contracts\PromotionDirectory;
use App\Modules\Promotion\DTOs\PromotionLineInput;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionUsage;
use App\Modules\Role\Models\Permission;
use App\Modules\Role\Models\Role;
use App\Modules\Sales\Contracts\SaleCheckout;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PromotionManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    private Admin $admin;

    /** @var array{milk: array{product: int, unit: int}, snack: array{product: int, unit: int}, parentCat: int, childCat: int, otherCat: int} */
    private array $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        $this->cat = $this->seedCatalog();
    }

    /**
     * Milk (child category of "Thực phẩm") retail 40,000, wholesale 32,000, retail tier >=5 at 36,000.
     * Snack (other category) retail 10,000, wholesale 8,000.
     *
     * @return array{milk: array{product: int, unit: int}, snack: array{product: int, unit: int}, parentCat: int, childCat: int, otherCat: int}
     */
    private function seedCatalog(): array
    {
        $a = $this->admin;
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        /** @var PriceListDirectory $lists */
        $lists = app(PriceListDirectory::class);

        $parent = $categories->create(['name' => 'Thực phẩm'], $a->id, $a->name);
        $child = $categories->create(['name' => 'Sữa', 'parent_id' => $parent->id], $a->id, $a->name);
        $other = $categories->create(['name' => 'Bánh kẹo'], $a->id, $a->name);

        $milk = $products->createProduct(['name' => 'Sữa 1L', 'category_id' => $child->id, 'product_type' => 'SIMPLE', 'sku' => 'MILK', 'status' => 'ACTIVE'], $a->id, $a->name);
        $snack = $products->createProduct(['name' => 'Bánh quy', 'category_id' => $other->id, 'product_type' => 'SIMPLE', 'sku' => 'SNACK', 'status' => 'ACTIVE'], $a->id, $a->name);
        $milkUnit = $milk->variants[0]->units[0]->id;
        $snackUnit = $snack->variants[0]->units[0]->id;

        $retail = PriceList::query()->where('code', 'RETAIL')->sole()->id;
        $wholesale = PriceList::query()->where('code', 'WHOLESALE')->sole()->id;
        $lists->setPrice($retail, $milkUnit, 1, 40000, reason: 't', actorAdminId: $a->id, actorName: $a->name);
        $lists->setPrice($retail, $milkUnit, 5, 36000, reason: 't', actorAdminId: $a->id, actorName: $a->name);
        $lists->setPrice($wholesale, $milkUnit, 1, 32000, reason: 't', actorAdminId: $a->id, actorName: $a->name);
        $lists->setPrice($retail, $snackUnit, 1, 10000, reason: 't', actorAdminId: $a->id, actorName: $a->name);
        $lists->setPrice($wholesale, $snackUnit, 1, 8000, reason: 't', actorAdminId: $a->id, actorName: $a->name);

        return [
            'milk' => ['product' => $milk->id, 'unit' => $milkUnit],
            'snack' => ['product' => $snack->id, 'unit' => $snackUnit],
            'parentCat' => $parent->id,
            'childCat' => $child->id,
            'otherCat' => $other->id,
        ];
    }

    private function stock(int $unitId, int $qty = 50): void
    {
        $a = $this->admin;
        $supplier = app(SupplierDirectory::class)->create(['name' => 'NCC '.$unitId, 'phone' => '09'.random_int(10000000, 99999999)], $a->id, $a->name);
        app(GoodsReceiptPort::class)->createAndPostReceipt(
            items: [['variant_unit_id' => $unitId, 'quantity' => $qty, 'unit_cost' => 20000, 'batch_code' => 'B'.$unitId, 'expires_on' => now()->addMonths(3)->toDateString()]],
            supplierId: $supplier->id,
            actorAdminId: $a->id,
            actorName: $a->name,
        );
    }

    /** @param  array<string, mixed>  $o */
    private function promo(array $o = []): Promotion
    {
        $data = app(PromotionAdmin::class)->create(array_merge([
            'code' => 'T'.random_int(1000, 9999),
            'name' => 'Test',
            'scope' => 'ORDER',
            'discount_type' => 'PERCENT',
            'discount_value' => '10',
            'min_order_amount' => '0',
            'is_active' => true,
        ], $o), $this->admin->id, $this->admin->name);

        return Promotion::query()->findOrFail($data->id);
    }

    private function customerId(string $phone = '0911000111', string $group = 'RETAIL'): int
    {
        $svc = app(CustomerAccountService::class);
        $c = $svc->register('Khách '.$phone, $phone, null, 'Secret123!');
        if ($group !== 'RETAIL') {
            $svc->changeGroup($c->id, (int) CustomerGroup::query()->where('code', $group)->value('id'), $this->admin->id, $this->admin->name, 'Sỉ');
        }

        return $c->id;
    }

    /** @return list<PromotionLineInput> */
    private function lines(int $milkQty = 1, int $snackQty = 0, string $milkPrice = '40000.00'): array
    {
        $lines = [new PromotionLineInput($this->cat['milk']['product'], $this->cat['milk']['unit'], $milkQty, $milkPrice)];
        if ($snackQty > 0) {
            $lines[] = new PromotionLineInput($this->cat['snack']['product'], $this->cat['snack']['unit'], $snackQty, '10000.00');
        }

        return $lines;
    }

    /** @param  list<PromotionLineInput>  $lines */
    private function evaluate(string $code, int $customerId, array $lines): string
    {
        return app(PromotionDirectory::class)->evaluate($code, $customerId, $lines)->discountAmount;
    }

    /** @param  list<PromotionLineInput>  $lines */
    private function assertRejected(string $expectedCode, string $code, int $customerId, array $lines): void
    {
        try {
            $this->evaluate($code, $customerId, $lines);
        } catch (BusinessException $e) {
            $this->assertSame($expectedCode, $e->errorCode());

            return;
        }

        $this->fail("Promotion {$code} should have been rejected with {$expectedCode}.");
    }

    /** @param  list<string>  $permissions */
    private function adminWith(array $permissions, string $email): Admin
    {
        $admin = Admin::query()->create(['name' => 'NV', 'email' => $email, 'password' => 'Secret123', 'is_super_admin' => false, 'status' => AdminStatus::ACTIVE]);
        $role = Role::query()->create(['code' => 'T_'.strtoupper(substr(md5($email), 0, 8)), 'name' => 'Test', 'is_system' => false]);
        foreach ($permissions as $code) {
            DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => Permission::query()->where('code', $code)->value('id'), 'created_at' => now()]);
        }
        DB::table('admin_roles')->insert(['admin_id' => $admin->id, 'role_id' => $role->id, 'created_at' => now()]);

        return $admin;
    }

    // ------------------------------------------------------------ RBAC & admin CRUD

    public function test_rbac_for_promotion_admin_routes(): void
    {
        $this->get(route('admin.promotions.index'))->assertRedirect();

        $none = $this->adminWith([], 'none@t.local');
        $viewer = $this->adminWith(['promotion.view'], 'viewer@t.local');
        $manager = $this->adminWith(['promotion.view', 'promotion.manage'], 'mgr@t.local');
        $p = $this->promo();

        $this->actingAs($none, 'admin')->get(route('admin.promotions.index'))->assertForbidden();
        $this->actingAs($viewer, 'admin')->get(route('admin.promotions.index'))->assertOk()->assertSee($p->code);
        $this->actingAs($viewer, 'admin')->get(route('admin.promotions.create'))->assertForbidden();
        $this->actingAs($viewer, 'admin')->post(route('admin.promotions.toggle', $p->id))->assertForbidden();
        $this->actingAs($viewer, 'admin')->put(route('admin.promotions.update', $p->id), [])->assertForbidden();
        $this->actingAs($manager, 'admin')->get(route('admin.promotions.create'))->assertOk();
        $this->actingAs($manager, 'admin')->get(route('admin.promotions.edit', $p->id))->assertOk();
    }

    public function test_manager_system_role_gets_promotion_manage(): void
    {
        $mgrRole = Role::query()->where('code', Role::CODE_MANAGER)->sole();
        $this->assertTrue(DB::table('role_permissions')->where('role_id', $mgrRole->id)
            ->where('permission_id', Permission::query()->where('code', 'promotion.manage')->value('id'))->exists());
    }

    public function test_admin_creates_edits_and_toggles_with_audit_and_filters(): void
    {
        $this->actingAs($this->admin, 'admin');
        $group = CustomerGroup::query()->where('code', 'WHOLESALE')->sole();

        $this->post(route('admin.promotions.store'), [
            'code' => 'sua10', 'name' => 'Giảm sữa', 'scope' => 'CATEGORY', 'discount_type' => 'PERCENT',
            'discount_value' => '10', 'min_order_amount' => '50000', 'category_ids' => [$this->cat['parentCat']],
            'applies_to_all_groups' => '0', 'customer_group_ids' => [$group->id],
            'usage_limit_total' => 5, 'usage_limit_per_customer' => 1,
            'starts_at' => '2026-01-01T08:00', 'ends_at' => '2030-01-01T08:00', 'is_active' => '1',
        ])->assertRedirect(route('admin.promotions.index'));

        $promo = Promotion::query()->where('code', 'SUA10')->sole();
        $this->assertSame('CATEGORY', $promo->scope);
        $this->assertSame('2026-01-01 01:00:00', $promo->starts_at->format('Y-m-d H:i:s')); // shop time (UTC+7) -> UTC
        $this->assertDatabaseHas('promotion_targets', ['promotion_id' => $promo->id, 'target_type' => 'CATEGORY', 'target_id' => $this->cat['parentCat']]);
        $this->assertDatabaseHas('promotion_customer_groups', ['promotion_id' => $promo->id, 'customer_group_id' => $group->id]);
        $this->assertDatabaseHas('audit_logs', ['module' => 'Promotion', 'action' => 'promotion.created', 'auditable_id' => $promo->id]);

        $this->put(route('admin.promotions.update', $promo->id), [
            'name' => 'Giảm sữa 5k', 'scope' => 'PRODUCT', 'discount_type' => 'FIXED', 'discount_value' => '5000',
            'product_ids' => [$this->cat['milk']['product']], 'applies_to_all_groups' => '1', 'is_active' => '1',
        ])->assertRedirect(route('admin.promotions.index'));
        $promo->refresh();
        $this->assertSame('PRODUCT', $promo->scope);
        $this->assertDatabaseMissing('promotion_targets', ['promotion_id' => $promo->id, 'target_type' => 'CATEGORY']);
        $this->assertDatabaseMissing('promotion_customer_groups', ['promotion_id' => $promo->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'promotion.updated', 'auditable_id' => $promo->id]);

        $this->post(route('admin.promotions.toggle', $promo->id))->assertRedirect();
        $this->assertFalse($promo->refresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'promotion.deactivated', 'auditable_id' => $promo->id]);

        $this->get(route('admin.promotions.index', ['q' => 'SUA10', 'status' => 'inactive']))->assertOk()->assertSee('SUA10');
        $this->get(route('admin.promotions.index', ['status' => 'active']))->assertOk()->assertDontSee('SUA10');
    }

    public function test_validation_rules(): void
    {
        $this->actingAs($this->admin, 'admin');
        $base = ['name' => 'X', 'scope' => 'ORDER', 'discount_type' => 'PERCENT', 'discount_value' => '10'];

        $this->post(route('admin.promotions.store'), [...$base, 'code' => 'A1', 'discount_value' => '150'])->assertSessionHasErrors('discount_value');
        $this->post(route('admin.promotions.store'), [...$base, 'code' => 'A1', 'discount_value' => '0'])->assertSessionHasErrors('discount_value');
        $this->post(route('admin.promotions.store'), [...$base, 'code' => 'A1', 'scope' => 'PRODUCT'])->assertSessionHasErrors('product_ids');
        $this->post(route('admin.promotions.store'), [...$base, 'code' => 'A1', 'scope' => 'CATEGORY'])->assertSessionHasErrors('category_ids');
        $this->post(route('admin.promotions.store'), [...$base, 'code' => 'A1', 'applies_to_all_groups' => '0'])->assertSessionHasErrors('customer_group_ids');
        $this->post(route('admin.promotions.store'), [...$base, 'code' => 'A1', 'starts_at' => '2026-05-01T00:00', 'ends_at' => '2026-04-01T00:00'])->assertSessionHasErrors('ends_at');
        $this->post(route('admin.promotions.store'), [...$base, 'code' => 'bad code!'])->assertSessionHasErrors('code');
        $this->post(route('admin.promotions.store'), [...$base, 'code' => 'CHAO2026'])->assertSessionHasErrors('code');
        $this->post(route('admin.promotions.store'), [...$base, 'code' => 'OKAY', 'applies_to_all_groups' => '1'])->assertSessionDoesntHaveErrors();
    }

    // ------------------------------------------------------------ engine rules

    public function test_percent_and_fixed_discounts_with_min_order_and_cap(): void
    {
        $cid = $this->customerId();
        $this->promo(['code' => 'PCT', 'discount_type' => 'PERCENT', 'discount_value' => '10', 'min_order_amount' => '50000']);
        $this->promo(['code' => 'FIX', 'discount_type' => 'FIXED', 'discount_value' => '500000']);

        $this->assertSame('8000.00', $this->evaluate('pct', $cid, $this->lines(2)));  // 10% of 80,000, code is case-insensitive
        $this->assertSame('80000.00', $this->evaluate('FIX', $cid, $this->lines(2))); // capped to the eligible amount
        $this->assertRejected('promotion.min_order_not_met', 'PCT', $cid, $this->lines(1)); // 40,000 < 50,000
    }

    public function test_period_and_inactive_are_enforced(): void
    {
        $cid = $this->customerId();
        $this->promo(['code' => 'FUT', 'starts_at' => now()->addDay()]);
        $this->promo(['code' => 'OLD', 'ends_at' => now()->subDay()]);
        $this->promo(['code' => 'OFF', 'is_active' => false]);

        foreach (['FUT', 'OLD', 'OFF', 'NOPE'] as $code) {
            $this->assertRejected('promotion.invalid_code', $code, $cid, $this->lines());
        }
    }

    public function test_product_and_category_scope_discount_only_eligible_lines(): void
    {
        $cid = $this->customerId();
        $this->promo(['code' => 'PROD', 'scope' => 'PRODUCT', 'product_ids' => [$this->cat['snack']['product']], 'discount_value' => '50']);
        $this->promo(['code' => 'CATP', 'scope' => 'CATEGORY', 'category_ids' => [$this->cat['parentCat']], 'discount_value' => '10']);

        // 2 milk (80,000) + 3 snack (30,000)
        $this->assertSame('15000.00', $this->evaluate('PROD', $cid, $this->lines(2, 3)));  // 50% of snack only
        $this->assertSame('8000.00', $this->evaluate('CATP', $cid, $this->lines(2, 3)));   // parent covers child "Sữa", not "Bánh kẹo"
        $this->assertRejected('promotion.not_applicable', 'PROD', $cid, $this->lines(2));   // no snack in the cart
    }

    public function test_min_order_for_scoped_promotion_uses_eligible_amount(): void
    {
        $cid = $this->customerId();
        $this->promo(['code' => 'SNK', 'scope' => 'PRODUCT', 'product_ids' => [$this->cat['snack']['product']], 'min_order_amount' => '50000']);

        $this->assertRejected('promotion.min_order_not_met', 'SNK', $cid, $this->lines(4, 2)); // snack part is only 20,000
    }

    public function test_customer_group_restriction(): void
    {
        $wholesaleGroup = CustomerGroup::query()->where('code', 'WHOLESALE')->sole();
        $retail = $this->customerId('0911000111');
        $wholesale = $this->customerId('0911000222', 'WHOLESALE');
        $this->promo(['code' => 'SI', 'applies_to_all_groups' => false, 'customer_group_ids' => [$wholesaleGroup->id], 'is_stackable' => true]);

        $this->assertSame('3200.00', $this->evaluate('SI', $wholesale, $this->lines(1, 0, '32000.00')));
        $this->assertRejected('promotion.group_not_allowed', 'SI', $retail, $this->lines());
    }

    public function test_stacking_default_excludes_wholesale_and_tier_prices_unless_stackable(): void
    {
        $wholesale = $this->customerId('0911000222', 'WHOLESALE');
        $retail = $this->customerId('0911000111');
        $this->promo(['code' => 'PLAIN', 'discount_value' => '10']);
        $this->promo(['code' => 'STACK', 'discount_value' => '10', 'is_stackable' => true]);

        // wholesale buyer pays 32,000 from the wholesale list: the default promotion does not apply...
        $this->assertRejected('promotion.not_applicable', 'PLAIN', $wholesale, $this->lines(1, 0, '32000.00'));
        // ...unless it is explicitly stackable
        $this->assertSame('3200.00', $this->evaluate('STACK', $wholesale, $this->lines(1, 0, '32000.00')));

        // retail tier (>=5 units at 36,000): milk excluded, snack (no tier) still discounted
        $this->assertSame('1000.00', $this->evaluate('PLAIN', $retail, $this->lines(5, 1, '36000.00')));
        $this->assertSame('19000.00', $this->evaluate('STACK', $retail, $this->lines(5, 1, '36000.00'))); // 10% of 180,000 + 10,000
    }

    public function test_usage_limits_total_and_per_customer_and_release(): void
    {
        $dir = app(PromotionDirectory::class);
        $c1 = $this->customerId('0911000111');
        $c2 = $this->customerId('0911000222');
        $p = $this->promo(['code' => 'LIM', 'usage_limit_total' => 2, 'usage_limit_per_customer' => 1]);

        $u1 = $dir->reserveUsage($dir->evaluate('LIM', $c1, $this->lines()), $c1);
        $this->assertSame(1, $p->refresh()->used_count);
        $this->assertRejected('promotion.customer_limit_reached', 'LIM', $c1, $this->lines());

        $dir->reserveUsage($dir->evaluate('LIM', $c2, $this->lines()), $c2);
        $c3 = $this->customerId('0911000333');
        $this->assertRejected('promotion.usage_exhausted', 'LIM', $c3, $this->lines());
        $this->assertCount(0, array_filter($dir->listActive(), fn ($d) => $d->code === 'LIM')); // exhausted promotions are not advertised

        // releasing a reserved usage frees the slot and is idempotent
        $dir->releaseUsage($u1);
        $dir->releaseUsage($u1);
        $this->assertSame(1, $p->refresh()->used_count);
        $this->assertSame(PromotionUsage::REVERTED, PromotionUsage::query()->findOrFail($u1)->status);
        $this->assertSame('4000.00', $this->evaluate('LIM', $c1, $this->lines()));
    }

    public function test_reserve_usage_rechecks_limit_under_lock(): void
    {
        $dir = app(PromotionDirectory::class);
        $c1 = $this->customerId('0911000111');
        $c2 = $this->customerId('0911000222');
        $this->promo(['code' => 'ONE', 'usage_limit_total' => 1]);

        // both customers were evaluated while a slot was still free
        $r1 = $dir->evaluate('ONE', $c1, $this->lines());
        $r2 = $dir->evaluate('ONE', $c2, $this->lines());
        $dir->reserveUsage($r1, $c1);

        $this->expectException(BusinessException::class);
        $dir->reserveUsage($r2, $c2);
    }

    // ------------------------------------------------------------ checkout integration

    public function test_checkout_records_usage_applies_discount_and_cancellation_reverts_it(): void
    {
        $this->stock($this->cat['milk']['unit']);
        $cust = app(CustomerAccountService::class)->register('Hoa', '0977666555', null, 'Secret123!');
        $p = $this->promo(['code' => 'GIAM10', 'discount_value' => '10', 'usage_limit_per_customer' => 1]);

        $this->actingAs(Customer::query()->findOrFail($cust->id), 'customer');
        app(CartServiceContract::class)->addItem($cust->id, null, $this->cat['milk']['unit'], 2);

        $this->post(route('checkout.place'), [
            'fulfilment_type' => 'PICKUP', 'payment_method_code' => 'COD', 'promo_code' => 'giam10', 'idempotency_key' => 'k-1',
        ])->assertRedirect();

        $order = Order::query()->where('customer_id', $cust->id)->sole();
        $this->assertSame('72000.00', (string) $order->grand_total); // 80,000 - 10%
        $usage = PromotionUsage::query()->where('order_id', $order->id)->sole();
        $this->assertSame('8000.00', $usage->discount_amount);
        $this->assertSame(1, $p->refresh()->used_count);

        // per-customer limit blocks a second order
        app(CartServiceContract::class)->addItem($cust->id, null, $this->cat['milk']['unit'], 1);
        $this->post(route('checkout.place'), [
            'fulfilment_type' => 'PICKUP', 'payment_method_code' => 'COD', 'promo_code' => 'GIAM10', 'idempotency_key' => 'k-2',
        ]);
        $this->assertSame(1, Order::query()->where('customer_id', $cust->id)->count());

        // cancelling the order gives the usage back, and doing it again changes nothing
        app(SaleCheckout::class)->cancelOrder($order->id, 'Khách đổi ý', AuditLogger::ACTOR_ADMIN, $this->admin->id, $this->admin->name);
        $this->assertSame(PromotionUsage::REVERTED, $usage->refresh()->status);
        $this->assertSame(0, $p->refresh()->used_count);
        app(PromotionDirectory::class)->revertForOrder($order->id);
        $this->assertSame(0, $p->refresh()->used_count);
    }

    public function test_failed_order_placement_releases_reserved_usage(): void
    {
        $this->stock($this->cat['milk']['unit']);
        $cust = app(CustomerAccountService::class)->register('Hoa', '0977666555', null, 'Secret123!');
        $p = $this->promo(['code' => 'GIAM10']);

        $this->actingAs(Customer::query()->findOrFail($cust->id), 'customer');
        app(CartServiceContract::class)->addItem($cust->id, null, $this->cat['milk']['unit'], 1);

        // MoMo has no credentials configured in tests, so placement fails after the usage was reserved.
        $this->post(route('checkout.place'), [
            'fulfilment_type' => 'PICKUP', 'payment_method_code' => 'MOMO', 'promo_code' => 'GIAM10', 'idempotency_key' => 'k-3',
        ]);

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, $p->refresh()->used_count);
        $this->assertSame(PromotionUsage::REVERTED, PromotionUsage::query()->sole()->status);
    }

    public function test_seeded_chao2026_keeps_working_with_new_defaults(): void
    {
        $p = Promotion::query()->where('code', 'CHAO2026')->sole();
        $this->assertSame('ORDER', $p->scope);
        $this->assertTrue($p->applies_to_all_groups);
        $this->assertFalse($p->is_stackable);
        $this->assertNull($p->usage_limit_total);

        // 4 milk (160,000, no tier) + 4 snack (40,000) reaches the 200,000 minimum
        $this->assertSame('20000.00', $this->evaluate('CHAO2026', $this->customerId(), $this->lines(4, 4)));
    }
}
