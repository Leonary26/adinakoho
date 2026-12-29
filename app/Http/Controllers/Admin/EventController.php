<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Events\CommentModerated;
use App\Models\Comment;
use App\Models\BlockedVisitor;
use App\Models\Event;
use App\Services\OptionalBroadcast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EventController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->query('filter');
        $events = Event::query()
            ->when($filter === 'scheduled', fn ($query) => $query->where('status', 'upcoming'))
            ->when($filter === 'live', fn ($query) => $query->where('status', 'live'))
            ->when($filter === 'replays', fn ($query) => $query->where('status', 'ended')->whereNotNull('youtube_replay_url'))
            ->latest()->paginate(12)->withQueryString();

        return view('admin.events.index', compact('events', 'filter'));
    }

    public function create(): View
    {
        return view('admin.events.form', ['event' => new Event]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['title']);
        $data['created_by'] = $request->user()->id;
        $data['status'] = 'upcoming';
        $data['is_published'] = (bool) ($data['is_published'] ?? true);
        if ($request->hasFile('cover')) {
            $coverPath = $request->file('cover')->store('event-covers', 'public');
            if (! $coverPath) return back()->withInput()->withErrors(['cover' => 'Le stockage de l’image a échoué. Réessayez.']);
            $data['cover_path'] = $coverPath;
        }
        unset($data['cover']);

        $event = Event::create($data);

        return redirect()->route('admin.events.edit', $event)->with('success', 'Événement créé.');
    }

    public function edit(Event $event): View
    {
        return view('admin.events.form', compact('event'));
    }

    public function update(Request $request, Event $event): RedirectResponse
    {
        $data = $this->validated($request, $event);
        abort_if($event->status === 'live' && $data['stream_source'] !== $event->stream_source, 422, 'Arrêtez le direct avant de changer sa source.');
        if ($data['title'] !== $event->title) {
            $data['slug'] = $this->uniqueSlug($data['title'], $event->id);
        }
        if ($request->hasFile('cover')) {
            $previousCover = $event->cover_path;
            $coverPath = $request->file('cover')->store('event-covers', 'public');
            if (! $coverPath) return back()->withInput()->withErrors(['cover' => 'Le stockage de l’image a échoué. Réessayez.']);
            $data['cover_path'] = $coverPath;
            if ($previousCover) Storage::disk('public')->delete($previousCover);
        }
        $data['is_published'] = (bool) ($data['is_published'] ?? false);
        if (! empty($data['youtube_replay_url'])) {
            $data['status'] = 'ended';
            $data['ended_at'] ??= now();
        }
        unset($data['cover']);
        $event->update($data);

        return back()->with('success', 'Événement mis à jour.');
    }

    public function setStatus(Request $request, Event $event): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['upcoming', 'live', 'ended'])]]);
        abort_if($event->stream_source === 'livekit', 422, 'Gérez l’état LiveKit depuis le Studio de direct.');
        if ($data['status'] === 'live') {
            abort_if($event->stream_source === 'livekit', 422, 'Démarrez ce direct depuis le Studio LiveKit.');
            abort_unless($event->youtube_live_url, 422, 'Ajoutez un lien YouTube valide avant de déclarer le direct.');
            abort_if(Event::where('status', 'live')->whereKeyNot($event->id)->exists(), 409, 'Un autre événement est déjà déclaré en direct.');
            $event->update(['status' => 'live', 'started_at' => now(), 'ended_at' => null, 'youtube_replay_url' => null]);
        } elseif ($data['status'] === 'ended') {
            $event->update(['status' => 'ended', 'ended_at' => now()]);
        } else {
            $event->update(['status' => 'upcoming', 'started_at' => null, 'ended_at' => null]);
        }

        return back()->with('success', 'Statut de l’événement mis à jour. La lecture effective dépend de la disponibilité YouTube.');
    }

    public function setVisibility(Request $request, Event $event): RedirectResponse
    {
        $data = $request->validate(['is_published' => ['required', 'boolean']]);
        $event->update(['is_published' => $data['is_published']]);

        return redirect()->route('admin.events.index')->with('success', $event->is_published ? 'Événement publié.' : 'Événement dépublié.');
    }

    public function destroy(Event $event): RedirectResponse
    {
        abort_if($event->status === 'live', 422, 'Arrêtez le direct avant de supprimer cet événement.');
        if ($event->cover_path) Storage::disk('public')->delete($event->cover_path);
        $event->delete();

        return redirect()->route('admin.events.index')->with('success', 'Événement supprimé.');
    }

    public function destroyComment(Request $request, Comment $comment): RedirectResponse
    {
        $comment->update(['approved' => false, 'moderated_by' => $request->user()->id]);
        app(OptionalBroadcast::class)->send(new CommentModerated($comment->event_id, $comment->id));

        return back()->with('success', 'Commentaire masqué.');
    }

    public function blockComment(Request $request, Comment $comment): RedirectResponse
    {
        abort_unless($comment->ip_hash, 422, 'Impossible de bloquer ce commentaire sans son empreinte réseau.');
        BlockedVisitor::updateOrCreate(['ip_hash' => $comment->ip_hash], [
            'reason' => 'Blocage après modération du commentaire '.$comment->id,
            'blocked_by' => $request->user()->id,
        ]);
        $comment->update(['approved' => false, 'moderated_by' => $request->user()->id]);
        app(OptionalBroadcast::class)->send(new CommentModerated($comment->event_id, $comment->id));

        return back()->with('success', 'Commentaire masqué et accès aux interactions bloqué pour cette adresse réseau.');
    }

    private function validated(Request $request, ?Event $event = null): array
    {
        $request->mergeIfMissing(['stream_source' => 'youtube']);

        return $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:10000'],
            'category' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:180'],
            'scheduled_at' => ['nullable', 'date'],
            'stream_source' => ['required', Rule::in(['youtube', 'livekit'])],
            'youtube_live_url' => ['nullable', 'string', 'max:2048', function ($attribute, $value, $fail) { if ($value !== null && $value !== '' && ! \App\Services\YouTubeVideo::id($value)) $fail('Saisissez un lien vidéo ou direct YouTube valide.'); }],
            'youtube_replay_url' => ['nullable', 'string', 'max:2048', function ($attribute, $value, $fail) { if ($value !== null && $value !== '' && ! \App\Services\YouTubeVideo::id($value)) $fail('Saisissez un lien de replay YouTube valide.'); }],
            'is_published' => ['nullable', 'boolean'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
    }

    private function uniqueSlug(string $title, ?int $ignore = null): string
    {
        $base = Str::slug($title) ?: 'evenement';
        $slug = $base;
        $number = 2;
        while (Event::where('slug', $slug)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists()) {
            $slug = $base.'-'.$number++;
        }

        return $slug;
    }
}
