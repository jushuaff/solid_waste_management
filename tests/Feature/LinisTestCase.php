<?php
namespace Tests\Feature;

use App\Models\{Role, User, WasteCategory, Zone};
use Database\Seeders\{ReferenceDataSeeder, RoleSeeder};
use Illuminate\Support\Facades\{Artisan, DB};
use Tests\TestCase;

/**
 * Feature tests run against a separate MongoDB database (phpunit.xml:
 * MONGODB_DATABASE=solid_waste_management_testing) that is dropped before each test.
 */
abstract class LinisTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $name = (string) config('database.connections.mongodb.database');
        if (! str_ends_with($name, '_testing')) {
            $this->fail('Refusing to run: MongoDB database "'.$name.'" is not a *_testing database.');
        }
        DB::connection('mongodb')->getMongoDB()->drop();
        Artisan::call('migrate', ['--force' => true]);
        $this->seed([RoleSeeder::class, ReferenceDataSeeder::class]);
    }

    protected function zone(string $name = 'Purok Test'): Zone
    {
        return Zone::create(['name' => $name, 'description' => 'Test purok', 'is_active' => true]);
    }

    protected function user(string $role, ?Zone $zone = null, ?string $email = null): User
    {
        static $n = 0; $n++;
        return User::create([
            'name' => ucfirst($role).' '.$n,
            'email' => $email ?? $role.$n.'@example.test',
            'password' => 'password-'.$n.'-long-enough',
            'role_id' => (string) Role::where('code', $role)->firstOrFail()->id,
            'zone_id' => $zone ? (string) $zone->id : null,
            'is_active' => true,
        ]);
    }

    protected function category(): WasteCategory
    {
        return WasteCategory::firstOrFail();
    }
}
