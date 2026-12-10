<?php

namespace Tests\Feature\Foundation;

use App\Modules\Customer\Models\CustomerGroup;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Setting\Contracts\SettingReader;
use App\Modules\Setting\Models\Setting;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\SequenceGenerator;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    public function test_foundation_tables_exist(): void
    {
        foreach (['settings', 'audit_logs', 'idempotency_keys', 'document_sequences', 'warehouses', 'price_lists', 'customer_groups', 'sessions', 'cache', 'jobs'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
        }
    }

    public function test_database_session_uses_utc(): void
    {
        $offset = DB::selectOne('select timediff(now(), utc_timestamp()) as diff');

        $this->assertSame('00:00:00', $offset->diff);
    }

    public function test_seeders_create_the_reference_data(): void
    {
        $warehouse = Warehouse::query()->sole();
        $this->assertSame('MAIN', $warehouse->code);
        $this->assertTrue($warehouse->is_default);

        $retailList = PriceList::query()->where('code', 'RETAIL')->sole();
        $this->assertTrue($retailList->is_base);
        $this->assertSame('VND', $retailList->currency);
        $this->assertFalse(PriceList::query()->where('code', 'WHOLESALE')->sole()->is_base);

        $retail = CustomerGroup::query()->where('code', 'RETAIL')->sole();
        $wholesale = CustomerGroup::query()->where('code', 'WHOLESALE')->sole();
        $this->assertTrue($retail->is_registration_default);
        $this->assertSame($retailList->id, $retail->default_price_list_id);
        $this->assertFalse($wholesale->is_registration_default);
        $this->assertSame(2, CustomerGroup::query()->count());
    }

    public function test_seeders_are_idempotent_and_keep_edited_values(): void
    {
        Setting::query()->where('group', 'store')->where('key', 'name')->update(['value' => 'Tạp hóa Cô Ba']);
        $counts = [Warehouse::query()->count(), PriceList::query()->count(), CustomerGroup::query()->count(), Setting::query()->count()];

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($counts, [Warehouse::query()->count(), PriceList::query()->count(), CustomerGroup::query()->count(), Setting::query()->count()]);
        $this->assertSame('Tạp hóa Cô Ba', app(SettingReader::class)->string('store.name'));
    }

    public function test_only_one_price_list_can_be_the_base_list(): void
    {
        $this->expectException(QueryException::class);

        PriceList::query()->create(['code' => 'SECOND_BASE', 'name' => 'Second base', 'is_base' => true]);
    }

    public function test_only_one_group_can_be_the_registration_default(): void
    {
        $this->expectException(QueryException::class);

        CustomerGroup::query()->create([
            'code' => 'VIP',
            'name' => 'VIP',
            'default_price_list_id' => PriceList::query()->value('id'),
            'is_registration_default' => true,
        ]);
    }

    public function test_a_price_list_in_use_cannot_be_deleted_from_the_database(): void
    {
        $this->expectException(QueryException::class);

        DB::table('price_lists')->where('code', 'RETAIL')->delete();
    }

    public function test_a_price_list_period_must_be_valid(): void
    {
        $this->expectException(QueryException::class);

        PriceList::query()->create([
            'code' => 'PROMO', 'name' => 'Promo',
            'starts_at' => '2026-12-10 00:00:00', 'ends_at' => '2026-12-01 00:00:00',
        ]);
    }

    public function test_settings_are_typed_cached_and_decrypted(): void
    {
        $settings = app(SettingReader::class);

        $this->assertSame(30, $settings->int('order.gateway_payment_timeout_minutes'));
        $this->assertTrue($settings->bool('shipping.pickup_enabled'));
        $this->assertSame('fallback', $settings->string('store.missing', 'fallback'));
        $this->assertArrayHasKey('name', $settings->group('store'));

        Setting::query()->create([
            'group' => 'payment', 'key' => 'secret', 'type' => Setting::TYPE_STRING,
            'is_encrypted' => true, 'value' => Crypt::encryptString('s3cret'),
        ]);

        // Still cached: the new row is invisible until the cache is flushed.
        $this->assertNull($settings->get('payment.secret'));
        $settings->flush();
        $this->assertSame('s3cret', $settings->string('payment.secret'));
        $this->assertStringNotContainsString('s3cret', (string) DB::table('settings')->where('key', 'secret')->value('value'));
    }

    public function test_sequence_generator_issues_ordered_codes_per_type_and_business_day(): void
    {
        $sequences = app(SequenceGenerator::class);
        // 18:30 UTC on 5 Dec is already 6 Dec in Vietnam.
        $at = CarbonImmutable::parse('2026-12-05 18:30:00', 'UTC');

        $this->assertSame('ON-261206-0001', $sequences->next('ORDER_ONLINE', 'ON', $at));
        $this->assertSame('ON-261206-0002', $sequences->next('ORDER_ONLINE', 'ON', $at));
        $this->assertSame('POS-261206-0001', $sequences->next('ORDER_POS', 'POS', $at));
        $this->assertSame('ON-261207-0001', $sequences->next('ORDER_ONLINE', 'ON', $at->addDay()));
        $this->assertSame(3, DB::table('document_sequences')->count());
    }

    public function test_audit_logger_records_who_what_and_the_change(): void
    {
        app(AuditLogger::class)->record(
            module: 'customer',
            action: 'customer.group_changed',
            auditableType: 'CUSTOMER',
            auditableId: 15,
            old: ['group' => 'RETAIL'],
            new: ['group' => 'WHOLESALE'],
            reason: 'Khách mua sỉ thường xuyên',
            actor: ['type' => AuditLogger::ACTOR_ADMIN, 'id' => 1, 'name' => 'Chủ cửa hàng'],
        );

        $row = DB::table('audit_logs')->sole();

        $this->assertSame('ADMIN', $row->actor_type);
        $this->assertSame('customer.group_changed', $row->action);
        $this->assertSame(['group' => 'WHOLESALE'], json_decode($row->new_values, true));
        $this->assertSame('Khách mua sỉ thường xuyên', $row->reason);
    }
}
