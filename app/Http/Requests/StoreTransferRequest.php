<?php

namespace App\Http\Requests;

use App\Enums\TransferDirection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTransferRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'username'    => ['required', 'string', 'exists:players,username'],
            'transfer_no' => ['required', 'string', 'max:64'],
            'amount'      => ['required', 'decimal:0,2', 'gt:0'],
            'direction'   => ['required', Rule::enum(TransferDirection::class)],
        ];
    }
}
