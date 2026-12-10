<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebsiteSetting extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'key',
        'value',
    ];

    /**
     * Determine whether students are allowed to submit manual invoice payments.
     */
    public static function allowsManualInvoicePayment(): bool
    {
        $value = static::query()
            ->where('key', 'allow_manual_invoice_payment')
            ->value('value');

        if ($value === null) {
            return true;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
