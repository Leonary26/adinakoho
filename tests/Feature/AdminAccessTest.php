<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Event;
use App\Models\Comment;
use App\Models\BlockedVisitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_requires_an_administrator(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $regular = User::create(['name' => 'Visiteur', 'email' => 'visitor@example.test', 'password' => Hash::make('SecurePassword123!')]);
        $this->actingAs($regular)->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_administrator_can_create_an_event(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => Hash::make('SecurePassword123!')]);
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin)->post(route('admin.events.store'), ['title' => 'Conférence annuelle', 'description' => 'Événement public.', 'location' => 'Antananarivo'])->assertRedirect();
        $this->assertDatabaseHas('events', ['slug' => 'conference-annuelle', 'status' => 'upcoming']);
    }

    public function test_admin_event_management_screens_render(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'SecurePassword123!']);
        $admin->forceFill(['is_admin' => true])->save();
        $event = Event::create(['title' => 'Rencontre locale', 'slug' => 'rencontre-locale']);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Tableau de bord');
        $this->get(route('admin.events.index'))->assertOk()->assertSee('Rencontre locale');
        $this->get(route('admin.events.create'))->assertOk()->assertSee('Créer un événement');
        $this->get(route('admin.events.edit', $event))->assertOk()->assertSee('État de l’événement')->assertSee('YouTube')->assertSee('Supprimer cet événement');
        $this->get(route('admin.moderation.index'))->assertOk()->assertSee('Modération');
    }

    public function test_admin_event_update_accepts_only_valid_youtube_replay_urls(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'SecurePassword123!']);
        $admin->forceFill(['is_admin' => true])->save();
        $event = Event::create(['title' => 'Replay à valider', 'slug' => 'replay-a-valider', 'status' => 'ended']);

        $this->actingAs($admin)->put(route('admin.events.update', $event), [
            'title' => $event->title, 'youtube_replay_url' => 'https://evil.example/watch?v=abcdefghijk',
        ])->assertSessionHasErrors('youtube_replay_url');

        self::assertNull($event->fresh()->youtube_replay_url);
    }

    public function test_admin_login_refuses_non_admin_users(): void
    {
        User::create(['name' => 'Visiteur', 'email' => 'visitor@example.test', 'password' => Hash::make('SecurePassword123!')]);
        $this->post(route('admin.login.store'), ['email' => 'visitor@example.test', 'password' => 'SecurePassword123!'])->assertSessionHasErrors('email');
    }

    public function test_admin_created_by_the_console_command_can_log_in_and_open_dashboard(): void
    {
        $password = $this->testPassword();
        $this->artisan('adinakoho:admin')
            ->expectsQuestion('Administrator name', 'Admin Test')
            ->expectsQuestion('Administrator email', ' admin@adinakoho.com ')
            ->expectsQuestion('Administrator password (12 characters minimum)', $password)
            ->expectsOutputToContain('Administrator account created.')
            ->assertExitCode(0);

        $admin = User::where('email', 'admin@adinakoho.com')->firstOrFail();
        self::assertTrue($admin->is_admin);
        self::assertTrue(Hash::check($password, $admin->password));
        $this->post(route('admin.login.store'), ['email' => '  ADMIN@ADINAKOHO.COM  ', 'password' => $password])
            ->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Tableau de bord');
    }

    public function test_admin_creation_command_is_idempotent_and_does_not_change_existing_accounts(): void
    {
        $password = $this->testPassword();
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@adinakoho.com', 'password' => $password]);
        $admin->forceFill(['is_admin' => true])->save();
        DB::table('admin_registry')->where('id', 1)->update(['user_id' => $admin->id]);

        $this->artisan('adinakoho:admin')
            ->expectsQuestion('Administrator name', 'Admin Test')
            ->expectsQuestion('Administrator email', 'admin@adinakoho.com')
            ->expectsOutputToContain('already exists')
            ->assertExitCode(0);

        $admin->refresh();
        self::assertTrue(Hash::check($password, $admin->password));
        $this->assertDatabaseCount('users', 1);
    }

    public function test_cli_password_reset_updates_only_the_registered_admin(): void
    {
        $oldPassword = $this->testPassword();
        $newPassword = $this->testPassword();
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@adinakoho.com', 'password' => $oldPassword]);
        $admin->forceFill(['is_admin' => true])->save();
        DB::table('admin_registry')->where('id', 1)->update(['user_id' => $admin->id]);

        $this->artisan('adinakoho:admin', ['--reset-password' => true])
            ->expectsQuestion('Existing administrator email', 'admin@adinakoho.com')
            ->expectsConfirmation('Reset the password for this existing administrator?', 'yes')
            ->expectsQuestion('New administrator password (12 characters minimum)', $newPassword)
            ->expectsQuestion('Confirm new administrator password', $newPassword)
            ->expectsOutputToContain('existing administrator password was reset')
            ->assertExitCode(0);

        $admin->refresh();
        self::assertTrue(Hash::check($newPassword, $admin->password));
        $this->post(route('admin.login.store'), ['email' => 'admin@adinakoho.com', 'password' => $newPassword])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertDatabaseCount('users', 1);
    }

    private function testPassword(): string
    {
        return 'aA9'.Str::random(24);
    }

    public function test_admin_can_block_and_unblock_a_comment_author(): void
    {
        $event = Event::create(['title' => 'Forum public', 'slug' => 'forum-public', 'status' => 'live']);
        $this->postJson(route('events.comments.store', $event), ['nickname' => 'Abusif', 'body' => 'Message de test'])->assertCreated();
        $comment = Comment::firstOrFail();
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'SecurePassword123!']);
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)->post(route('admin.comments.block', $comment))->assertRedirect();
        $this->assertDatabaseHas('blocked_visitors', ['ip_hash' => $comment->ip_hash]);
        $this->postJson(route('events.comments.store', $event), ['nickname' => 'Abusif', 'body' => 'Encore'])->assertForbidden();
        $blocked = BlockedVisitor::firstOrFail();
        $this->delete(route('admin.moderation.destroy', $blocked))->assertRedirect();
        $this->postJson(route('events.comments.store', $event), ['nickname' => 'Abusif', 'body' => 'Après déblocage'])->assertCreated();
    }
}
