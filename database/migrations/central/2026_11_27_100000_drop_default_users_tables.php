<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

// Prompt 06 (P04-F5): the Laravel default users and password_reset_tokens tables are replaced by central_users and
// central_password_resets. No environment holds real identities yet (no production deployment exists).
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }

    public function down(): void
    {
        // Not recreated: identities live in central_users from Prompt 06 on.
    }
};
