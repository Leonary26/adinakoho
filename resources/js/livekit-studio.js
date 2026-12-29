const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

async function post(url, payload = {}) {
    const response = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(payload) });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message || `Erreur ${response.status}`);
    return data;
}

export function liveKitStudio(config) {
    return {
        ...config, room: null, tracks: [], busy: false, live: config.status === 'live', cameraEnabled: true, microphoneEnabled: true, message: '',
        async preview() {
            this.message = '';
            try {
                const { createLocalTracks } = await import('livekit-client');
                this.tracks = await createLocalTracks({ audio: true, video: { facingMode: 'user' } });
                const video = document.getElementById('studio-preview');
                const camera = this.tracks.find(track => track.kind === 'video');
                if (camera && video) camera.attach(video);
                this.cameraEnabled = Boolean(camera); this.microphoneEnabled = this.tracks.some(track => track.kind === 'audio');
                if (!camera || !this.microphoneEnabled) throw new Error('La caméra et le microphone doivent être disponibles pour démarrer le direct.');
                this.message = 'Aperçu prêt. Vérifiez le cadrage et le son avant de démarrer.';
            } catch (error) {
                const messages = {
                    NotAllowedError: 'Autorisez la caméra et le microphone dans le navigateur, puis réessayez.',
                    PermissionDeniedError: 'Autorisez la caméra et le microphone dans le navigateur, puis réessayez.',
                    NotFoundError: 'Aucune caméra ou aucun microphone compatible n’a été détecté.',
                    NotReadableError: 'La caméra ou le microphone est déjà utilisé par une autre application.',
                    OverconstrainedError: 'La caméra de cet appareil ne prend pas en charge les paramètres demandés.',
                };
                this.message = messages[error.name] || error.message || 'Accès caméra ou microphone impossible.';
            }
        },
        async start() {
            if (this.busy || this.live) return;
            this.busy = true; this.message = '';
            try {
                if (!this.tracks.length) await this.preview();
                if (this.tracks.length < 2 || !this.tracks.some(track => track.kind === 'audio') || !this.tracks.some(track => track.kind === 'video')) throw new Error(this.message || 'L’aperçu caméra et microphone est requis.');
                const credentials = await post(this.tokenUrl);
                const { Room } = await import('livekit-client');
                this.room = new Room({ adaptiveStream: true, dynacast: true });
                this.room.on('disconnected', () => { this.live = false; if (this.status === 'live') this.message = 'Connexion LiveKit interrompue.'; });
                await this.room.connect(credentials.url, credentials.token);
                for (const track of this.tracks) await this.room.localParticipant.publishTrack(track);
                const audioPublished = [...this.room.localParticipant.trackPublications.values()].some(publication => publication.kind === 'audio');
                const videoPublished = [...this.room.localParticipant.trackPublications.values()].some(publication => publication.kind === 'video');
                if (!audioPublished || !videoPublished) throw new Error('LiveKit n’a pas confirmé la publication des pistes audio et vidéo.');
                await post(this.startedUrl, { audio_published: true, video_published: true });
                this.live = true; this.status = 'live'; this.message = 'Direct en cours. Votre caméra et votre microphone sont diffusés.';
            } catch (error) {
                this.message = error.message || 'Impossible de démarrer le direct.';
                await this.room?.disconnect(); this.room = null;
            } finally { this.busy = false; }
        },
        async toggleCamera() {
            const track = this.tracks.find(item => item.kind === 'video'); if (!track) return;
            this.cameraEnabled = !this.cameraEnabled; await track.setEnabled(this.cameraEnabled);
        },
        async toggleMicrophone() {
            const track = this.tracks.find(item => item.kind === 'audio'); if (!track) return;
            this.microphoneEnabled = !this.microphoneEnabled; await track.setEnabled(this.microphoneEnabled);
        },
        async stop() {
            if (this.busy || !this.live) return;
            this.busy = true;
            try {
                await post(this.stopUrl);
                await this.room?.disconnect(); this.room = null; this.live = false; this.status = 'ended';
                this.tracks.forEach(track => track.stop()); this.tracks = [];
                this.message = 'Le direct est terminé.';
            } catch (error) { this.message = error.message || 'Impossible de terminer le direct.'; }
            finally { this.busy = false; }
        },
        destroy() { this.room?.disconnect(); this.tracks.forEach(track => track.stop()); },
    };
}
