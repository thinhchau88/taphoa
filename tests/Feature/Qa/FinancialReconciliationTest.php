<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Modules\Credit\Contracts\CreditLedger;
use App\Modules\Credit\Enums\CustomerDebtStatus;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Order\Enums\OrderDebtStatus;
use App\Modules\Order\Enums\OrderInventoryStatus;
use App\Modules\Order\Enums\OrderPaymentStatus;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Order\Models\OrderItemAllocation;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Payment\Enums\RefundStatus;
use App\Modules\Report\Contracts\DashboardMetrics;
use App\Modules\Report\DTOs\DateRange;
use App\Modules\Report\Reports\ReportFilters;
use App\Modules\Report\Services\ReportCatalog;
use App\Modules\Report\Services\ReportRunner;
use App\Modules\Sales\DTOs\SaleLineInput;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Qa\Support\Reconciler;

/**
 * Phase 12 §2 — financial validation with hand-computed figures.
 *
 * The master scenario (all dated today, shop time). Stock of "Bia Tiger" is the example from
 * docs/financial-calculations.md §12:
 *
 *   batch B1 (expires +2 months)   1 carton @480,000      5 cans total 105,000 (21,000 each)
 *   batch B2 (expires +4 months)   3 cartons total 1,410,000 (470,000 each)   40 cans total 800,000 (20,000 each)
 *   prices: carton 560,000, can 25,000
 *
 *   O1  POS, credit customer. 2 cartons (5% = 56,000 off) + 8 cans (10,000 off), order discount 100,001.
 *       pays 500,000 cash (600,000 tendered) + 300,000 transfer; the rest is credit.
 *   O2  ONLINE COD, 5 cans + 30,000 shipping, shipped, completed, cash on delivery recorded.
 *   O3  ONLINE, 1 carton, 200,000 cash deposit, cancelled while reserved  -> refund obligation, 120,000 paid out.
 *   O4  POS walk-in, 1 carton paid in cash, cancelled afterwards          -> goods back at cost, refund paid in full.
 *   O5  POS credit customer, 3 cans entirely on credit.
 *   O6  ONLINE COD, 4 cans, shipped (stock issued) then cancelled (failed delivery) -> goods back at cost.
 *   R1  credit customer repays 400,000 by transfer (oldest debt first: O1 353,999, then O5 46,001).
 */
class FinancialReconciliationTest extends QaTestCase
{
    /** @var array{can: int, carton: int, variantId: int, productId: int} */
    private array $beer;

    private int $creditCustomer;

    /** @var array<string, int> order ids by label */
    private array $o = [];

