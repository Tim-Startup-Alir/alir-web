<?php

namespace App\Http\Requests\Komunitas;

use App\Models\Posko;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class PoskoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        $posko = $this->route('posko');

        return $posko instanceof Posko
            ? Gate::forUser($user)->allows('update', $posko)
            : Gate::forUser($user)->allows('create', Posko::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $minRadius = (int) config('alir.posko.radius_min_m', 100);
        $maxRadius = (int) config('alir.posko.radius_max_m', 10000);

        return [
            'nama' => ['required', 'string', 'max:255'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_m' => ['required', 'integer', "min:{$minRadius}", "max:{$maxRadius}"],
            'pernyataan_luar_cakupan' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $minRadius = (int) config('alir.posko.radius_min_m', 100);
        $maxRadius = (int) config('alir.posko.radius_max_m', 10000);

        return [
            'nama.required' => 'Nama posko wajib diisi.',
            'latitude.required' => 'Latitude posko wajib diisi.',
            'latitude.between' => 'Latitude posko harus di antara -90 dan 90.',
            'longitude.required' => 'Longitude posko wajib diisi.',
            'longitude.between' => 'Longitude posko harus di antara -180 dan 180.',
            'radius_m.required' => 'Radius layanan posko wajib diisi.',
            'radius_m.min' => "Radius layanan posko minimal {$minRadius} meter.",
            'radius_m.max' => "Radius layanan posko maksimal {$maxRadius} meter.",
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->hasAny(['latitude', 'longitude'])) {
                return;
            }

            $posko = new Posko([
                'latitude' => $this->input('latitude'),
                'longitude' => $this->input('longitude'),
            ]);

            if ($posko->diLuarCakupan() && ! $this->boolean('pernyataan_luar_cakupan')) {
                $validator->errors()->add(
                    'pernyataan_luar_cakupan',
                    'Koordinat posko berada di luar 3 kelurahan pilot. Centang pernyataan kesiapan risiko.'
                );
            }
        });
    }
}
