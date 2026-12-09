<?php

namespace App\Http\Controllers;

use App\Models\AlertRule;
use App\Models\Site;
use App\Services\Monitoring\AlertEvaluator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SiteAlertController extends Controller
{
    public function index(Request $request, Site $site): View
    {
        $this->authorize('view', $site);

        return view('sites.alerts', [
            'site' => $site,
            'canEdit' => $request->user()->can('update', $site),
            'channels' => $site->notificationChannels()->orderBy('name')->get(),
            'recipients' => $site->alertRecipients(),
            'rules' => $site->alertRules()->orderByRaw("case state when 'firing' then 0 when 'no_data' then 1 else 2 end")->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, Site $site, AlertEvaluator $evaluator): RedirectResponse
    {
        $this->authorize('update', $site);

        $validated = $request->validateWithBag('alert', [
            'name' => ['nullable', 'string', 'max:120'],
            'metric' => ['required', Rule::in(array_keys(AlertRule::METRICS))],
            'operator' => ['required', Rule::in(['above', 'below'])],
            'threshold' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'window_minutes' => ['required', 'integer', Rule::in(array_keys(AlertRule::WINDOWS))],
        ]);

        $rule = new AlertRule($validated);
        $rule->name = ($validated['name'] ?? null) ?: $rule->condition();
        $site->alertRules()->save($rule);

        $evaluator->evaluate($rule->setRelation('site', $site));

        return redirect()->route('sites.alerts', $site)->with('status', 'Alert rule added.');
    }

    public function update(Request $request, Site $site, AlertRule $rule): RedirectResponse
    {
        $this->authorize('update', $site);
        abort_unless($rule->site_id === $site->id, 404);

        $rule->update(['enabled' => $request->boolean('enabled')]);

        if (! $rule->enabled) {
            $rule->forceFill(['state' => AlertRule::OK])->save();
        }

        return back()->with('status', $rule->enabled ? 'Alert rule enabled.' : 'Alert rule paused.');
    }

    public function destroy(Site $site, AlertRule $rule): RedirectResponse
    {
        $this->authorize('update', $site);
        abort_unless($rule->site_id === $site->id, 404);

        $rule->delete();

        return back()->with('status', 'Alert rule deleted.');
    }
}
