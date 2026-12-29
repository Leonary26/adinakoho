const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

async function postJson(url, body = {}) {
    const response = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(body) });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message || Object.values(data.errors || {}).flat()[0] || `Erreur ${response.status}`);
    return data;
}

function loadYouTubeApi() {
    if (window.YT?.Player) return Promise.resolve();
    if (!window.youtubeApiPromise) window.youtubeApiPromise = new Promise(resolve => {
        const previous = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = () => { previous?.(); resolve(); };
        if (!document.querySelector('script[data-youtube-iframe-api]')) {
            const script = document.createElement('script'); script.src = 'https://www.youtube.com/iframe_api'; script.async = true; script.dataset.youtubeIframeApi = 'true'; document.head.append(script);
        }
    });
    return window.youtubeApiPromise;
}

export function streamViewer(config) {
    return {
        ...config, playing: false, liveKitConnected: false, message: '', player: null, room: null, pollTimer: null, heartbeatTimer: null, connectRetryTimer: null, viewers: 0,
        get hasPlayer() { return this.streamSource !== 'livekit' && Boolean(this.videoId && ['live', 'ended'].includes(this.status)); },
        async init() {
            if (this.hasPlayer) this.mountPlayer();
            if (this.streamSource === 'livekit' && this.status === 'live') this.mountLiveKit();
            this.pollTimer = setInterval(() => this.refresh(), 10000);
            await this.beat(); this.heartbeatTimer = setInterval(() => this.beat(), 30000);
            if (window.Echo) { this.channel = window.Echo.channel(`events.${this.eventId}`); this.channel.listen('.reaction.updated', event => { const node = document.getElementById(`reaction-${event.type}`); if (node) node.textContent = event.count; }); }
        },
        async mountPlayer() {
            if (!this.videoId || this.player) return;
            try {
                await loadYouTubeApi();
                if (!this.hasPlayer || this.player) return;
                this.player = new window.YT.Player('youtube-player', { videoId: this.videoId, playerVars: { playsinline: 1, rel: 0, origin: window.location.origin }, events: {
                    onReady: () => { this.message = this.status === 'live' ? 'Le lecteur YouTube est prêt. La lecture confirme la disponibilité du flux.' : 'Replay YouTube prêt.'; },
                    onStateChange: event => { this.playing = event.data === window.YT.PlayerState.PLAYING; this.message = this.playing ? '' : (this.status === 'live' ? 'En attente de lecture YouTube. Utilisez le bouton lecture si nécessaire.' : ''); },
                    onError: event => { this.playing = false; this.message = [2, 5].includes(event.data) ? 'YouTube a rejeté les paramètres de cette vidéo.' : [100, 101, 150].includes(event.data) ? 'Vidéo indisponible, privée ou intégration désactivée sur YouTube.' : event.data === 153 ? 'YouTube n’a pas pu vérifier la provenance de la requête.' : 'YouTube ne peut pas lire cette vidéo pour le moment.'; },
                } });
            } catch { this.message = 'Le lecteur YouTube n’a pas pu se charger. Vérifiez la connexion et les bloqueurs de contenu.'; }
        },
        async mountLiveKit() {
            if (this.room || this.streamSource !== 'livekit' || this.status !== 'live') return;
            try {
                this.message = 'Connexion au direct…';
                const { Room } = await import('livekit-client');
                const response = await fetch(this.livekitTokenUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                const credentials = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(credentials.message || 'Le direct n’est pas disponible pour le moment.');
                const room = new Room({ adaptiveStream: true, dynacast: true }); this.room = room;
                room.on('trackSubscribed', (track) => {
                    const element = track.attach();
                    if (track.kind === 'video') { element.autoplay = true; element.playsInline = true; element.className = 'h-full w-full object-contain'; document.getElementById('livekit-video')?.replaceChildren(element); }
                    else { element.autoplay = true; element.controls = false; element.className = 'sr-only'; document.getElementById('livekit-audio')?.append(element); }
                });
                room.on('trackUnsubscribed', track => track.detach().forEach(element => element.remove()));
                room.on('disconnected', () => { this.liveKitConnected = false; this.room = null; this.scheduleLiveKitRetry(); });
                room.on('connectionStateChanged', state => { if (state === 'reconnecting') this.message = 'Reconnexion au direct…'; });
                await room.connect(credentials.url, credentials.token);
                this.liveKitConnected = true; this.message = '';
            } catch (error) { this.room?.disconnect(); this.room = null; this.liveKitConnected = false; this.message = error.message || 'Connexion LiveKit impossible. Nouvelle tentative…'; this.scheduleLiveKitRetry(); }
        },
        scheduleLiveKitRetry() {
            clearTimeout(this.connectRetryTimer);
            if (this.status === 'live') this.connectRetryTimer = setTimeout(() => this.mountLiveKit(), 5000);
        },
        async enableSound() {
            try { await Promise.all([...(document.querySelectorAll('#livekit-audio audio')), ...(document.querySelectorAll('#livekit-video video'))].map(element => element.play())); this.message = ''; }
            catch { this.message = 'Touchez le lecteur pour autoriser le son.'; }
        },
        async refresh() {
            try {
                const response = await fetch(this.statusUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!response.ok) return;
                const data = await response.json();
                Object.entries(data.reactions || {}).forEach(([type, count]) => { const node = document.getElementById(`reaction-${type}`); if (node) node.textContent = count; });
                const sourceChanged = data.stream_source && data.stream_source !== this.streamSource;
                if (data.status !== this.status || data.video_id !== this.videoId || sourceChanged) {
                    const wasLiveKit = this.streamSource === 'livekit';
                    this.player?.destroy(); this.player = null; this.playing = false;
                    if (wasLiveKit) { this.room?.disconnect(); this.room = null; this.liveKitConnected = false; document.getElementById('livekit-video')?.replaceChildren(); document.getElementById('livekit-audio')?.replaceChildren(); }
                    this.status = data.status; this.videoId = data.video_id; if (data.stream_source) this.streamSource = data.stream_source;
                    if (this.hasPlayer) this.mountPlayer();
                    if (this.streamSource === 'livekit' && this.status === 'live') this.mountLiveKit();
                }
            } catch {}
        },
        async beat() { try { const response = await fetch(this.heartbeatUrl, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } }); if (response.ok) this.viewers = (await response.json()).viewers; } catch {} },
        async react(type) { try { const data = await postJson(window.location.pathname + '/reactions', { type }); const node = document.getElementById(`reaction-${type}`); if (node) node.textContent = data.count; } catch (error) { this.message = error.message; } },
        async share() { const data = { title: document.title, url: window.location.href }; try { if (navigator.share) await navigator.share(data); else { await navigator.clipboard.writeText(data.url); this.message = 'Lien copié.'; setTimeout(() => this.message = '', 2500); } } catch {} },
        destroy() { clearInterval(this.pollTimer); clearInterval(this.heartbeatTimer); clearTimeout(this.connectRetryTimer); this.player?.destroy(); this.room?.disconnect(); if (this.channel) window.Echo.leave(`events.${this.eventId}`); },
    };
}

