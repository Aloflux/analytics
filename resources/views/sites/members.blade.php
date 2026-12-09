@php
    $roleHelp = [
        'viewer' => 'Sees traffic, errors, page speed, uptime and alerts. Can’t change anything.',
        'editor' => 'Everything a viewer can, plus resolve issues, edit goals, alerts, channels and settings. Gets alert emails.',
    ];
@endphp

<x-app-layout>
    <x-slot name="title">Team · {{ $site->name }}</x-slot>

    <x-page width="max-w-4xl">
        <x-flash />

        <x-page-header title="Team" description="People who can open {{ $site->domain }}." />

        <section class="card overflow-hidden">
            <ul class="divide-y divide-line">
                <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4 sm:px-6">
                    @include('admin.users.partials.avatar', ['user' => $site->user])
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-ink">{{ $site->user->name }} @if ($site->user->is(auth()->user()))<span class="font-normal text-ink-3">(you)</span>@endif</p>
                        <p class="truncate text-xs text-ink-3">{{ $site->user->email }}</p>
                    </div>
                    <span class="chip">Owner</span>
                </li>

                @foreach ($members as $member)
                    @php $isMe = $member->user->is(auth()->user()); @endphp
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4 sm:px-6">
                        @include('admin.users.partials.avatar', ['user' => $member->user])
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-ink">{{ $member->user->name }} @if ($isMe)<span class="font-normal text-ink-3">(you)</span>@endif</p>
                            <p class="truncate text-xs text-ink-3">{{ $member->user->email }} · added {{ $member->created_at->diffForHumans(short: true) }}</p>
                        </div>

                        @if ($canManage)
                            <form method="POST" action="{{ route('sites.members.update', [$site, $member]) }}" class="flex items-center gap-2" x-data>
                                @csrf
                                @method('PATCH')
                                <label for="role-{{ $member->id }}" class="sr-only">Role for {{ $member->user->name }}</label>
                                <select id="role-{{ $member->id }}" name="role" class="input h-9 w-32 py-1" @change="$el.form.submit()">
                                    @foreach (\App\Models\SiteMember::ROLES as $value => $label)
                                        <option value="{{ $value }}" @selected($member->role === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <noscript><x-button type="submit" variant="secondary" size="sm">Save</x-button></noscript>
                            </form>
                            <form method="POST" action="{{ route('sites.members.destroy', [$site, $member]) }}" onsubmit="return confirm('Remove {{ addslashes($member->user->name) }} from {{ addslashes($site->name) }}?')">
                                @csrf
                                @method('DELETE')
                                <x-button type="submit" variant="danger-ghost" size="sm" icon="bx-user-minus" icon-only title="Remove" aria-label="Remove {{ $member->user->name }}" />
                            </form>
                        @else
                            <span class="chip">{{ \App\Models\SiteMember::ROLES[$member->role] ?? $member->role }}</span>
                            @if ($isMe)
                                <form method="POST" action="{{ route('sites.members.destroy', [$site, $member]) }}" onsubmit="return confirm('Leave {{ addslashes($site->name) }}? You’ll lose access until the owner adds you again.')">
                                    @csrf
                                    @method('DELETE')
                                    <x-button type="submit" variant="secondary" size="sm" icon="bx-log-out">Leave</x-button>
                                </form>
                            @endif
                        @endif
                    </li>
                @endforeach
            </ul>

            @if ($members->isEmpty())
                <p class="border-t border-line px-5 py-4 text-sm text-ink-3 sm:px-6">Only the owner has access so far.</p>
            @endif
        </section>

        @if ($canManage)
            <x-card title="Add someone" icon="bx-user-plus" description="They need an account here first. We’ll email them a link to the site.">
                <form method="POST" action="{{ route('sites.members.store', $site) }}" class="space-y-4" x-data="{ role: @js(old('role', 'viewer')), help: @js($roleHelp) }">
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-[1fr_10rem]">
                        <div>
                            <x-input-label for="member_email" value="Email" />
                            <x-text-input id="member_email" name="email" type="email" class="mt-1.5" value="{{ old('email') }}" placeholder="colleague@example.com" required />
                        </div>
                        <div>
                            <x-input-label for="member_role" value="Role" />
                            <select id="member_role" name="role" x-model="role" class="input mt-1.5">
                                @foreach (\App\Models\SiteMember::ROLES as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <p class="field-help !mt-2" x-text="help[role]">{{ $roleHelp['viewer'] }}</p>
                    <x-input-error :messages="$errors->member->all()" />
                    <div class="flex justify-end">
                        <x-primary-button><i class="bx bx-plus text-lg"></i> Add to site</x-primary-button>
                    </div>
                </form>
            </x-card>
        @else
            <div class="flex items-start gap-3 rounded-lg border border-line bg-subtle/50 px-4 py-3 text-sm text-ink-2">
                <i class="bx bx-info-circle mt-px text-lg text-ink-3"></i>
                <p>You’re {{ $myRole === 'editor' ? 'an editor' : 'a viewer' }} on this site. {{ $roleHelp[$myRole] ?? '' }} Only the owner can add or remove people.</p>
            </div>
        @endif
    </x-page>
</x-app-layout>
