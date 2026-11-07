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

    /**
     * Every tool runs inside App\Services\Ai\ReadOnlyGuard. A read-only tool may write nothing; a tool
     * that records the assistant's own output (create_report, draft_transaction) says false and may
     * write the assistant's own tbl_ai_* tables only.
     */
    public function readOnly(): bool
    {
        return true;
    }

    /**
     * Company tables a non-read-only tool may INSERT into besides its own tbl_ai_* ones (ReadOnlyGuard).
     * Only for actions that are not money and that the user can undo (create_reminder).
     *
     * @return array<int, string>
     */
    public function insertsInto(): array
    {
        return [];
    }

    /**
     * Strict (grammar-constrained) input. The API caps how complex all the tool schemas may be
     * together ("Schema is too complex"), so the tools with large nested schemas (the two draft
     * tools) say false and read their input defensively in run().
     */
    public function strict(): bool
    {
        return true;
    }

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
            'strict' => $this->strict(),
        ];
    }

    /**
     * The from / to / branch trio most data tools take. Optional values are "" / 0 rather than null:
     * strict schemas allow few nullable (union-typed) parameters across all tools together.
     *
     * @return array<string, mixed>
     */
    protected static function periodProperties(): array
    {
        return [
            'from' => ['type' => 'string', 'description' => 'YYYY-MM-DD; "" = first day of the current month'],
            'to' => ['type' => 'string', 'description' => 'YYYY-MM-DD; "" = today'],
            'branch' => ['type' => 'integer', 'description' => 'tbl_branch.id; 0 = all branches the user may see'],
        ];
    }
}
