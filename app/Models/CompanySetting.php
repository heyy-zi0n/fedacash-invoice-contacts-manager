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
        return self::query()->firstOrCreate(
            ['id' => self::SINGLETON_ID],
            ['company_logo_path' => null]
        );
    }
}
