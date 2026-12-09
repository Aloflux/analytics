<?php

namespace App\Http\Controllers;

use App\Models\NotificationChannel;
use App\Models\Site;
use App\Services\Monitoring\ChannelNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Slack, Discord and webhook destinations for a site's alerts. Managed
 * from the Alerts page.
 */
class SiteChannelController extends Controller
{
    public function store(Request $request, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $validated = $request->validateWithBag('channel', [
            'type' => ['required', Rule::in(array_keys(NotificationChannel::TYPES))],
            'name' => ['nullable', 'string', 'max:120'],
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => [Rule::in(array_keys(NotificationChannel::EVENTS))],
        ], ['events.required' => 'Pick at least one event to send.']);

        $url = trim($validated['url']);

        if ($problem = NotificationChannel::urlProblem($validated['type'], $url)) {
            throw ValidationException::withMessages(['url' => $problem])->errorBag('channel');
        }

        if ($site->notificationChannels()->count() >= 10) {
            throw ValidationException::withMessages(['url' => 'A site can have at most 10 channels.'])->errorBag('channel');
        }

        $channel = $site->notificationChannels()->create([
            'type' => $validated['type'],
            'name' => ($validated['name'] ?? null) ?: NotificationChannel::TYPES[$validated['type']]['label'],
            'url' => $url,
            'events' => array_values(array_unique($validated['events'])),
            'enabled' => true,
        ]);

        $message = "{$channel->name} added. Send a test message to check it works.";

        return redirect()->route('sites.alerts', $site)
            ->with('status', $message)
            ->with('newChannelSecret', $channel->type === NotificationChannel::WEBHOOK ? [$channel->id, $channel->secret] : null);
    }

    public function update(Request $request, Site $site, NotificationChannel $channel): RedirectResponse
    {
        $this->authorize('update', $site);
        abort_unless($channel->site_id === $site->id, 404);

        if ($request->has('events')) {
            $validated = $request->validateWithBag('channel', [
                'events' => ['required', 'array', 'min:1'],
                'events.*' => [Rule::in(array_keys(NotificationChannel::EVENTS))],
            ]);
            $channel->update(['events' => array_values(array_unique($validated['events']))]);

            return back()->with('status', "{$channel->name} updated.");
        }

        $channel->update(['enabled' => $request->boolean('enabled')]);

        return back()->with('status', $channel->enabled ? "{$channel->name} turned on." : "{$channel->name} paused.");
    }

    public function destroy(Site $site, NotificationChannel $channel): RedirectResponse
    {
        $this->authorize('update', $site);
        abort_unless($channel->site_id === $site->id, 404);

        $channel->delete();

        return back()->with('status', "{$channel->name} removed.");
    }

    public function test(Request $request, Site $site, NotificationChannel $channel, ChannelNotifier $notifier): RedirectResponse
    {
        $this->authorize('update', $site);
        abort_unless($channel->site_id === $site->id, 404);

        $error = $notifier->deliver($channel->setRelation('site', $site), 'test', [
            'title' => 'Test message from '.config('app.name'),
            'text' => "{$channel->name} is set up to receive alerts for {$site->name}.",
            'url' => route('sites.alerts', $site),
            'tone' => 'info',
            'fields' => ['Site' => $site->domain, 'Sent by' => $request->user()->name],
        ]);

        return $error === null
            ? back()->with('status', "Test message delivered to {$channel->name}.")
            : back()->with('error', "Couldn’t deliver to {$channel->name}: {$error}");
    }
}