    private function buildMasterScenario(): void
    {
        $this->beer = $this->beerProduct('QA-BIA', canPrice: 25000, cartonPrice: 560000);
        ['can' => $can, 'carton' => $carton] = $this->beer;

        $b1 = now()->addMonths(2)->toDateString();
        $b2 = now()->addMonths(4)->toDateString();
        $this->receive([
            ['variant_unit_id' => $carton, 'quantity' => 1, 'unit_cost' => 480000, 'batch_code' => 'B1', 'expires_on' => $b1],
            ['variant_unit_id' => $can, 'quantity' => 5, 'unit_cost' => 21000, 'batch_code' => 'B1', 'expires_on' => $b1],
        ]);
        $this->receive([
            ['variant_unit_id' => $carton, 'quantity' => 3, 'unit_cost' => 470000, 'batch_code' => 'B2', 'expires_on' => $b2],
            ['variant_unit_id' => $can, 'quantity' => 40, 'unit_cost' => 20000, 'batch_code' => 'B2', 'expires_on' => $b2],
        ]);

        $this->creditCustomer = $this->customer('Khách sỉ QA', credit: true);
        $online = $this->customer('Khách online QA');
        $walkIn = $this->walkIn();
        $sales = $this->sales();

        // O1 -----------------------------------------------------------------------------------------
        $o1Request = $this->posRequest(
            $this->creditCustomer,
            [new SaleLineInput($carton, 2, manualDiscountAmount: '56000'), new SaleLineInput($can, 8, manualDiscountAmount: '10000')],
            [$this->pay('CASH', '500000', tendered: '600000'), $this->pay('BANK_TRANSFER', '300000', ref: 'VCB-QA-1')],
            orderDiscount: '100001',
            key: 'qa-o1',
        );
        $quote = $sales->quote($o1Request);
        $this->assertSame('1153999.00', $quote->grandTotal);
        $this->o['O1'] = $sales->placePosOrder($o1Request)->id;

        // O2 -----------------------------------------------------------------------------------------
        $o2 = $sales->placeOnlineOrder($this->onlineRequest($online, [new SaleLineInput($can, 5)], shipping: '30000', key: 'qa-o2'));
        foreach ([OrderStatus::CONFIRMED, OrderStatus::SHIPPING, OrderStatus::COMPLETED] as $status) {
            $sales->transitionOrder($o2->id, $status, $this->admin->id, $this->admin->name);
        }
        app(PaymentProcessor::class)->recordOrderPayment($o2->id, 'CASH', '155000', actorAdminId: $this->admin->id);
        $this->o['O2'] = $o2->id;

        // O3 -----------------------------------------------------------------------------------------
        $o3 = $sales->placeOnlineOrder($this->onlineRequest($online, [new SaleLineInput($carton, 1)], key: 'qa-o3'));
        app(PaymentProcessor::class)->recordOrderPayment($o3->id, 'CASH', '200000', actorAdminId: $this->admin->id);
        $this->o['O3'] = $o3->id;

        // O4 -----------------------------------------------------------------------------------------
        $o4 = $sales->placePosOrder($this->posRequest($walkIn, [new SaleLineInput($carton, 1)], [$this->pay('CASH', '560000', tendered: '600000')], key: 'qa-o4'));
        $sales->cancelOrder($o4->id, 'Khách trả lại nguyên thùng', AuditLogger::ACTOR_ADMIN, $this->admin->id, $this->admin->name);
        $this->o['O4'] = $o4->id;

        // O5 -----------------------------------------------------------------------------------------
        $o5 = $sales->placePosOrder($this->posRequest($this->creditCustomer, [new SaleLineInput($can, 3)], [], key: 'qa-o5', method: 'CREDIT'));
        $this->o['O5'] = $o5->id;

        // O6 -----------------------------------------------------------------------------------------
        $o6 = $sales->placeOnlineOrder($this->onlineRequest($online, [new SaleLineInput($can, 4)], key: 'qa-o6'));
        $sales->transitionOrder($o6->id, OrderStatus::SHIPPING, $this->admin->id, $this->admin->name);
        $sales->cancelOrder($o6->id, 'Giao hàng thất bại', AuditLogger::ACTOR_ADMIN, $this->admin->id, $this->admin->name);
        $this->o['O6'] = $o6->id;

        // Cancel O3 (still reserved) and pay refunds
        $sales->cancelOrder($o3->id, 'Khách đổi ý', AuditLogger::ACTOR_ADMIN, $this->admin->id, $this->admin->name);
        $payments = app(PaymentProcessor::class);
        $refundO3 = $payments->listRefunds(['order_id' => $o3->id])[0];
        $refundO4 = $payments->listRefunds(['order_id' => $o4->id])[0];
        $payments->recordRefundPayout($refundO3->id, 'CASH', '120000', actorAdminId: $this->admin->id);
        $payments->recordRefundPayout($refundO4->id, 'CASH', '560000', actorAdminId: $this->admin->id);

        // R1 -----------------------------------------------------------------------------------------
        app(CreditLedger::class)->recordRepayment(
            customerId: $this->creditCustomer,
            methodCode: 'BANK_TRANSFER',
            amount: '400000',
            referenceNo: 'DEBT-QA-1',
            actorAdminId: $this->admin->id,
            actorName: $this->admin->name,
        );
    }

    private function order(string $label): Order
    {
        return Order::query()->with('items.allocations')->findOrFail($this->o[$label]);
    }

    private function assertReconciles(): void
    {
        $violations = Reconciler::violations();
        $this->assertSame([], $violations, "Reconciliation violations:\n".implode("\n", $violations));
    }

