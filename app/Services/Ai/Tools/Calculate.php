<?php

namespace App\Services\Ai\Tools;

use RuntimeException;

/**
 * Arithmetic done by Laravel, not by the model: a difference, a percentage, a share, a conversion.
 * A small parser for + - * / ( ) and decimal numbers — nothing is evaluated as PHP.
 */
class Calculate extends Tool
{
    public function name(): string
    {
        return 'calculate';
    }

    public function description(): string
    {
        return 'Work out arithmetic exactly (+ - * / and parentheses on numbers taken from tool results), e.g. a change between two periods, a percentage or a share. Use it for EVERY number you derive yourself; never do arithmetic in your head. Up to 20 expressions at once.';
    }

    protected function properties(): array
    {
        return [
            'expressions' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'label' => ['type' => 'string'],
                        'expression' => ['type' => 'string', 'description' => 'e.g. (120050 - 75500) / 75500 * 100'],
                    ],
                    'required' => ['label', 'expression'],
                    'additionalProperties' => false,
                ],
            ],
            'decimals' => ['type' => 'integer', 'description' => 'rounding, e.g. 2'],
        ];
    }

    public function status(array $input): string
    {
        return 'Calculating…';
    }

    public function run(array $input, ToolContext $context): string
    {
        $decimals = max(0, min(6, (int) ($input['decimals'] ?? 2)));
        $out = [];
        foreach (array_slice((array) ($input['expressions'] ?? []), 0, 20) as $item) {
            $label = (string) ($item['label'] ?? '');
            try {
                $value = self::evaluate((string) ($item['expression'] ?? ''));
                $out[] = $label.' = '.number_format($value, $decimals, '.', '');
            } catch (RuntimeException $e) {
                $out[] = $label.': '.$e->getMessage();
            }
        }

        return $out !== [] ? implode("\n", $out) : 'No expressions given.';
    }

    /** Recursive descent over + - * / ( ) and numbers. */
    public static function evaluate(string $expression): float
    {
        $expression = str_replace([',', ' ', "\t"], '', $expression);
        if ($expression === '' || strlen($expression) > 500 || ! preg_match('/^[0-9.+\-*\/()]+$/', $expression)) {
            throw new RuntimeException('only numbers, + - * / and parentheses are allowed');
        }

        $pos = 0;
        $value = self::sum($expression, $pos);
        if ($pos !== strlen($expression)) {
            throw new RuntimeException('could not read the expression after "'.substr($expression, 0, $pos).'"');
        }

        return $value;
    }

    private static function sum(string $s, int &$pos): float
    {
        $value = self::product($s, $pos);
        while ($pos < strlen($s) && ($s[$pos] === '+' || $s[$pos] === '-')) {
            $op = $s[$pos++];
            $right = self::product($s, $pos);
            $value = $op === '+' ? $value + $right : $value - $right;
        }

        return $value;
    }

    private static function product(string $s, int &$pos): float
    {
        $value = self::factor($s, $pos);
        while ($pos < strlen($s) && ($s[$pos] === '*' || $s[$pos] === '/')) {
            $op = $s[$pos++];
            $right = self::factor($s, $pos);
            if ($op === '/' && $right == 0.0) {
                throw new RuntimeException('division by zero');
            }
            $value = $op === '*' ? $value * $right : $value / $right;
        }

        return $value;
    }

    private static function factor(string $s, int &$pos): float
    {
        if ($pos >= strlen($s)) {
            throw new RuntimeException('the expression ends too early');
        }
        if ($s[$pos] === '-') {
            $pos++;

            return -self::factor($s, $pos);
        }
        if ($s[$pos] === '(') {
            $pos++;
            $value = self::sum($s, $pos);
            if (($s[$pos] ?? '') !== ')') {
                throw new RuntimeException('a parenthesis is not closed');
            }
            $pos++;

            return $value;
        }
        if (! preg_match('/\G\d+(\.\d+)?|\G\.\d+/', $s, $m, 0, $pos)) {
            throw new RuntimeException('a number was expected at "'.substr($s, $pos, 10).'"');
        }
        $pos += strlen($m[0]);

        return (float) $m[0];
    }
}
