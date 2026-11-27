<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Identity\Models\SchoolUser;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * School identities. Must be created inside a resolved school (the "tenant" connection has no database otherwise).
 *
 * @extends Factory<SchoolUser>
 */
final class SchoolUserFactory extends Factory
{
    protected $model = SchoolUser::class;

    private static ?string $password = null;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_type' => 'staff',
            'name' => fake()->name(),
            'username' => 'u'.fake()->unique()->numerify('########'),
            'email' => fake()->unique()->safeEmail(),
            'password' => self::$password ??= Hash::make('correct-horse-battery'),
            'status' => 'active',
        ];
    }

    public function student(): self
    {
        return $this->state(['user_type' => 'student']);
    }

    public function parent(): self
    {
        return $this->state(['user_type' => 'parent']);
    }
}
