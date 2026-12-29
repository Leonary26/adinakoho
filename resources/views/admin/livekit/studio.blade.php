@extends('layouts.app')
@section('title', 'Studio de direct — '.$event->title)
@section('content')
<div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8" x-data="liveKitStudio({ status: @js($event->status), tokenUrl: @js(route('admin.events.livekit.publisher-token', $event)), startedUrl: @js(route('admin.events.livekit.started', $event)), stopUrl: @js(route('admin.events.livekit.stop', $event)) })" x-init="if (status !== 'live' && status !== 'ended') preview()" @pagehide.window="destroy()">
    <a href="{{ route('admin.events.edit', $event) }}" class="text-sm text-zinc-400 hover:text-white">← Retour à l’événement</a>
    <div class="mt-5"><p class="text-xs font-bold uppercase tracking-[.2em] text-red-400">Studio de direct</p><h1 class="mt-2 text-3xl font-black">{{ $event->title }}</h1><p class="mt-2 text-sm text-zinc-400">La diffusion utilise la caméra et le microphone de cet appareil. Les spectateurs ne peuvent pas publier de média.</p><p class="mt-2 text-xs text-zinc-500">Sur Android, ouvrez le studio avec Chrome et une adresse HTTPS, puis autorisez la caméra et le microphone.</p></div>
    @unless($configured)
        <div class="mt-6 rounded-xl border border-amber-500/20 bg-amber-500/10 p-4 text-sm text-amber-100">{{ $configurationMessage }} Ajoutez les valeurs dans .env puis rechargez cette page.</div>
    @endunless
    <div class="mt-7 grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
        <div class="relative aspect-video overflow-hidden rounded-2xl border border-white/10 bg-black"><video id="studio-preview" autoplay muted playsinline class="h-full w-full object-contain"></video><div x-show="status === 'ended'" class="absolute inset-0 grid place-items-center bg-black/80 text-lg font-bold">Cet événement est terminé.</div><div x-show="live" class="absolute left-4 top-4 rounded-md bg-red-600 px-3 py-1 text-xs font-black tracking-wider">● EN DIRECT</div></div>
        <aside class="space-y-4 rounded-2xl border border-white/10 bg-[#101315] p-5"><h2 class="font-bold">Commandes du direct</h2><p class="text-sm text-zinc-400" x-text="live ? 'Le flux audio et vidéo est publié dans LiveKit.' : (status === 'ended' ? 'Direct terminé.' : 'Vérifiez l’aperçu avant de commencer.')"></p>
            <button type="button" @click="preview()" :disabled="busy || live || status === 'ended'" class="w-full rounded-xl border border-white/10 px-4 py-3 text-sm font-semibold disabled:opacity-40">Tester caméra et microphone</button>
            <button type="button" @click="toggleMicrophone()" :disabled="!live" class="w-full rounded-xl border border-white/10 px-4 py-3 text-sm font-semibold disabled:opacity-40" x-text="microphoneEnabled ? 'Couper le microphone' : 'Activer le microphone'"></button>
            <button type="button" @click="toggleCamera()" :disabled="!live" class="w-full rounded-xl border border-white/10 px-4 py-3 text-sm font-semibold disabled:opacity-40" x-text="cameraEnabled ? 'Désactiver la caméra' : 'Activer la caméra'"></button>
            <button type="button" @click="start()" :disabled="busy || live || status === 'ended' || !{{ $configured ? 'false' : 'true' }}" class="w-full rounded-xl bg-red-600 px-4 py-3 text-sm font-bold disabled:opacity-40" x-text="busy ? 'Connexion…' : 'Démarrer le direct'"></button>
            <button type="button" @click="stop()" :disabled="busy || !live" class="w-full rounded-xl border border-red-500/30 px-4 py-3 text-sm font-bold text-red-300 disabled:opacity-40">Terminer le direct</button>
            <p x-show="message" x-text="message" role="status" class="text-sm text-zinc-300"></p>
            <p class="border-t border-white/10 pt-4 text-xs leading-5 text-zinc-500">Le forfait Build inclut des plafonds de participants, minutes WebRTC et transfert mensuel. Lorsqu’un plafond est atteint, LiveKit peut refuser de nouvelles connexions.</p>
        </aside>
    </div>
</div>
@endsection
