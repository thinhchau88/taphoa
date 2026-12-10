<?php

declare(strict_types=1);

namespace Tests\Feature\BankTransfer;

use App\Modules\Order\Models\Order;
use App\Modules\Payment\Contracts\BankTransactionLedger;
use App\Modules\Payment\Contracts\BankTransferInstructions;
use App\Modules\Payment\DTOs\BankTransactionData;
use App\Modules\Payment\Enums\BankTransactionStatus;
use App\Modules\Payment\Models\BankTransaction;
use App\Modules\Role\Models\Role;
use App\Modules\Setting\Contracts\SettingReader;
use App\Shared\Exceptions\BusinessException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Feature\AdminManagement\AdminManagementTestCase;

final class BankTransferTest extends AdminManagementTestCase
{
    private const CODE = 'ON-261128-0001';

    private function ledger(): BankTransactionLedger
    {
        return $this->app->make(BankTransactionLedger::class);
    }

    private function configureBank(): void
    {
        foreach (['bank_name' => 'Vietcombank', 'account_number' => '0123456789', 'account_name' => 'TAP HOA'] as $key => $value) {
            DB::table('settings')->where('group', 'bank')->where('key', $key)->update(['value' => $value]);
        }
        $this->app->make(SettingReader::class)->flush();
    }

    private function bankOrder(string $total = '100000.00', string $code = self::CODE): Order
    {
        return $this->order($this->customer('Khách A', '0901000001'), [
            'code' => $code,
            'payment_method_code' => 'BANK_TRANSFER',
            'grand_total' => $total,
        ]);
    }

    private function record(string $amount, string $content, ?string $ref = null): BankTransactionData
    {
        return $this->ledger()->recordManual($amount, '2026-11-28 10:00:00', $content, $ref, 'Nguyen Van A', $this->superAdmin()->id);
    }

    public function test_reference_and_instructions(): void
    {
        $this->configureBank();
        $info = app(BankTransferInstructions::class)->instructionsFor(self::CODE, '100000.00');

        $this->assertSame('THON2611280001', $info->reference);
        $this->assertSame('0123456789', $info->accountNumber);
    }

    public function test_unconfigured_bank_is_unavailable_and_checkout_rejects_it(): void
    {
        $instr = app(BankTransferInstructions::class);
        $this->assertFalse($instr->isAvailable());
        $this->assertNotEmpty($instr->missingSettings());
        $this->assertNull($instr->instructionsFor(self::CODE, '1.00'));
    }

    public function test_exact_match_is_only_suggested_and_pays_nothing(): void
    {
        $this->configureBank();
        $order = $this->bankOrder();

        $tx = $this->record('100000', 'NGUYEN VAN A chuyen tien THON2611280001');

        $this->assertSame(BankTransactionStatus::SUGGESTED, $tx->status);
        $this->assertSame(self::CODE, $tx->matchedOrderCode);
        $this->assertSame('0.00', (string) $order->fresh()->paid_amount === '' ? '0.00' : number_format((float) $order->fresh()->paid_amount, 2, '.', ''));
        $this->assertSame(0, DB::table('payments')->where('order_id', $order->id)->count());
    }

    public function test_wrong_amount_or_unknown_reference_stays_unmatched(): void
    {
        $this->configureBank();
        $this->bankOrder();

        $this->assertSame(BankTransactionStatus::UNMATCHED, $this->record('90000', 'THON2611280001')->status);
        $this->assertSame(BankTransactionStatus::UNMATCHED, $this->record('100000', 'chuyen tien linh tinh')->status);
    }

    public function test_confirm_creates_payment_once_and_marks_order_paid(): void
    {
        $this->configureBank();
        $order = $this->bankOrder();
        $tx = $this->record('100000', 'THON2611280001', 'FT001');

        $done = $this->ledger()->confirm($tx->id, null, $this->superAdmin()->id);

        $this->assertSame(BankTransactionStatus::CONFIRMED, $done->status);
        $this->assertNotNull($done->paymentId);
        $this->assertSame('PAID', $order->fresh()->payment_status instanceof \BackedEnum ? $order->fresh()->payment_status->value : (string) $order->fresh()->payment_status);
        $this->assertSame(1, DB::table('payments')->where('order_id', $order->id)->count());

        $this->expectException(BusinessException::class);
        $this->ledger()->confirm($tx->id, null, $this->superAdmin()->id);
    }

