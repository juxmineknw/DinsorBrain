<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>รีเซ็ตรหัสผ่าน - DinsorBrain</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: #333;
            margin: 0;
            padding: 0;
            background-color: #f5f5f5;
        }

        .container {
            max-width: 600px;
            margin: 40px auto;
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
        }

        .header {
            background: linear-gradient(135deg, #f97316, #ea580c);
            color: white;
            padding: 30px;
            text-align: center;
        }

        .header h1 {
            margin: 0;
            font-size: 28px;
        }

        .content {
            padding: 40px 30px;
        }

        .greeting {
            font-size: 18px;
            color: #333;
            margin-bottom: 20px;
        }

        .message {
            color: #666;
            margin-bottom: 30px;
        }

        .button {
            display: inline-block;
            background: linear-gradient(135deg, #f97316, #ea580c);
            color: white !important;
            text-decoration: none;
            padding: 14px 40px;
            border-radius: 50px;
            font-weight: bold;
            font-size: 16px;
        }

        .button-container {
            text-align: center;
            margin: 30px 0;
        }

        .warning {
            background: #fff8e1;
            border-left: 4px solid #ffc107;
            padding: 15px;
            margin: 20px 0;
            border-radius: 0 8px 8px 0;
            font-size: 14px;
            color: #856404;
        }

        .footer {
            background: #f9fafb;
            padding: 20px 30px;
            text-align: center;
            font-size: 12px;
            color: #999;
            border-top: 1px solid #eee;
        }

        .link-text {
            word-break: break-all;
            font-size: 12px;
            color: #999;
            margin-top: 20px;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <h1>🧠 DinsorBrain</h1>
        </div>
        <div class="content">
            <p class="greeting">สวัสดีคุณ {{ $user->name }},</p>
            <p class="message">
                เราได้รับคำขอรีเซ็ตรหัสผ่านสำหรับบัญชีของคุณ<br>
                กรุณาคลิกปุ่มด้านล่างเพื่อตั้งรหัสผ่านใหม่
            </p>

            <div class="button-container">
                <a href="{{ $resetUrl }}" class="button">ตั้งรหัสผ่านใหม่</a>
            </div>

            <div class="warning">
                ⏰ ลิงก์นี้จะหมดอายุภายใน <strong>{{ $expireMinutes }} นาที</strong><br>
                หากคุณไม่ได้ขอรีเซ็ตรหัสผ่าน กรุณาเพิกเฉยต่ออีเมลนี้
            </div>

            <p class="link-text">
                หากปุ่มไม่ทำงาน กรุณาคัดลอกลิงก์นี้ไปวางในเบราว์เซอร์:<br>
                {{ $resetUrl }}
            </p>
        </div>
        <div class="footer">
            © {{ date('Y') }} DinsorBrain. All rights reserved.<br>
            อีเมลนี้ส่งโดยอัตโนมัติ กรุณาอย่าตอบกลับ
        </div>
    </div>
</body>

</html>