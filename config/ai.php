<?php

/*
|--------------------------------------------------------------------------
| AI Assistant (port-era addition, no legacy counterpart)
|--------------------------------------------------------------------------
| The admin chatbot of App\Services\Ai. The API key stays in .env; the
| on/off switch, model, effort, budgets and the privacy & policy text are
| edited in Settings > General (tbl_config.ai_*).
*/

return [
    'api_key' => env('ANTHROPIC_API_KEY', ''),

    // Needed when the API key is not scoped to one workspace: sent as the anthropic-workspace-id header.
    'workspace_id' => env('ANTHROPIC_WORKSPACE_ID', ''),

    'default_model' => 'claude-opus-5-5',

    /*
     * USD per million tokens. cache_write_* are the prompt-cache writes for the 5-minute and the
     * 1-hour cache; cache_read is a hit. A served model missing from this list (a server-side
     * fallback to a model added later) is priced at the most expensive row, so the meter never
     * under-reports. Keep in sync with https://platform.claude.com/docs/en/about-claude/pricing
     */
    'models' => [
        'claude-opus-5-5' => ['label' => 'Claude Opus 5.5', 'input' => 4.00, 'output' => 20.00, 'cache_read' => 0.20, 'cache_write_5m' => 5.00, 'cache_write_1h' => 8.00],
        'claude-sonnet-5-5' => ['label' => 'Claude Sonnet 5.5', 'input' => 2.00, 'output' => 10.00, 'cache_read' => 0.20, 'cache_write_5m' => 2.50, 'cache_write_1h' => 4.00],
        'claude-haiku-5-5' => ['label' => 'Claude Haiku 5.5', 'input' => 0.10, 'output' => 0.50, 'cache_read' => 0.01, 'cache_write_5m' => 0.125, 'cache_write_1h' => 0.20],
        // possible server-side fallback targets, priced but not offered in Settings
        'claude-opus-5' => ['label' => 'Claude Opus 5', 'input' => 5.00, 'output' => 25.00, 'cache_read' => 0.50, 'cache_write_5m' => 6.25, 'cache_write_1h' => 10.00, 'fallback_only' => true],
        'claude-opus-4-8' => ['label' => 'Claude Opus 4.8', 'input' => 5.00, 'output' => 25.00, 'cache_read' => 0.50, 'cache_write_5m' => 6.25, 'cache_write_1h' => 10.00, 'fallback_only' => true],
        'claude-fable-5-1' => ['label' => 'Claude Fable 5.1', 'input' => 10.00, 'output' => 50.00, 'cache_read' => 0.25, 'cache_write_5m' => 12.50, 'cache_write_1h' => 20.00, 'fallback_only' => true],
    ],

    'efforts' => ['low' => 'Low (cheapest)', 'medium' => 'Medium', 'high' => 'High (most thorough)'],

    'limits' => [
        // model calls per question (each tool round is one call)
        'max_rounds' => (int) env('AI_MAX_ROUNDS', 8),
        'max_tokens' => 16000,
        // rows of a result the model sees; the rest stays on the server for reports
        'preview_rows' => 20,
        // rows kept per result / printed per report section
        'max_rows' => 5000,
        'query_timeout_ms' => 10000,
        // after this many questions in one chat the page suggests starting a new one
        'turns_warning' => 20,
        // tool results older than the last 3 are cleared once the prompt passes this many tokens
        'clear_tool_results_at' => 30000,
        'policy_max_chars' => 60000,
        'report_days' => 30,
        // files attached to a question (a supplier invoice as a PDF or photo): size, PDF pages,
        // files per question, and how long they are kept (a copy saved with a bill stays there)
        'file_mb' => 10,
        'file_pages' => 20,
        'files_per_question' => 4,
        'file_days' => 90,
    ],

    // 1-hour prompt cache for the tools + rules + table index + policy prefix
    'cache_ttl' => '1h',

    /*
     * Never shown to the model: left out of the schema graph and stripped
     * from tool results. Settings > General adds its own columns, and "Hide personal data"
     * adds 'personal'.
     */
    'blocked' => [
        'tables' => [
            'tbl_token_auth', 'tbl_role', 'tbl_role_permission', 'tbl_config', 'tbl_backup',
            'tbl_party_backup', 'tbl_availabilitychange', 'tbl_bill_number', 'tbl_invoice_number',
            'tbl_field', 'tbl_field_inputs',
            // FTA plans F17 / F18: the system audit log (logins, addresses) and old password hashes
            'tbl_change_log', 'tbl_password_history',
        ],
        // table name patterns (fnmatch)
        'patterns' => ['*_audit', 'tbl_ai_*'],
        // a column of this name is blocked in every table
        'columns' => [
            'password', 'remember_token', 'useremail', 'ipv4', 'password_hash', 'selector_hash',
            'password_changed_at', 'must_change_password',
            'closing_password', 'backup_email', 'access_token',
        ],
        'table_columns' => [
            'tbl_user' => ['info', 'notes', 'color', 'dppicid', 'last_activity'],
        ],
        'personal' => [
            'contact_number', 'email', 'pid', 'birthday', 'placeofbirth', 'address', 'landline_number',
            'mobile_number', 'sourceoffund', 'politicalconnection', 'employmentstatus', 'employmentdetails',
            'resedentialstatus',
        ],
    ],
];
