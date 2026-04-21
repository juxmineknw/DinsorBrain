<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\CreativeCategory;

class CreativeCategorySeeder extends Seeder
{
    public function run()
    {
        // ข้อมูลที่ต้องการ Seed
        $categories = [
            ['name' => 'Templates', 'slug' => 'templates', 'icon' => 'Layout', 'color' => 'text-purple-500', 'bg' => 'bg-purple-50'],
            ['name' => 'Social Canvas', 'slug' => 'social', 'icon' => 'Smartphone', 'color' => 'text-pink-500', 'bg' => 'bg-pink-50'],
            ['name' => 'Logos', 'slug' => 'logos', 'icon' => 'Hexagon', 'color' => 'text-orange-500', 'bg' => 'bg-orange-50'],
            ['name' => 'Fonts', 'slug' => 'fonts', 'icon' => 'Type', 'color' => 'text-gray-600', 'bg' => 'bg-gray-50'],
            ['name' => 'Documents', 'slug' => 'docs', 'icon' => 'FileText', 'color' => 'text-blue-500', 'bg' => 'bg-blue-50'],
            ['name' => 'Images', 'slug' => 'images', 'icon' => 'ImageIcon', 'color' => 'text-green-500', 'bg' => 'bg-green-50'],
        ];

        foreach ($categories as $category) {
            // ใช้ updateOrCreate เพื่อแก้ปัญหาข้อมูลซ้ำ
            // ความหมาย: ค้นหาด้วย slug ถ้าเจอให้อัปเดตข้อมูล ถ้าไม่เจอให้สร้างใหม่
            CreativeCategory::updateOrCreate(
                ['slug' => $category['slug']], 
                $category
            );
        }
    }
}