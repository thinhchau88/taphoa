<?php

namespace Tests\Feature\Auth;

use App\Modules\Auth\Models\AuthLoginLog;
use App\Modules\Customer\Enums\CustomerStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerGroup;
use App\Modules\Customer\Models\CustomerGroupHistory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CustomerAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    public function test_customer_registration_defaults_to_retail_group_and_records_history(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Nguyễn Văn A',
            'phone' => '0912345678',
            'email' => 'vana@example.com',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
        ]);

        $response->assertRedirect(route('account.index'));
        $this->assertAuthenticated('customer');

        $customer = Customer::query()->where('phone', '0912345678')->firstOrFail();
        $retailGroup = CustomerGroup::query()->where('code', CustomerGroup::CODE_RETAIL)->sole();

        $this->assertSame($retailGroup->id, $customer->customer_group_id);
        $this->assertSame(CustomerStatus::ACTIVE, $customer->status);
        $this->assertTrue(Hash::check('Secret1234', (string) $customer->password));
        $this->assertNotNull($customer->last_login_at);

        $history = CustomerGroupHistory::query()->where('customer_id', $customer->id)->sole();
        $this->assertNull($history->from_group_id);
        $this->assertSame($retailGroup->id, $history->to_group_id);
        $this->assertNull($history->changed_by_admin_id);
    }

    public function test_customer_can_login_with_phone_or_email_and_logout(): void
    {
        $retailGroup = CustomerGroup::query()->where('code', CustomerGroup::CODE_RETAIL)->sole();
        $customer = Customer::query()->create([
            'code' => 'KH-TEST-01',
            'customer_group_id' => $retailGroup->id,
            'name' => 'Trần Thị B',
            'search_name' => 'tran thi b',
            'phone' => '0988776655',
            'email' => 'thib@example.com',
            'password' => 'Secret1234',
            'status' => CustomerStatus::ACTIVE,
        ]);

        // Login with phone
        $this->post(route('login.store'), [
            'identifier' => '0988776655',
            'password' => 'Secret1234',
        ])->assertRedirect(route('account.index'));

        $this->assertAuthenticatedAs($customer, 'customer');

        // Logout
        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest('customer');

        // Login with email
        $this->post(route('login.store'), [
            'identifier' => 'thib@example.com',
            'password' => 'Secret1234',
        ])->assertRedirect(route('account.index'));

        $this->assertAuthenticatedAs($customer, 'customer');
        $this->assertSame(2, AuthLoginLog::query()->where('user_id', $customer->id)->where('succeeded', true)->count());
    }

    public function test_locked_customer_cannot_login_and_is_logged_out_if_locked_mid_session(): void
    {
        $retailGroup = CustomerGroup::query()->where('code', CustomerGroup::CODE_RETAIL)->sole();
        $customer = Customer::query()->create([
            'code' => 'KH-TEST-02',
            'customer_group_id' => $retailGroup->id,
            'name' => 'Lê Văn C',
            'search_name' => 'le van c',
            'phone' => '0911223344',
            'email' => 'vanc@example.com',
            'password' => 'Secret1234',
            'status' => CustomerStatus::LOCKED,
        ]);

        $this->post(route('login.store'), [
            'identifier' => '0911223344',
            'password' => 'Secret1234',
        ])->assertSessionHasErrors('identifier');

        $this->assertGuest('customer');

        // Activate, log in, then lock mid-session
        $customer->update(['status' => CustomerStatus::ACTIVE]);
        $this->actingAs($customer, 'customer');
        $customer->update(['status' => CustomerStatus::LOCKED]);

        $this->get(route('account.index'))->assertRedirect(route('login'));
        $this->assertGuest('customer');
    }

    public function test_customer_login_is_rate_limited_after_five_failures(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), [
                'identifier' => '0909998887',
                'password' => 'WrongPass1',
            ])->assertSessionHasErrors('identifier');
        }

        $this->post(route('login.store'), [
            'identifier' => '0909998887',
            'password' => 'WrongPass1',
        ])->assertSessionHasErrors('identifier');

        $this->assertTrue(
            AuthLoginLog::query()
                ->where('identifier', '0909998887')
                ->where('failure_reason', 'THROTTLED')
                ->exists(),
        );
    }

    public function test_customer_can_change_password_and_reset_forgotten_password(): void
    {
        Notification::fake();

        $retailGroup = CustomerGroup::query()->where('code', CustomerGroup::CODE_RETAIL)->sole();
        $customer = Customer::query()->create([
            'code' => 'KH-TEST-03',
            'customer_group_id' => $retailGroup->id,
            'name' => 'Phạm Văn D',
            'search_name' => 'pham van d',
            'phone' => '0933445566',
            'email' => 'vand@example.com',
            'password' => 'OldPass123',
            'status' => CustomerStatus::ACTIVE,
        ]);

        // Password change while logged in
        $this->actingAs($customer, 'customer')
            ->put(route('account.password.update'), [
                'current_password' => 'OldPass123',
                'password' => 'NewPass123',
                'password_confirmation' => 'NewPass123',
            ])
            ->assertRedirect(route('account.password'));

        $customer->refresh();
        $this->assertTrue(Hash::check('NewPass123', (string) $customer->password));

        $this->post(route('logout'));

        // Forgot & reset password
        $this->post(route('password.email'), ['email' => 'vand@example.com'])
            ->assertSessionHas('status');

        $token = null;
        Notification::assertSentTo($customer, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });

        $this->assertNotNull($token);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'vand@example.com',
            'password' => 'ResetPass123',
            'password_confirmation' => 'ResetPass123',
        ])->assertRedirect(route('login'));

        $customer->refresh();
        $this->assertTrue(Hash::check('ResetPass123', (string) $customer->password));
    }
}
