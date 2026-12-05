{{-- Application status badge (F21). Text is always shown, never colour alone. --}}
<x-ui.badge :tone="$application->statusTone()">{{ $application->statusLabel() }}</x-ui.badge>
