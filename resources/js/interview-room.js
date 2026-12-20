import createInterviewAvatar from './avatar/interview-avatar';

export default function interviewRoom(config) {
    return {
        uuid: config.uuid,
        status: config.status || 'pending',
        stage: config.stage || 'intro',
        questionCount: Number(config.questionCount || 0),
        maxQuestions: Number(config.maxQuestions || 5),
        mockMode: Boolean(config.mockMode),
        sttProvider: config.sttProvider || 'browser',
        ttsProvider: config.ttsProvider || 'browser',
        state: 'IDLE', // IDLE | LISTENING | THINKING | SPEAKING | EVALUATING | COMPLETED

        messages: Array.isArray(config.initialMessages) ? config.initialMessages : [],
        seenAiMessageIds: new Set(
            (Array.isArray(config.initialMessages) ? config.initialMessages : [])
                .filter((m) => m.sender === 'ai' && m.id)
                .map((m) => m.id)
        ),

        // Mic & Audio
        micPermission: 'unknown', // unknown | granted | denied
        micTesting: false,
        micLevel: 0,
        mediaStream: null,
        audioContext: null,
        analyser: null,
        meterRaf: null,
        mediaRecorder: null,
        deepgramSocket: null,
        speechRecognition: null,
        speechRecognitionPaused: false,
        audioEl: null,
        lastAiSpokenText: '',
        aiEchoGuardUntil: 0,

        // AI Avatar (TalkingHead + HeadAudio audio-driven lip-sync)
        avatarEnabled: config.avatar?.enabled !== false,
        avatarModelUrl: config.avatar?.modelUrl || '/avatars/brunette.glb',
        avatarWorkletUrl: config.avatar?.workletUrl || '/vendor/headaudio/headworklet.min.js',
        avatarModelBinUrl: config.avatar?.modelBinUrl || '/vendor/headaudio/model-en-mixed.bin',
        avatarDemoAudioUrl: config.avatar?.demoAudioUrl || '/audio/avatar-demo.wav',
        avatar: null,
        avatarStatus: config.avatar?.enabled === false ? 'disabled' : 'loading', // loading | ready | error | disabled
        avatarProgress: 0,
        avatarLipSync: false,
        avatarPreviewPlaying: false,
        avatarPreviewReset: null,

        // Adaptive VAD & Turn-taking
        vadMode: 'auto', // auto | ptt
        interimTranscript: '',
        finalBuffer: '',
        manualTranscript: '',
        silenceTimer: null,
        silenceCountdownInterval: null,
        silenceSecondsLeft: 0,
        bargeInFrames: 0,

        // Barge-in epoch & Stale turn guard
        activeTurnEpoch: 0,
        activeAbortController: null,
        interruptedPrevious: false,

        // Connection & Recovery
        isOnline: typeof navigator !== 'undefined' ? navigator.onLine : true,
        pendingRetryTurn: null,
        errorMessage: '',
        isSubmittingTurn: false,

        init() {
            this.audioEl = this.$refs.aiAudio;

            if (this.status === 'evaluating') {
                this.state = 'EVALUATING';
            } else if (this.status === 'completed') {
                this.state = 'COMPLETED';
            }

            window.addEventListener('online', () => {
                this.isOnline = true;
                this.retryPendingTurnIfNeeded();
            });

            window.addEventListener('offline', () => {
                this.isOnline = false;
            });

            const savedPending = this.loadPendingTurn();
            if (savedPending) {
                this.pendingRetryTurn = savedPending;
            }

            this.subscribeToReverb();
            this.initAvatar();
            this.scrollTranscript();
        },

        initAvatar() {
            if (!this.avatarEnabled || !this.$refs.avatarStage || !this.audioEl) {
                this.avatarStatus = 'disabled';
                return;
            }

            this.avatarStatus = 'loading';
            this.avatar = createInterviewAvatar({
                container: this.$refs.avatarStage,
                audioEl: this.audioEl,
                modelUrl: this.avatarModelUrl,
                workletUrl: this.avatarWorkletUrl,
                modelBinUrl: this.avatarModelBinUrl,
                onStatus: (status) => {
                    if (status.status === 'loading') {
                        this.avatarStatus = 'loading';
                        this.avatarProgress = Number(status.progress || 0);
                    } else if (status.status === 'ready') {
                        this.avatarStatus = 'ready';
                        this.avatarProgress = 100;
                        this.avatarLipSync = Boolean(status.lipSync);
                    } else if (status.status === 'error') {
                        this.avatarStatus = 'error';
                        this.avatarLipSync = false;
                    }
                },
            });
        },

        resumeAvatarAudio() {
            this.avatar?.resumeAudio();
        },

        previewAvatarVoice() {
            if (this.state !== 'IDLE' || this.avatarPreviewPlaying || this.avatarStatus !== 'ready' || !this.audioEl) {
                return;
            }

            this.errorMessage = '';
            this.resumeAvatarAudio();
            this.audioEl.pause();
            this.audioEl.onended = null;
            this.audioEl.onerror = null;
            this.audioEl.src = this.avatarDemoAudioUrl;
            this.avatarPreviewPlaying = true;

            const reset = () => {
                this.avatarPreviewPlaying = false;
                if (this.audioEl) {
                    this.audioEl.removeEventListener('ended', reset);
                    this.audioEl.removeEventListener('pause', reset);
                    this.audioEl.removeEventListener('error', reset);
                }
                if (this.avatarPreviewReset === reset) {
                    this.avatarPreviewReset = null;
                }
            };
            this.avatarPreviewReset = reset;
            this.audioEl.addEventListener('ended', reset);
            this.audioEl.addEventListener('pause', reset);
            this.audioEl.addEventListener('error', reset);

            this.audioEl.play().catch(() => {
                reset();
                this.errorMessage = 'Unable to play the avatar voice sample.';
            });
        },

        stopAvatarPreview() {
            if (!this.avatarPreviewPlaying) {
                return;
            }

            if (this.avatarPreviewReset) {
                const reset = this.avatarPreviewReset;
                this.audioEl?.removeEventListener('ended', reset);
                this.audioEl?.removeEventListener('pause', reset);
                this.audioEl?.removeEventListener('error', reset);
                this.avatarPreviewReset = null;
            }
            this.avatarPreviewPlaying = false;
            if (this.audioEl) {
                this.audioEl.pause();
                this.audioEl.currentTime = 0;
            }
        },

        avatarStatusText() {
            if (this.avatarStatus === 'error') {
                return { label: '3D avatar unavailable', dot: 'bg-red-400' };
            }
            if (this.avatarStatus === 'disabled') {
                return { label: 'Audio only', dot: 'bg-slate-500' };
            }
            if (this.avatarStatus !== 'ready') {
                return {
                    label: this.avatarProgress > 0 ? `Loading ${this.avatarProgress}%` : 'Loading avatar…',
                    dot: 'bg-amber-400 animate-pulse',
                };
            }
            if (this.avatarPreviewPlaying) {
                return { label: 'Playing voice sample', dot: 'bg-blue-400 animate-pulse' };
            }
            if (this.state === 'SPEAKING') {
                return {
                    label: this.avatarLipSync ? 'Speaking' : 'Speaking (audio only)',
                    dot: this.avatarLipSync ? 'bg-blue-400 animate-pulse' : 'bg-blue-400',
                };
            }
            if (this.state === 'LISTENING') {
                return { label: 'Listening', dot: 'bg-emerald-400' };
            }
            if (this.state === 'THINKING') {
                return { label: 'Thinking…', dot: 'bg-amber-400 animate-pulse' };
            }
            if (this.state === 'EVALUATING' || this.state === 'COMPLETED') {
                return { label: 'Interview complete', dot: 'bg-purple-400' };
            }
            return { label: 'Ready', dot: 'bg-slate-400' };
        },

        destroy() {
            this.stopAvatarPreview();
            this.avatar?.dispose?.();
            this.avatar = null;
        },

        storageKey() {
            return `voice_interview_pending_${this.uuid}`;
        },

        savePendingTurn(turn) {
            try {
                localStorage.setItem(this.storageKey(), JSON.stringify(turn));
            } catch {
                // Ignore storage quota errors
            }
        },

        loadPendingTurn() {
            try {
                const raw = localStorage.getItem(this.storageKey());
                return raw ? JSON.parse(raw) : null;
            } catch {
                return null;
            }
        },

        clearPendingTurn() {
            this.pendingRetryTurn = null;
            try {
                localStorage.removeItem(this.storageKey());
            } catch {
                // Ignore storage errors
            }
        },

        generateClientTurnId() {
            if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
                return crypto.randomUUID();
            }
            return `turn-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
        },

        subscribeToReverb() {
            if (!window.Echo) {
                return;
            }

            window.Echo.channel(`interview.${this.uuid}`)
                .listen('.ai.turn.ready', (event) => {
                    this.handleAiTurnPayload({
                        message_id: event.messageId,
                        spoken_reply: event.text,
                        stage: event.stage,
                        question_count: event.questionCount,
                        max_questions: event.maxQuestions,
                        audio_url: event.audioUrl,
                        should_end_interview: event.shouldEndInterview,
                        latency_ms: event.latencyMs,
                        client_turn_id: event.clientTurnId ?? null,
                    });
                })
                .listen('.interview.completed', (event) => {
                    this.status = event.status || 'evaluating';
                    this.state = 'EVALUATING';
                    this.teardownAudioCapture();
                });
        },

        async testMicrophone() {
            this.errorMessage = '';
            this.resumeAvatarAudio();
            try {
                await this.ensureMicStream();
                this.micPermission = 'granted';
                this.micTesting = true;
                this.startLevelMonitor();
            } catch (err) {
                this.micPermission = 'denied';
                this.errorMessage = err?.message || 'Microphone access denied. Check browser permissions.';
            }
        },

        async reconnectMicrophone() {
            this.errorMessage = '';
            if (this.mediaStream) {
                this.mediaStream.getTracks().forEach((t) => t.stop());
                this.mediaStream = null;
            }
            await this.testMicrophone();
            if (!this.mockMode && this.sttProvider === 'browser') {
                this.startBrowserSpeechRecognition();
            }
        },

        async ensureMicStream() {
            if (this.mediaStream) {
                return this.mediaStream;
            }

            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                throw new Error('Browser does not support microphone capture.');
            }

            this.mediaStream = await navigator.mediaDevices.getUserMedia({
                audio: {
                    echoCancellation: true,
                    noiseSuppression: true,
                    autoGainControl: true,
                },
            });

            return this.mediaStream;
        },

        startLevelMonitor() {
            if (!this.mediaStream) {
                return;
            }

            if (!this.audioContext) {
                const AudioCtx = window.AudioContext || window.webkitAudioContext;
                this.audioContext = new AudioCtx();
                const source = this.audioContext.createMediaStreamSource(this.mediaStream);
                this.analyser = this.audioContext.createAnalyser();
                this.analyser.fftSize = 256;
                source.connect(this.analyser);
            }

            if (this.meterRaf) {
                cancelAnimationFrame(this.meterRaf);
            }

            const data = new Uint8Array(this.analyser.frequencyBinCount);
            const tick = () => {
                if (!this.analyser) {
                    return;
                }
                this.analyser.getByteFrequencyData(data);
                let sum = 0;
                for (let i = 0; i < data.length; i++) {
                    sum += data[i];
                }
                const avg = sum / data.length;
                this.micLevel = Math.min(100, Math.round((avg / 128) * 100));

                // Sustained voice activity during AI playback triggers barge-in
                if (this.state === 'SPEAKING' && this.micLevel > 28) {
                    this.bargeInFrames += 1;
                    if (this.bargeInFrames >= 12) {
                        this.bargeInFrames = 0;
                        this.interruptAi();
                    }
                } else {
                    this.bargeInFrames = 0;
                }

                this.meterRaf = requestAnimationFrame(tick);
            };

            this.meterRaf = requestAnimationFrame(tick);
        },

        async startOrResumeInterview() {
            this.errorMessage = '';
            this.micTesting = false;
            this.stopAvatarPreview();
            this.resumeAvatarAudio();
            this.state = 'THINKING';

            try {
                if (!this.mockMode && this.sttProvider === 'deepgram') {
                    await this.ensureMicStream();
                    this.micPermission = 'granted';
                    this.startLevelMonitor();
                } else if (this.mediaStream) {
                    this.startLevelMonitor();
                }

                // Hydrate latest server state on resume
                if (this.status === 'in_progress') {
                    const statusRes = await fetch(`/api/interview/${this.uuid}/status`, {
                        headers: { 'Accept': 'application/json' },
                    });
                    if (statusRes.ok) {
                        const statusData = await statusRes.json();
                        this.stage = statusData.current_stage || this.stage;
                        this.questionCount = Number(statusData.question_count ?? this.questionCount);
                        this.maxQuestions = Number(statusData.max_questions ?? this.maxQuestions);
                        if (Array.isArray(statusData.messages)) {
                            this.messages = statusData.messages;
                            this.seenAiMessageIds = new Set(
                                this.messages.filter((m) => m.sender === 'ai' && m.id).map((m) => m.id)
                            );
                        }
                    }
                }

                const tokenRes = await fetch(`/api/interview/${this.uuid}/speech-token`, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                });

                if (!tokenRes.ok) {
                    const errData = await tokenRes.json().catch(() => ({}));
                    throw new Error(errData.message || 'Failed to acquire speech token.');
                }

                const tokenData = await tokenRes.json();
                this.mockMode = Boolean(tokenData.mock);
                this.sttProvider = tokenData.provider || this.sttProvider;

                if (!this.mockMode && this.sttProvider === 'deepgram' && tokenData.token) {
                    this.connectDeepgram(tokenData.token);
                } else if (!this.mockMode && this.sttProvider === 'browser') {
                    this.startBrowserSpeechRecognition();
                }

                if (this.status === 'in_progress') {
                    this.state = 'LISTENING';
                    await this.retryPendingTurnIfNeeded();
                    return;
                }

                const startRes = await fetch(`/api/interview/${this.uuid}/start`, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                });

                if (!startRes.ok) {
                    const errData = await startRes.json().catch(() => ({}));
                    throw new Error(errData.message || 'Failed to start interview.');
                }

                this.status = 'in_progress';
                const payload = await startRes.json();
                this.handleAiTurnPayload(payload);
            } catch (err) {
                this.state = 'IDLE';
                this.errorMessage = err?.message || 'Unable to start interview.';
            }
        },

        startBrowserSpeechRecognition() {
            const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
            if (!SpeechRecognition) {
                this.errorMessage = 'Browser SpeechRecognition is unavailable here. Use the text input below to respond.';
                return;
            }

            if (this.speechRecognition) {
                return;
            }

            const recognition = new SpeechRecognition();
            recognition.continuous = true;
            recognition.interimResults = true;
            recognition.lang = 'en-US';

            recognition.onresult = (event) => {
                if (this.state !== 'LISTENING') {
                    return;
                }

                let interim = '';
                for (let i = event.resultIndex; i < event.results.length; i++) {
                    const res = event.results[i];
                    const transcript = res[0]?.transcript || '';
                    if (this.isLikelyAiEcho(transcript)) {
                        continue;
                    }
                    if (res.isFinal) {
                        this.finalBuffer = `${this.finalBuffer} ${transcript}`.trim();
                    } else {
                        interim = `${interim} ${transcript}`.trim();
                    }
                }
                this.interimTranscript = interim;
                if (this.vadMode === 'auto') {
                    this.resetSilenceTimer();
                }
            };

            recognition.onerror = (event) => {
                if (event.error === 'not-allowed' || event.error === 'service-not-allowed') {
                    this.errorMessage = 'Microphone permission denied. You can still type responses below.';
                }
            };

            recognition.onend = () => {
                if (
                    this.speechRecognition &&
                    this.status === 'in_progress' &&
                    this.state === 'LISTENING' &&
                    !this.speechRecognitionPaused
                ) {
                    try {
                        recognition.start();
                    } catch {
                        // Ignore duplicate start calls while already active
                    }
                }
            };

            this.speechRecognitionPaused = false;
            this.speechRecognition = recognition;
            try {
                recognition.start();
            } catch {
                // Ignore if already started
            }
        },

        /**
         * Pause browser STT while the AI interviewer speaks so the mic cannot
         * transcribe the interviewer's own voice and send it back as a turn.
         */
        pauseBrowserSpeechRecognition() {
            if (!this.speechRecognition) {
                return;
            }

            this.speechRecognitionPaused = true;
            this.finalBuffer = '';
            this.interimTranscript = '';
            this.clearSilenceTimers();

            const recognition = this.speechRecognition;
            try {
                recognition.abort();
            } catch {
                // Ignore abort errors when recognition already stopped
            }
        },

        resumeBrowserSpeechRecognition(delayMs = 250) {
            if (!this.speechRecognition) {
                return;
            }

            this.speechRecognitionPaused = false;
            this.finalBuffer = '';
            this.interimTranscript = '';
            this.clearSilenceTimers();

            setTimeout(() => {
                if (
                    this.speechRecognition &&
                    !this.speechRecognitionPaused &&
                    this.status === 'in_progress' &&
                    this.state === 'LISTENING'
                ) {
                    try {
                        this.speechRecognition.start();
                    } catch {
                        // Ignore duplicate start calls while already active
                    }
                }
            }, delayMs);
        },

        normalizeSpokenText(text) {
            return (text || '')
                .toLowerCase()
                .replace(/[^a-z0-9\s]/g, ' ')
                .replace(/\s+/g, ' ')
                .trim();
        },

        /**
         * Detect transcripts that are just the start of the AI's last spoken
         * sentence, which happens when the interviewer's speaker audio leaks
         * back into the microphone and gets recognized as candidate speech.
         */
        isLikelyAiEcho(transcript) {
            if (Date.now() >= this.aiEchoGuardUntil) {
                return false;
            }

            const spoken = this.normalizeSpokenText(transcript);
            const aiText = this.normalizeSpokenText(this.lastAiSpokenText);

            if (!spoken || spoken.length < 3 || !aiText) {
                return false;
            }

            return aiText.startsWith(spoken);
        },

        armAiEchoGuard() {
            this.aiEchoGuardUntil = Date.now() + 3500;
        },

        finishAiPlayback(endsAfterPlayback) {
            if (endsAfterPlayback || this.status === 'evaluating') {
                this.state = 'EVALUATING';
                this.teardownAudioCapture();
                return;
            }

            this.state = 'LISTENING';
            this.armAiEchoGuard();
            this.resumeBrowserSpeechRecognition(300);
        },

        connectDeepgram(token) {
            if (this.deepgramSocket && this.deepgramSocket.readyState === WebSocket.OPEN) {
                return;
            }

            const url = 'wss://api.deepgram.com/v1/listen?model=nova-2&punctuate=true&interim_results=true&endpointing=1500&smart_format=true';
            this.deepgramSocket = new WebSocket(url, ['token', token]);

            this.deepgramSocket.onopen = () => {
                this.startMediaRecorder();
            };

            this.deepgramSocket.onmessage = (msg) => {
                if (this.state !== 'LISTENING') {
                    return;
                }

                let data;
                try {
                    data = JSON.parse(msg.data);
                } catch {
                    return;
                }

                const transcript = data?.channel?.alternatives?.[0]?.transcript || '';
                if (!transcript) {
                    return;
                }

                if (data.is_final) {
                    this.finalBuffer = `${this.finalBuffer} ${transcript}`.trim();
                    this.interimTranscript = '';

                    if (this.vadMode === 'auto') {
                        if (data.speech_final && this.computeSilenceWindowMs(this.finalBuffer) <= 1700) {
                            this.flushTranscriptTurn();
                        } else {
                            this.resetSilenceTimer();
                        }
                    }
                } else {
                    this.interimTranscript = transcript;
                    if (this.vadMode === 'auto') {
                        this.resetSilenceTimer();
                    }
                }
            };

            this.deepgramSocket.onerror = () => {
                this.errorMessage = 'Speech WebSocket error. You can still type a response below.';
            };

            this.deepgramSocket.onclose = () => {
                if (this.mediaRecorder && this.mediaRecorder.state !== 'inactive') {
                    this.mediaRecorder.stop();
                }
            };
        },

        startMediaRecorder() {
            if (!this.mediaStream) {
                return;
            }

            const mimeType = MediaRecorder.isTypeSupported('audio/webm;codecs=opus')
                ? 'audio/webm;codecs=opus'
                : 'audio/webm';

            this.mediaRecorder = new MediaRecorder(this.mediaStream, { mimeType });

            this.mediaRecorder.ondataavailable = (event) => {
                if (
                    event.data.size > 0 &&
                    this.state === 'LISTENING' &&
                    this.deepgramSocket &&
                    this.deepgramSocket.readyState === WebSocket.OPEN
                ) {
                    this.deepgramSocket.send(event.data);
                }
            };

            this.mediaRecorder.start(250);
        },

        computeSilenceWindowMs(text) {
            const cleaned = (text || '').trim().toLowerCase();
            if (!cleaned) {
                return 2000;
            }

            const words = cleaned.split(/\s+/);
            const lastWord = words[words.length - 1].replace(/[^a-z]/g, '');
            const continuationWords = ['and', 'so', 'because', 'but', 'or', 'um', 'uh', 'like', 'that', 'which', 'where', 'with', 'to'];

            if (words.length < 4 || continuationWords.includes(lastWord)) {
                return 3200;
            }

            return 1600;
        },

        clearSilenceTimers() {
            if (this.silenceTimer) {
                clearTimeout(this.silenceTimer);
                this.silenceTimer = null;
            }
            if (this.silenceCountdownInterval) {
                clearInterval(this.silenceCountdownInterval);
                this.silenceCountdownInterval = null;
            }
            this.silenceSecondsLeft = 0;
        },

        resetSilenceTimer(overrideMs = null) {
            this.clearSilenceTimers();

            if (this.vadMode !== 'auto') {
                return;
            }

            const combined = `${this.finalBuffer} ${this.interimTranscript}`.trim();
            if (!combined) {
                return;
            }

            const waitMs = overrideMs ?? this.computeSilenceWindowMs(combined);
            const deadline = Date.now() + waitMs;
            this.silenceSecondsLeft = Number((waitMs / 1000).toFixed(1));

            this.silenceCountdownInterval = setInterval(() => {
                const rem = Math.max(0, (deadline - Date.now()) / 1000);
                this.silenceSecondsLeft = Number(rem.toFixed(1));
                if (rem <= 0) {
                    clearInterval(this.silenceCountdownInterval);
                    this.silenceCountdownInterval = null;
                }
            }, 150);

            this.silenceTimer = setTimeout(() => {
                this.clearSilenceTimers();
                if (this.state === 'LISTENING' && (this.finalBuffer.trim() !== '' || this.interimTranscript.trim() !== '')) {
                    this.flushTranscriptTurn();
                }
            }, waitMs);
        },

        extendThinkingTime() {
            if (this.state === 'LISTENING') {
                this.resetSilenceTimer(4000);
            }
        },

        async flushTranscriptTurn() {
            this.clearSilenceTimers();

            const text = `${this.finalBuffer} ${this.interimTranscript}`.trim();
            this.finalBuffer = '';
            this.interimTranscript = '';

            if (!text || this.isSubmittingTurn) {
                return;
            }

            await this.submitTranscript(text);
        },

        async submitManualTranscript() {
            const text = this.manualTranscript.trim();
            if (!text || this.isSubmittingTurn) {
                return;
            }
            this.manualTranscript = '';
            await this.submitTranscript(text);
        },

        async submitTranscript(text, existingTurnId = null) {
            this.errorMessage = '';
            this.isSubmittingTurn = true;
            this.state = 'THINKING';

            const clientTurnId = existingTurnId || this.generateClientTurnId();
            const interrupted = this.interruptedPrevious;
            this.interruptedPrevious = false;

            const epoch = ++this.activeTurnEpoch;
            if (this.activeAbortController) {
                this.activeAbortController.abort();
            }
            this.activeAbortController = new AbortController();

            if (!existingTurnId) {
                this.messages.push({
                    id: `local-${clientTurnId}`,
                    sender: 'candidate',
                    content: text,
                    stage: this.stage,
                    latency_ms: null,
                });
                this.scrollTranscript();
            }

            const turnRecord = {
                transcript: text,
                client_turn_id: clientTurnId,
                interrupted_previous: interrupted,
            };
            this.pendingRetryTurn = turnRecord;
            this.savePendingTurn(turnRecord);

            try {
                const payload = await this.postTurnWithRetry(turnRecord, this.activeAbortController.signal);
                this.clearPendingTurn();

                if (epoch === this.activeTurnEpoch) {
                    this.handleAiTurnPayload(payload);
                }
            } catch (err) {
                if (err?.name === 'AbortError') {
                    this.clearPendingTurn();
                    return;
                }
                this.state = 'LISTENING';
                this.errorMessage = err?.message || 'Network drop while sending response. It is saved locally and will retry automatically.';
            } finally {
                this.isSubmittingTurn = false;
            }
        },

        async postTurnWithRetry(turnRecord, signal, maxAttempts = 3) {
            let lastError;
            for (let attempt = 1; attempt <= maxAttempts; attempt++) {
                try {
                    const res = await fetch(`/api/interview/${this.uuid}/turn`, {
                        method: 'POST',
                        signal,
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify(turnRecord),
                    });

                    if (!res.ok) {
                        const errData = await res.json().catch(() => ({}));
                        if (res.status >= 400 && res.status < 500) {
                            throw new Error(errData.message || 'Turn rejected by server.');
                        }
                        throw new Error(errData.message || `Server error (${res.status})`);
                    }

                    return await res.json();
                } catch (err) {
                    if (err?.name === 'AbortError') {
                        throw err;
                    }
                    lastError = err;
                    if (attempt < maxAttempts) {
                        await new Promise((r) => setTimeout(r, attempt * 800));
                    }
                }
            }

            throw lastError;
        },

        async retryPendingTurnIfNeeded() {
            if (!this.pendingRetryTurn || this.isSubmittingTurn || !this.isOnline || this.status !== 'in_progress') {
                return;
            }

            const pending = this.pendingRetryTurn;
            await this.submitTranscript(pending.transcript, pending.client_turn_id);
        },

        handleAiTurnPayload(payload) {
            if (!payload || !payload.message_id) {
                return;
            }

            if (this.seenAiMessageIds.has(payload.message_id)) {
                return;
            }
            this.seenAiMessageIds.add(payload.message_id);
            this.stopAvatarPreview();

            this.stage = payload.stage || this.stage;
            this.questionCount = Number(payload.question_count ?? this.questionCount);
            this.maxQuestions = Number(payload.max_questions ?? this.maxQuestions);
            this.lastAiSpokenText = payload.spoken_reply || this.lastAiSpokenText;

            this.messages.push({
                id: payload.message_id,
                sender: 'ai',
                content: payload.spoken_reply,
                stage: this.stage,
                latency_ms: payload.latency_ms ?? null,
            });
            this.scrollTranscript();

            if (payload.should_end_interview) {
                this.status = 'evaluating';
            }

            if (payload.audio_url && this.audioEl) {
                this.playAiAudio(payload.audio_url, Boolean(payload.should_end_interview));
            } else if (!payload.audio_url && 'speechSynthesis' in window) {
                this.speakWithBrowserTts(payload.spoken_reply, Boolean(payload.should_end_interview));
            } else if (payload.should_end_interview) {
                this.state = 'EVALUATING';
                this.teardownAudioCapture();
            } else {
                this.state = 'LISTENING';
            }
        },

        speakWithBrowserTts(text, endsAfterPlayback) {
            window.speechSynthesis.cancel();
            this.pauseBrowserSpeechRecognition();
            this.state = 'SPEAKING';

            const sentences = (text.match(/[^.!?]+[.!?]*/g) || [text])
                .map((s) => s.trim())
                .filter((s) => s.length > 0);

            if (sentences.length === 0) {
                this.finishAiPlayback(endsAfterPlayback);
                return;
            }

            const epochAtStart = this.activeTurnEpoch;

            sentences.forEach((sentence, idx) => {
                const utterance = new SpeechSynthesisUtterance(sentence);
                utterance.lang = 'en-US';
                utterance.rate = 1.03;

                if (idx === sentences.length - 1) {
                    utterance.onend = () => {
                        if (epochAtStart !== this.activeTurnEpoch) {
                            return;
                        }
                        this.finishAiPlayback(endsAfterPlayback);
                    };
                }

                utterance.onerror = () => {
                    if (epochAtStart === this.activeTurnEpoch) {
                        this.finishAiPlayback(endsAfterPlayback);
                    }
                };

                window.speechSynthesis.speak(utterance);
            });
        },

        playAiAudio(url, endsAfterPlayback) {
            this.stopAvatarPreview();
            this.pauseBrowserSpeechRecognition();
            this.state = 'SPEAKING';
            this.resumeAvatarAudio();
            this.audioEl.src = url;

            this.audioEl.onended = () => {
                this.finishAiPlayback(endsAfterPlayback);
            };

            this.audioEl.onerror = () => {
                this.finishAiPlayback(endsAfterPlayback);
            };

            this.audioEl.play().catch(() => {
                this.finishAiPlayback(endsAfterPlayback);
            });
        },

        interruptAi() {
            this.activeTurnEpoch += 1;
            this.interruptedPrevious = true;

            if (this.activeAbortController) {
                this.activeAbortController.abort();
                this.activeAbortController = null;
            }
            if (this.audioEl) {
                this.audioEl.pause();
                this.audioEl.currentTime = 0;
            }
            this.avatar?.resetMouth?.();
            if ('speechSynthesis' in window) {
                window.speechSynthesis.cancel();
            }
            if (this.status === 'in_progress') {
                this.finalBuffer = '';
                this.interimTranscript = '';
                this.clearSilenceTimers();
                this.state = 'LISTENING';
                this.resumeBrowserSpeechRecognition(100);
            }
        },

        async endInterview() {
            this.errorMessage = '';
            try {
                this.interruptAi();
                const res = await fetch(`/api/interview/${this.uuid}/end`, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                });

                if (!res.ok) {
                    const errData = await res.json().catch(() => ({}));
                    throw new Error(errData.message || 'Unable to end interview.');
                }

                this.status = 'evaluating';
                this.state = 'EVALUATING';
                this.clearPendingTurn();
                this.teardownAudioCapture();
            } catch (err) {
                this.errorMessage = err?.message || 'Unable to end interview.';
            }
        },

        teardownAudioCapture() {
            if ('speechSynthesis' in window) {
                window.speechSynthesis.cancel();
            }
            if (this.speechRecognition) {
                const rec = this.speechRecognition;
                this.speechRecognition = null;
                this.speechRecognitionPaused = false;
                try {
                    rec.stop();
                } catch {
                    // Ignore stop errors
                }
            }
            this.clearSilenceTimers();
            if (this.meterRaf) {
                cancelAnimationFrame(this.meterRaf);
                this.meterRaf = null;
            }
            if (this.mediaRecorder && this.mediaRecorder.state !== 'inactive') {
                this.mediaRecorder.stop();
            }
            if (this.deepgramSocket && this.deepgramSocket.readyState === WebSocket.OPEN) {
                this.deepgramSocket.close();
            }
            if (this.mediaStream) {
                this.mediaStream.getTracks().forEach((t) => t.stop());
                this.mediaStream = null;
            }
        },

        scrollTranscript() {
            this.$nextTick(() => {
                const container = this.$refs.transcriptList;
                if (container) {
                    container.scrollTop = container.scrollHeight;
                }
            });
        },

        stageLabel() {
            if (this.stage === 'intro') return 'Introduction';
            if (this.stage === 'core_questions') return `Core Questions (${this.questionCount}/${this.maxQuestions})`;
            if (this.stage === 'closing') return 'Closing';
            return this.stage;
        },
    };
}
