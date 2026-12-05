{{--
    Apply for this job (F21), shown at the bottom of the job details page.
    Guest: sign-in prompt. Worker with a live application (own or on a group's roster): a link to it.
    Other workers: the form (POST jobs.applications.store). Leave "Apply as" on "Just me" to apply alone, or choose a
    group you lead, tick the members who will work, and say whether you work too. Only members who ACCEPTED your
    invitation are listed; the server checks this again. Starting wage = the job's advertised wage.
--}}
@php
    $myGroups = $myGroups ?? collect();
    $groupOptions = ['' => __('Just me')] + $myGroups->pluck('name', 'id')->map(fn ($name) => __('Group: :name', ['name' => $name]))->all();
@endphp
@guest
    @if ($job->isAvailable())
        <x-ui.card class="stack">
            <x-slot:title>{{ __('Want this work?') }}</x-slot:title>
            <p>{{ __('Sign in with an agricultural worker account to apply and agree on a wage.') }}</p>
            <div><x-ui.button size="md" icon="log-in" :href="route('login')">{{ __('Sign in') }}</x-ui.button></div>
        </x-ui.card>
    @endif
@endguest

@auth
    @if ($myApplication)
        <x-ui.card class="stack">
            <x-slot:title>{{ __('You have applied for this job') }}</x-slot:title>
            <div class="cluster">
                @include('worker-booking._status', ['application' => $myApplication])
                <x-ui.button size="md" variant="secondary" icon="arrow-right" :href="route('worker.applications.show', $myApplication)">{{ __('Open my application') }}</x-ui.button>
            </div>
        </x-ui.card>
    @elseif ($job->isAvailable() && auth()->user()->can('create', [\App\Models\JobApplication::class, $job]))
        <x-ui.card class="stack" id="apply">
            <x-slot:title>{{ __('Apply for this job') }}</x-slot:title>
            @include('worker-booking._errors', ['title' => __('Your application was not sent.')])

            <form method="POST" action="{{ route('jobs.applications.store', $job) }}" class="stack">
                @csrf

                @if ($myGroups->isNotEmpty())
                    <x-ui.select name="worker_group_id" :label="__('Apply as')" :options="$groupOptions" data-group-select
                        :hint="__('Choose a group you lead to apply for several workers.')" />

                    @foreach ($myGroups as $group)
                        <fieldset class="fieldset" data-group-members="{{ $group->id }}">
                            <legend class="field__label">{{ __('Who from :group will work?', ['group' => $group->name]) }}</legend>
                            <x-ui.checkbox name="leader_works" value="1" :label="__('I will work too')" :checked="true" />
                            @forelse ($group->activeMemberships as $membership)
                                <x-ui.checkbox name="member_ids[]" :value="$membership->worker_id" :label="$membership->worker->name" />
                            @empty
                                <p class="t-callout t-muted">{{ __('No member has accepted your invitation yet.') }}</p>
                            @endforelse
                        </fieldset>
                    @endforeach
                    @error('members')<p class="field__error"><x-ui.icon name="circle-alert" size="16" />{{ $message }}</p>@enderror
                @else
                    <p class="t-callout t-muted">
                        {{ __('You are applying alone.') }}
                        <a href="{{ route('worker.groups.index') }}">{{ __('Lead a group to apply for several workers.') }}</a>
                    </p>
                @endif

                @include('worker-booking._wage-fields', [
                    'amount' => $job->proposed_wage, 'basis' => $job->wage_basis, 'unit' => $job->unit_label,
                    'scope' => null, 'group' => $myGroups->isNotEmpty(),
                ])

                <x-ui.textarea name="note" :label="__('Note for the farmer').' ('.__('optional').')'" rows="2" maxlength="1000"
                    :hint="__('For example: experience, tools you bring, or questions about the work')" />

                <div><x-ui.button type="submit" icon="arrow-right">{{ __('Send application') }}</x-ui.button></div>
            </form>
        </x-ui.card>
    @endif
@endauth
