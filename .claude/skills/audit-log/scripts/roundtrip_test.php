<?php
// Audit log round trip through the real classic handlers — EVERYTHING IS ROLLED BACK.
// Copy to the scratchpad, fill in the TODOs, run: php artisan tinker path/to/copy.php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

DB::beginTransaction();
try {
    $user = App\Models\User::query()->where('useremail', 'admin.test@example.com')->first();
    auth()->login($user);
    $session = app('session.store');
    $session->start();
    $kernel = app(Illuminate\Contracts\Http\Kernel::class);
    $send = function (string $method, string $uri, array $data = []) use ($kernel, $session) {
        $req = Request::create($uri, $method, $data + ($method === 'POST' ? ['_token' => $session->token()] : []));
        $req->setLaravelSession($session);
        $res = $kernel->handle($req);
        if ($res->getStatusCode() >= 500) {
            echo "  !! $method $uri -> ".$res->getStatusCode().' '.substr(strip_tags($res->getContent()), 0, 300)."\n";
        }

        return $res;
    };

    // Handy fixtures
    $nonBarcodeItem = DB::table('tbl_item')->where('barcodeable', 2)->first();
    $party = (int) DB::table('tbl_party')->orderBy('id')->value('id');
    $currency = (int) DB::table('tbl_currency')->orderBy('id')->value('id');
    $bank = (int) DB::table('tbl_account')->orderBy('id')->value('id');
    $branchId = 1;

    // TODO 1: create through the classic enter form (field names from the Enter*Controller::store)
    $res = $send('POST', '/enterX?branch='.$branchId, [/* 'saveenterX' => 1, … */]);
    echo 'enter POST -> '.$res->getStatusCode().' '.$res->headers->get('Location')."\n";
    $id = (int) DB::table('tbl_X')->orderByDesc('id')->value('id');   // TODO: find the new row reliably (ref / number)

    // TODO 2: edit through the classic edit form (change a header field, a line weight, a payment)
    $res = $send('POST', '/editX?id='.$id, [/* 'saveeditX' => 1, … */]);
    echo 'edit POST -> '.$res->getStatusCode().' '.$res->headers->get('Location')."\n";

    // TODO 3: print (records "Printed")
    $send('GET', '/X-print?id='.$id);

    $service = App\Services\XAuditService::class;   // TODO
    $ev = (int) DB::table($service::AUDIT_TABLE)->where($service::DOC_ID_COLUMN, $id)->orderByDesc('id')->value('id');

    // TODO 4: pages to render (classic list/detail, module list/view, Filament audit list/detail, module Filament pages)
    foreach (['/xaudit', '/xaudit?x='.$id, '/xauditdetail?id='.$ev, '/admin/x-audit', '/admin/x-audit/'.$ev] as $u) {
        $r = $send('GET', $u);
        $html = (string) $r->getContent();
        $marks = array_values(array_filter(['audit-old', 'audit-new', 'Audit Log', 'Payments'], fn ($n) => str_contains($html, $n)));
        echo str_pad($r->getStatusCode(), 4).str_pad($u, 40).' ['.implode(', ', $marks).']'."\n";
    }

    // TODO 5: delete through LegacyDeleter (delete() or deleteByType() for the appended types)
    app(App\Services\Deletion\LegacyDeleter::class)->deleteByType(0 /* TYPE */, $id, $user->userid);

    foreach (DB::table($service::AUDIT_TABLE)->where($service::DOC_ID_COLUMN, $id)->orderBy('id')->get() as $r) {
        echo str_pad($r->action, 8).' user='.$r->user_id.' | '.$r->summary."\n";
    }
} finally {
    DB::rollBack();
    echo "rolled back\n";
}
