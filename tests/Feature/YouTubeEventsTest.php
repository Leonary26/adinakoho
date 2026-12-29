<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Services\YouTubeVideo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class YouTubeEventsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => Hash::make('SafePassword123!')]);
        $admin->forceFill(['is_admin' => true])->save();
        return $admin;
    }

    public function test_supported_youtube_url_forms_return_only_video_ids(): void
    {
        foreach ([
            'https://www.youtube.com/watch?v=abcdefghijk',
            'https://youtu.be/abcdefghijk?t=20',
            'https://www.youtube.com/live/abcdefghijk?feature=share',
            'https://www.youtube.com/embed/abcdefghijk',
        ] as $url) self::assertSame('abcdefghijk', YouTubeVideo::id($url));

        self::assertNull(YouTubeVideo::id('javascript:alert(1)'));
        self::assertNull(YouTubeVideo::id('https://evil.example/watch?v=abcdefghijk'));
        self::assertNull(YouTubeVideo::id('https://youtube.com/watch?v=<script>'));
    }

    public function test_admin_can_create_youtube_event_and_public_page_uses_official_embed(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.events.store'), [
            'title' => 'Rencontre communautaire', 'description' => 'Bienvenue.', 'youtube_live_url' => 'https://youtu.be/abcdefghijk', 'is_published' => '1',
        ])->assertRedirect();

        $event = Event::where('title', 'Rencontre communautaire')->firstOrFail();
        $this->get(route('events.show', $event))->assertOk()->assertSee('youtube-player')->assertSee('abcdefghijk');
    }

    public function test_admin_rejects_non_youtube_urls_and_can_mark_live_and_add_replay(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.events.store'), ['title' => 'Lien invalide', 'youtube_live_url' => 'https://evil.example/video/abcdefghijk'])
            ->assertSessionHasErrors('youtube_live_url');

        $event = Event::create(['title' => 'Direct', 'slug' => 'direct', 'youtube_live_url' => 'https://www.youtube.com/live/abcdefghijk']);
        $this->actingAs($admin)->patch(route('admin.events.status', $event), ['status' => 'live'])->assertRedirect();
        $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => 'live']);

        $this->actingAs($admin)->put(route('admin.events.update', $event), [
            'title' => 'Direct', 'youtube_live_url' => 'https://www.youtube.com/live/abcdefghijk', 'youtube_replay_url' => 'https://www.youtube.com/watch?v=lmnopqrstuv', 'is_published' => '1',
        ])->assertRedirect();
        $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => 'ended', 'youtube_replay_url' => 'https://www.youtube.com/watch?v=lmnopqrstuv']);
        $this->get(route('replays.index'))->assertOk()->assertSee('Direct');
    }

    public function test_unpublished_events_and_interactions_are_hidden(): void
    {
        $event = Event::create(['title' => 'Brouillon', 'slug' => 'brouillon', 'is_published' => false]);
        $this->get(route('events.show', $event))->assertNotFound();
        $this->postJson(route('events.comments.store', $event), ['nickname' => 'Mina', 'body' => 'Bonjour'])->assertNotFound();
    }

    public function test_visitors_can_report_comments_and_admin_can_review_the_report(): void
    {
        $event = Event::create(['title' => 'Forum', 'slug' => 'forum', 'status' => 'live']);
        $comment = $event->comments()->create(['nickname' => 'Visiteur', 'body' => 'Message à signaler', 'visitor_hash' => str_repeat('a', 64)]);
        $this->postJson(route('events.comments.report', [$event, $comment]), ['reason' => 'spam'])->assertCreated();
        $this->assertDatabaseHas('comment_reports', ['comment_id' => $comment->id, 'reason' => 'spam', 'status' => 'open']);
        $admin = $this->admin();
        $reportId = \App\Models\CommentReport::firstOrFail()->id;
        $this->actingAs($admin)->get(route('admin.moderation.index'))->assertOk()->assertSee('Message à signaler');
        $this->actingAs($admin)->patch(route('admin.moderation.reports.resolve', $reportId))->assertRedirect();
        $this->assertDatabaseHas('comment_reports', ['id' => $reportId, 'status' => 'resolved', 'reviewed_by' => $admin->id]);
    }

    public function test_admin_routes_remain_protected(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $user = User::create(['name' => 'Visitor', 'email' => 'visitor@example.test', 'password' => Hash::make('SafePassword123!')]);
        $this->actingAs($user)->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_admin_deletion_refuses_live_events_and_removes_ended_events(): void
    {
        $admin = $this->admin();
        $live = Event::create(['title' => 'En direct', 'slug' => 'en-direct', 'status' => 'live']);
        $this->actingAs($admin)->delete(route('admin.events.destroy', $live))->assertStatus(422);
        $this->assertDatabaseHas('events', ['id' => $live->id]);

        $ended = Event::create(['title' => 'Terminé', 'slug' => 'termine', 'status' => 'ended']);
        $this->delete(route('admin.events.destroy', $ended))->assertRedirect(route('admin.events.index'));
        $this->assertDatabaseMissing('events', ['id' => $ended->id]);
    }

    public function test_admin_can_publish_events_and_filter_the_event_list(): void
    {
        $admin = $this->admin();
        $scheduled = Event::create(['title' => 'À programmer', 'slug' => 'a-programmer', 'is_published' => false]);
        $live = Event::create(['title' => 'En direct', 'slug' => 'direct-filtre', 'status' => 'live']);
        $replay = Event::create(['title' => 'Replay', 'slug' => 'replay-filtre', 'status' => 'ended', 'youtube_replay_url' => 'https://youtu.be/abcdefghijk']);

        $this->actingAs($admin)->patch(route('admin.events.visibility', $scheduled), ['is_published' => 1])
            ->assertRedirect(route('admin.events.index'))->assertSessionHas('success');
        $this->assertDatabaseHas('events', ['id' => $scheduled->id, 'is_published' => true]);
        $this->get(route('admin.events.index', ['filter' => 'live']))->assertOk()->assertSee('En direct')->assertDontSee('À programmer');
        $this->get(route('admin.events.index', ['filter' => 'replays']))->assertOk()->assertSee('Replay')->assertDontSee('À programmer');
        $this->get(route('admin.events.index', ['filter' => 'scheduled']))->assertOk()->assertSee('À programmer')->assertDontSee('<h2 class="font-bold">Replay</h2>');
    }
}
