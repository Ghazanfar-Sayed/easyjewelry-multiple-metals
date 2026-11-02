<?php

namespace App\Services\Ai\Tools;

/**
 * One tool of the AI agent. definition() is sent to the model (strict JSON schema, so every
 * property is required and optional ones are nullable); run() returns the text the model reads,
 * and throws RuntimeException for a mistake the model should fix (sent back as an error result).
 */
abstract class Tool
{
    abstract public function name(): string;

    abstract public function description(): string;

    /** @return array<string, mixed> JSON schema properties */
    abstract protected function properties(): array;

    /** @param  array<string, mixed>  $input */
    abstract public function run(array $input, ToolContext $context): string;

    /** The line the chat shows while the tool runs. */
    public function status(array $input): string
    {
        return 'Working…';
    }

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $properties = $this->properties();

        return [
            'name' => $this->name(),
            'description' => $this->description(),
            'inputSchema' => [
                'type' => 'object',
                'properties' => $properties === [] ? new \stdClass : $properties,
                'required' => array_keys($properties),
                'additionalProperties' => false,
            ],
            'strict' => true,
        ];
    }

    /** @return array<string, mixed> the from / to / branch trio most data tools take */
    protected static function periodProperties(): array
    {
        return [
            'from' => ['type' => ['string', 'null'], 'description' => 'YYYY-MM-DD; null = first day of the current month'],
            'to' => ['type' => ['string', 'null'], 'description' => 'YYYY-MM-DD; null = today'],
            'branch' => ['type' => ['integer', 'null'], 'description' => 'tbl_branch.id; null = all branches the user may see'],
        ];
    }
}
