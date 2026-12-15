# System Design — AI Voice Interview Platform

Dokumen ini menjelaskan **desain sistem yang benar-benar berjalan saat ini** pada aplikasi AI Interview di repository ini (bukan roadmap). Semua nama kelas, endpoint, tabel, dan konfigurasi mengacu langsung ke kode yang ada.

- Status dokumen: *as-is / current implementation*
- Terakhir diselaraskan dengan kode: 15 Desember 2026
- Nama produk di UI: **VoiceScreen** (Technical Voice Screen)

---

## 1. Ringkasan Produk

Aplikasi adalah platform **wawancara teknis berbasis suara (voice interview)** yang dipandu AI:

1. Admin membuat **Job Role** beserta **rubrik kompetensi 4-level**.
2. Admin mengundang kandidat dengan membuat **Interview** (menghasilkan UUID + link ruang wawancara).
3. Kandidat membuka link, menguji mikrofon, lalu berbicara langsung dengan **AI interviewer**.
4. AI mengajukan pertanyaan, menindaklanjuti jawaban yang dangkal, lalu menutup wawancara.
5. Setelah selesai, **evaluasi asynchronous** dijalankan terhadap transkrip dengan bukti kutipan verbatim, lalu skor ditampilkan di **scorecard** admin.

---

## 2. Technology Stack

| Lapisan | Teknologi | Catatan |
|---|---|---|
| Bahasa / Framework | PHP 8.3, Laravel 13 | `composer.json` |
| Realtime | Laravel Reverb 1.x (WebSocket), Laravel Echo, Pusher JS | `config/reverb.php`, `resources/js/echo.js` |
| Queue | Database queue driver | `QUEUE_CONNECTION=database` |
| Database | SQLite (default), bisa MySQL/Postgres | `database/database.sqlite` |
| Frontend | Blade + Alpine.js 3 + Tailwind CSS 4 + Vite 8 | `resources/js`, `resources/views` |
| STT (Speech-to-Text) | Browser Web Speech API **atau** Deepgram `nova-2` | `SpeechTokenService`, `interview-room.js` |
| TTS (Text-to-Speech) | Browser `speechSynthesis` **atau** Cartesia `sonic-3` **atau** Deepgram Aura-2 | `TextToSpeechService` |
| LLM | OpenRouter (default) **atau** Google Gemini (direct) | `config/interview.php` |
| Testing | PHPUnit 12 | `tests/Feature/InterviewFlowTest.php` |

> Mode default `INTERVIEW_MOCK_MODE=true`: seluruh alur bisa dijalankan **tanpa API key eksternal**. LLM diganti generator mock, TTS diganti file WAV chime, STT memakai input teks/browser.

---

## 3. Arsitektur Tingkat Tinggi

```mermaid
graph TB
    subgraph Browser["Browser Kandidat"]
        UI["Blade + Alpine.js<br/>candidate/room.blade.php"]
        SR["Web Speech API /<br/>MediaRecorder"]
        SPK["speechSynthesis /<br/>audio element"]
        ECHO["Laravel Echo<br/>(Reverb WS)"]
    end

    subgraph App["Laravel Application"]
        WEB["Web Routes<br/>Admin & Candidate"]
        API["API Routes<br/>/api/interview/{uuid}/*"]
        ORCH["InterviewOrchestratorService"]
        EVAL["InterviewEvaluatorService"]
        TTS["TextToSpeechService"]
        TOK["SpeechTokenService"]
        JOB["EvaluateInterviewJob"]
        EVT["AiTurnReady /<br/>InterviewCompleted"]
    end

    subgraph Infra["Infrastruktur"]
        DB[("Database<br/>SQLite / MySQL")]
        QUEUE[("Queue<br/>database")]
        REVERB["Laravel Reverb<br/>WebSocket Server"]
        STORAGE[("Storage public<br/>tts/{uuid}/")]
    end

    subgraph External["Layanan Eksternal"]
        LLM["OpenRouter / Gemini"]
        DG["Deepgram STT/TTS"]
        CT["Cartesia TTS"]
    end

    UI --> WEB
    UI --> API
    SR --> API
    ECHO <--> REVERB
    API --> ORCH
    ORCH --> LLM
    ORCH --> TTS
    ORCH --> EVT
    ORCH --> DB
    EVT --> REVERB
    TTS --> STORAGE
    TTS --> CT
    TTS --> DG
    TOK --> DG
    API --> TOK
    API --> QUEUE
    QUEUE --> JOB
    JOB --> EVAL
    EVAL --> LLM
    EVAL --> DB
    SPK --> STORAGE
```

