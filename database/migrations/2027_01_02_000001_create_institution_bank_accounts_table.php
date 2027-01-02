<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institution_bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('label', 120)->nullable();
            $table->string('bank_name');
            $table->string('account_name');
            $table->string('account_number', 30);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['institution_id', 'is_active']);
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->foreignId('institution_bank_account_id')
                ->nullable()
                ->after('bank_name')
                ->constrained('institution_bank_accounts')
                ->nullOnDelete();
        });

        $this->backfillExistingInvoiceAccounts();
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('institution_bank_account_id');
        });

        Schema::dropIfExists('institution_bank_accounts');
    }

    private function backfillExistingInvoiceAccounts(): void
    {
        $existingInvoices = DB::table('invoices')
            ->select(['id', 'institution_id', 'bank_name', 'account_name', 'account_number'])
            ->whereNotNull('institution_id')
            ->where(function ($query): void {
                $query->where(fn ($q) => $q->whereNotNull('bank_name')->where('bank_name', '!=', ''))
                    ->orWhere(fn ($q) => $q->whereNotNull('account_name')->where('account_name', '!=', ''))
                    ->orWhere(fn ($q) => $q->whereNotNull('account_number')->where('account_number', '!=', ''));
            })
            ->orderBy('id')
            ->get();

        if ($existingInvoices->isEmpty()) {
            return;
        }

        $accountMap = [];
        $institutionHasDefault = [];
        $now = now();

        foreach ($existingInvoices as $invoice) {
            $bankName = trim((string) ($invoice->bank_name ?? ''));
            $accountName = trim((string) ($invoice->account_name ?? ''));
            $accountNumber = trim((string) ($invoice->account_number ?? ''));

            if ($bankName === '' && $accountName === '' && $accountNumber === '') {
                continue;
            }

            $key = implode('|', [
                (int) $invoice->institution_id,
                strtolower($bankName),
                strtolower($accountName),
                strtolower($accountNumber),
            ]);

            if (! isset($accountMap[$key])) {
                $instId = (int) $invoice->institution_id;
                $isDefault = ! isset($institutionHasDefault[$instId]);
                $institutionHasDefault[$instId] = true;

                $accountMap[$key] = DB::table('institution_bank_accounts')->insertGetId([
                    'institution_id' => $instId,
                    'label' => null,
                    'bank_name' => $bankName !== '' ? $bankName : 'Bank',
                    'account_name' => $accountName !== '' ? $accountName : 'Institution Account',
                    'account_number' => $accountNumber !== '' ? $accountNumber : 'N/A',
                    'is_default' => $isDefault,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('invoices')
                ->where('id', $invoice->id)
                ->update(['institution_bank_account_id' => $accountMap[$key]]);
        }
    }
};
