<?php
namespace Database\Seeders;
use App\Models\WasteCategory;
use Illuminate\Database\Seeder;
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        // Zones (puroks) are created by an administrator under Administration → Collection Zones,
        // or by the opt-in demo seeder. No placeholder zone is seeded.
        foreach ([['Residual / Regular','residual','City / Municipality'],
                  ['Reusable / Recyclable','recyclable','Barangay / local partner'],
                  ['Biodegradable / Compostable','biodegradable','Barangay']] as $category){
            WasteCategory::firstOrCreate(['local_label'=>$category[0]],[
                'national_type'=>$category[1],'responsible_office'=>$category[2],'is_active'=>true]);
        }
    }
}