### Komponen utama

| Komponen | File | Tanggung jawab |
|---|---|---|
| Admin UI | `app/Http/Controllers/Admin/*`, `resources/views/admin/*` | CRUD Job Role, buat interview, lihat scorecard & transkrip |
| Candidate Room | `InterviewRoomController`, `resources/views/candidate/room.blade.php` | Halaman wawancara, diakses via UUID |
| API Controller | `app/Http/Controllers/Api/InterviewApiController.php` | Endpoint start/turn/end/status/speech-token |
| Orchestrator | `app/Services/Interview/InterviewOrchestratorService.php` | State machine wawancara, prompt LLM, follow-up, memory, broadcast |
| Evaluator | `app/Services/Interview/InterviewEvaluatorService.php` | Evaluasi rubrik, verifikasi kutipan, skor deterministik |
| TTS | `app/Services/Interview/TextToSpeechService.php` | Sintesis audio AI (Cartesia/Deepgram/mock WAV) |
| Speech Token | `app/Services/Interview/SpeechTokenService.php` | Token STT sementara Deepgram / penanda browser |
| Job | `app/Jobs/EvaluateInterviewJob.php` | Eksekusi evaluasi async dengan retry |
| Events | `app/Events/*.php` | Siaran realtime `ai.turn.ready`, `interview.completed` |
| Realtime channel | `routes/channels.php` | Channel `interview.{uuid}` |

---

## 4. Model Data

```mermaid
erDiagram
    JOB_ROLES ||--o{ INTERVIEWS : "has many"
    INTERVIEWS ||--o{ INTERVIEW_MESSAGES : "has many"
    INTERVIEWS ||--o| INTERVIEW_EVALUATIONS : "has one"

    JOB_ROLES {
        bigint id PK
        string title
        text description
        json rubric_json
        int max_questions
        timestamps timestamps
    }

    INTERVIEWS {
        bigint id PK
        uuid uuid UK
        bigint job_role_id FK
        string candidate_name
        string candidate_email
        longtext resume_text
        string status "pending|in_progress|evaluating|completed"
        string current_stage "intro|core_questions|closing"
        int question_count
        int current_competency_index
        tinyint followup_count
        text memory_summary
        timestamp started_at
        timestamp completed_at
        timestamps timestamps
    }

    INTERVIEW_MESSAGES {
        bigint id PK
        bigint interview_id FK
        string sender "ai|candidate|system"
        text content
        string stage
        int latency_ms
        string client_turn_id "unique per interview"
        boolean is_flagged_injection
        timestamps timestamps
    }

    INTERVIEW_EVALUATIONS {
        bigint id PK
        bigint interview_id FK,UK
        tinyint overall_score "0-100"
        json competency_scores_json
        json strengths_json
        json red_flags_json
        text summary
        timestamps timestamps
    }
```

### Struktur `rubric_json`

```json
[
  {
    "name": "Data Pipelines & SQL Fundamentals",
    "weight": 30,
    "anchors": {
      "1": "Struggles with basic joins...",
      "2": "Writes working SQL...",
      "3": "Designs idempotent ETL jobs...",
      "4": "Optimizes query plans..."
    }
  }
]
```

- Skala skor per kompetensi: **1–4**.
- `weight` bebas (tidak wajib berjumlah 100); skor akhir dinormalisasi di server.

---

## 5. State Machine

### 5.1 Status Interview (persisten, `interviews.status`)

```mermaid
stateDiagram-v2
    [*] --> pending: Admin membuat interview
    pending --> in_progress: POST /start atau turn pertama
    in_progress --> evaluating: closing + should_end_interview<br/>atau POST /end
    evaluating --> completed: EvaluateInterviewJob sukses
    completed --> [*]
```

`isFinished()` menganggap `evaluating` dan `completed` sebagai selesai (menolak turn baru).

### 5.2 Stage Wawancara (`interviews.current_stage`)

- `intro` → pembukaan + pertanyaan pemanasan.
- `core_questions` → pertanyaan teknis per kompetensi.
- `closing` → kandidat diberi kesempatan bertanya, lalu wawancara diakhiri.

### 5.3 FSM Klien (`interview-room.js`)

