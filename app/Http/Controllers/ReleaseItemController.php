<?php

namespace App\Http\Controllers;

use App\Models\ReleaseItem;
use App\Support\ReleaseUpdate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What went to production and what is coming: a shared list anyone in the company can keep up to date.
 */
class ReleaseItemController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Releases/Index', [
            'planned' => ReleaseItem::query()->planned()
                ->orderByRaw('planned_for is null')->orderBy('planned_for')->orderBy('id')
                ->get()->map->toPageArray(),
            'released' => ReleaseItem::query()->released()
                ->where('released_on', '>=', today()->subDays(90))
                ->orderByDesc('released_on')->orderByDesc('id')
                ->get()->map->toPageArray(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        ReleaseItem::create([...$this->validated($request), 'created_by_id' => $request->user()->id]);

        return back();
    }

    public function update(Request $request, ReleaseItem $releaseItem): RedirectResponse
    {
        $releaseItem->update($this->validated($request, partial: true));

        return back();
    }

    public function destroy(ReleaseItem $releaseItem): RedirectResponse
    {
        $releaseItem->delete();

        return back();
    }

    public function slack(Request $request): HttpResponse
    {
        $request->validate(['days' => ['nullable', 'integer', 'min:1', 'max:90']]);
        $days = $request->integer('days', 7) ?: 7;

        return response((new ReleaseUpdate($days))->forSlack(), HttpResponse::HTTP_OK, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        $validated = $request->validate([
            'title' => [$required, 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'owner' => ['sometimes', 'nullable', 'string', 'max:100'],
            'link' => ['sometimes', 'nullable', 'url', 'max:500'],
            'planned_for' => ['sometimes', 'nullable', 'date'],
            'released_on' => ['sometimes', 'nullable', 'date'],
        ]);

        if (array_key_exists('owner', $validated)) {
            $validated['owner'] ??= '';
        }

        return $validated;
    }
}
