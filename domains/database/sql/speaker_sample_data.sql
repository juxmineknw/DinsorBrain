-- =============================================
-- SQL Sample Data for Speaker Profile System
-- สำหรับใส่ข้อมูลตัวอย่างใน Database
-- =============================================

-- =============================================
-- 1. SPEAKER CATEGORIES (หมวดหมู่ Speaker)
-- หมายเหตุ: ถ้ามีข้อมูลอยู่แล้ว ให้ข้ามส่วนนี้
-- =============================================
INSERT INTO speaker_categories (name, slug, description, bg, color, created_at, updated_at) VALUES
('วิทยากร', 'speakers', 'วิทยากรและผู้บรรยาย', 'bg-blue-100', 'text-blue-500', NOW(), NOW()),
('ทีมงาน', 'team', 'สมาชิกในทีมและพนักงาน', 'bg-green-100', 'text-green-500', NOW(), NOW()),
('ผู้เชี่ยวชาญ', 'experts', 'ผู้เชี่ยวชาญด้านต่างๆ', 'bg-purple-100', 'text-purple-500', NOW(), NOW());

-- =============================================
-- 2. SPEAKERS (ข้อมูล Speaker หลัก - Overview)
-- หมายเหตุ: เปลี่ยน category_id ให้ตรงกับ id ที่มีอยู่จริงในตาราง speaker_categories
-- =============================================
INSERT INTO speakers (category_id, name, nickname, role, organization, location, email, phone, bio, topics, skills, avatar, cover, intro_video, social, created_at, updated_at) VALUES
(1, 'ดร. สมชาย ใจดี', 'อาจารย์หมู', 'Senior Software Architect', 'Dinsor Design Co., Ltd.', 'กรุงเทพมหานคร', 'somchai@dinsordesign.com', '081-234-5678', 
'ดร. สมชาย มีประสบการณ์กว่า 15 ปีในด้าน Software Development และ System Architecture เชี่ยวชาญด้าน Cloud Computing, Microservices และ DevOps

เป็นวิทยากรประจำให้กับองค์กรชั้นนำหลายแห่ง และเป็นผู้เขียนหนังสือ "Modern Software Architecture" ที่ได้รับความนิยมในวงการ IT

ปัจจุบันดำรงตำแหน่ง Senior Architect และเป็นที่ปรึกษาด้าน Digital Transformation ให้กับหลายองค์กร',
'Cloud Computing, Microservices, DevOps, System Design, Architecture Patterns',
'PHP, Laravel, Vue.js, Docker, Kubernetes, AWS, Azure',
NULL, NULL, NULL,
'{"linkedin": "https://linkedin.com/in/somchai", "twitter": "https://twitter.com/somchai", "website": "https://somchai.dev"}',
NOW(), NOW()),

(2, 'คุณมาลี สวยงาม', 'พี่มาลี', 'UX/UI Designer Lead', 'Dinsor Design Co., Ltd.', 'กรุงเทพมหานคร', 'malee@dinsordesign.com', '082-345-6789',
'คุณมาลี เป็นนักออกแบบ UX/UI มืออาชีพ มีประสบการณ์มากกว่า 10 ปีในการออกแบบ Digital Products

มีผลงานออกแบบแอปพลิเคชันให้กับบริษัทชั้นนำทั้งในและต่างประเทศ

เชี่ยวชาญในการทำ User Research, Design System และ Design Thinking Workshop',
'UX Design, UI Design, Design System, User Research, Design Thinking',
'Figma, Adobe XD, Sketch, Prototyping, Usability Testing',
NULL, NULL, NULL,
'{"linkedin": "https://linkedin.com/in/malee", "website": "https://malee-design.com"}',
NOW(), NOW()),

(3, 'คุณวิชัย เก่งกาจ', 'พี่เก่ง', 'Full Stack Developer', 'Dinsor Design Co., Ltd.', 'เชียงใหม่', 'wichai@dinsordesign.com', '083-456-7890',
'คุณวิชัย เป็น Full Stack Developer ที่มีความเชี่ยวชาญทั้ง Frontend และ Backend

มีประสบการณ์พัฒนาเว็บแอปพลิเคชันมากกว่า 8 ปี

ชอบแบ่งปันความรู้และเขียนบทความเกี่ยวกับ Web Development',
'Frontend Development, Backend Development, API Design, Performance Optimization',
'React, Vue.js, Node.js, Laravel, PostgreSQL, Redis',
NULL, NULL, NULL,
'{"linkedin": "https://linkedin.com/in/wichai", "twitter": "https://twitter.com/wichai_dev"}',
NOW(), NOW());

