<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class StudentInvoice extends Model
{
    protected static function booted(): void
    {
        static::deleting(function (StudentInvoice $studentInvoice): void {
            DB::transaction(function () use ($studentInvoice): void {
                IdCardRequest::query()
                    ->where('student_invoice_id', $studentInvoice->id)
                    ->update(['student_invoice_id' => null]);

                $paymentIds = $studentInvoice->payments()->pluck('id');
                if ($paymentIds->isNotEmpty()) {
                    Receipt::query()->whereIn('payment_id', $paymentIds)->delete();
                    Payment::query()->whereIn('id', $paymentIds)->delete();
                }
            });
        });
    }

    protected $fillable = [
        'institution_id',
        'student_id',
        'applicant_id',
        'invoice_id',
        'total_amount',
        'amount_paid',
        'balance',
        'status',
    ];

    public function isOrphan(): bool
    {
        if ($this->relationLoaded('invoice')) {
            return $this->getRelation('invoice') === null;
        }

        return ! $this->invoice()->exists();
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
