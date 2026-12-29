<?php

namespace Tests\Feature;

use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_and_public_event_page_render(): void
    {
        $event = Event::create(['title' => 'Rencontre communautaire', 'slug' => 'rencontre-communautaire', 'status' => 'upcoming']);
        $this->get('/')->assertOk()->assertSee('Prochains événements');
        $this->get(route('events.show', $event))->assertOk()->assertSee('Rencontre communautaire');
        $this->get(route('replays.index'))->assertOk()->assertSee('Les replays');
    }

    public function test_visitors_can_comment_and_react_without_an_account(): void
    {
        $event = Event::create(['title' => 'Forum public', 'slug' => 'forum-public', 'status' => 'live']);
        $this->postJson(route('events.comments.store', $event), ['nickname' => 'Mina', 'body' => 'Bonjour à tous.'])
            ->assertCreated()->assertJsonPath('comment.nickname', 'Mina');
        $this->postJson(route('events.reactions.store', $event), ['type' => 'heart'])->assertOk()->assertJsonPath('active', true);
        $this->assertDatabaseHas('comments', ['event_id' => $event->id, 'nickname' => 'Mina']);
        $this->assertDatabaseHas('reactions', ['event_id' => $event->id, 'type' => 'heart']);
    }

    public function test_event_and_reaction_inputs_are_validated(): void
    {
        $event = Event::create(['title' => 'Forum public', 'slug' => 'forum-public', 'status' => 'live']);
        $this->postJson(route('events.comments.store', $event), ['nickname' => '', 'body' => str_repeat('x', 1001)])->assertUnprocessable();
        $this->postJson(route('events.reactions.store', $event), ['type' => 'invalid'])->assertUnprocessable();
    }
}
