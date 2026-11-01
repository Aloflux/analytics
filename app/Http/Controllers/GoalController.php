<?php

namespace App\Http\Controllers;

use App\Models\Goal;
use App\Models\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GoalController extends Controller
{
    public function store(Request $request, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $request->merge(['match' => trim((string) $request->input('match'))]);

        if ($request->input('type') === Goal::TYPE_PAGE && $request->input('match') !== '') {
            $request->merge(['match' => '/'.ltrim($request->input('match'), '/')]);
        }

        $validated = $request->validateWithBag('goal', [
            'name' => ['nullable', 'string', 'max:255'],
            'type' => ['required', Rule::in([Goal::TYPE_EVENT, Goal::TYPE_PAGE])],
            'match' => [
                'required', 'string', $request->input('type') === Goal::TYPE_PAGE ? 'max:2048' : 'max:120',
                Rule::unique('goals')->where('site_id', $site->id)->where('type', $request->input('type')),
            ],
        ], [
            'match.unique' => 'That goal already exists.',
        ]);

        $validated['name'] = ($validated['name'] ?? null) ?: ($validated['type'] === Goal::TYPE_PAGE ? 'Visit '.$validated['match'] : $validated['match']);

        $site->goals()->create($validated);

        return redirect()->route('sites.edit', $site)->with('status', 'Goal added.');
    }

    public function destroy(Site $site, Goal $goal): RedirectResponse
    {
        $this->authorize('update', $site);
        abort_unless($goal->site_id === $site->id, 404);

        $goal->delete();

        return redirect()->route('sites.edit', $site)->with('status', 'Goal removed.');
    }
}