export function eventChat(config) {
    return {
        ...config, messages: config.initial || [], nickname: localStorage.getItem('adinakoho_nickname') || '', body: '', sending: false, error: '',
        init() {
            this.$nextTick(() => this.scrollBottom());
            if (window.Echo) { this.channel = window.Echo.channel(`events.${this.eventId}`); this.channel.listen('.comment.posted', event => this.add(event.comment)); this.channel.listen('.comment.moderated', event => { this.messages = this.messages.filter(item => String(item.id) !== String(event.id)); }); }
            this.pollTimer = setInterval(() => this.refresh(), 8000);
        },
        async refresh() { try { const response = await fetch(this.listUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' }); if (response.ok) { const latest = (await response.json()).comments; const ids = new Set(latest.map(item => String(item.id))); this.messages = this.messages.filter(item => ids.has(String(item.id))); latest.forEach(item => this.add(item)); } } catch {} },
        add(message) { if (!this.messages.some(item => String(item.id) === String(message.id))) this.messages.push(message); this.$nextTick(() => this.scrollBottom()); },
        async report(id) { try { await postJson(this.reportUrl.replace('__COMMENT__', encodeURIComponent(id)), { reason: 'inappropriate' }); this.error = 'Signalement transmis à la modération.'; } catch (error) { this.error = error.message; } },
        scrollBottom() { if (this.$refs.messages) this.$refs.messages.scrollTop = this.$refs.messages.scrollHeight; },
        async send() {
            this.error = ''; if (this.sending || !this.nickname.trim() || !this.body.trim()) { if (!this.nickname.trim()) this.error = 'Choisissez un pseudonyme.'; return; } this.sending = true;
            try { const data = await postJson(this.storeUrl, { nickname: this.nickname.trim(), body: this.body.trim() }); localStorage.setItem('adinakoho_nickname', this.nickname.trim()); this.add(data.comment); this.body = ''; }
            catch (error) { this.error = error.message; } finally { this.sending = false; }
        },
        destroy() { clearInterval(this.pollTimer); if (this.channel) window.Echo.leave(`events.${this.eventId}`); },
    };
}
