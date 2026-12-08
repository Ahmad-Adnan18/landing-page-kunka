<?php

namespace App\Services\Ai;

use App\Support\SafeExternalUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Lightweight client for any OpenAI-compatible /v1/chat/completions provider (Gemini, OpenAI, Groq, OpenRouter, etc.).
 */
class OpenAiCompatibleClient
{
    /**
     * Send a chat completion request with optional OpenAI-format tool definitions.
     *
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     * @return array{content: string, tool_calls: list<array{id: string, name: string, arguments: array<string, mixed>}>}
     */
    public function chat(
        string $baseUrl,
        string $apiKey,
        string $model,
        array $messages,
        array $tools = [],
        int $maxTokens = 1200,
    ): array {
        $ssrfError = SafeExternalUrl::validateHttpsEndpoint($baseUrl);
        if ($ssrfError !== null) {
            throw new RuntimeException($ssrfError);
        }

        $endpoint = rtrim(trim($baseUrl), '/').'/chat/completions';

        $payload = [
            'model' => trim($model),
            'messages' => $messages,
            'max_tokens' => max(128, min($maxTokens, 4096)),
            'temperature' => 0.3,
        ];

        if (count($tools) > 0) {
            $payload['tools'] = $tools;
            $payload['tool_choice'] = 'auto';
        }

        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->connectTimeout(8)
                ->timeout(25)
                ->post($endpoint, $payload);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Koneksi ke server AI timeout atau tidak terjangkau. Periksa Base URL dan coba lagi.', 0, $exception);
        }

        if ($response->failed()) {
            $status = $response->status();
            $providerMsg = (string) ($response->json('error.message') ?? '');

            throw new RuntimeException($this->mapHttpError($status, $providerMsg));
        }

        $message = $response->json('choices.0.message');
        if (! is_array($message)) {
            throw new RuntimeException('Respons provider AI tidak sesuai format OpenAI chat completions.');
        }

        return [
            'content' => $this->extractTextContent($message['content'] ?? ''),
            'tool_calls' => $this->extractToolCalls($message['tool_calls'] ?? []),
        ];
    }

    /**
     * Run a minimal connection check for Superadmin settings verification.
     *
     * @return array{ok: bool, reply: string, latency_ms: int}
     */
    public function testConnection(string $baseUrl, string $apiKey, string $model): array
    {
        $start = microtime(true);

        $result = $this->chat(
            baseUrl: $baseUrl,
            apiKey: $apiKey,
            model: $model,
            messages: [
                ['role' => 'user', 'content' => 'Balas dengan satu kata: OK'],
            ],
            maxTokens: 32,
        );

        return [
            'ok' => true,
            'reply' => trim($result['content']) ?: 'OK',
            'latency_ms' => (int) round((microtime(true) - $start) * 1000),
        ];
    }

    /**
     * Normalize string or structured array content into plain string.
     */
    private function extractTextContent(mixed $content): string
    {
        if (is_string($content)) {
            return trim($content);
        }

        if (! is_array($content)) {
            return '';
        }

        $parts = [];
        foreach ($content as $chunk) {
            if (is_array($chunk) && isset($chunk['text']) && is_string($chunk['text'])) {
                $parts[] = $chunk['text'];
            }
        }

        return trim(implode("\n", $parts));
    }

    /**
     * Normalize OpenAI-style tool calls and decode JSON arguments safely.
     *
     * @return list<array{id: string, name: string, arguments: array<string, mixed>}>
     */
    private function extractToolCalls(mixed $rawCalls): array
    {
        if (! is_array($rawCalls)) {
            return [];
        }

        $parsed = [];
        foreach ($rawCalls as $index => $call) {
            if (! is_array($call)) {
                continue;
            }
            $name = (string) ($call['function']['name'] ?? '');
            if ($name === '') {
                continue;
            }

            $rawArgs = $call['function']['arguments'] ?? '{}';
            $args = is_array($rawArgs) ? $rawArgs : json_decode((string) $rawArgs, true);
            if (! is_array($args)) {
                $args = [];
            }

            $parsed[] = [
                'id' => (string) ($call['id'] ?? "call_{$index}"),
                'name' => $name,
                'arguments' => $args,
            ];
        }

        return $parsed;
    }

    private function mapHttpError(int $status, string $providerMsg): string
    {
        $suffix = $providerMsg !== '' ? ' Detail: '.mb_substr($providerMsg, 0, 180) : '';

        return match (true) {
            $status === 401 || $status === 403 => 'API Key ditolak oleh provider AI (Unauthorized). Periksa ulang key yang dimasukkan.',
            $status === 404 => 'Endpoint Base URL atau nama Model tidak ditemukan di provider AI.'.$suffix,
            $status === 429 => 'Kuota API atau batas kecepatan (rate limit) tercapai. Coba lagi beberapa saat atau periksa billing API Anda.',
            $status >= 500 => 'Server provider AI sedang mengalami gangguan sementara. Coba lagi beberapa saat.',
            default => "Permintaan ke provider AI gagal (HTTP {$status}).{$suffix}",
        };
    }
}
