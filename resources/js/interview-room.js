export default function interviewRoom(config) {
    return {
        uuid: config.uuid,
        status: config.status || 'pending',
        stage: config.stage || 'intro',
        questionCount: Number(config.questionCount || 0),
        maxQuestions: Number(config.maxQuestions || 5),
        mockMode: Boolean(config.mockMode),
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
        audioEl: null,

        // Transcript & Turn state
        interimTranscript: '',
        finalBuffer: '',
        manualTranscript: '',
        silenceTimer: null,
        bargeInFrames: 0,
        errorMessage: '',
        isSubmittingTurn: false,

        init() {
            this.audioEl = this.$refs.aiAudio;

            if (this.status === 'evaluating') {
                this.state = 'EVALUATING';
            } else if (this.status === 'completed') {
                this.state = 'COMPLETED';
            }

            this.subscribeToReverb();
            this.scrollTranscript();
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

        async startInterview() {
            this.errorMessage = '';
            this.micTesting = false;
            this.state = 'THINKING';

            try {
                if (!this.mockMode) {
                    await this.ensureMicStream();
                    this.micPermission = 'granted';
                    this.startLevelMonitor();
                } else if (this.mediaStream) {
                    this.startLevelMonitor();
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

                if (!this.mockMode && tokenData.token) {
                    this.connectDeepgram(tokenData.token);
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

                    if (data.speech_final) {
                        this.flushTranscriptTurn();
                    } else {
                        this.resetSilenceTimer();
                    }
                } else {
                    this.interimTranscript = transcript;
                    this.resetSilenceTimer();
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

        resetSilenceTimer() {
            if (this.silenceTimer) {
                clearTimeout(this.silenceTimer);
            }
            this.silenceTimer = setTimeout(() => {
                if (this.state === 'LISTENING' && this.finalBuffer.trim() !== '') {
                    this.flushTranscriptTurn();
                }
            }, 1500);
        },

        async flushTranscriptTurn() {
            if (this.silenceTimer) {
                clearTimeout(this.silenceTimer);
                this.silenceTimer = null;
            }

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

        async submitTranscript(text) {
            this.errorMessage = '';
            this.isSubmittingTurn = true;
            this.state = 'THINKING';

            this.messages.push({
                id: `local-${Date.now()}`,
                sender: 'candidate',
                content: text,
                stage: this.stage,
                latency_ms: null,
            });
            this.scrollTranscript();

            try {
                const res = await fetch(`/api/interview/${this.uuid}/turn`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ transcript: text }),
                });

                if (!res.ok) {
                    const errData = await res.json().catch(() => ({}));
                    throw new Error(errData.message || 'Failed to submit turn.');
                }

                const payload = await res.json();
                this.handleAiTurnPayload(payload);
            } catch (err) {
                this.state = 'LISTENING';
                this.errorMessage = err?.message || 'Error processing response.';
            } finally {
                this.isSubmittingTurn = false;
            }
        },

        handleAiTurnPayload(payload) {
            if (!payload || !payload.message_id) {
                return;
            }

            if (this.seenAiMessageIds.has(payload.message_id)) {
                return;
            }
            this.seenAiMessageIds.add(payload.message_id);

            this.stage = payload.stage || this.stage;
            this.questionCount = Number(payload.question_count ?? this.questionCount);
            this.maxQuestions = Number(payload.max_questions ?? this.maxQuestions);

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
            } else if (payload.should_end_interview) {
                this.state = 'EVALUATING';
                this.teardownAudioCapture();
            } else {
                this.state = 'LISTENING';
            }
        },

        playAiAudio(url, endsAfterPlayback) {
            this.state = 'SPEAKING';
            this.audioEl.src = url;

            this.audioEl.onended = () => {
                if (endsAfterPlayback || this.status === 'evaluating') {
                    this.state = 'EVALUATING';
                    this.teardownAudioCapture();
                } else {
                    this.state = 'LISTENING';
                }
            };

            this.audioEl.onerror = () => {
                this.state = endsAfterPlayback ? 'EVALUATING' : 'LISTENING';
            };

            this.audioEl.play().catch(() => {
                // Browser autoplay policy fallback: move to LISTENING so candidate can continue
                this.state = endsAfterPlayback ? 'EVALUATING' : 'LISTENING';
            });
        },

        interruptAi() {
            if (this.audioEl) {
                this.audioEl.pause();
                this.audioEl.currentTime = 0;
            }
            if (this.status === 'in_progress') {
                this.state = 'LISTENING';
            }
        },

        async endInterview() {
            this.errorMessage = '';
            try {
                if (this.audioEl) {
                    this.audioEl.pause();
                    this.audioEl.currentTime = 0;
                }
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
                this.teardownAudioCapture();
            } catch (err) {
                this.errorMessage = err?.message || 'Unable to end interview.';
            }
        },

        teardownAudioCapture() {
            if (this.silenceTimer) {
                clearTimeout(this.silenceTimer);
                this.silenceTimer = null;
            }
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
