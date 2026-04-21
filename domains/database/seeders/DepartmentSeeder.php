<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Department;

class DepartmentSeeder extends Seeder
{
    public function run()
    {
        $departments = [
            'Engineering',
            'Design',
            'Marketing',
            'Product Management',
            'Sales',
            'Human Resources',
            'Finance',
            'Operations',
            'Content',
            'Data Science',
            'Customer Support',
            'Legal',
            'Executive'
        ];

        foreach ($departments as $name) {
            Department::firstOrCreate(['name' => $name]);
        }
    }
}
