<?php

namespace Modules\User\Http\Requests\Api\V1;

use Modules\Core\Http\Requests\Request;
use Modules\User\Rules\Username;

class UpdateProfileRequest extends Request
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $userId = auth()->id();

        return [
            'name' => 'required|string|max:255',
            'username' => [
                'bail',
                'required',
                'string',
                'max:255',
                new Username,
                "unique:users,username,$userId",
            ],
            'email' => "bail|required|email:rfc|max:50|unique:users,email,$userId",
            'profile_photo' => 'nullable|file|image|mimes:jpeg,jpg,png,webp|max:5120',
            'remove_profile_photo' => 'nullable|boolean',
        ];
    }

    /** {@inheritDoc} */
    protected function availableAttributes(): string
    {
        return 'user::attributes.users';
    }
}
