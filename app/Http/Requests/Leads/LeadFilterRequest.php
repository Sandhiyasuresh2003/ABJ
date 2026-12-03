<?php

namespace App\Http\Requests\Leads;

use App\Models\Lead;
use Illuminate\Foundation\Http\FormRequest;

class LeadFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Lead::class);
    }

    public function rules(): array
    {
        return [
            'mobile' => ['nullable', 'string', 'max:25', 'regex:/^(?=.*[0-9])[0-9+().\s-]+$/'],
            'status' => ['nullable', 'string', 'in:Wanted,Unwanted'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'tab' => ['nullable', 'string', 'in:all,followups,fresh'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ];
    }
}