-- =============================================
-- 3. SPEAKER SESSIONS (เซสชั่น/การสอน)
-- หมายเหตุ: เปลี่ยน speaker_id ให้ตรงกับ id ของ speaker ที่เพิ่งสร้าง
-- ใช้คำสั่ง SELECT id FROM speakers เพื่อดู id ที่ถูกต้อง
-- =============================================

-- ดึง speaker_id จริงจากชื่อ (ให้แทนค่า @speaker1, @speaker2, @speaker3 ด้วย id จริง)
-- หรือรันคำสั่งนี้ทีละส่วน โดยใส่ speaker_id ที่ถูกต้อง

-- Sessions สำหรับ Speaker คนที่ 1
INSERT INTO speaker_sessions (speaker_id, title, description, type, session_date, duration_minutes, location, platform, attendees_count, recording_url, materials_url, cover_image, status, created_at, updated_at) VALUES
-- เปลี่ยน speaker_id ให้ตรงกับ id ของ ดร. สมชาย
((SELECT id FROM speakers WHERE email = 'somchai@dinsordesign.com' LIMIT 1), 'Introduction to Microservices Architecture', 'เรียนรู้หลักการและแนวคิดของ Microservices Architecture ตั้งแต่พื้นฐานจนถึงการนำไปใช้จริง', 'workshop', '2026-02-15 09:00:00', 180, 'ห้องประชุม A1 อาคาร Dinsor Tower', 'On-site', 45, NULL, NULL, NULL, 'upcoming', NOW(), NOW()),
((SELECT id FROM speakers WHERE email = 'somchai@dinsordesign.com' LIMIT 1), 'Docker & Kubernetes Fundamentals', 'การใช้งาน Docker และ Kubernetes สำหรับ Container Orchestration', 'training', '2026-01-20 13:00:00', 240, NULL, 'Zoom', 120, 'https://youtube.com/watch?v=example1', 'https://drive.google.com/file/docker-k8s', NULL, 'completed', NOW(), NOW()),
((SELECT id FROM speakers WHERE email = 'somchai@dinsordesign.com' LIMIT 1), 'Cloud Architecture Best Practices', 'แนวทางปฏิบัติที่ดีในการออกแบบระบบบน Cloud', 'webinar', '2025-12-10 14:00:00', 90, NULL, 'Microsoft Teams', 200, 'https://youtube.com/watch?v=example2', NULL, NULL, 'completed', NOW(), NOW()),
((SELECT id FROM speakers WHERE email = 'somchai@dinsordesign.com' LIMIT 1), 'System Design Interview Prep', 'เตรียมตัวสำหรับการสัมภาษณ์งาน System Design', 'lecture', '2025-11-05 10:00:00', 120, 'มหาวิทยาลัยเกษตรศาสตร์', 'On-site', 80, NULL, NULL, NULL, 'completed', NOW(), NOW()),

-- Sessions สำหรับ Speaker คนที่ 2
((SELECT id FROM speakers WHERE email = 'malee@dinsordesign.com' LIMIT 1), 'UX Research Methods Workshop', 'เรียนรู้เทคนิคการทำ User Research แบบมืออาชีพ', 'workshop', '2026-02-20 09:00:00', 360, 'Co-working Space Central World', 'On-site', 25, NULL, NULL, NULL, 'upcoming', NOW(), NOW()),
((SELECT id FROM speakers WHERE email = 'malee@dinsordesign.com' LIMIT 1), 'Design System Fundamentals', 'สร้าง Design System ที่มีประสิทธิภาพสำหรับทีม', 'training', '2026-01-25 10:00:00', 180, NULL, 'Zoom', 50, NULL, 'https://figma.com/file/design-system', NULL, 'upcoming', NOW(), NOW()),
((SELECT id FROM speakers WHERE email = 'malee@dinsordesign.com' LIMIT 1), 'Figma Advanced Techniques', 'เทคนิคขั้นสูงในการใช้งาน Figma', 'webinar', '2025-12-15 14:00:00', 120, NULL, 'Google Meet', 150, 'https://youtube.com/watch?v=figma-adv', NULL, NULL, 'completed', NOW(), NOW()),

