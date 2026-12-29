<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Enums\TwoFactorMethod;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    public const PASSWORD = 'correct-horse-battery';

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'موظف تجريبي',
            'name_en' => 'Test Person',
            'email' => fake()->unique()->userName().'@wesalinnovation.sa',
            'personal_email' => fake()->unique()->safeEmail(),
            'gender' => Gender::Male,
            'password' => self::PASSWORD,
            'status' => UserStatus::Active,
            'locale' => 'ar',
            'two_factor_primary' => TwoFactorMethod::Mail,
            'two_factor_secret' => Totp::generateSecret(),
            'two_factor_setup_at' => now(),
            'activated_at' => now(),
        ];
    }

    /** فعّل حسابه ولم يُعدّ التحقق الثنائي بعد. */
    public function withoutTwoFactor(): static
    {
        return $this->state([
            'two_factor_primary' => null,
            'two_factor_secret' => null,
            'two_factor_setup_at' => null,
        ]);
    }

    public function invited(): static
    {
        return $this->withoutTwoFactor()->state([
            'password' => null,
            'status' => UserStatus::Invited,
            'activated_at' => null,
        ]);
    }
}
