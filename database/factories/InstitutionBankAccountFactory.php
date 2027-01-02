<?php

namespace Database\Factories;

use App\Models\Institution;
use App\Models\InstitutionBankAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InstitutionBankAccount>
 */
class InstitutionBankAccountFactory extends Factory
{
    protected $model = InstitutionBankAccount::class;

    public function definition(): array
    {
        return [
            'institution_id' => Institution::factory(),
            'label' => fake()->optional()->randomElement(['Tuition Account', 'Exam Fees Account', 'General Fees']),
            'bank_name' => fake()->randomElement(['Zenith Bank', 'Access Bank', 'First Bank', 'UBA', 'GTBank']),
            'account_name' => fake()->company().' Fees Account',
            'account_number' => fake()->numerify('##########'),
            'is_default' => false,
            'is_active' => true,
        ];
    }
}
