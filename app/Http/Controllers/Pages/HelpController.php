<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\Manual;
use Illuminate\Http\Request;

/**
 * The user manual and the auditor guide (FTA plan F23, App\Support\Manual): /help (contents),
 * /help/{chapter}, /help/print (every chapter on one page, for printing or saving as PDF) and
 * /help/auditor (administrators). Open to every signed-in user; the panel's Help page shows the same.
 */
class HelpController extends PageController
{
    public function index()
    {
        return view('pages.help', ['chapters' => Manual::chapters(), 'title' => 'User manual', 'html' => null, 'current' => null]);
    }

    public function chapter(string $chapter)
    {
        $html = Manual::chapter($chapter);
        abort_if($html === null, 404);

        return view('pages.help', ['chapters' => Manual::chapters(), 'title' => Manual::chapters()[$chapter], 'html' => $html, 'current' => $chapter]);
    }

    /** Every chapter, one after the other (print / save as PDF). */
    public function print(Request $request)
    {
        $html = '';
        foreach (array_keys(Manual::chapters()) as $slug) {
            $html .= '<section class="manual-chapter">'.Manual::chapter($slug).'</section>';
        }

        return view('pages.helpprint', ['title' => 'User manual', 'html' => $html]);
    }

    public function auditor()
    {
        abort_unless(Legacy::role() === 1, 403);

        return view('pages.helpprint', ['title' => 'Auditor guide', 'html' => Manual::auditorGuide()]);
    }
}
