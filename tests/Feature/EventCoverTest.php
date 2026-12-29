<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EventCoverTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_upload_replace_and_keep_a_cover_and_visitors_receive_its_public_url(): void
    {
        Storage::fake('public');
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'SecurePassword123!']);
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)->post(route('admin.events.store'), [
            'title' => 'Événement avec image', 'cover' => $this->pngUpload('couverture.png'),
        ])->assertSessionHasNoErrors();
        $event = Event::where('slug', 'evenement-avec-image')->firstOrFail();
        Storage::disk('public')->assertExists($event->cover_path);
        $firstPath = $event->cover_path;

        $this->put(route('admin.events.update', $event), ['title' => $event->title, 'is_published' => '1'])->assertSessionHasNoErrors();
        self::assertSame($firstPath, $event->fresh()->cover_path);
        $this->get(route('events.show', $event))->assertOk()->assertSee(Storage::disk('public')->url($firstPath), false);

        $this->put(route('admin.events.update', $event), [
            'title' => $event->title, 'is_published' => '1', 'cover' => $this->pngUpload('nouvelle.png'),
        ])->assertSessionHasNoErrors();
        $event->refresh();
        self::assertNotSame($firstPath, $event->cover_path);
        Storage::disk('public')->assertExists($event->cover_path);
        Storage::disk('public')->assertMissing($firstPath);
        $this->get(route('events.show', $event))->assertOk()->assertSee(Storage::disk('public')->url($event->cover_path), false);
    }

    public function test_cover_upload_rejects_unsupported_file_without_changing_current_image(): void
    {
        Storage::fake('public');
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'SecurePassword123!']);
        $admin->forceFill(['is_admin' => true])->save();
        Storage::disk('public')->put('event-covers/cover.jpg', 'existing file');
        $event = Event::create(['title' => 'Événement image', 'slug' => 'evenement-image', 'cover_path' => 'event-covers/cover.jpg']);
        $existing = $event->cover_path;

        $this->actingAs($admin)->put(route('admin.events.update', $event), [
            'title' => $event->title, 'cover' => UploadedFile::fake()->create('malveillant.svg', 10, 'image/svg+xml'),
        ])->assertSessionHasErrors('cover');

        self::assertSame($existing, $event->fresh()->cover_path);
        Storage::disk('public')->assertExists($existing);
    }

    private function pngUpload(string $name): UploadedFile
    {
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p6sAAAAASUVORK5CYII=', true);

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }
}
