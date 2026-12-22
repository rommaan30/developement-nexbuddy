<?php

declare(strict_types=1);

namespace App\Domains\Engine\Services;

use App\Domains\Entity\Enums\EntityEnum;
use App\Helpers\Classes\ApiHelper;
use App\Helpers\Classes\Helper;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class AnthropicService
{
    public ?string $key = null;

    public bool $stream = false;

    public array $messages = [];

    public ?string $system = null;

    public array $tools = [];

    public ?array $toolChoice = null;

    /**
     * Model to call. Only set for the newest Claude models (see StreamService);
     * when null, the admin default (anthropic_default_model) is used exactly as before.
     */
    public ?string $model = null;

    public const ENDPOINT = 'https://api.anthropic.com/v1/messages';

    /**
     * Minimum max_tokens for Claude models that always think: max_tokens covers thinking + answer,
     * so the admin "Maximum Output Length" (default 200) would leave no room for the answer.
     */
    public const ALWAYS_THINKING_MIN_MAX_TOKENS = 16000;

    public const SERVER_FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    public function stream(): PromiseInterface|Response
    {
        $client = $this->client();

        $system = (bool) $this->system;

        $hasTools = ! empty($this->tools);

        $model = $this->getModel();

        $body = Helper::arrayMerge($system, [
            'model'      => $model,
            'max_tokens' => (int) setting('anthropic_max_output_length', 1024),
            'messages'   => $this->messages,
            'stream'     => $this->isStream(),
        ], [
            'system' => $this->system,
        ]);

        if ($hasTools) {
            $body['tools'] = $this->tools;

            if ($this->toolChoice) {
                $body['tool_choice'] = $this->toolChoice;
            }
        }

        // Newest Claude models only; every other model is sent exactly as before.
        $entity = is_string($model) ? EntityEnum::tryFrom($model) : null;

        if ($entity?->isClaudeAlwaysThinking()) {
            $body['max_tokens'] = max($body['max_tokens'], self::ALWAYS_THINKING_MIN_MAX_TOKENS);
            // Thinking can delay the first token well past the default 30s HTTP timeout.
            $client = $client->timeout(600);
        }

        // On a safety refusal the API retries on Anthropic's recommended model inside the same call.
        if ($entity?->supportsClaudeServerFallback()) {
            $client = $client->withHeaders(['anthropic-beta' => self::SERVER_FALLBACK_BETA]);
            $body['fallbacks'] = 'default';
        }

        return $client->post(self::ENDPOINT, $body);
    }

    public function getModel(): ?string
    {
        return $this->model ?: setting('anthropic_default_model');
    }

    public function setModel(?string $model): self
    {
        $this->model = $model;

        return $this;
    }

    public function client(): PendingRequest
    {
        return Http::withHeaders([
            'x-api-key'         => $this->getKey(),
            'Accept'            => 'application/json',
            'Content-Type'      => 'application/json',
            'anthropic-version' => '2023-06-01',
        ]);
    }

    public function setKey(string $key): self
    {
        $this->key = $key;

        return $this;
    }

    public function getKey(): ?string
    {
        return $this->key ?? ApiHelper::setAnthropicKey();
    }

    public function isStream(): bool
    {
        return $this->stream;
    }

    public function setStream(bool $stream): self
    {
        $this->stream = $stream;

        return $this;
    }

    public function getMessages(): array
    {
        return $this->messages;
    }

    public function setMessages(array $messages): self
    {
        $this->messages = $messages;

        return $this;
    }

    public function setSystem(?string $system): self
    {
        $this->system = $system;

        return $this;
    }

    public function setTools(array $tools): self
    {
        $this->tools = $tools;

        return $this;
    }

    public function setToolChoice(?array $toolChoice): self
    {
        $this->toolChoice = $toolChoice;

        return $this;
    }
}
