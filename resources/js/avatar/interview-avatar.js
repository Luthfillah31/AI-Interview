/**
 * 3D interviewer avatar powered by TalkingHead (MIT) with audio-driven
 * lip-sync from HeadAudio (MIT). Heavy 3D / audio-worklet libraries are
 * imported lazily so the interview room stays light on first paint.
 */
export default function createInterviewAvatar({
    container,
    audioEl = null,
    modelUrl = '/avatars/brunette.glb',
    workletUrl = '/vendor/headaudio/headworklet.min.js',
    modelBinUrl = '/vendor/headaudio/model-en-mixed.bin',
    onStatus = null,
} = {}) {
    let head = null;
    let headaudio = null;
    let audioCtx = null;
    let mediaSource = null;
    let lipSyncReady = false;
    let disposed = false;
    let pendingResume = false;
    let visibilityHandler = null;

    const audioStopEvents = ['pause', 'ended', 'emptied', 'error'];

    const emit = (payload) => {
        if (disposed || typeof onStatus !== 'function') {
            return;
        }
        try {
            onStatus(payload);
        } catch {
            // UI status callbacks must never break avatar setup
        }
    };

    const resumeAudio = () => {
        pendingResume = true;
        if (audioCtx && audioCtx.state !== 'running' && audioCtx.state !== 'closed') {
            audioCtx.resume().catch(() => {});
        }
    };

    // HeadAudio only ramps visemes down when it receives silence/ended events.
    // If playback is interrupted abruptly, release the active viseme manually.
    const resetMouth = () => {
        if (!headaudio) {
            return;
        }
        headaudio.visemeActive = -1;
        headaudio._visemeSince = 0;
    };

    const setupAudioGraph = async () => {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!audioEl || !AudioCtx || typeof window.AudioWorkletNode !== 'function') {
            return false;
        }

        let ctx = null;
        try {
            const { HeadAudio } = await import('@met4citizen/headaudio/dist/headaudio.min.mjs');

            ctx = new AudioCtx();
            await ctx.audioWorklet.addModule(workletUrl);

            const node = new HeadAudio(ctx, { visemeMinMs: 120 });
            await node.loadModel(modelBinUrl);

            node.onvalue = (key, value) => {
                const target = head?.mtAvatar?.[key];
                if (!target) {
                    return;
                }
                Object.assign(target, { newvalue: value, needsUpdate: true });
            };

            // Capture the existing <audio> element only after the worklet is ready.
            // Once captured, its sound is routed through the AudioContext graph.
            let source;
            try {
                source = ctx.createMediaElementSource(audioEl);
            } catch (error) {
                console.warn('[avatar] Unable to capture interview audio for lip-sync.', error);
                try {
                    ctx.close();
                } catch {
                    // Ignore close errors
                }
                return false;
            }

            audioCtx = ctx;
            mediaSource = source;
            source.connect(ctx.destination);

            try {
                source.connect(node);
                headaudio = node;
                lipSyncReady = true;
            } catch (error) {
                console.warn('[avatar] Unable to connect lip-sync engine.', error);
            }

            if (pendingResume || !audioEl.paused) {
                resumeAudio();
            }

            return lipSyncReady;
        } catch (error) {
            console.warn('[avatar] Lip-sync engine unavailable; continuing without lip-sync.', error);
            if (ctx) {
                try {
                    ctx.close();
                } catch {
                    // Ignore close errors
                }
            }
            return false;
        }
    };

    const teardownHead = () => {
        if (!head) {
            return;
        }
        const instance = head;
        head = null;
        try {
            instance.opt.update = null;
        } catch {
            // Ignore option reset errors
        }
        try {
            instance.dispose();
        } catch {
            // Ignore dispose errors
        }
    };

    const setupAvatar = async () => {
        if (!container) {
            throw new Error('Avatar container is missing.');
        }

        const { TalkingHead } = await import('@met4citizen/talkinghead');

        head = new TalkingHead(container, {
            lipsyncModules: [],
            cameraView: 'head',
            cameraRotateEnable: false,
            cameraPanEnable: false,
            cameraZoomEnable: false,
        });

        head.opt.update = (dt) => {
            headaudio?.update(dt);
        };

        await head.showAvatar(
            {
                url: modelUrl,
                body: 'F',
                avatarMood: 'neutral',
                lipsyncLang: 'en',
            },
            (event) => {
                if (event?.lengthComputable && event.total > 0) {
                    const progress = Math.min(99, Math.round((event.loaded / event.total) * 100));
                    emit({ status: 'loading', progress });
                }
            }
        );

        const canvas = container.querySelector('canvas');
        if (canvas) {
            canvas.setAttribute('aria-hidden', 'true');
        }
    };

    const init = async () => {
        emit({ status: 'loading', progress: 0 });

        if (!container) {
            emit({ status: 'error', message: 'Avatar container is missing.' });
            return;
        }

        lipSyncReady = await setupAudioGraph();
        if (disposed) {
            return;
        }

        try {
            await setupAvatar();

            if (disposed) {
                teardownHead();
                return;
            }

            visibilityHandler = () => {
                if (!head || disposed) {
                    return;
                }
                if (document.visibilityState === 'visible') {
                    head.start();
                } else {
                    head.stop();
                }
            };
            document.addEventListener('visibilitychange', visibilityHandler);

            emit({ status: 'ready', progress: 100, lipSync: lipSyncReady });
        } catch (error) {
            console.warn('[avatar] 3D avatar unavailable; continuing with audio only.', error);
            teardownHead();
            try {
                container.querySelectorAll('canvas').forEach((canvas) => canvas.remove());
            } catch {
                // Ignore cleanup errors
            }
            emit({ status: 'error', message: error?.message || 'Unable to load 3D avatar.' });
        }
    };

    const dispose = () => {
        if (disposed) {
            return;
        }
        disposed = true;

        if (visibilityHandler) {
            document.removeEventListener('visibilitychange', visibilityHandler);
            visibilityHandler = null;
        }

        if (audioEl) {
            audioStopEvents.forEach((eventName) => {
                audioEl.removeEventListener(eventName, resetMouth);
            });
        }

        teardownHead();

        if (mediaSource) {
            try {
                mediaSource.disconnect();
            } catch {
                // Ignore disconnect errors
            }
            mediaSource = null;
        }

        if (headaudio) {
            try {
                headaudio.disconnect();
            } catch {
                // Ignore disconnect errors
            }
            try {
                headaudio.stop();
            } catch {
                // Ignore stop errors
            }
            headaudio = null;
        }

        if (audioCtx) {
            const ctx = audioCtx;
            audioCtx = null;
            if (ctx.state !== 'closed') {
                ctx.close().catch(() => {});
            }
        }

        lipSyncReady = false;
    };

    if (audioEl) {
        audioStopEvents.forEach((eventName) => {
            audioEl.addEventListener(eventName, resetMouth);
        });
    }

    init().catch((error) => {
        console.warn('[avatar] Unexpected avatar initialization error.', error);
        emit({ status: 'error', message: error?.message || 'Unable to load 3D avatar.' });
    });

    return {
        resumeAudio,
        resetMouth,
        dispose,
        isLipSyncReady: () => lipSyncReady,
    };
}
