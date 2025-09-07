<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;


class BulkDeliveryReportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->tokenCan('read-deliveries');
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'status' => 'sometimes|string|in:Delivered,In Transit,Out For Delivery,Picked,Verified',
            'date_from' => 'sometimes|date|before_or_equal:today',
            'date_to' => 'sometimes|date|after_or_equal:date_from|before_or_equal:today',
            'event_type' => 'sometimes|string|in:delivered,collected',
            'shipment_type' => 'sometimes|string|in:inbound,outbound',
            'sla_status' => 'sometimes|string|in:within_sla,out_of_sla',
            'limit' => 'sometimes|integer|min:1|max:100',
            'page' => 'sometimes|integer|min:1'
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'date_from.before_or_equal' => 'Date from cannot be in the future',
            'date_to.before_or_equal' => 'Date to cannot be in the future',
            'date_to.after_or_equal' => 'Date to must be after or equal to date from',
            'limit.max' => 'Maximum limit is 100 records per request',
            'event_type.in' => 'Event type must be either "delivered" or "collected"',
            'sla_status.in' => 'SLA status must be either "within_sla" or "out_of_sla"'
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // Validate date range is not too large (prevent performance issues)
            if ($this->has(['date_from', 'date_to'])) {
                $dateFrom = \Carbon\Carbon::parse($this->date_from);
                $dateTo = \Carbon\Carbon::parse($this->date_to);

                if ($dateTo->diffInDays($dateFrom) > 90) {
                    $validator->errors()->add('date_range', 'Date range cannot exceed 90 days');
                }
            }
        });
    }
}
