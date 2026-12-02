<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class FilterDashboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'wilayah_id' => ['nullable', 'integer', 'exists:wilayah,id'],
            'komunitas_id' => ['nullable', 'integer', 'exists:komunitas_relawan,id'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ];
    }

    public function messages(): array
    {
        return [
            'wilayah_id.integer' => 'Wilayah tidak valid.',
            'wilayah_id.exists' => 'Wilayah yang dipilih tidak ditemukan.',
            'komunitas_id.integer' => 'Komunitas tidak valid.',
            'komunitas_id.exists' => 'Komunitas yang dipilih tidak ditemukan.',
            'date_from.date_format' => 'Tanggal awal harus berformat YYYY-MM-DD.',
            'date_to.date_format' => 'Tanggal akhir harus berformat YYYY-MM-DD.',
            'date_to.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal awal.',
        ];
    }
}