-- Sessions สำหรับ Speaker คนที่ 3
((SELECT id FROM speakers WHERE email = 'wichai@dinsordesign.com' LIMIT 1), 'Vue.js 3 Composition API', 'เรียนรู้การใช้งาน Composition API ใน Vue.js 3', 'workshop', '2026-03-01 09:00:00', 240, NULL, 'Zoom', NULL, NULL, NULL, NULL, 'upcoming', NOW(), NOW()),
((SELECT id FROM speakers WHERE email = 'wichai@dinsordesign.com' LIMIT 1), 'Building RESTful APIs with Laravel', 'การสร้าง RESTful API ด้วย Laravel', 'training', '2025-12-20 10:00:00', 180, 'สำนักงาน Dinsor Design เชียงใหม่', 'On-site', 30, 'https://youtube.com/watch?v=laravel-api', 'https://github.com/wichai/laravel-api-course', NULL, 'completed', NOW(), NOW());

-- =============================================
-- 4. SPEAKER EVENTS (อีเวนท์ที่เข้าร่วม)
-- =============================================
INSERT INTO speaker_events (speaker_id, event_name, description, role, session_title, event_date, event_end_date, location, venue, organizer, event_url, cover_image, photos, status, created_at, updated_at) VALUES
-- Events สำหรับ Speaker คนที่ 1
((SELECT id FROM speakers WHERE email = 'somchai@dinsordesign.com' LIMIT 1), 'Tech Summit Thailand 2026', 'งานประชุมเทคโนโลยีที่ใหญ่ที่สุดในประเทศไทย', 'keynote', 'The Future of Cloud Architecture in Thailand', '2026-03-15', '2026-03-17', 'กรุงเทพมหานคร', 'BITEC Bangna', 'Thai Tech Association', 'https://techsummit.th/2026', NULL, NULL, 'upcoming', NOW(), NOW()),
((SELECT id FROM speakers WHERE email = 'somchai@dinsordesign.com' LIMIT 1), 'DevOps Day Bangkok 2026', 'งาน DevOps Community ประจำปี', 'panelist', 'DevOps Culture in Enterprise', '2026-02-28', NULL, 'กรุงเทพมหานคร', 'True Digital Park', 'DevOps Thailand', 'https://devopsday.bkk', NULL, NULL, 'upcoming', NOW(), NOW()),
((SELECT id FROM speakers WHERE email = 'somchai@dinsordesign.com' LIMIT 1), 'AWS re:Invent 2025', 'งาน AWS re:Invent ประจำปี', 'guest', NULL, '2025-12-02', '2025-12-06', 'Las Vegas, USA', 'The Venetian', 'Amazon Web Services', 'https://reinvent.awsevents.com', NULL, '["https://example.com/photo1.jpg", "https://example.com/photo2.jpg"]', 'completed', NOW(), NOW()),
((SELECT id FROM speakers WHERE email = 'somchai@dinsordesign.com' LIMIT 1), 'Thailand Software Engineering Conference', 'งานประชุมวิศวกรซอฟต์แวร์ประเทศไทย', 'workshop_leader', 'Hands-on Microservices with Docker', '2025-10-20', '2025-10-21', 'กรุงเทพมหานคร', 'Centara Grand Hotel', 'Software Park Thailand', 'https://thaisecon.org', NULL, NULL, 'completed', NOW(), NOW()),

