<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Encrypted BYOK configuration for OpenAI-compatible AI content assistant providers.
 */
class AiSetting extends Model
{
    use LogsActivity;

    public const CACHE_KEY = 'ai_assistant_ready';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'is_enabled',
        'provider_preset',
        'base_url',
        'api_key_encrypted',
        'api_key_last4',
        'model',
        'max_tokens',
        'updated_by',
    ];

    /**
     * Never serialize encrypted API key to JSON or Inertia responses.
     *
     * @var list<string>
     */
    protected $hidden = [
        'api_key_encrypted',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'max_tokens' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /**
     * Log only non-secret configuration changes (never api_key_encrypted).
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['is_enabled', 'provider_preset', 'base_url', 'model', 'api_key_last4', 'max_tokens'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('ai_pengaturan');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Curated OpenAI-compatible provider presets for non-technical superadmins.
     *
     * @return array<string, array{label: string, base_url: string, default_model: string, suggested_models: list<string>, help: string}>
     */
    public static function presets(): array
    {
        return [
            'gemini' => [
                'label' => 'Google Gemini (Hemat / Punya Kuota Gratis)',
                'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
                'default_model' => 'gemini-2.5-flash',
                'suggested_models' => ['gemini-2.5-flash', 'gemini-2.5-flash-lite'],
                'help' => 'Dapatkan API key di Google AI Studio (aistudio.google.com). Cocok dan hemat untuk tugas tulis admin.',
            ],
            'openai' => [
                'label' => 'OpenAI (ChatGPT API)',
                'base_url' => 'https://api.openai.com/v1',
                'default_model' => 'gpt-4o-mini',
                'suggested_models' => ['gpt-4o-mini', 'gpt-4.1-mini'],
                'help' => 'Gunakan API key dari platform.openai.com.',
            ],
            'groq' => [
                'label' => 'Groq (Sangat Cepat)',
                'base_url' => 'https://api.groq.com/openai/v1',
                'default_model' => 'llama-3.3-70b-versatile',
                'suggested_models' => ['llama-3.3-70b-versatile', 'qwen/qwen3-32b'],
                'help' => 'Gunakan API key dari console.groq.com.',
            ],
            'openrouter' => [
                'label' => 'OpenRouter (Multi Provider)',
                'base_url' => 'https://openrouter.ai/api/v1',
                'default_model' => 'google/gemini-2.5-flash',
                'suggested_models' => ['google/gemini-2.5-flash', 'openai/gpt-4o-mini'],
                'help' => 'Satu API key untuk memilih banyak model di openrouter.ai.',
            ],
            'custom' => [
                'label' => 'Custom OpenAI-Compatible Endpoint',
                'base_url' => '',
                'default_model' => '',
                'suggested_models' => [],
                'help' => 'Masukkan Base URL HTTPS provider lain yang mendukung protokol /chat/completions & tools.',
            ],
        ];
    }

    /**
     * Retrieve the singleton AI settings row, creating a disabled default if needed.
     */
    public static function current(): self
    {
        return self::query()->firstOrCreate(
            [],
            [
                'is_enabled' => false,
                'provider_preset' => 'gemini',
                'base_url' => self::presets()['gemini']['base_url'],
                'model' => self::presets()['gemini']['default_model'],
                'max_tokens' => 1200,
            ],
        );
    }

    /**
     * Safe boolean flag for Inertia sidebar visibility without exposing secrets.
     */
    public static function isReady(): bool
    {
        try {
            return (bool) Cache::rememberForever(self::CACHE_KEY, function () {
                if (! Schema::hasTable('ai_settings')) {
                    return false;
                }

                $row = self::query()->first();

                return (bool) (
                    $row
                    && $row->is_enabled
                    && trim((string) $row->base_url) !== ''
                    && trim((string) $row->model) !== ''
                    && trim((string) $row->api_key_encrypted) !== ''
                );
            });
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Encrypt and store a plaintext API key, keeping only last 4 chars for masked display.
     */
    public function setPlainApiKey(string $plainKey): void
    {
        $trimmed = trim($plainKey);
        if ($trimmed === '') {
            return;
        }

        $this->api_key_encrypted = Crypt::encryptString($trimmed);
        $this->api_key_last4 = strlen($trimmed) >= 4 ? substr($trimmed, -4) : '****';
    }

    /**
     * Clear stored API key cleanly.
     */
    public function clearApiKey(): void
    {
        $this->api_key_encrypted = null;
        $this->api_key_last4 = null;
    }

    /**
     * Decrypt the stored API key for server-side HTTP calls only.
     */
    public function decryptedApiKey(): ?string
    {
        if (! $this->api_key_encrypted) {
            return null;
        }

        try {
            return Crypt::decryptString($this->api_key_encrypted);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Safe payload for Superadmin settings UI (never returns plaintext or encrypted secret).
     *
     * @return array<string, mixed>
     */
    public function toSafeClientArray(): array
    {
        return [
            'is_enabled' => (bool) $this->is_enabled,
            'provider_preset' => (string) $this->provider_preset,
            'base_url' => (string) ($this->base_url ?? ''),
            'model' => (string) ($this->model ?? ''),
            'max_tokens' => (int) ($this->max_tokens ?: 1200),
            'has_api_key' => filled($this->api_key_encrypted),
            'api_key_masked' => $this->api_key_last4 ? '••••••••'.$this->api_key_last4 : null,
        ];
    }
}
