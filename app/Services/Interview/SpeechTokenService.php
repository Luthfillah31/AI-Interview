<?php

declare(strict_types=1);

namespace App\Services\Interview;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SpeechTokenService
{
    /**
     * Issue a short-lived speech token or signal browser-native Web Speech STT.
     *
     * @return array{token: string, expires_in: int, mock: bool, provider: string}
     */
    public function createTemporaryToken(): array
    {
        if (config('interview.mock_mode')) {
            return [
                'token' => 'mock-deepgram-token',
                'expires_in' => 600,
                'mock' => true,
                'provider' => 'mock',
            ];
        }

        $provider = (string) config('interview.stt.provider', 'browser');

        if ($provider === 'browser') {
            return [
                'token' => 'browser-speech',
                'expires_in' => 600,
                'mock' => false,
                'provider' => 'browser',
            ];
        }

        $apiKey = (string) config('interview.deepgram.api_key');
        $projectId = (string) config('interview.deepgram.project_id');

        if ($apiKey === '' || $projectId === '') {
            throw new RuntimeException('DEEPGRAM_API_KEY and DEEPGRAM_PROJECT_ID must be configured when STT_PROVIDER=deepgram.');
        }

        $response = Http::withHeaders([
            'Authorization' => "Token {$apiKey}",
            'Content-Type' => 'application/json',
        ])
            ->timeout(10)
            ->post("https://api.deepgram.com/v1/projects/{$projectId}/keys", [
                'comment' => 'Ephemeral browser STT token',
                'scopes' => ['usage:write'],
                'time_to_live_in_seconds' => 600,
            ]);

        if ($response->failed()) {
            Log::error('Deepgram temporary key request failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new RuntimeException('Failed to create Deepgram temporary speech token.');
        }

        $token = (string) ($response->json('key') ?? '');

        if ($token === '') {
            Log::error('Deepgram temporary key response missing key field', [
                'body' => $response->json(),
            ]);

            throw new RuntimeException('Deepgram temporary key response did not include a token.');
        }

        return [
            'token' => $token,
            'expires_in' => 600,
            'mock' => false,
            'provider' => 'deepgram',
        ];
    }
}
