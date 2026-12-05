<?php

namespace App\Rules;

use App\Models\KataTerlarang;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class TidakMengandungKataTerlarang implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ditemukan = KataTerlarang::temukanDalam(is_string($value) ? $value : null);

        if ($ditemukan !== []) {
            $fail('Isian mengandung kata yang tidak diperkenankan: ' . implode(', ', $ditemukan) . '.');
        }
    }
}
