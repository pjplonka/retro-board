<?php

namespace App\Http\Controllers;

use App\Models\Board;
use Illuminate\Http\RedirectResponse;

/**
 * Boards are archived instead of deleted: without accounts, deleting someone else's retro would be too easy.
 */
class BoardArchiveController extends Controller
{
    public function store(Board $board): RedirectResponse
    {
        $board->update(['archived_at' => now()]);

        return back();
    }

    public function destroy(Board $board): RedirectResponse
    {
        $board->update(['archived_at' => null]);

        return back();
    }
}
