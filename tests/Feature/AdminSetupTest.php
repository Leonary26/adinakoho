<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminSetupTest extends TestCase
{
    use RefreshDatabase;

    private string $setupToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setupToken = str_repeat('x', 48);
        config(['app.env' => 'testing', 'app.admin_setup_token' => $this->setupToken]);
    }

    public function test_setup_endpoint_is_unavailable_without_a_temporary_secret(): void
    {
        config(['app.admin_setup_token' => '']);

        $this->postJson('/admin/setup', [])->assertNotFound();
        $this->postJson(route('admin.setup.store'), [])->assertNotFound();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_setup_endpoint_is_post_only_and_rate_limited(): void
    {
        $route = Route::getRoutes()->getByName('admin.setup.store');

        self::assertNotNull($route);
        self::assertSame(['POST'], $route->methods());
        self::assertSame(\App\Http\Controllers\Auth\AdminSetupController::class.'@store', $route->getActionName());
        self::assertContains('throttle:3,1', $route->gatherMiddleware());
        $this->get('/admin/setup')->assertMethodNotAllowed();
    }

    public function test_wrong_setup_secret_cannot_change_data(): void
    {
        $this->postJson(route('admin.setup.store'), [
            'action' => 'create', 'name' => 'Admin', 'email' => 'admin@example.test',
            'password' => $this->testPassword(), 'password_confirmation' => $this->testPassword(),
        ], ['X-Admin-Setup-Token' => 'incorrect'])->assertForbidden();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_missing_schema_is_rejected_before_any_account_is_created(): void
    {
        Schema::drop('admin_registry');

        $this->postJson(route('admin.setup.store'), [
            'action' => 'create', 'name' => 'Admin', 'email' => 'admin@example.test',
            'password' => $this->testPassword(), 'password_confirmation' => $this->testPassword(),
        ], $this->setupHeaders())->assertStatus(503);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_protected_endpoint_creates_only_the_first_admin(): void
    {
        $password = $this->testPassword();
        $payload = [
            'action' => 'create', 'name' => 'Admin Test', 'email' => 'ADMIN@example.test',
            'password' => $password, 'password_confirmation' => $password,
        ];

        $this->postJson(route('admin.setup.store'), $payload, $this->setupHeaders())->assertCreated();
        $admin = User::where('email', 'admin@example.test')->firstOrFail();
        self::assertTrue($admin->is_admin);
        self::assertTrue(Hash::check($password, $admin->password));
        $this->assertDatabaseHas('admin_registry', ['id' => 1, 'user_id' => $admin->id]);

        $this->postJson(route('admin.setup.store'), $payload, $this->setupHeaders())->assertStatus(409);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_protected_reset_changes_only_the_named_existing_admin(): void
    {
        $oldPassword = $this->testPassword();
        $newPassword = $this->testPassword();
        $otherPassword = $this->testPassword();
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => $oldPassword]);
        $admin->forceFill(['is_admin' => true])->save();
        $other = User::create(['name' => 'Other', 'email' => 'other@example.test', 'password' => $otherPassword]);
        $oldOtherHash = $other->password;

        $this->postJson(route('admin.setup.store'), [
            'action' => 'reset', 'email' => 'admin@example.test', 'confirm_reset' => '1',
            'password' => $newPassword, 'password_confirmation' => $newPassword,
        ], $this->setupHeaders())->assertOk();

        self::assertTrue(Hash::check($newPassword, $admin->fresh()->password));
        self::assertSame($oldOtherHash, $other->fresh()->password);
        $this->assertDatabaseCount('users', 2);
    }

    private function setupHeaders(): array
    {
        return ['X-Admin-Setup-Token' => $this->setupToken];
    }

    private function testPassword(): string
    {
        return 'aA9'.Str::random(24);
    }
}