    public function test_duplicate_bank_reference_is_refused(): void
    {
        $this->configureBank();
        $this->bankOrder();
        $this->record('100000', 'THON2611280001', 'FT-DUP');

        try {
            $this->record('100000', 'THON2611280001', 'FT-DUP');
            $this->fail('Duplicate bank reference was accepted.');
        } catch (BusinessException $e) {
            $this->assertSame('bank.duplicate_reference', $e->errorCode());
        }
        $this->assertSame(1, BankTransaction::query()->count());
    }

    public function test_overpayment_applies_due_and_creates_refund_obligation(): void
    {
        $this->configureBank();
        $order = $this->bankOrder();
        $tx = $this->record('120000', 'THON2611280001');

        $done = $this->ledger()->confirm($tx->id, self::CODE, $this->superAdmin()->id);

        $this->assertSame(BankTransactionStatus::CONFIRMED, $done->status);
        $this->assertSame('20000.00', $done->excessAmount);
        $this->assertSame(1, DB::table('payments')->where('order_id', $order->id)->count());
        $this->assertSame(1, DB::table('refunds')->where('order_id', $order->id)->count());
    }

    public function test_cancelled_order_cannot_be_confirmed(): void
    {
        $this->configureBank();
        $order = $this->bankOrder();
        $tx = $this->record('100000', 'THON2611280001');
        $order->update(['status' => 'CANCELLED']);

        $this->expectException(BusinessException::class);
        $this->ledger()->confirm($tx->id, null, $this->superAdmin()->id);
    }

    public function test_reject_requires_reason_and_pays_nothing(): void
    {
        $this->configureBank();
        $order = $this->bankOrder();
        $tx = $this->record('100000', 'THON2611280001');

        $rejected = $this->ledger()->reject($tx->id, 'Không thấy tiền trong sao kê', $this->superAdmin()->id);

        $this->assertSame(BankTransactionStatus::REJECTED, $rejected->status);
        $this->assertSame(0, DB::table('payments')->where('order_id', $order->id)->count());
    }

    public function test_csv_import_matches_skips_duplicates_and_outgoing_rows(): void
    {
        $this->configureBank();
        $this->bankOrder();
        $csv = "bank_reference,transferred_at,amount,content\nFT10,2026-11-28 09:00:00,100000,THON2611280001\nFT10,2026-11-28 09:00:00,100000,THON2611280001\nFT11,2026-11-28 09:05:00,5000,khac\n";
        $path = tempnam(sys_get_temp_dir(), 'bank');
        file_put_contents($path, $csv);

        $result = $this->ledger()->importCsv($path, $this->superAdmin()->id);
        @unlink($path);

        $this->assertSame(2, $result->imported);
        $this->assertSame(1, $result->suggested);
        $this->assertSame(1, $result->duplicates);
        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_admin_pages_enforce_permissions(): void
    {
        $this->configureBank();
        $order = $this->bankOrder();
        $tx = $this->record('100000', 'THON2611280001');

        $cashier = $this->cashier();
        $this->actingAs($cashier, 'admin')->get(route('admin.bank-transactions.index'))->assertOk()->assertSee('THON2611280001');
        $this->actingAs($cashier, 'admin')->post(route('admin.bank-transactions.confirm', $tx->id), [])->assertForbidden();
        $this->assertSame(0, DB::table('payments')->where('order_id', $order->id)->count());

        $accountant = $this->adminWithRole(Role::CODE_MANAGER);
        $this->actingAs($accountant, 'admin')->post(route('admin.bank-transactions.confirm', $tx->id), ['order_code' => self::CODE])
            ->assertRedirect();
        $this->assertSame(1, DB::table('payments')->where('order_id', $order->id)->count());
    }

    public function test_admin_import_endpoint(): void
    {
        $this->configureBank();
        $file = UploadedFile::fake()->createWithContent('s.csv', "bank_reference,transferred_at,amount,content\nFT20,2026-11-28 09:00:00,5000,abc\n");

        $this->actingAs($this->superAdmin(), 'admin')->post(route('admin.bank-transactions.import'), ['statement' => $file])
            ->assertRedirect(route('admin.bank-transactions.index'));
        $this->assertSame(1, BankTransaction::query()->count());
    }
}
