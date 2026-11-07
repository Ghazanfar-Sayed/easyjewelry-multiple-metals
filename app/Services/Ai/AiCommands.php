<?php

namespace App\Services\Ai;

use App\Services\SiteConfig;
use App\Support\LegacyAccess;

/**
 * The slash commands of the AI Assistant chat. The built-in ones run in the browser
 * (public/assets/js/ai-chat.js); "/go" asks KnowledgeGraph::findPages() which page to open. The
 * company adds its own in Settings > General > AI Assistant (tbl_config.ai_commands, JSON):
 *
 *  - prompt: a saved question sent to the assistant; {input} is replaced by what follows the command
 *    (without {input} the text is appended)
 *  - link:   a page of this software to open (a path starting with "/", e.g. /viewbills)
 */
class AiCommands
{
    public const TYPES = ['prompt' => 'Ask the assistant (prompt)', 'link' => 'Open a page (link)'];

    public const MAX = 30;

    /** name => [usage hint, description]; these names cannot be reused */
    public const BUILT_IN = [
        'go' => ['/go <page>', 'Open a page: /go create invoice, /go purchase, /go new customer'],
        'new' => ['/new', 'Start a new chat'],
        'report' => ['/report <what>', 'Ask for a printable report: /report sales per customer this month'],
        'bill' => ['/bill', 'Attach a supplier\'s invoice (PDF or photo) and get a purchase bill to review and save'],
        'usage' => ['/usage', 'Open the AI usage & cost page'],
        'help' => ['/help', 'List the commands'],
    ];

    /**
     * The company's commands as saved.
     *
     * @return array<int, array{name: string, description: string, type: string, template: string}>
     */
    public static function custom(): array
    {
        $rows = json_decode((string) (app(SiteConfig::class)->row()->ai_commands ?? ''), true);

        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }

    /**
     * Every command for the chat's "/" list. The usage command only shows to users who may open
     * the usage page.
     *
     * @return array<int, array{name: string, hint: string, description: string, type: string, template: string}>
     */
    public static function forChat(): array
    {
        $out = [];
        foreach (self::BUILT_IN as $name => [$hint, $description]) {
            if (($name === 'usage' && ! LegacyAccess::allows('aiusage')) || ($name === 'bill' && ! AiDrafts::mayCreate('purchase_bill'))) {
                continue;
            }
            $out[] = ['name' => $name, 'hint' => $hint, 'description' => $description, 'type' => 'builtin', 'template' => ''];
        }
        foreach (self::custom() as $row) {
            $out[] = [
                'name' => $row['name'],
                'hint' => '/'.$row['name'].($row['type'] === 'prompt' && str_contains($row['template'], '{input}') ? ' <text>' : ''),
                'description' => $row['description'] !== '' ? $row['description'] : ($row['type'] === 'link' ? 'Open '.$row['template'] : mb_strimwidth($row['template'], 0, 80, '…')),
                'type' => $row['type'],
                'template' => $row['template'],
            ];
        }

        return $out;
    }

    /**
     * Clean the rows of either settings form. Rows with neither a name nor a template are dropped.
     *
     * @param  array<int, mixed>  $rows
     * @return array{0: array<int, array{name: string, description: string, type: string, template: string}>, 1: ?string} rows, error
     */
    public static function normalise(array $rows): array
    {
        $out = [];
        $seen = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = strtolower(trim(ltrim((string) ($row['name'] ?? ''), '/')));
            $template = trim((string) ($row['template'] ?? ''));
            $description = trim((string) ($row['description'] ?? ''));
            $type = array_key_exists((string) ($row['type'] ?? ''), self::TYPES) ? (string) $row['type'] : 'prompt';
            if ($name === '' && $template === '') {
                continue;
            }

            if (! preg_match('/^[a-z0-9][a-z0-9-]{1,29}$/', $name)) {
                return [[], "The command name \"$name\" must be 2–30 lower-case letters, digits or dashes (no spaces)."];
            }
            if (isset(self::BUILT_IN[$name])) {
                return [[], "/$name is a built-in command; choose another name."];
            }
            if (isset($seen[$name])) {
                return [[], "The command /$name is listed twice."];
            }
            if ($template === '') {
                return [[], "The command /$name needs a ".($type === 'link' ? 'page address' : 'prompt').'.'];
            }
            if ($type === 'link' && (! str_starts_with($template, '/') || str_starts_with($template, '//') || preg_match('/[\s<>"\']/', $template))) {
                return [[], "The link of /$name must be a page of this software, starting with / (e.g. /viewbills or /admin/invoices/create)."];
            }
            if (mb_strlen($template) > 2000 || mb_strlen($description) > 200) {
                return [[], "The command /$name is too long (prompt up to 2000 characters, description up to 200)."];
            }

            $seen[$name] = true;
            $out[] = ['name' => $name, 'description' => $description, 'type' => $type, 'template' => $template];
        }

        if (count($out) > self::MAX) {
            return [[], 'At most '.self::MAX.' commands.'];
        }

        return [$out, null];
    }
}
