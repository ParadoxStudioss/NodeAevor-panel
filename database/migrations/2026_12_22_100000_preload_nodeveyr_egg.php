<?php

use Database\Seeders\NodeVeyrEggSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        app()->call([app(NodeVeyrEggSeeder::class), 'run']);
    }

    public function down(): void
    {
        // An imported egg may have active servers and operator changes.
    }
};
