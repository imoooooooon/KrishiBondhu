{{--
    Wage fields for applying and for counteroffers (F21). Validated by ValidatesWageTerms.
    $amount, $basis, $unit, $scope: starting values (the job's advertised wage, or the offer being countered).
    $group: true when the application is (or may be) for a group, so the task-scope choice is shown.
    public/js/farm-jobs.js hides the unit and task-scope fields when they do not apply; without JavaScript they stay visible.
--}}
@php
    $group = $group ?? false;
@endphp
<div class="grid-2">
    <x-ui.select name="wage_basis" :label="__('Wage basis')" :options="\App\Models\FarmJob::wageBasisLabels()" :value="$basis"
        data-wage-basis required />

    <x-ui.field name="amount" type="number" :label="__('Wage')" :value="$amount" prefix="৳"
        :hint="__('Daily and unit wages are per worker.')" min="0.01" max="99999999.99" step="0.01" inputmode="decimal" required />
</div>

<div data-unit-label-field>
    <x-ui.field name="unit_label" :label="__('Unit')" :value="$unit" maxlength="50"
        :hint="__('Only for unit-based wages: what is counted, like bag, maund or bigha')" />
</div>

@if ($group)
    <fieldset class="fieldset" data-task-scope-field>
        <legend class="field__label">{{ __('For a task wage, who is the amount for?') }}</legend>
        @foreach (\App\Models\WageOffer::taskScopeLabels() as $value => $label)
            <x-ui.checkbox type="radio" name="task_scope" :value="$value" :label="$label"
                :checked="($scope ?? \App\Models\WageOffer::SCOPE_PER_WORKER) === $value" />
        @endforeach
        @error('task_scope')<p class="field__error"><x-ui.icon name="circle-alert" size="16" />{{ $message }}</p>@enderror
    </fieldset>
@endif
