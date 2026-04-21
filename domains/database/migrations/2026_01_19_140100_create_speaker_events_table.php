<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('speaker_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('speaker_id')->constrained('speakers')->onDelete('cascade');
            $table->string('event_name'); // ชื่อ Event
            $table->text('description')->nullable(); // รายละเอียด
            $table->enum('role', ['keynote', 'panelist', 'workshop_leader', 'moderator', 'guest', 'other'])->default('guest'); // บทบาท
            $table->string('session_title')->nullable(); // ชื่อ Session ที่พูด (ถ้ามี)
            $table->date('event_date'); // วันที่จัด
            $table->date('event_end_date')->nullable(); // วันสิ้นสุด (สำหรับ multi-day events)
            $table->string('location')->nullable(); // สถานที่
            $table->string('venue')->nullable(); // ชื่อสถานที่จัดงาน
            $table->string('organizer')->nullable(); // ผู้จัดงาน
            $table->string('event_url')->nullable(); // ลิงก์ไปงาน
            $table->string('cover_image')->nullable(); // รูปปก
            $table->json('photos')->nullable(); // รูปภาพจากงาน (array of URLs)
            $table->enum('status', ['upcoming', 'completed', 'cancelled'])->default('upcoming'); // สถานะ
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('speaker_events');
    }
};