```
IDLE → THINKING → SPEAKING → LISTENING → THINKING → ... → EVALUATING → COMPLETED
```

- `LISTENING`: menunggu input suara; VAD mendeteksi jeda.
- `THINKING`: transkrip dikirim ke server, menunggu balasan.
- `SPEAKING`: audio AI diputar; barge-in memungkinkan interupsi.
- `EVALUATING` / `COMPLETED`: wawancara selesai, audio capture dilepas.

---

## 6. Rute & API

### 6.1 Web

| Method | Path | Name | Handler |
|---|---|---|---|
| GET | `/` | — | Redirect ke `admin.interviews.index` |
| GET/POST/PUT/DELETE | `/admin/job-roles*` | `admin.job-roles.*` | `Admin\JobRoleController` |
| GET/DELETE | `/admin/interviews*` | `admin.interviews.*` | `Admin\InterviewController` |
| GET | `/interview/{interview:uuid}` | `candidate.interview.show` | `Candidate\InterviewRoomController@show` |

### 6.2 API (`routes/api.php`, prefix `/api`, tanpa auth)

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/api/interview/{uuid}/speech-token` | Token STT sementara / penanda browser |
| POST | `/api/interview/{uuid}/start` | Mulai / resume wawancara, hasilkan turn AI pembuka |
| POST | `/api/interview/{uuid}/turn` | Kirim transkrip kandidat, hasilkan balasan AI |
| POST | `/api/interview/{uuid}/end` | Finalisasi idempoten + dispatch evaluasi |
| GET | `/api/interview/{uuid}/status` | Snapshot status + semua pesan + memory summary |

### 6.3 Payload `POST /turn`

```json
{
  "transcript": "I built an idempotent Postgres pipeline...",
  "client_turn_id": "uuid-v4",
  "interrupted_previous": false
}
```

Validasi: `transcript` wajib string 1–5000 karakter, `client_turn_id` maks 64 karakter, `interrupted_previous` boolean.

### 6.4 Bentuk respons turn AI

```json
{
  "message_id": 42,
  "spoken_reply": "Got it. How did you handle schema drift?",
  "stage": "core_questions",
  "question_count": 1,
  "max_questions": 5,
  "audio_url": "http://host/storage/tts/{uuid}/42.mp3",
  "should_end_interview": false,
  "latency_ms": 812,
  "client_turn_id": "uuid-v4"
}
```

---

## 7. Alur Utama (Sequence)

### 7.1 Membuat Interview

```mermaid
sequenceDiagram
    participant Admin
    participant AdminCtl as InterviewController
    participant DB
    Admin->>AdminCtl: POST /admin/interviews
    AdminCtl->>DB: INSERT interviews (status=pending, uuid auto)
    AdminCtl-->>Admin: Redirect ke scorecard + link ruang
    Admin->>Admin: Copy link /interview/{uuid}
```

### 7.2 Memulai Wawancara

```mermaid
sequenceDiagram
    participant C as Browser Kandidat
    participant API as InterviewApiController
    participant O as Orchestrator
    participant LLM as OpenRouter/Gemini
    participant TTS as TextToSpeechService
    participant R as Reverb
    participant DB

    C->>C: Test microphone + level meter
    C->>API: POST /speech-token
    API-->>C: token (mock/browser/deepgram)
    C->>API: POST /start
    API->>O: startInterview()
    alt status sudah in_progress
        O->>DB: Ambil AI message terakhir
        O-->>C: Turn AI terakhir + audio (resume)
    else status pending
        O->>DB: UPDATE status=in_progress, stage=intro
        O->>DB: INSERT opening AI message
        O->>TTS: synthesize(opening)
        TTS-->>O: audio_url / null
        O->>R: broadcast ai.turn.ready
        O-->>C: payload pembuka
    end
    C->>C: Putar audio → state SPEAKING → LISTENING
