<?php

declare(strict_types=1);

namespace App\Services\Interview;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class TextToSpeechService
{
    /**
     * Synthesize spoken audio for an AI turn, or return null when using browser TTS.
     */
    public function synthesize(string $text, string $interviewUuid, int $messageId): ?string
    {
        if (config('interview.mock_mode')) {
            $path = "tts/{$interviewUuid}/{$messageId}.wav";
            Storage::disk('public')->put($path, $this->buildMockToneWav());

            return Storage::disk('public')->url($path);
        }

        $provider = (string) config('interview.tts.provider', 'browser');

        if ($provider === 'browser') {
            return null;
        }

        $audioBytes = match ($provider) {
            'deepgram' => $this->synthesizeViaDeepgram($text),
            default => $this->synthesizeViaCartesia($text),
        };

        $path = "tts/{$interviewUuid}/{$messageId}.mp3";
        Storage::disk('public')->put($path, $audioBytes);

        return Storage::disk('public')->url($path);
    }

    private function synthesizeViaCartesia(string $text): string
    {
        $apiKey = (string) config('interview.tts.cartesia_api_key');
        $voiceId = (string) config('interview.tts.cartesia_voice_id');

        if ($apiKey === '') {
            throw new RuntimeException('CARTESIA_API_KEY is required when TTS_PROVIDER=cartesia.');
        }

        $response = Http::withHeaders([
            'X-API-Key' => $apiKey,
            'Cartesia-Version' => '2025-04-16',
            'Content-Type' => 'application/json',
        ])
            ->timeout(20)
            ->post('https://api.cartesia.ai/tts/bytes', [
                'model_id' => 'sonic-3',
                'transcript' => $text,
                'voice' => [
                    'mode' => 'id',
                    'id' => $voiceId,
                ],
                'output_format' => [
                    'container' => 'mp3',
                    'bit_rate' => 128000,
                    'sample_rate' => 44100,
                ],
                'language' => 'en',
            ]);

        if ($response->failed()) {
            Log::error('Cartesia TTS request failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new RuntimeException('Cartesia TTS synthesis failed.');
        }

        return $response->body();
    }

    private function synthesizeViaDeepgram(string $text): string
    {
        $apiKey = (string) config('interview.deepgram.api_key');
        $model = (string) config('interview.deepgram.tts_model', 'aura-2-thalia-en');

        if ($apiKey === '') {
            throw new RuntimeException('DEEPGRAM_API_KEY is required when TTS_PROVIDER=deepgram.');
        }

        $response = Http::withHeaders([
            'Authorization' => "Token {$apiKey}",
            'Content-Type' => 'application/json',
        ])
            ->timeout(20)
            ->post("https://api.deepgram.com/v1/speak?model={$model}&encoding=mp3", [
                'text' => $text,
            ]);

        if ($response->failed()) {
            Log::error('Deepgram Aura TTS request failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new RuntimeException('Deepgram Aura TTS synthesis failed.');
        }

        return $response->body();
    }

    /**
     * Generate a 0.45s 16-bit PCM WAV chime so browser audio playback works in mock mode.
     */
    private function buildMockToneWav(): string
    {
        $sampleRate = 16000;
        $durationSeconds = 0.45;
        $numSamples = (int) ($sampleRate * $durationSeconds);
        $frequency = 523.25; // C5 soft chime
        $pcmData = '';

        for ($i = 0; $i < $numSamples; $i++) {
            $t = $i / $sampleRate;
            $envelope = min(1.0, $i / 400) * max(0.0, 1.0 - ($i / $numSamples));
            $sample = (int) round(sin(2 * M_PI * $frequency * $t) * 6000 * $envelope);
            $pcmData .= pack('v', $sample & 0xFFFF);
        }

        $dataSize = strlen($pcmData);
        $riffSize = 36 + $dataSize;

        $header = 'RIFF'
            .pack('V', $riffSize)
            .'WAVEfmt '
            .pack('V', 16)
            .pack('v', 1)
            .pack('v', 1)
            .pack('V', $sampleRate)
            .pack('V', $sampleRate * 2)
            .pack('v', 2)
            .pack('v', 16)
            .'data'
            .pack('V', $dataSize);

        return $header.$pcmData;
    }
}
