<?php
require_once 'config/config.php';

 $success = '';
 $error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // =============================================
    // 1. تنظيف وجلب المدخلات
    // =============================================
    $bac_number = trim(clean_input($_POST['bac_number'] ?? ''));
    $bac_year   = trim(clean_input($_POST['bac_year']   ?? ''));
    $email      = trim(clean_input($_POST['email']      ?? ''));

    // =============================================
    // 2. التحقق الأوّلي من صحة المدخلات
    // =============================================
    if (empty($bac_number) || empty($bac_year) || empty($email)) {
        $error = 'جميع الحقول المطلوبة يجب أن تُملأ.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'صيغة البريد الإلكتروني غير صحيحة.';

    } elseif (!preg_match('/^\d{4}$/', $bac_year) ||
              (int)$bac_year < 1950 ||
              (int)$bac_year > (int)date('Y')) {
        $error = 'سنة البكالوريا غير صحيحة؛ يرجى إدخال سنة رباعية صحيحة.';

    } else {

        // =============================================
        // 3. البحث في قاعدة البيانات (البحث بالرقم، السنة، والبريد)
        // =============================================
        $stmt = $conn->prepare(
            "SELECT id, email, prenom_ar, nom_ar
               FROM students
              WHERE bac_number = ?
                AND bac_year   = ?
                AND email      = ?
              LIMIT 1"
        );
        $stmt->execute([$bac_number, $bac_year, $email]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($student) {

            // =============================================
            // 4. توليد رمز استعادة فريد (Token)
            // =============================================
            $token   = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', strtotime('+24 hours'));

            // =============================================
            // 5. حفظ الرمز في قاعدة البيانات
            // =============================================
            $update = $conn->prepare(
                "UPDATE students
                    SET reset_token   = ?,
                        reset_expires = ?
                  WHERE id = ?"
            );
            $update->execute([$token, $expires, $student['id']]);

            // =============================================
            // 6. إعداد رسالة البريد الإلكتروني
            // =============================================
            // $resetLink = SITE_URL . '/reset_password.php?token=' . $token;

            $subject = 'إعادة تعيين كلمة مرور البريد الجامعي';
            $message = "
                <html dir='rtl'>
                <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
                    <div style='max-width: 600px; margin: auto; border: 1px solid #eee; padding: 20px;'>
                        <h2 style='color: #4a90e2;'>مرحباً: {$student['prenom_ar']} / {$student['nom_ar']}</h2>
                        <p>لقد تلقينا طلباً لإعادة تعيين كلمة المرور الخاصة بحسابك الجامعي
                           المرتبط برقم البكالوريا: <b>{$bac_number}</b>.</p>
                        <hr style='border: 0; border-top: 1px solid #eee;'>
                        <p style='font-size: 12px; color: #777;'>مركز الأنظمة والشبكات - جامعة الوادي</p>
                    </div>
                </body>
                </html>
            ";

            // =============================================
            // 7. إرسال البريد الإلكتروني
            // =============================================
            if (send_email($student['email'], $subject, $message)) {
                $success = 'تم إرسال رابط إعادة تعيين كلمة المرور إلى بريدك الإلكتروني المسجل لدينا.';
            } else {
                $error = 'حدث خطأ أثناء إرسال البريد الإلكتروني، يرجى المحاولة لاحقاً.';
            }

        } else {
            $error = 'بيانات الطالب غير موجودة أو البريد الإلكتروني غير مطابق للسجل لدينا.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>استعادة كلمة المرور - جامعة الوادي</title>
	<link rel="icon" type="image/x-icon" href="public/images/logi.ico">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="container">
    <div class="register-container">
        <h2>🔑 استعادة كلمة المرور</h2>
		<small  style="color: #6668;">  سيتم إرسال كلمة المرور  الجديد. إلى هذا البريد بعد القبول. أدخل بياناتك المسجلة لإرسال رابط التعيين.</small>
		<br>
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <?php if (!$success): ?>
        <form method="POST" action="">
            <!-- البريد الإلكتروني الشخصي -->
            <div class="form-group">
                <label>البريد الإلكتروني الشخصي *</label>
                <input type="email" name="email" required class="form-control"
                       placeholder="example@gmail.com"
                       value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <small style="color: #6668;">يجب أن يكون مطابقاً للبريد المسجل في نظامنا.</small>	
				<label>اللقب بالفرنسية (Nom) *</label>
                    <input type="text" name="nom_fr" required class="form-control" placeholder="مثال: HAMDI">
                </div>
                <div class="form-group">
                    <label>الاسم بالفرنسية (Prénom) *</label>
                    <input type="text" name="prenom_fr" required class="form-control" placeholder="مثال:BOULANOUAR">
                </div>	
            </div>
            <div class="form-row">    
              <!-- رقم تسجيل البكالوريا -->
                <div class="form-group">
                    <label>رقم تسجيل البكالوريا *</label>
                    <input type="text" name="bac_number" required class="form-control"
                           placeholder="مثال: 393600016"
                           value="<?php echo htmlspecialchars($_POST['bac_number'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <!-- سنة البكالوريا -->
                <div class="form-group">
                    <label>سنة البكالوريا (Année bac) *</label>
                    <input type="number" name="bac_year" required class="form-control"
                           placeholder="مثال: 2023"
                           min="1950" max="<?php echo (int)date('Y'); ?>"
                           value="<?php echo htmlspecialchars($_POST['bac_year'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </div>	
				
            <button type="submit" class="btn btn-primary btn-block">إرسال رابط الاستعادة</button>
			
            </div><!-- /.form-row -->
                   </form>
        <?php endif; ?>
        <div class="text-center mt-3">
         <!--   <a href="index.php">العودة إلى الصفحة الرئيسية</a>   -->
        </div>
    </div>
</div>
</body>
</html>