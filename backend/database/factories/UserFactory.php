<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'role' => 'caissier',
            'telephone' => (string) fake()->unique()->numberBetween(90000100, 99999999),
            'password' => static::$password ??= Hash::make('password'),
            'actif' => true,
        ];
    }
}