    public function test_master_scenario_line_and_order_amounts_match_hand_calculation(): void
    {
        $this->buildMasterScenario();

        // ---- O1 amounts: 2x560,000 + 8x25,000 = 1,320,000; item discounts 66,000; order discount 100,001
        $o1 = $this->order('O1');
        $this->assertSame('1320000.00', $o1->items_subtotal);
        $this->assertSame('66000.00', $o1->items_discount_total);
        $this->assertSame('100001.00', $o1->order_discount_amount);
        $this->assertSame('0.00', $o1->shipping_fee);
        $this->assertSame('1153999.00', $o1->grand_total);
        $this->assertSame('353999.00', $o1->credit_amount);
        // after the 400,000 repayment the oldest debt (O1) is settled in full: 800,000 + 353,999
        $this->assertSame('1153999.00', $o1->paid_amount);
        $this->assertSame(OrderPaymentStatus::PAID, $o1->payment_status);
        $this->assertSame(OrderDebtStatus::SETTLED, $o1->debt_status);

        // largest remainder: 100,001 over weights 1,064,000 / 190,000 -> 84,849 / 15,152 (sum 100,001)
        $lines = $o1->items->sortBy('id')->values();
        $this->assertSame('1064000.00', $lines[0]->line_total);
        $this->assertSame('84849.00', $lines[0]->order_discount_allocated);
        $this->assertSame('979151.00', $lines[0]->net_amount);
        $this->assertSame('190000.00', $lines[1]->line_total);
        $this->assertSame('15152.00', $lines[1]->order_discount_allocated);
        $this->assertSame('174848.00', $lines[1]->net_amount);

        // ---- O1 COGS from the FEFO allocation snapshots: 950,000 + 165,000
        $this->assertSame('950000.00', $lines[0]->cost_total);
        $this->assertSame('165000.00', $lines[1]->cost_total);
        $this->assertSame('1115000.00', $o1->cost_total);
        $cartonPieces = $lines[0]->allocations->sortBy('id')->values();
        $this->assertCount(2, $cartonPieces);
        $this->assertSame([1, '480000.00'], [$cartonPieces[0]->quantity, $cartonPieces[0]->total_cost]); // B1
        $this->assertSame([1, '470000.00'], [$cartonPieces[1]->quantity, $cartonPieces[1]->total_cost]); // B2
        $canPieces = $lines[1]->allocations->sortBy('id')->values();
        $this->assertSame([5, '105000.00'], [$canPieces[0]->quantity, $canPieces[0]->total_cost]);
        $this->assertSame([3, '60000.00'], [$canPieces[1]->quantity, $canPieces[1]->total_cost]);

        // ---- O2: 5 x 25,000 + 30,000 shipping = 155,000, cogs 5 x 20,000
        $o2 = $this->order('O2');
        $this->assertSame('125000.00', $o2->items_subtotal);
        $this->assertSame('155000.00', $o2->grand_total);
        $this->assertSame('155000.00', $o2->paid_amount);
        $this->assertSame(OrderPaymentStatus::PAID, $o2->payment_status);
        $this->assertSame('100000.00', $o2->cost_total);
        $this->assertNotNull($o2->revenue_date);

        // ---- O3: cancelled while reserved, deposit becomes a refund obligation, 120,000 paid out
        $o3 = $this->order('O3');
        $this->assertSame(OrderStatus::CANCELLED, $o3->status);
        $this->assertSame(OrderInventoryStatus::RELEASED, $o3->inventory_status);
        $this->assertSame('0.00', $o3->cost_total);
        $this->assertNull($o3->revenue_date);
        $this->assertSame('200000.00', $o3->paid_amount);
        $this->assertSame('120000.00', $o3->refunded_amount);
        $this->assertSame(OrderPaymentStatus::PARTIALLY_REFUNDED, $o3->payment_status);
        $refund = app(PaymentProcessor::class)->listRefunds(['order_id' => $o3->id])[0];
        $this->assertSame(['200000.00', '120000.00', RefundStatus::PENDING], [$refund->amount, $refund->refundedAmount, $refund->status]);

        // ---- O4: POS cash order cancelled -> goods back at cost, refund of the applied 560,000 (not the 600,000 tendered)
        $o4 = $this->order('O4');
        $this->assertSame(OrderInventoryStatus::RETURNED, $o4->inventory_status);
        $this->assertSame('560000.00', $o4->paid_amount);
        $this->assertSame('560000.00', $o4->refunded_amount);
        $this->assertSame(OrderPaymentStatus::REFUNDED, $o4->payment_status);
        $this->assertSame('470000.00', $o4->cost_total); // snapshot kept for audit; cancelled orders are not reported

        // ---- O5: all on credit; 46,001 of it already repaid
        $o5 = $this->order('O5');
        $this->assertSame('75000.00', $o5->grand_total);
        $this->assertSame('75000.00', $o5->credit_amount);
        $this->assertSame('46001.00', $o5->paid_amount);
        $this->assertSame(OrderPaymentStatus::PARTIALLY_PAID, $o5->payment_status);
        $this->assertSame(OrderDebtStatus::OUTSTANDING, $o5->debt_status);
        $this->assertSame('60000.00', $o5->cost_total);

        // ---- O6: shipped then cancelled
        $o6 = $this->order('O6');
        $this->assertSame(OrderInventoryStatus::RETURNED, $o6->inventory_status);
        $this->assertSame('80000.00', $o6->cost_total);
        $this->assertNull($o6->revenue_date);

        $this->assertReconciles();
    }