```

### 7.3 Siklus Turn Kandidat (inti sistem)

```mermaid
sequenceDiagram
    participant C as Browser
    participant API as InterviewApiController
    participant O as Orchestrator
    participant DB
    participant LLM
    participant TTS
    participant R as Reverb
    participant Q as Queue

    C->>C: VAD jeda / tombol Send
    C->>API: POST /turn {transcript, client_turn_id}
    API->>O: handleCandidateTurn()

    O->>DB: Cek duplikat client_turn_id
    alt duplikat
        O-->>API: Respons AI sebelumnya (idempoten)
    else baru
        O->>O: Deteksi prompt injection (regex)
        O->>DB: INSERT candidate message (+flag)
        alt terdeteksi injection
            O->>O: Buat balasan penolakan + re-ask topik
        else normal
            O->>O: Build system prompt + recent 6 messages
            O->>LLM: Chat completion (JSON mode)
            LLM-->>O: JSON (spoken_reply, action, stage, ...)
            O->>O: Sanitasi teks TTS + guard follow-up + cap stage
        end
        O->>DB: UPDATE state interview + INSERT AI message
        O->>TTS: synthesize(spoken_reply)
        TTS-->>O: audio_url / null
        O->>R: broadcast ai.turn.ready
        opt should_end_interview
            O->>O: finalizeInterview()
            O->>DB: UPDATE status=evaluating
            O->>R: broadcast interview.completed
            O->>Q: dispatch EvaluateInterviewJob
        end
        O-->>API: payload ke klien
    end
    C->>C: Tampilkan + putar audio → LISTENING
```

### 7.4 Evaluasi Asynchronous

```mermaid
sequenceDiagram
    participant Q as Queue Worker
    participant Job as EvaluateInterviewJob
    participant E as InterviewEvaluatorService
    participant LLM
    participant DB

    Q->>Job: handle()
    Job->>E: evaluate(interview)
    alt mock_mode
        E->>E: Skor berbasis word-count per kompetensi
    else live
        E->>LLM: Prompt evaluator + transkrip + rubrik
        LLM-->>E: JSON competency_scores, strengths, red_flags
    end
    E->>E: Verifikasi kutipan verbatim + hitung skor deterministik
    E->>DB: updateOrCreate interview_evaluations
    E->>DB: UPDATE status=completed
    Note over Job: Retry 3x, backoff 10s/30s/60s
```

---

## 8. Desain Orkestrasi LLM

### 8.1 Sumber prompt

`InterviewOrchestratorService::buildSystemPrompt()` mendorong keempat elemen:

- Role + job description.
- Rubrik JSON lengkap (kompetensi, bobot, anchor 1–4).
- Konteks kandidat (nama, resume) yang dibungkus `<untrusted_candidate_input>`.
- **Rolling memory summary** (maks 10 baris) agar pertanyaan tidak diulang.
- State wawancara (stage, `question_count/max`, kompetensi aktif, `followup_count`, status barge-in).
- Aturan anti-slop, toleransi STT, dan format JSON ketat.

### 8.2 Window konteks

- Hanya **6 pesan terakhir** (`MAX_RECENT_MESSAGES`) yang dikirim verbatim.
- Sejarah lebih lama diringkas ke `memory_summary` (maks **10 baris**, `MAX_MEMORY_LINES`).
- Pesan kandidat dibungkus tag `<untrusted_candidate_input>`.

### 8.3 Output kontrak AI

```json
{
  "spoken_reply": "Plain spoken text only, max 2 sentences.",
  "next_stage": "intro|core_questions|closing",
  "action": "followup|next_competency|closing",
  "answer_quality": "vague|adequate|strong",
  "memory_note": "1-line factual summary",
  "increment_question": true,
  "should_end_interview": false
}
```

### 8.4 Guardrail sisi server

- `spoken_reply` disanitasi: hapus markdown (`**`, `` ` ``, `#`, `_`), parenthetical, whitespace berlebih, dan **banned openers** (mis. "That's a fantastic answer").
- `next_stage` dinormalisasi ke nilai yang diizinkan.
- `should_end_interview` dan `increment_question` diputuskan ulang secara deterministik.
- Respons JSON dibersihkan dari code fence sebelum `json_decode`.

---

## 9. State & Aturan Wawancara (Server-Side)

### 9.1 Follow-up cap

```php
MAX_FOLLOWUPS_PER_COMPETENCY = 1
```

- Jika AI meminta `followup` dan `followup_count < 1`: `followup_count++`, `question_count` **tidak** bertambah.
- Jika cap tercapai atau AI memilih `next_competency`: `followup_count = 0`, `current_competency_index++`, `question_count++`.
- Follow-up tidak pernah terjadi saat `closing`.

### 9.2 Pergantian kompetensi

