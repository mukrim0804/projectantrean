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
            'barber_id.required' => 'Pilih kapster terlebih dahulu.',
            'service_id.required' => 'Pilih jenis layanan terlebih dahulu.',
            'customer_name.required' => 'Nama pelanggan wajib diisi.',
            'customer_name.min' => 'Nama pelanggan minimal 2 karakter.',
            'booking_date.required' => 'Tanggal reservasi wajib dipilih.',
            'booking_date.date_format' => 'Format tanggal harus YYYY-MM-DD.',
            'time_slot.required' => 'Jam operasional wajib dipilih.',
            'time_slot.in' => 'Jam yang dipilih berada di luar jam operasional (10:00–17:00).',
        ];
    }
}