    public function test_master_scenario_credit_ledger_repayment_allocation_and_stock_valuation(): void
    {
        $this->buildMasterScenario();
        $credit = app(CreditLedger::class);

        // debts: O1 353,999 (settled by the repayment) and O5 75,000 (46,001 settled, 28,999 open)
        $debts = $credit->listDebtsByCustomer($this->creditCustomer);
        $this->assertCount(2, $debts);
        $this->assertSame(CustomerDebtStatus::SETTLED, $debts[0]->status);
        $this->assertSame('353999.00', $debts[0]->settledAmount);
        $this->assertSame(CustomerDebtStatus::OPEN, $debts[1]->status);
        $this->assertSame('46001.00', $debts[1]->settledAmount);
        $this->assertSame('28999.00', $debts[1]->outstandingAmount);

        $account = $credit->findAccountByCustomer($this->creditCustomer);
        $this->assertSame('28999.00', $account?->balance);
        $this->assertSame('428999.00', $account?->totalCharged);
        $this->assertSame('400000.00', $account?->totalPaid);

        // the repayment is a DEBT_REPAYMENT payment, never an ORDER_PAYMENT
        $this->assertSame(1, DB::table('payments')->where('purpose', 'DEBT_REPAYMENT')->count());
        $this->assertEquals(400000, DB::table('payments')->where('purpose', 'DEBT_REPAYMENT')->sum('amount'));

        // stock: cartons 2 left (940,000), cans 29 left (580,000); nothing reserved
        $stock = app(StockQuery::class);
        $cartons = $stock->availability($this->beer['carton']);
        $cans = $stock->availability($this->beer['can']);
        $this->assertSame([2, 0, 940000], [$cartons->onHandQuantity, $cartons->reservedQuantity, $cartons->totalCost->amount()]);
        $this->assertSame([29, 0, 580000], [$cans->onHandQuantity, $cans->reservedQuantity, $cans->totalCost->amount()]);

        $this->assertReconciles();
    }

