<?php

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;

class BranchSeeder extends Seeder
{
    /**
     * Mengisi master data 5 cabang operasional PT. Nusantara Logistik.
     *
     * @return void
     */
    public function run(): void
    {
        $branches = [
            [
                'code' => 'JKT',
                'name' => 'Kantor Pusat Jakarta',
                'city' => 'Jakarta',
                'timezone' => 'Asia/Jakarta',
            ],
            [
                'code' => 'BDG',
                'name' => 'Cabang Bandung',
                'city' => 'Bandung',
                'timezone' => 'Asia/Jakarta',
            ],
            [
                'code' => 'SBY',
                'name' => 'Cabang Surabaya',
                'city' => 'Surabaya',
                'timezone' => 'Asia/Jakarta',
            ],
            [
                'code' => 'SMG',
                'name' => 'Cabang Semarang',
                'city' => 'Semarang',
                'timezone' => 'Asia/Jakarta',
            ],
            [
                'code' => 'MDN',
                'name' => 'Cabang Medan',
                'city' => 'Medan',
                'timezone' => 'Asia/Jakarta',
            ],
        ];

        foreach ($branches as $branch) {
            Branch::query()->updateOrCreate(
                ['code' => $branch['code']],
                $branch
            );
        }
    }
}
