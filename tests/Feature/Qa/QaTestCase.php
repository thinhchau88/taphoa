<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Modules\Admin\Models\Admin;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Base class of the transaction-wrapped QA tests: migrated, seeded database, super admin ready. */
abstract class QaTestCase extends TestCase
{
    use QaFixtures;
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
    }
}