    public function test_dashboard_and_reports_agree_with_the_hand_computed_figures(): void
    {
        $this->buildMasterScenario();
        $time = app(BusinessTime::class);
        $range = DateRange::default($time);

        // ---- dashboard
        $data = app(DashboardMetrics::class)->snapshot($range, true, true, true, true);
        $fin = $data->financial;
        $this->assertNotNull($fin);
        // net revenue: O1 1,153,999 + O2 125,000 + O5 75,000 (cancelled O3/O4/O6 excluded, shipping excluded)
        $this->assertSame('1353999.00', $fin['net_revenue']);
        $this->assertSame('1228999.00', $fin['pos_revenue']);
        $this->assertSame('125000.00', $fin['online_revenue']);
        $this->assertSame('30000.00', $fin['shipping_income']);
        // cogs: 1,115,000 + 100,000 + 60,000
        $this->assertSame('1275000.00', $fin['cogs']);
        $this->assertSame('78999.00', $fin['gross_profit']);
        $this->assertSame(3, $fin['completed_orders']);
        // collected: sales 800,000 + 155,000 + 200,000 + 560,000; debt 400,000; refunds 120,000 + 560,000
        $this->assertSame('1715000.00', $fin['collected_sales']);
        $this->assertSame('400000.00', $fin['collected_debt']);
        $this->assertSame('680000.00', $fin['refunds_paid']);
        $this->assertSame('1435000.00', $fin['net_collected']);
        $this->assertSame(['outstanding_debt' => '28999.00', 'debtors' => 1], $data->debt);
        $this->assertSame(['placed' => 3, 'cancelled' => 3, 'online' => 1, 'pos' => 2], $data->orders);

        // ---- reports (same definitions the admin screens and CSV exports use)
        $catalog = app(ReportCatalog::class);
        $runner = app(ReportRunner::class);
        $filters = new ReportFilters($range);
        $totals = fn (string $key): array => $runner->totals($catalog->find($key) ?? $this->fail("report {$key} missing"), $filters);

        $revenue = $totals('revenue');
        $this->assertEquals(1520000, $revenue['gross_sales']);
        $this->assertEquals(166001, $revenue['discounts']);
        $this->assertEquals(0, $revenue['returned']);
        $this->assertEquals(1353999, $revenue['net_revenue']);
        $this->assertEquals(30000, $revenue['shipping_income']);

        $profit = $totals('gross-profit');
        $this->assertEquals(1353999, $profit['net_revenue']);
        $this->assertEquals(1275000, $profit['cogs']);
        $this->assertEquals(78999, $profit['gross_profit']);

        $cogs = $totals('cogs');
        $this->assertEquals(78999, $cogs['gross_profit']);

        $pay = $totals('payments');
        $this->assertEquals(1715000, $pay['sales_in']);
        $this->assertEquals(400000, $pay['debt_in']);
        $this->assertEquals(680000, $pay['refunds_out']);
        $this->assertEquals(1435000, $pay['net_cash']);

        $debt = $totals('debt');
        $this->assertEquals(28999, $debt['balance']);

        // stock valuation = 2 cartons (940,000) + 29 cans (580,000)
        $valuation = $totals('stock-valuation');
        $this->assertEquals(1520000, $valuation['total_cost']);

        // revenue by channel adds up to the net total
        $channels = DB::table('orders')
            ->where('status', '<>', 'CANCELLED')
            ->selectRaw('channel, SUM(items_subtotal - items_discount_total - order_discount_amount - returned_amount) AS net')
            ->groupBy('channel')->pluck('net', 'channel')->all();
        $this->assertEquals(1228999, $channels['POS']);
        $this->assertEquals(125000, $channels['ONLINE']);

        // net revenue by line: Σ order_items.net_amount of reported orders = revenue
        $lineNet = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.status', '<>', 'CANCELLED')->sum('order_items.net_amount');
        $this->assertEquals(1353999, $lineNet);

        $this->assertReconciles();
    }

    public function test_cogs_and_profit_use_snapshots_and_ignore_later_cost_and_price_changes(): void
    {
        $this->buildMasterScenario();
        $time = app(BusinessTime::class);
        $range = DateRange::default($time);
        $dashboard = app(DashboardMetrics::class);

        $before = $dashboard->snapshot($range, true, false, false, false)->financial;

        // a much more expensive batch arrives and every price changes afterwards
        $this->travel(3)->seconds();
        $this->receive([['variant_unit_id' => $this->beer['can'], 'quantity' => 100, 'unit_cost' => 90000, 'batch_code' => 'B3', 'expires_on' => now()->addMonths(9)->toDateString()]]);
        $this->price($this->beer['can'], 99000);
        $this->price($this->beer['carton'], 1999000);

        $after = $dashboard->snapshot($range, true, false, false, false)->financial;
        $this->assertSame($before, $after);
        $this->assertSame('1275000.00', $after['cogs']);
        $this->assertSame('78999.00', $after['gross_profit']);

        // order snapshots keep the price paid and the cost taken
        $this->assertSame('25000.00', OrderItem::query()->where('order_id', $this->o['O5'])->sole()->unit_price);
        $this->assertSame('60000.00', OrderItem::query()->where('order_id', $this->o['O5'])->sole()->cost_total);

        // the new batch only enters valuation, at its own cost
        $valuation = app(ReportRunner::class)->totals(app(ReportCatalog::class)->find('stock-valuation') ?? $this->fail('missing'), new ReportFilters($range));
        $this->assertEquals(1520000 + 100 * 90000, $valuation['total_cost']);

        $this->assertReconciles();
    }

