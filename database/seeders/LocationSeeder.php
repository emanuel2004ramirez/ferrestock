<?php

namespace Database\Seeders;

use App\FerreStock\BinService;
use App\Models\Location;
use App\Models\StorageBin;
use Database\Seeders\Concerns\SeedsBusinessData;
use Illuminate\Database\Seeder;

/** Tienda, bodegas y sus posiciones físicas pasillo-estante-nivel-posición. */
class LocationSeeder extends Seeder
{
    use SeedsBusinessData;

    public function run(BinService $bins): void
    {
        $data = require database_path('seeders/data/catalogs.php');

        $this->asAdmin(function () use ($data, $bins): void {
            foreach ($data['locations'] as $fields) {
                $location = $this->ensureRecord(Location::class, $fields);
                if ($location === null) {
                    $this->warn("La ubicación {$fields['code']} está inactiva o en la papelera; se omite.");

                    continue;
                }
                $existing = StorageBin::withTrashed()->where('location_id', $location)->pluck('code')->flip();
                foreach (['A', 'B', 'C'] as $aisle) {
                    foreach (['01', '02', '03', '04'] as $shelf) {
                        foreach (['01', '02'] as $level) {
                            foreach (['01', '02'] as $position) {
                                if (! $existing->has("{$aisle}-{$shelf}-{$level}-{$position}")) {
                                    $bins->create($location, compact('aisle', 'shelf', 'level', 'position'));
                                }
                            }
                        }
                    }
                }
            }
        });
    }
}
