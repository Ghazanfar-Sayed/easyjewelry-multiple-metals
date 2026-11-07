<?php

namespace App\Services\Ai;

/**
 * One model call of the agent loop. Bound to AnthropicAiClient in the container; the tests bind a
 * fake so they make no network calls.
 */
interface AiClient
{
    /**
     * Send one Messages API request, streaming the answer text to $onText as it arrives. The
     * returned content, usage and stop details are in wire shape (snake_case keys).
     *
     * @param  array<string, mixed>  $params  named arguments of the SDK's beta messages->createStream()
     * @param  callable(string): void  $onText
     * @return array{content: array<int, array<string, mixed>>, stop_reason: ?string, usage: array<string, mixed>, model: string, stop_details: ?array}
     */
    public function send(array $params, callable $onText): array;
}
