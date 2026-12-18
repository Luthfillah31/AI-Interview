<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Voice Interview — {{ $interview->jobRole->title }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-950 text-slate-100 antialiased min-h-screen flex flex-col">
    @php
        $initialMessages = $interview->messages->map(fn ($m) => [
            'id' => $m->id,
            'sender' => $m->sender,
            'content' => $m->content,
            'stage' => $m->stage,
            'latency_ms' => $m->latency_ms,
        ])->values();
    @endphp

    <div class="flex-1 max-w-4xl w-full mx-auto px-4 py-6 flex flex-col gap-5"
         x-data="interviewRoom({
             uuid: @js($interview->uuid),
             status: @js($interview->status),
             stage: @js($interview->current_stage),
             questionCount: @js($interview->question_count),
             maxQuestions: @js($interview->jobRole->max_questions),
             mockMode: @js($mockMode),
             sttProvider: @js($sttProvider),
             ttsProvider: @js($ttsProvider),
             initialMessages: @js($initialMessages),
             avatar: @js([
                 'enabled' => (bool) config('interview.avatar.enabled', true),
                 'modelUrl' => config('interview.avatar.model_url') ?: asset('avatars/brunette.glb'),
                 'workletUrl' => asset('vendor/headaudio/headworklet.min.js'),
                 'modelBinUrl' => asset('vendor/headaudio/model-en-mixed.bin'),
                 'demoAudioUrl' => asset('audio/avatar-demo.wav'),
             ]),
         })">

        <!-- Header -->
        <header class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-800 pb-4">
            <div>
                <div class="text-xs uppercase tracking-wider text-slate-400">Technical Voice Screen</div>
                <h1 class="text-lg font-semibold text-white">{{ $interview->jobRole->title }}</h1>
                <div class="text-xs text-slate-400 mt-0.5">Candidate: {{ $interview->candidate_name }}</div>
            </div>

            <div class="flex items-center gap-3">
                <span class="px-2 py-0.5 rounded text-xs border"
                      :class="isOnline ? 'bg-slate-900 border-slate-700 text-slate-300' : 'bg-red-950 border-red-800 text-red-200'"
                      x-text="isOnline ? 'Online' : 'Offline — Reconnecting'">
                </span>

                <div class="text-right">
                    <div class="text-xs text-slate-400">Stage</div>
                    <div class="text-sm font-medium text-slate-200" x-text="stageLabel()"></div>
                </div>

                <span class="px-2.5 py-1 rounded text-xs font-semibold border"
                      :class="{
                          'bg-slate-800 border-slate-700 text-slate-300': state === 'IDLE',
                          'bg-emerald-950 border-emerald-700 text-emerald-300': state === 'LISTENING',
                          'bg-amber-950 border-amber-700 text-amber-300': state === 'THINKING',
                          'bg-blue-950 border-blue-700 text-blue-300': state === 'SPEAKING',
                          'bg-purple-950 border-purple-700 text-purple-300': state === 'EVALUATING' || state === 'COMPLETED',
                      }"
                      x-text="state">
                </span>
            </div>
        </header>

        <template x-if="errorMessage">
            <div class="rounded-md bg-red-950/70 border border-red-800 px-4 py-3 text-sm text-red-200 flex items-center justify-between gap-3">
                <span x-text="errorMessage"></span>
                <button type="button" x-show="pendingRetryTurn && isOnline" @click="retryPendingTurnIfNeeded()"
                        class="px-3 py-1 rounded bg-red-800 text-white text-xs font-medium hover:bg-red-700">
                    Retry Now
                </button>
            </div>
        </template>

        <!-- Pre-Call Check -->
        <template x-if="state === 'IDLE'">
            <div class="bg-slate-900 border border-slate-800 rounded-lg p-6 space-y-5">
                <div>
                    <h2 class="text-base font-semibold text-white">
                        <span x-text="status === 'in_progress' ? 'Session Recovery — Resume Interview' : 'Pre-Call Microphone & Turn-Taking Check'"></span>
                    </h2>
                    <p class="text-sm text-slate-400 mt-1">
                        {{ $interview->jobRole->max_questions }} core technical questions (~{{ $interview->jobRole->max_questions * 2 }} minutes).
                        Accents and speech-to-text spelling errors are never penalized; you are evaluated strictly on technical substance.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-4">
                    <button type="button" @click="testMicrophone()"
                            class="px-4 py-2 rounded-md border border-slate-700 bg-slate-800 text-sm font-medium text-slate-200 hover:bg-slate-700">
                        Test Microphone
                    </button>

                    <div class="flex-1 min-w-48">
                        <div class="flex justify-between text-xs text-slate-400 mb-1">
                            <span>Input Level</span>
                            <span x-text="micPermission === 'granted' ? 'Mic Ready' : (micPermission === 'denied' ? 'Blocked' : 'Not tested')"></span>
                        </div>
                        <div class="h-2 bg-slate-800 rounded-full overflow-hidden">
                            <div class="h-full bg-emerald-500 transition-all duration-75" :style="`width: ${micLevel}%`"></div>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-800">
                    <div class="flex items-center gap-3 text-xs text-slate-300">
                        <span>Turn Mode:</span>
                        <button type="button" @click="vadMode = 'auto'"
                                class="px-2.5 py-1 rounded border"
                                :class="vadMode === 'auto' ? 'bg-slate-200 text-slate-950 border-slate-200 font-semibold' : 'border-slate-700 text-slate-400'">
                            Auto-VAD
                        </button>
                        <button type="button" @click="vadMode = 'ptt'"
                                class="px-2.5 py-1 rounded border"
                                :class="vadMode === 'ptt' ? 'bg-slate-200 text-slate-950 border-slate-200 font-semibold' : 'border-slate-700 text-slate-400'">
                            Push-to-Talk
                        </button>
                    </div>

                    <button type="button" @click="startOrResumeInterview()"
                            class="px-5 py-2.5 rounded-md bg-white text-slate-950 text-sm font-semibold hover:bg-slate-200"
                            x-text="status === 'in_progress' ? 'Resume Interview' : 'Start Interview'">
                    </button>
                </div>

                <div class="text-xs text-slate-500"
                     x-text="mockMode ? 'Mock Mode active (browser transcript fallback enabled).' : `Live OpenRouter LLM · STT: ${sttProvider} · TTS: ${ttsProvider}`">
                </div>
            </div>
        </template>

        <!-- Live Interview Stage: AI Avatar + Live Transcript -->
        <div class="grid grid-cols-1 gap-5 flex-1 min-h-80"
             :class="avatarEnabled ? 'lg:grid-cols-[260px_minmax(0,1fr)]' : ''">

            <!-- 3D AI Interviewer Avatar -->
            <aside x-show="avatarEnabled"
                   class="bg-slate-900 border border-slate-800 rounded-lg overflow-hidden flex flex-col lg:self-start">
                <div x-ref="avatarStage" class="avatar-stage relative w-full h-64 sm:h-80 lg:h-[330px] bg-slate-950">
                    <div x-show="avatarStatus === 'loading'"
                         class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-3 bg-slate-950/90 px-4 text-center">
                        <span class="h-6 w-6 rounded-full border-2 border-slate-700 border-t-slate-200 animate-spin"></span>
                        <span class="text-xs text-slate-400"
                              x-text="avatarProgress > 0 ? `Loading 3D avatar… ${avatarProgress}%` : 'Loading 3D avatar…'"></span>
                    </div>
                    <div x-show="avatarStatus === 'error'"
                         class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-1.5 bg-slate-950 px-4 text-center">
                        <span class="text-xs font-medium text-slate-300">3D avatar preview unavailable</span>
                        <span class="text-[11px] text-slate-500">The voice interview still works normally.</span>
                    </div>
                </div>
                <div class="flex items-center justify-between gap-2 border-t border-slate-800 px-3 py-2.5">
                    <div class="min-w-0">
                        <div class="text-xs font-semibold text-slate-200">AI Interviewer</div>
                        <div class="mt-0.5 flex items-center gap-1.5 text-[11px] text-slate-400">
                            <span class="h-1.5 w-1.5 shrink-0 rounded-full" :class="avatarStatusText().dot"></span>
                            <span class="truncate" x-text="avatarStatusText().label"></span>
                        </div>
                    </div>
                    <button type="button"
                            x-show="state === 'IDLE'"
                            @click="previewAvatarVoice()"
                            :disabled="avatarStatus !== 'ready' || avatarPreviewPlaying"
                            class="shrink-0 rounded-md border border-slate-700 bg-slate-800 px-2.5 py-1.5 text-[11px] font-medium text-slate-200 hover:bg-slate-700 disabled:cursor-not-allowed disabled:opacity-40"
                            x-text="avatarPreviewPlaying ? 'Playing…' : 'Test Voice'">
                    </button>
                </div>
            </aside>

            <!-- Live Transcript Panel -->
            <div class="bg-slate-900 border border-slate-800 rounded-lg p-4 flex flex-col min-h-80 max-h-[55vh] min-w-0">
                <div class="flex items-center justify-between border-b border-slate-800 pb-2.5 mb-3">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">Live Transcript</span>
                    <div class="flex items-center gap-3" x-show="state === 'LISTENING'">
                        <span x-show="silenceSecondsLeft > 0" class="text-xs text-amber-300" x-text="`Sending in ${silenceSecondsLeft}s...`"></span>
                        <div class="flex items-center gap-1.5">
                            <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>
                            <span class="text-xs text-emerald-300" x-text="vadMode === 'auto' ? 'Listening (Auto)' : 'Listening (Manual Send)'"></span>
                        </div>
                    </div>
                </div>

                <div x-ref="transcriptList" class="flex-1 overflow-y-auto space-y-3 pr-1">
                    <template x-if="messages.length === 0">
                        <p class="text-sm text-slate-500 italic">Waiting for interview to begin...</p>
                    </template>

                    <template x-for="msg in messages" :key="msg.id">
                        <div class="rounded-md p-3 border"
                             :class="msg.sender === 'ai' ? 'bg-slate-950 border-slate-800' : 'bg-slate-800/70 border-slate-700 ml-8'">
                            <div class="flex items-center justify-between text-xs text-slate-400 mb-1">
                                <span class="font-semibold uppercase" x-text="msg.sender === 'ai' ? 'Interviewer' : 'You'"></span>
                                <span x-show="msg.latency_ms !== null" x-text="`${msg.latency_ms}ms`"></span>
                            </div>
                            <p class="text-sm text-slate-100 leading-relaxed" x-text="msg.content"></p>
                        </div>
                    </template>

                    <template x-if="interimTranscript || finalBuffer">
                        <div class="rounded-md p-3 border border-emerald-800/60 bg-emerald-950/30 ml-8">
                            <div class="text-xs font-semibold uppercase text-emerald-400 mb-1">Speaking...</div>
                            <p class="text-sm text-emerald-100" x-text="`${finalBuffer} ${interimTranscript}`.trim()"></p>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <!-- Controls & Fallback Input -->
        <template x-if="state !== 'IDLE' && state !== 'EVALUATING' && state !== 'COMPLETED'">
            <div class="bg-slate-900 border border-slate-800 rounded-lg p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button"
                                x-show="state === 'SPEAKING'"
                                @click="interruptAi()"
                                class="px-3.5 py-2 rounded-md bg-amber-500 text-slate-950 text-xs font-semibold hover:bg-amber-400">
                            Interrupt / Speak
                        </button>

                        <button type="button"
                                x-show="state === 'LISTENING' && (finalBuffer || interimTranscript)"
                                @click="flushTranscriptTurn()"
                                class="px-3.5 py-2 rounded-md bg-emerald-500 text-slate-950 text-xs font-semibold hover:bg-emerald-400">
                            Send Turn Now
                        </button>

                        <button type="button"
                                x-show="state === 'LISTENING' && vadMode === 'auto' && silenceSecondsLeft > 0"
                                @click="extendThinkingTime()"
                                class="px-3 py-2 rounded-md border border-slate-700 bg-slate-800 text-xs font-medium text-slate-200 hover:bg-slate-700">
                            Keep Thinking (+4s)
                        </button>

                        <button type="button"
                                @click="vadMode = vadMode === 'auto' ? 'ptt' : 'auto'; clearSilenceTimers()"
                                class="px-3 py-2 rounded-md border border-slate-700 bg-slate-800 text-xs font-medium text-slate-300 hover:bg-slate-700"
                                x-text="vadMode === 'auto' ? 'Switch to Push-to-Talk' : 'Switch to Auto-VAD'">
                        </button>

                        <button type="button"
                                @click="reconnectMicrophone()"
                                class="px-3 py-2 rounded-md border border-slate-700 bg-slate-800 text-xs font-medium text-slate-300 hover:bg-slate-700">
                            Reconnect Mic
                        </button>
                    </div>

                    <button type="button"
                            @click="endInterview()"
                            class="px-3.5 py-2 rounded-md border border-red-800 bg-red-950/60 text-xs font-medium text-red-200 hover:bg-red-900/60">
                        End Interview
                    </button>
                </div>

                <!-- Text / Fallback Input -->
                <form @submit.prevent="submitManualTranscript()" class="flex items-center gap-2">
                    <input type="text"
                           x-model="manualTranscript"
                           :disabled="state === 'THINKING'"
                           placeholder="Type a spoken response (or fallback when mic/STT is unavailable)..."
                           class="flex-1 rounded-md border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 placeholder-slate-500 focus:border-slate-500 focus:outline-none">
                    <button type="submit"
                            :disabled="state === 'THINKING' || !manualTranscript.trim()"
                            class="px-4 py-2 rounded-md bg-slate-200 text-slate-950 text-sm font-medium hover:bg-white disabled:opacity-40">
                        Send
                    </button>
                </form>
            </div>
        </template>

        <!-- Post-Interview Evaluating Banner -->
        <template x-if="state === 'EVALUATING' || state === 'COMPLETED'">
            <div class="bg-slate-900 border border-slate-800 rounded-lg p-6 text-center space-y-2">
                <h2 class="text-base font-semibold text-white">Interview Complete</h2>
                <p class="text-sm text-slate-400">
                    Your responses have been recorded and queued for rubric evaluation. You may now close this window.
                </p>
            </div>
        </template>

        <audio x-ref="aiAudio" class="hidden"></audio>
    </div>
</body>
</html>
