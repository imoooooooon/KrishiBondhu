<?php

namespace App\Http\Requests\WorkerBooking;

use App\Models\FarmJob;
use App\Models\WageOffer;
use Illuminate\Validation\Rule;

/**
 * Wage fields shared by the application form and the counteroffer form (F21).
 * Same money limits as posting a job (F20): taka, decimal(10, 2), more than zero.
 */
trait ValidatesWageTerms
{
    /** @param  string  $when  'required' always, or e.g. 'required_if:action,counter' */
    protected function wageRules(string $when = 'required'): array
    {
        return [
            'amount' => [$when, 'nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'wage_basis' => [$when, 'nullable', Rule::in(FarmJob::WAGE_BASES)],
            'unit_label' => ['nullable', 'required_if:wage_basis,unit', 'string', 'max:50'],
            'task_scope' => ['nullable', Rule::in(WageOffer::TASK_SCOPES)],
        ];
    }

    /** @return array{amount: string, wage_basis: string, unit_label: ?string, task_scope: ?string} */
    public function wageTerms(): array
    {
        return [
            'amount' => (string) $this->validated('amount'),
            'wage_basis' => $this->validated('wage_basis'),
            'unit_label' => $this->validated('unit_label'),
            'task_scope' => $this->validated('task_scope'),
        ];
    }

    protected function wageMessages(): array
    {
        return [
            'amount.gt' => __('The wage must be more than zero.'),
            'amount.decimal' => __('Enter the wage in taka, with at most two decimal places.'),
            'unit_label.required_if' => __('Say what is counted for a unit wage, for example bag, maund or bigha.'),
        ];
    }

    protected function wageAttributes(): array
    {
        return [
            'amount' => __('wage'),
            'wage_basis' => __('wage basis'),
            'unit_label' => __('unit'),
            'task_scope' => __('who the task amount is for'),
        ];
    }
}
