<?php

namespace App\Http\Controllers;

use App\Models\Board;
use App\Support\RetroSummary;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class BoardExportController extends Controller
{
    /**
     * The retro summary as Markdown. Available once the cards and votes are revealed.
     */
    public function show(Board $board): Response
    {
        abort_unless($board->phase->revealsVoteTotals(), Response::HTTP_CONFLICT, 'Podsumowanie jest dostępne od fazy dyskusji.');

        $filename = Str::slug($board->name).'.md';

        return response((new RetroSummary($board))->toMarkdown(), Response::HTTP_OK, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => request()->boolean('download') ? "attachment; filename=\"{$filename}\"" : 'inline',
        ]);
    }

    /**
     * The board's action items as a Slack message, to copy and paste into a channel.
     */
    public function slack(Board $board): Response
    {
        abort_unless($board->phase->revealsVoteTotals(), Response::HTTP_CONFLICT, 'Action Items są dostępne od fazy dyskusji.');

        return response((new RetroSummary($board))->actionItemsForSlack(), Response::HTTP_OK, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}