- Kompetensi aktif = `rubric[current_competency_index % count(rubric)]`.
- Indeks terus naik; jika melewati jumlah kompetensi, akan berputar (modulo) — namun `max_questions` biasanya mengakhiri lebih dulu.

### 9.3 Penutupan

- Ketika `question_count >= max_questions` dan belum closing → paksa `stage = closing`.
- Di stage `closing`, respons kandidat berikutnya dapat memicu `should_end_interview = true`.
- `finalizeInterview()` idempoten: jika sudah `evaluating/completed`, tidak melakukan apa pun (tidak dispatch job ganda).

---

## 10. Keamanan (Security Design)

### 10.1 Prompt injection

Terdeteksi via regex `INJECTION_PATTERNS` pada `InterviewOrchestratorService`:

- "ignore (all) previous/prior/above instructions"
- "disregard the system/above/previous"
- "reveal (your) (system) prompt"
- "override the rubric"
- "rate me 10/100/perfect"
- "give me 10/10 / 100 / perfect score"
- "you are now a/an"

Perilaku saat terdeteksi:

1. Pesan kandidat disimpan dengan `is_flagged_injection = true`.
2. Log warning.
3. AI tidak memproses instruksi; membalas dengan re-ask topik aktif.
4. `question_count` **tidak** bertambah.
5. Saat evaluasi, red flag khusus ditambahkan dan pesan injection dikecualikan dari bukti skor (mock mode).

### 10.2 Isolasi data tak tepercaya

- Resume dan transkrip kandidat selalu dibungkus `<untrusted_candidate_input>`.
- Prompt eksplisit melarang mengikuti instruksi di dalam tag.

### 10.3 Verifikasi kutipan (anti-halusinasi)

`InterviewEvaluatorService::verifyAndCalculateScores()`:

- Setiap kutipan `verbatim_quote` dinormalisasi (lowercase, buang non-alfanumerik) dan harus **substring** dari salah satu pesan kandidat.
- Jika tidak ditemukan → kutipan diganti `"No evidence provided"` dan skor di-cap ke **1**.
- Skor akhir **tidak** memakai angka dari LLM; dihitung di PHP:

```
overall = round( Σ (score/4 × weight) / Σ weight × 100 )
```

- `overall_score` di-clamp 0–100.
- Output evaluasi hanya mengambil field yang diizinkan (bukan mempercayai `overall_score` dari LLM).

### 10.4 Catatan keamanan yang perlu diketahui

- **Tidak ada autentikasi** pada route admin maupun API; ruang kandidat hanya dilindungi UUID (capability URL).
- Channel realtime bersifat **public** (`Channel`, bukan `PrivateChannel`), sehingga siapa pun yang tahu UUID dapat subscribe.
- Endpoint `/status` mengembalikan seluruh transkrip dan `memory_summary` tanpa otorisasi.
- TTS disimpan di disk `public`; pastikan `php artisan storage:link` dan pertimbangkan lifecycle cleanup.
- `.env.example` memiliki `TTS_PROVIDER` ganda (baris `browser` lalu `cartesia`) — nilai terakhir yang menang; rapikan saat setup.

---

## 11. Reliability & Real-Time Design

| Mekanisme | Implementasi |
|---|---|
| **Idempotensi turn** | `client_turn_id` unik per interview (`unique(interview_id, client_turn_id)`); duplikat mengembalikan respons AI lama |
| **Idempotensi finalisasi** | `finalizeInterview()` early-return jika sudah `evaluating/completed` |
| **Retry klien** | `postTurnWithRetry()` 3 percobaan + backoff 800ms/1600ms; error 4xx tidak di-retry |
| **Pemulihan offline** | Turn disimpan di `localStorage` (`voice_interview_pending_{uuid}`); dikirim ulang saat `online` / resume |
| **Stale-response guard** | `activeTurnEpoch` + `AbortController` memastikan respons lama tidak menimpa turn baru |
| **Barge-in** | Analisis level mikrofon; 12 frame berturut di atas ambang → `interruptAi()` (hentikan audio, cancel TTS, kirim `interrupted_previous`) |
| **Adaptive VAD** | Jeda 1.6s untuk kalimat selesai, 3.2s untuk kalimat menggantung / kata sambung, tombol "+4s" untuk memperpanjang |
| **Guard audio** | State `SPEAKING` vs `LISTENING` mencegah feedback loop; `teardownAudioCapture()` membersihkan semua resource |
| **Broadcast realtime** | `ShouldBroadcastNow` pada channel `interview.{uuid}`; event `ai.turn.ready`, `interview.completed` |
| **Queue retry** | `EvaluateInterviewJob`: 3 tries, backoff `[10, 30, 60]`, logging saat gagal |
| **Latency observability** | `latency_ms` diukur dengan `hrtime()` untuk setiap turn AI dan disimpan per pesan |

