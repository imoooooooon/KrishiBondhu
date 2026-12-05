{{-- Status badge for a complaint (F22). The text is always shown, never colour alone. --}}
<x-ui.badge :tone="$complaint->statusTone()">{{ $complaint->statusLabel() }}</x-ui.badge>
