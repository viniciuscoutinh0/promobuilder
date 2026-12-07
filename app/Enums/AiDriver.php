<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The laravel/ai drivers an admin can configure for the agent (ADR 0009). The value is the SDK's driver name.
 */
enum AiDriver: string
{
    case OpenAi = 'openai';
    case Anthropic = 'anthropic';
    case Gemini = 'gemini';
    case Azure = 'azure';
    case OpenRouter = 'openrouter';
    case OpenAiCompatible = 'openai-compatible';

    public function label(): string
    {
        return match ($this) {
            self::OpenAi => 'OpenAI',
            self::Anthropic => 'Anthropic',
            self::Gemini => 'Google Gemini',
            self::Azure => 'Azure OpenAI',
            self::OpenRouter => 'OpenRouter',
            self::OpenAiCompatible => 'Compatível com OpenAI',
        };
    }

    /**
     * Azure and self-hosted endpoints have no default address; the others fall back to the SDK's.
     */
    public function requiresUrl(): bool
    {
        return in_array($this, [self::Azure, self::OpenAiCompatible], true);
    }

    /**
     * A self-hosted endpoint (Ollama, vLLM) may run without a key.
     */
    public function requiresKey(): bool
    {
        return $this !== self::OpenAiCompatible;
    }

    public function hasApiVersion(): bool
    {
        return $this === self::Azure;
    }

    /**
     * OpenAI keeps responses on its side for 30 days unless told not to.
     */
    public function hasStore(): bool
    {
        return $this === self::OpenAi;
    }

    public function urlPlaceholder(): string
    {
        return match ($this) {
            self::OpenAi => 'https://api.openai.com/v1',
            self::Anthropic => 'https://api.anthropic.com/v1',
            self::Gemini => 'https://generativelanguage.googleapis.com/v1beta/',
            self::Azure => 'https://<recurso>.openai.azure.com',
            self::OpenRouter => 'https://openrouter.ai/api/v1',
            self::OpenAiCompatible => 'http://ollama:11434/v1',
        };
    }
}