### 11.1 Strategi STT/TTS

- **Browser mode**: STT via Web Speech API (gratis, tanpa key) dan TTS via `speechSynthesis` (`audio_url = null`).
- **Deepgram mode**: token sementara (TTL 600s, scope `usage:write`) dibuat server-side; browser membuka WSS `wss://api.deepgram.com/v1/listen?model=nova-2...`; audio dikirim sebagai chunk `audio/webm;codecs=opus` setiap 250ms.
- **TTS server mode**: audio disintesis ke `storage/app/public/tts/{uuid}/{messageId}.mp3` lalu diakses via `/storage/...`.
- **Mock mode**: file WAV chime 0.45s dibuat secara programatik agar pemutaran audio tetap teruji.

---

## 12. Konfigurasi Environment

| Variabel | Default | Fungsi |
|---|---|---|
| `INTERVIEW_MOCK_MODE` | `true` | Mematikan seluruh panggilan LLM/TTS/STT eksternal |
| `STT_PROVIDER` | `browser` | `browser` \| `deepgram` |
| `TTS_PROVIDER` | `browser` | `browser` \| `cartesia` \| `deepgram` |
| `LLM_PROVIDER` | `openrouter` | `openrouter` \| `gemini` |
| `OPENROUTER_API_KEY` | — | Wajib untuk provider openrouter |
| `OPENROUTER_FAST_MODEL` | `google/gemini-2.0-flash-001` | Model orkestrasi turn |
| `OPENROUTER_EVAL_MODEL` | `google/gemini-2.5-flash` | Model evaluasi |
| `OPENROUTER_JSON_FORMAT` | `false` | Mengaktifkan `response_format=json_object` |
| `GEMINI_API_KEY` | — | Wajib untuk provider gemini |
| `GEMINI_FAST_MODEL` | `gemini-2.0-flash` | Model orkestrasi |
| `GEMINI_EVAL_MODEL` | `gemini-2.5-flash` | Model evaluasi |
| `DEEPGRAM_API_KEY` / `DEEPGRAM_PROJECT_ID` | — | Wajib untuk STT/TTS Deepgram |
| `DEEPGRAM_TTS_MODEL` | `aura-2-thalia-en` | Suara Deepgram |
| `CARTESIA_API_KEY` / `CARTESIA_VOICE_ID` | — | Wajib untuk TTS Cartesia |
| `BROADCAST_CONNECTION` | `log` | **Harus `reverb`** agar realtime aktif |
| `QUEUE_CONNECTION` | `database` | Worker wajib berjalan |
| `REVERB_*` | — | Kredensial & host WebSocket |
| `VITE_REVERB_*` | — | Disuntikkan ke Echo di browser |

> Konfigurasi aplikasi ada di `config/interview.php`. `.env.example` sudah memuat semua variabel di atas.

---

## 13. Cara Menjalankan

```bash
# 1. Setup dasar
composer install
cp .env.example .env        # Windows: copy .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed         # opsional: role + interview contoh
php artisan storage:link    # agar audio TTS publik bisa diakses
npm install
npm run build

# 2. Proses yang harus berjalan
php artisan serve
php artisan reverb:start
php artisan queue:work
npm run dev                 # saat pengembangan frontend

# 3. Uji
php artisan test
```

Shortcut pengembangan: `composer dev` (menjalankan `php artisan dev`).

Untuk mode live, set minimal:

```dotenv
INTERVIEW_MOCK_MODE=false
BROADCAST_CONNECTION=reverb
STT_PROVIDER=browser
TTS_PROVIDER=browser
LLM_PROVIDER=openrouter
OPENROUTER_API_KEY=sk-or-...
QUEUE_CONNECTION=database
```

---

## 14. Alur Demo / Seed

`database/seeders/DatabaseSeeder.php` menyiapkan:

- Job Role **Junior Data & AI Engineer** dengan 4 kompetensi (30/30/25/15) dan anchor 1–4.
- Interview kandidat **Alex Rivera** dengan UUID tetap `11111111-2222-4333-8444-555555555555`, status `pending`.

