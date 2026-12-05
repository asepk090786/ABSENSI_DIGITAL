<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KataTerlarang extends Model
{
    protected $table = 'kata_terlarang';

    protected $fillable = ['kata'];

    /**
     * Cari kata terlarang yang muncul sebagai kata utuh (tidak case-sensitive).
     *
     * @return array<int, string>
     */
    public static function temukanDalam(?string $teks): array
    {
        if ($teks === null || trim($teks) === '') {
            return [];
        }

        return static::query()
            ->orderBy('kata')
            ->pluck('kata')
            ->filter(fn (string $kata) => preg_match(
                '/(?<!\pL)' . preg_quote($kata, '/') . '(?!\pL)/iu',
                $teks
            ))
            ->values()
            ->all();
    }
}
