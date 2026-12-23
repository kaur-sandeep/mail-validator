<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        Plan::query()->firstOrCreate(
            ['slug' => 'starter'],
            ['name' => 'Starter', 'monthly_credits' => 25, 'price_cents' => 0, 'currency' => 'USD', 'is_active' => true],
        );
    }
}