    public function test_cancelling_a_credit_order_removes_its_unpaid_receivable_and_refunds_what_was_paid(): void
    {
        $unit = $this->simpleProduct('QA-CRED', 100000);
        $this->receive([['variant_unit_id' => $unit, 'quantity' => 10, 'unit_cost' => 60000, 'batch_code' => 'C1', 'expires_on' => $this->day(90)]]);
        $customer = $this->customer('Khách nợ hủy đơn', credit: true);

        // 3 x 100,000, 100,000 paid in cash, 200,000 on credit
        $order = $this->sales()->placePosOrder($this->posRequest($customer, [new SaleLineInput($unit, 3)], [$this->pay('CASH', '100000')], key: 'qa-credit-cancel'));
        $credit = app(CreditLedger::class);
        $this->assertSame('200000.00', $credit->findAccountByCustomer($customer)?->balance);

        $this->sales()->cancelOrder($order->id, 'Khách trả lại hàng', AuditLogger::ACTOR_ADMIN, $this->admin->id, $this->admin->name);

        // the goods came back, the 100,000 cash is owed back, and the customer no longer owes 200,000
        $this->assertSame(10, app(StockQuery::class)->availability($unit)->onHandQuantity);
        $refunds = app(PaymentProcessor::class)->listRefunds(['order_id' => $order->id]);
        $this->assertCount(1, $refunds);
        $this->assertSame('100000.00', $refunds[0]->amount);
        $this->assertSame('0.00', $credit->findAccountByCustomer($customer)?->balance);
        $this->assertSame(OrderDebtStatus::SETTLED, app(OrderDirectory::class)->find($order->id)?->debtStatus);
        $this->assertEquals(0, DB::table('customer_debts')->where('status', 'OPEN')->sum('outstanding_amount'));

        $this->assertReconciles();
    }

    public function test_cancelling_a_partly_repaid_credit_order_refunds_the_repaid_money(): void
    {
        $unit = $this->simpleProduct('QA-CRED2', 100000);
        $this->receive([['variant_unit_id' => $unit, 'quantity' => 10, 'unit_cost' => 60000, 'batch_code' => 'C2', 'expires_on' => $this->day(90)]]);
        $customer = $this->customer('Khách trả góp', credit: true);
        $credit = app(CreditLedger::class);

        // 2 x 100,000 fully on credit; customer repays 50,000; the order is then cancelled
        $order = $this->sales()->placePosOrder($this->posRequest($customer, [new SaleLineInput($unit, 2)], [], key: 'qa-credit-cancel-2', method: 'CREDIT'));
        $credit->recordRepayment($customer, 'CASH', '50000', actorAdminId: $this->admin->id, actorName: $this->admin->name);
        $this->sales()->cancelOrder($order->id, 'Khách trả lại hàng', AuditLogger::ACTOR_ADMIN, $this->admin->id, $this->admin->name);

        $refunds = app(PaymentProcessor::class)->listRefunds(['order_id' => $order->id]);
        $this->assertCount(1, $refunds);
        $this->assertSame('50000.00', $refunds[0]->amount); // the 50,000 actually received
        $this->assertSame('0.00', $credit->findAccountByCustomer($customer)?->balance); // remaining 150,000 debt cancelled

        $this->assertReconciles();
    }

