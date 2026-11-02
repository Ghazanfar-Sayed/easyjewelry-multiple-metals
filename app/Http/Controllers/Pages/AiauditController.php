<?php

namespace App\Http\Controllers\Pages;

use App\Services\Ai\AiAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * AI Audit Log (/aiaudit) — PORT-ERA FEATURE, NO LEGACY FILE: everything the AI Assistant did and
 * who asked (App\Services\Ai\AiAudit). ?conversation=N shows one chat's full transcript, deleted
 * chats included. Twin of App\Filament\Pages\AiAudit. Admin by default (page.aiaudit).
 */
class AiauditController extends PageController
{
    public function index(Request $request)
    {
        $filters = [
            'from' => todbdate((string) $request->query('fromdate'), now()->subDays(30)->format('Y-m-d')),
            'to' => todbdate((string) $request->query('todate'), now()->format('Y-m-d')),
            'user' => $request->filled('user') ? (int) $request->query('user') : null,
            'event' => $request->query('event') ?: null,
            'outcome' => $request->query('outcome') ?: null,
            'conversation' => $request->filled('conversation') ? (int) $request->query('conversation') : null,
        ];

        return view('pages.aiaudit', [
            'filters' => $filters,
            'rows' => AiAudit::search($filters)->withQueryString(),
            'conversation' => $filters['conversation'] ? DB::table('tbl_ai_conversation')->where('id', $filters['conversation'])->first() : null,
            'users' => DB::table('tbl_ai_audit')->distinct()->pluck('userid')->mapWithKeys(fn ($id) => [$id => DB::table('tbl_user')->where('userid', $id)->value('username') ?? '#'.$id])->all(),
        ]);
    }
}
