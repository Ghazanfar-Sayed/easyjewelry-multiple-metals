<?php

namespace App\Services\Ai;

use Anthropic\Beta\Messages\BetaRawContentBlockDeltaEvent;
use Anthropic\Beta\Messages\BetaTextDelta;
use Anthropic\Client;
use Anthropic\Lib\Streaming\MessageAccumulator;

/** The real AiClient: the official Anthropic PHP SDK, beta messages, streamed and accumulated. */
class AnthropicAiClient implements AiClient
{
    public function send(array $params, callable $onText): array
    {
        $client = new Client(apiKey: (string) config('ai.api_key'));
        $accumulator = MessageAccumulator::forBetaMessages();

        // an API key that is not scoped to a workspace must name one (anthropic-workspace-id header)
        $workspace = (string) config('ai.workspace_id');
        if ($workspace !== '') {
            $params['workspaceID'] = $workspace;
        }

        foreach ($client->beta->messages->createStream(...$params) as $event) {
            $accumulator->accumulate($event);
            if ($event instanceof BetaRawContentBlockDeltaEvent && $event->delta instanceof BetaTextDelta) {
                $onText($event->delta->text);
            }
        }

        $message = json_decode((string) json_encode($accumulator->message()), true);

        return [
            'content' => (array) ($message['content'] ?? []),
            'stop_reason' => $message['stop_reason'] ?? null,
            'usage' => (array) ($message['usage'] ?? []),
            'model' => (string) ($message['model'] ?? ($params['model'] ?? '')),
            'stop_details' => isset($message['stop_details']) && is_array($message['stop_details']) ? $message['stop_details'] : null,
        ];
    }
}
