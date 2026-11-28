<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    public const SINGLETON_ID = 1;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'company_logo_path',
    ];

    /**
     * Retrieve or initialize the single application-level company settings record.
     */
    public static function singleton(): self
    {
        $existing = self::query()->orderBy('id')->first();

        if ($existing !== null) {
            return $existing;
        }

        $setting = new self([
            'company_logo_path' => null,
        ]);
        $setting->id = self::SINGLETON_ID;
        $setting->save();

        return $setting;
    }
}
