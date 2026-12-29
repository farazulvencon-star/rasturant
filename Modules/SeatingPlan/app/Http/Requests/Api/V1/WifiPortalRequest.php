<?php

namespace Modules\SeatingPlan\Http\Requests\Api\V1;

use Modules\Core\Http\Requests\Request;

class WifiPortalRequest extends Request
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'mac' => ['required', 'string', 'regex:/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/'],
            'minutes' => [$this->isMethod('post') ? 'required' : 'exclude', 'integer'],
            'spot' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * Normalize the address before it becomes the device's identity.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['mac' => strtoupper(str_replace('-', ':', (string) $this->input('mac')))]);
    }

    /** {@inheritDoc} */
    protected function availableAttributes(): string
    {
        return 'seatingplan::attributes.table_hub';
    }
}