    public function test_discount_rounding_half_up_and_order_discount_largest_remainder(): void
    {
        $unit = $this->simpleProduct('QA-RND', 33333);
        $this->receive([['variant_unit_id' => $unit, 'quantity' => 50, 'unit_cost' => 20001, 'batch_code' => 'R1', 'expires_on' => $this->day(60)]]);
        $walkIn = $this->walkIn();

        // 3 x 33,333 = 99,999. 7.5% = 7,499.925 -> 7,500 (half-up). Line total 92,499.
        $percentDiscount = (string) Money::of(99999)->percentage('7.5')->amount();
        $this->assertSame('7500', $percentDiscount);

        // three identical lines 1 x 33,333 each and a 10 VND order discount: shares 4 / 3 / 3 (sum 10)
        $quote = $this->sales()->quote($this->posRequest($walkIn, [
            new SaleLineInput($unit, 1), new SaleLineInput($unit, 1), new SaleLineInput($unit, 1),
        ], orderDiscount: '10'));
        $shares = array_map(fn ($l): int => (int) round((float) $l->orderDiscountAllocated), $quote->lines);
        $this->assertSame(10, array_sum($shares));
        sort($shares);
        $this->assertSame([3, 3, 4], $shares);
        $this->assertSame('99989.00', $quote->grandTotal);

        // placed order: percent discount as the line discount, 100 order discount over two lines (92,499 / 33,333)
        $order = $this->sales()->placePosOrder($this->posRequest(
            $walkIn,
            [new SaleLineInput($unit, 3, manualDiscountAmount: $percentDiscount), new SaleLineInput($unit, 1)],
            [$this->pay('CASH', '125732')],
            orderDiscount: '100',
        ));
        // gross 99,999 + 33,333 = 133,332; item discount 7,500; order discount 100 -> 125,732
        $this->assertSame('133332.00', $order->itemsSubtotal);
        $this->assertSame('125732.00', $order->grandTotal);
        $items = Order::query()->with('items')->findOrFail($order->id)->items->sortBy('id')->values();
        // exact shares of 100 over 92,499 / 33,333 (total 125,832): 73.51 and 26.49 -> floors 73 / 26, the leftover 1 goes to the larger fraction -> 74 / 26
        $this->assertSame(['74.00', '26.00'], [$items[0]->order_discount_allocated, $items[1]->order_discount_allocated]);
        $this->assertSame(['92425.00', '33307.00'], [$items[0]->net_amount, $items[1]->net_amount]);
        $this->assertSame(OrderPaymentStatus::PAID, $order->paymentStatus);

        // COGS: 4 units from one batch costing 20,001 each = 80,004
        $this->assertSame('80004.00', $order->costTotal);
        $this->assertReconciles();
    }

    public function test_guards_reject_overpayment_excess_discount_and_walk_in_credit(): void
    {
        $unit = $this->simpleProduct('QA-GRD', 50000);
        $this->receive([['variant_unit_id' => $unit, 'quantity' => 10, 'unit_cost' => 30000, 'batch_code' => 'G1', 'expires_on' => $this->day(60)]]);
        $walkIn = $this->walkIn();
        $codes = [];

        $attempts = [
            'sales.pos_overpayment' => fn () => $this->sales()->placePosOrder($this->posRequest($walkIn, [new SaleLineInput($unit, 1)], [$this->pay('CASH', '50001')])),
            'sales.invalid_order_discount' => fn () => $this->sales()->placePosOrder($this->posRequest($walkIn, [new SaleLineInput($unit, 1)], [], orderDiscount: '50001')),
            'sales.invalid_line_discount' => fn () => $this->sales()->placePosOrder($this->posRequest($walkIn, [new SaleLineInput($unit, 1, manualDiscountAmount: '50001')])),
            'sales.invalid_quantity' => fn () => $this->sales()->placePosOrder($this->posRequest($walkIn, [new SaleLineInput($unit, 0)])),
            'sales.insufficient_stock' => fn () => $this->sales()->placePosOrder($this->posRequest($walkIn, [new SaleLineInput($unit, 11)], [$this->pay('CASH', '550000')])),
            'sales.walk_in_credit_forbidden' => fn () => $this->sales()->placePosOrder($this->posRequest($walkIn, [new SaleLineInput($unit, 1)], [$this->pay('CASH', '10000')])),
        ];
        foreach ($attempts as $expected => $attempt) {
            try {
                $attempt();
                $codes[$expected] = 'no exception';
            } catch (BusinessException $e) {
                $codes[$expected] = $e->errorCode();
            }
        }
        $this->assertSame(array_combine(array_keys($attempts), array_keys($attempts)), $codes);

        // nothing was created by the rejected attempts
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(10, app(StockQuery::class)->availability($unit)->onHandQuantity);
        $this->assertSame(0, OrderItemAllocation::query()->count());

        // online order payment cannot exceed what is due
        $customer = $this->customer('Khách online guard');
        $order = $this->sales()->placeOnlineOrder($this->onlineRequest($customer, [new SaleLineInput($unit, 2)], key: 'qa-guard'));
        $payments = app(PaymentProcessor::class);
        $payments->recordOrderPayment($order->id, 'CASH', '60000', actorAdminId: $this->admin->id);
        try {
            $payments->recordOrderPayment($order->id, 'CASH', '40001', actorAdminId: $this->admin->id);
            $this->fail('Over-payment must be rejected');
        } catch (BusinessException $e) {
            $this->assertSame('order.payment_exceeds_outstanding', $e->errorCode());
        }
        $this->assertSame('60000.00', Order::query()->findOrFail($order->id)->paid_amount);
        $this->assertReconciles();
    }
}
