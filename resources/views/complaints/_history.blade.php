{{--
    A complaint's history (F22), oldest first: the submission, then every administrator response and status change.
    Rows are only ever added, never edited. $complaint with updates.actor loaded. $forAdmin: administrators see who
    acted; the complainant sees "Administrator". Every text is escaped by {{ }}: nothing typed is shown as HTML.
--}}
@php $forAdmin = $forAdmin ?? false; @endphp
<ol class="complaint-history">
    @foreach ($complaint->updates as $update)
        <li @class(['complaint-history__item', 'complaint-history__item--'.$update->to_status])>
            <p class="cluster">
                <strong>
                    @if ($update->isSubmission())
                        {{ __('Complaint sent') }}
                    @elseif ($update->changedStatus())
                        {{ __('Status changed: :from → :to', ['from' => \App\Models\Complaint::labelFor($update->from_status), 'to' => \App\Models\Complaint::labelFor($update->to_status)]) }}
                    @else
                        {{ __('Response added') }}
                    @endif
                </strong>
                <span class="t-muted">
                    @if ($update->isSubmission())
                        {{ $forAdmin ? $update->actor->name : __('You') }}
                    @else
                        {{ $forAdmin ? __('Administrator: :name', ['name' => $update->actor->name]) : __('Administrator') }}
                    @endif
                </span>
            </p>
            @if ($update->response !== null)
                <div class="complaint-history__response">
                    <p class="t-caption t-muted">{{ __('Response to the complainant') }}</p>
                    <p class="job-text job-text--lines">{{ $update->response }}</p>
                </div>
            @endif
            <p class="t-caption t-muted">{{ $update->created_at->timezone(\App\Models\FarmJob::TIMEZONE)->translatedFormat('j M Y, g:i a') }}</p>
        </li>
    @endforeach
</ol>
