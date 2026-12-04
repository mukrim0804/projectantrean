<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $slots = (array) config('booking.operational_slots', ['10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00', '17:00']);

        return [
            'barber_id' => ['required', 'integer', 'min:1'],
            'service_id' => ['required', 'integer', 'min:1'],
            'customer_name' => ['required', 'string', 'min:2', 'max:60'],
            'booking_date' => ['required', 'date_format:Y-m-d'],
            'time_slot' => ['required', 'string', Rule::in($slots)],
            'request_tag' => ['nullable', 'string', 'max:24'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'barber_id.required' => __('booking.validation.barber_required'),
            'service_id.required' => __('booking.validation.service_required'),
            'customer_name.required' => __('booking.validation.customer_required'),
            'customer_name.min' => __('booking.validation.customer_min'),
            'booking_date.required' => __('booking.validation.date_required'),
            'booking_date.date_format' => __('booking.validation.date_format'),
            'time_slot.required' => __('booking.validation.slot_required'),
            'time_slot.in' => __('booking.validation.slot_in'),
        ];
    }
}
