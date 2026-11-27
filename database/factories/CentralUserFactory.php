<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Identity\Models\CentralUser;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<CentralUser> */
final class CentralUserFactory extends Factory
{
    protected $model = CentralUser::class;

    private static ?string $password = null;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'domain' => 'platform',
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => self::$password ??= Hash::make('correct-horse-battery'),
            'status' => 'active',
        ];
    }

    public function governance(): self
    {
        return $this->state(['domain' => 'governance']);
    }
}
