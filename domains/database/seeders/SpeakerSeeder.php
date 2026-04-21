<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class SpeakerSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        DB::table('speakers')->insert([
            'name' => 'Dr. Somchai Innovation',
            'name_th' => 'ดร. สมชาย อินโนเวชั่น',
            'nickname' => 'Chai',
            'nickname_th' => 'ชาย',
            'role' => 'Chief Technology Officer',
            'organization' => 'Next Gen Corp',
            'location' => 'Bangkok, Thailand',
            'bio' => 'User Experience & Technology evangelist with over 15 years of experience in AI and Machine Learning. Passionate about building products that users love.',
            'education' => json_encode([
                ["institution" => "MIT", "degree" => "Ph.D. in Computer Science", "year" => "2015"],
                ["institution" => "Chulalongkorn University", "degree" => "B.Eng. Computer Engineering", "year" => "2010"]
            ]),
            'work_history' => json_encode([
                ["company" => "Silicon Valley Tech", "position" => "Senior AI Researcher", "year" => "2015-2019"],
                ["company" => "Next Gen Corp", "position" => "CTO", "year" => "2019-Present"]
            ]),
            'portfolio' => json_encode([
                ["title" => "National AI Strategy Advisor", "year" => "2023"],
                ["title" => "Smart Hospital Platform", "year" => "2021"]
            ]),
            'experience_year' => 15,
            'email' => 'somchai@example.com',
            'phone' => '081-234-5678',
            'topics' => 'AI, Future of Work, Digital Transformation',
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
    }
}