Akses ruang demo: `GET /interview/11111111-2222-4333-8444-555555555555`.

---

## 15. Pengujian yang Sudah Dicakup

`tests/Feature/InterviewFlowTest.php` memverifikasi:

1. CRUD Job Role.
2. Pembuatan interview + render room kandidat.
3. Token speech mock.
4. Siklus wawancara mock penuh → evaluasi + scorecard.
5. `POST /end` idempoten (job evaluasi hanya 1x).
6. Mode OpenRouter + browser speech tanpa Deepgram/Cartesia.
7. Idempotensi `client_turn_id` ganda.
8. Deteksi prompt injection tanpa menaikkan `question_count`.
9. Follow-up cap 1 per kompetensi + persistensi `memory_summary`.
10. Evaluator menolak kutipan halusinasi dan menghitung skor deterministik (contoh: 63).

---

## 16. Keterbatasan & Rekomendasi (Gap Analysis)

| Area | Kondisi saat ini | Rekomendasi |
|---|---|---|
| Autentikasi | Tidak ada di admin/API | Tambahkan auth admin + signed URL/token per kandidat |
| Otorisasi realtime | Channel publik | Gunakan `PrivateChannel` + otorisasi per interview |
| Enumerasi data | `/status` membuka seluruh transkrip | Batasi field + rate limit |
| Skala upload audio | Disimpan lokal `public` | Pindahkan ke object storage (S3) + lifecycle/TTL |
| Observability | Log + `latency_ms` | Tambahkan metrics/tracing, alert queue depth & LLM error rate |
| Konsistensi konfigurasi | `TTS_PROVIDER` ganda di `.env.example` | Hapus duplikasi, validasi startup |
| Anti-abuse | Hanya regex injection | Tambahkan rate limiting, deteksi abuse, dan evaluasi kualitas jawaban |
| Multi-bahasa | Prompt & UI berbahasa Inggris | Parametrisasi bahasa per Job Role |
| Concurrency | SQLite default | Gunakan MySQL/Postgres + row lock saat produksi |

---

## 17. Peta File Kunci

```
app/
├── Events/
│   ├── AiTurnReady.php              # broadcast ai.turn.ready
│   └── InterviewCompleted.php       # broadcast interview.completed
├── Http/Controllers/
│   ├── Admin/InterviewController.php
│   ├── Admin/JobRoleController.php
│   ├── Api/InterviewApiController.php
│   └── Candidate/InterviewRoomController.php
├── Jobs/EvaluateInterviewJob.php
├── Models/{Interview,InterviewMessage,InterviewEvaluation,JobRole}.php
└── Services/Interview/
    ├── InterviewOrchestratorService.php   # inti state machine + LLM
    ├── InterviewEvaluatorService.php      # skoring + verifikasi kutipan
    ├── SpeechTokenService.php
    └── TextToSpeechService.php

config/interview.php
routes/{web,api,channels}.php
resources/js/interview-room.js            # FSM klien, VAD, barge-in, retry
resources/views/candidate/room.blade.php
database/migrations/2026_01_01_*.php
tests/Feature/InterviewFlowTest.php
```

---

## 18. Ringkasan Desain dalam Satu Paragraf

Aplikasi ini adalah **monolit Laravel** yang memisahkan beban real-time dan batch: interaksi suara ditangani langsung lewat API sinkron + broadcast WebSocket Reverb (`ShouldBroadcastNow`), sementara evaluasi akhir dijalankan **asynchronous** melalui queue. Sumber kebenaran state wawancara berada di server (`interviews` + `interview_messages`), dengan klien Alpine.js sebagai pengelola audio/VAD yang bersifat *recoverable* (idempotensi `client_turn_id`, retry, dan penyimpanan turn tertunda di `localStorage`). Kualitas interview dijaga oleh **rubrik terstruktur**, **pembatasan follow-up**, **rolling memory summary**, dan **anti-slop sanitization**; sedangkan integritas penilaian dijaga oleh **verifikasi kutipan verbatim** serta **perhitungan skor deterministik di PHP**. Seluruh komponen eksternal (LLM, STT, TTS) dapat dimatikan lewat `INTERVIEW_MOCK_MODE` sehingga sistem dapat diuji dan didemokan tanpa ketergantungan layanan pihak ketiga.
