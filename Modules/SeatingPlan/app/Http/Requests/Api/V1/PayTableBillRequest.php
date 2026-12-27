<?php

namespace Modules\SeatingPlan\Http\Requests\Api\V1;

use Modules\Core\Http\Requests\Request;

class PayTableBillRequest extends Request
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'name' => 'nullable|string|max:100',
            // EPS accepts only local Bangladeshi mobile numbers.
            'phone' => ['required', 'string', 'regex:/^01[3-9]\d{8}$/'],
        ];
    }

    /** {@inheritDoc} */
    protected function availableAttributes(): string
    {
        return 'seatingplan::attributes.table_hub';
    }
}
