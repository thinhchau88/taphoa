<?php

namespace Tests\Feature\Foundation;

use App\Shared\Exceptions\BusinessException;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class HttpFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    public function test_health_check_reports_application_and_database(): void
    {
        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database', 'ok')
            ->assertJsonMissingPath('checks.version');
    }

    public function test_framework_liveness_route_responds(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_every_response_carries_a_request_id(): void
    {
        $response = $this->get('/');

        $this->assertNotEmpty($response->headers->get('X-Request-Id'));

        $this->withHeader('X-Request-Id', 'abc12345-test')->get('/')
            ->assertHeader('X-Request-Id', 'abc12345-test');
    }

    public function test_storefront_layout_renders_with_store_name_and_navigation(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Tạp Hóa')
            ->assertSee('Trang chủ')
            ->assertSee('Tìm kiếm sản phẩm')
            ->assertSee('lang="vi"', false);
    }

    public function test_storefront_component_preview_renders(): void
    {
        $this->get('/ui-kit/storefront')
            ->assertOk()
            ->assertSee('1.120.000 ₫')
            ->assertSee('Đường dẫn')
            ->assertSee('data-modal-open="demo-modal"', false);
    }

    public function test_admin_layout_and_components_render(): void
    {
        $this->get('/ui-kit/admin')
            ->assertOk()
            ->assertSee('Bảng điều khiển')
            ->assertSee('Chuyển đổi đơn vị')
            ->assertSee('noindex', false)
            ->assertSee('data-bs-navbar-position="combined"', false)
            ->assertSee('1.320.000 ₫');
    }

    public function test_unknown_pages_use_the_storefront_404_page(): void
    {
        $this->get('/khong-ton-tai')->assertNotFound()->assertSee('Không tìm thấy trang');
    }

    public function test_business_exceptions_become_a_json_envelope_for_ajax(): void
    {
        Route::get('/_test/business-error', function (): never {
            throw new BusinessException('Thùng: còn 0. Đơn vị khác: 60 lon.', 'insufficient_unit_stock', ['available' => 0]);
        });

        $this->getJson('/_test/business-error')
            ->assertStatus(422)
            ->assertExactJson([
                'success' => false,
                'message' => 'Thùng: còn 0. Đơn vị khác: 60 lon.',
                'code' => 'insufficient_unit_stock',
                'data' => null,
                'errors' => ['available' => 0],
            ]);
    }

    public function test_business_exceptions_become_a_flash_message_for_page_requests(): void
    {
        Route::middleware('web')->get('/_test/business-error-page', function (): never {
            throw new BusinessException('Không thể thực hiện.');
        });

        $this->from('/')->get('/_test/business-error-page')
            ->assertRedirect('/')
            ->assertSessionHas('error', 'Không thể thực hiện.');
    }
}