-- Events สำหรับ Speaker คนที่ 2
((SELECT id FROM speakers WHERE email = 'malee@dinsordesign.com' LIMIT 1), 'UX Thailand Conference 2026', 'งานประชุม UX/UI Design ที่ใหญ่ที่สุดในภูมิภาค', 'keynote', 'Designing for Accessibility', '2026-04-10', '2026-04-11', 'กรุงเทพมหานคร', 'QSNCC', 'UX Thailand Community', 'https://uxthailand.com/2026', NULL, NULL, 'upcoming', NOW(), NOW()),
((SELECT id FROM speakers WHERE email = 'malee@dinsordesign.com' LIMIT 1), 'Figma Config 2025', 'งาน Figma Config ประจำปี', 'guest', NULL, '2025-11-15', '2025-11-16', 'San Francisco, USA', 'Moscone Center', 'Figma Inc.', 'https://config.figma.com', NULL, NULL, 'completed', NOW(), NOW()),
((SELECT id FROM speakers WHERE email = 'malee@dinsordesign.com' LIMIT 1), 'Design Thinking Workshop Day', 'งาน Workshop Design Thinking สำหรับ Startup', 'workshop_leader', 'Design Sprint in 1 Day', '2025-09-25', NULL, 'กรุงเทพมหานคร', 'AIS Design Center', 'Startup Thailand', 'https://designthinking.th', NULL, NULL, 'completed', NOW(), NOW()),

-- Events สำหรับ Speaker คนที่ 3
((SELECT id FROM speakers WHERE email = 'wichai@dinsordesign.com' LIMIT 1), 'Vue.js Thailand Meetup #15', 'งาน Meetup ชุมชน Vue.js Thailand', 'panelist', 'Vue.js in Production', '2026-02-10', NULL, 'กรุงเทพมหานคร', 'LINE Thailand Office', 'Vue.js Thailand', 'https://vuejs.th/meetup15', NULL, NULL, 'upcoming', NOW(), NOW()),
((SELECT id FROM speakers WHERE email = 'wichai@dinsordesign.com' LIMIT 1), 'Laravel Thailand Conference 2025', 'งานประชุม Laravel ประจำปี', 'workshop_leader', 'Building Scalable APIs', '2025-11-30', NULL, 'เชียงใหม่', 'Maya Lifestyle Shopping Center', 'Laravel Thailand', 'https://laracon.th', NULL, '["https://example.com/laracon1.jpg"]', 'completed', NOW(), NOW()),
((SELECT id FROM speakers WHERE email = 'wichai@dinsordesign.com' LIMIT 1), 'Chiang Mai Developer Meetup', 'งาน Meetup นักพัฒนาเชียงใหม่', 'moderator', NULL, '2025-10-15', NULL, 'เชียงใหม่', 'TCDC Chiang Mai', 'CM Dev Community', 'https://cmdev.meetup.com', NULL, NULL, 'completed', NOW(), NOW());

-- =============================================
-- สรุปโครงสร้างข้อมูล:
-- =============================================
-- 
-- SPEAKERS (ข้อมูลหลัก - แสดงใน Overview):
--   - name, nickname: ชื่อ-นามสกุล และชื่อเล่น
--   - role, organization: ตำแหน่งและองค์กร
--   - location: สถานที่
--   - email, phone: ข้อมูลติดต่อ
--   - bio: ประวัติย่อ/แนะนำตัว
--   - topics: หัวข้อที่เชี่ยวชาญ
--   - skills: ทักษะ
--   - avatar, cover, intro_video: รูปภาพและวิดีโอ
--   - social: ลิงก์ Social Media (JSON)
--
-- SPEAKER_SESSIONS (แสดงในแท็บ Sessions):
--   - title: ชื่อหัวข้อ/Session
--   - description: รายละเอียด
--   - type: ประเภท (workshop, lecture, webinar, training, other)
--   - session_date: วันที่จัด
--   - duration_minutes: ระยะเวลา
--   - location, platform: สถานที่/Platform
--   - attendees_count: จำนวนผู้เข้าร่วม
--   - recording_url, materials_url: ลิงก์บันทึกและเอกสาร
--   - status: สถานะ (upcoming, completed, cancelled)
--
-- SPEAKER_EVENTS (แสดงในแท็บ Events):
--   - event_name: ชื่อ Event
--   - description: รายละเอียด
--   - role: บทบาท (keynote, panelist, workshop_leader, moderator, guest, other)
--   - session_title: ชื่อ Session ที่พูด
--   - event_date, event_end_date: วันที่จัด
--   - location, venue: สถานที่
--   - organizer: ผู้จัดงาน
--   - event_url: ลิงก์ไปงาน
--   - photos: รูปภาพจากงาน (JSON array)
--   - status: สถานะ (upcoming, completed, cancelled)
--
-- =============================================
