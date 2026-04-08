<?php
require_once 'config/config.php';

 $success = '';
 $error = '';

// جلب الكليات لعرضها في القائمة
 $stmt = $conn->query("SELECT * FROM faculties ORDER BY name_ar");
 $faculties = $stmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // 1. تنظيف المدخلات وتحويل اللقب للحروف الكبيرة
    $email        = clean_input($_POST['email']);
    $phone        = clean_input($_POST['phone']);
    $nom_fr       = strtoupper(trim(clean_input($_POST['nom_fr']))); 
    $prenom_fr    = clean_input($_POST['prenom_fr']);
    $nom_ar       = clean_input($_POST['nom_ar']);
    $prenom_ar    = clean_input($_POST['prenom_ar']);
    $bac_year     = clean_input($_POST['bac_year']);
    $bac_number   = clean_input($_POST['bac_number']);
    $faculty_id   = clean_input($_POST['faculty_id']);
    $study_system = clean_input($_POST['study_system']);
    $study_year   = clean_input($_POST['study_year']);

    // 2. التحقق من صحة سنة البكالوريا أولاً
    if (!preg_match('/^\d{4}$/', $bac_year) ||
              (int)$bac_year < 1950 ||
              (int)$bac_year > (int)date('Y')) {
        $error = 'سنة البكالوريا غير صحيحة؛ يرجى إدخال سنة رباعية صحيحة.';

    } else {
        // 3. الخطوة الثانية: التحقق هل الطالب موجود في بيانات الجامعة المرفوعة
        $check_exists = $conn->prepare("SELECT * FROM uploads WHERE Mat_BAC = ? AND UPPER(Nom) = ?");
        $check_exists->execute([$bac_number, $nom_fr]);
        $student_data = $check_exists->fetch();

        if (!$student_data) {
            $error = 'عذراً، هذه المعلومات لا تتطابق مع سجلات طلبة جامعة الوادي. يرجى التأكد من رقم البكالوريا واللقب بالفرنسية.';
        } else {
            // 4. الخطوة الثالثة: التحقق هل الطالب سجل مسبقاً
            $check_registered = $conn->prepare("SELECT id FROM students WHERE bac_number = ?");
            $check_registered->execute([$bac_number]);
            
            if ($check_registered->fetch() || $student_data['is_registered'] == 1) {
                $error = 'مسجل مسبقا؛ لقد تم استلام طلب بهذا الرقم من قبل ولا يمكن تكراره.';
            } else {
                // 5. الخطوة الرابعة: إذا اجتاز كل الفحوصات، يتم التسجيل والتحديث
                try {
                    // نبدأ transaction لضمان تنفيذ العمليتين معاً
                    $conn->beginTransaction();

                    // أ- إدخال البيانات في جدول الطلاب
                    $stmt = $conn->prepare("INSERT INTO students (email, phone, nom_fr, prenom_fr, nom_ar, prenom_ar, bac_year, bac_number, faculty_id, study_system, study_year) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$email, $phone, $nom_fr, $prenom_fr, $nom_ar, $prenom_ar, $bac_year, $bac_number, $faculty_id, $study_system, $study_year]);

                    // ب- تحديث حقل التسجيل في جدول uploads إلى '1'
                    $stmt_update = $conn->prepare("UPDATE uploads SET is_registered = 1 WHERE Mat_BAC = ?");
                    $stmt_update->execute([$bac_number]);

                    // اعتماد التغييرات
                    $conn->commit();

                    // 6. إعداد وإرسال البريد الإلكتروني
                    $email_subject = "تم استلام طلبك بنجاح - جامعة الوادي";
                    $email_message = "
                        <div dir='rtl' style='font-family: Arial, sans-serif; line-height: 1.6; border: 1px solid #ddd; padding: 20px; border-radius: 10px;'>
                            <h2 style='color: #2c3e50;'>مرحباً بك: $prenom_ar  $nom_ar</h2>
                            <p><b>الاسم الكامل (فرنسية):</b> $nom_fr  $prenom_fr</p>
                            <p><b>معلومات البكالوريا:</b> سنة $bac_year | رقم التسجيل: $bac_number</p>
                            <hr>
                            <p style='font-size: 16px;'>تم تسجيل طلبك للحصول على بريد إلكتروني جامعي بنجاح.</p>
                            <p style='background-color: #f9f9f9; padding: 10px; border-right: 5px solid #2c3e50;'>
                                سيتم مراجعة طلبك من قبل مركز الانظمة و شبكات الاعلام و الاتصال و التعليم المتلفز و التعليم عن بعد، وسنوافيكم بتفاصيل الحساب (اسم المستخدم وكلمة المرور) فور تفعيله.
                            </p>
                            <p style='color:red; font-weight: bold;'>سيتم الرد عليكم في غضون 48 ساعة.</p>
                            <hr>
                            <p style='font-size: 12px; color: #777;'>مع تحيات إدارة جامعة الوادي</p>
                        </div>
                    ";

                    send_email($email, $email_subject, $email_message);
                    $success = 'تم تسجيل طلبك بنجاح بعد التحقق من بياناتك الجامعية وتحديث حالتك.';

                } catch(Exception $e) {
                    // التراجع عن التغييرات في حال حدوث خطأ
                    $conn->rollBack();
                    $error = 'حدث خطأ أثناء التسجيل: ' . $e->getMessage();
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title> تسجيل طلب بريد إلكتروني</title>
    <link rel="icon" type="image/x-icon" href="public/images/logi.ico">
    <link rel="stylesheet" href='assets/css/style.css'>
</head>
<body>
    <div class="container">
        <div class="logo-container1">
            <img src="public/images/logo.png" alt="شعار جامعة الوادي">
            <div class="university-name">جامعة الوادي</div>
            <div class="university-name-en">Université d'El-Oued</div>
			
        </div>

        <div class="register-container">
            <div class="header">
                <h1>🎓 طلب فتح حساب بريد إلكتروني</h1>
                <p>يرجى ملء جميع الحقول المطلوبة بدقة</p>
            </div>
            
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <?php echo $success; ?>
                    <br><a href="index.php" class="btn btn-primary mt-2">العودة لتسجيل الدخول</a>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <?php if (!$success): ?>
            <form method="POST" action="" enctype="multipart/form-data" class="register-form">
                <div class="form-section">
                    <h3>المعلومات الشخصية</h3>
                    <div class="form-row">
                        <div class="form-group">
                             <label>اللقب بالفرنسية (Nom) *</label>
                            <input type="text" name="nom_fr" required class="form-control" placeholder="مثال: MESSAOUDI" value="<?php echo htmlspecialchars($_POST['nom_fr'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="form-group">
                             <label>الاسم بالفرنسية (Prénom) *</label>
                            <input type="text" name="prenom_fr" required class="form-control" placeholder="مثال: SEIF EDDINE" value="<?php echo htmlspecialchars($_POST['prenom_fr'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>الاسم بالعربية *</label>
                            <input type="text" name="nom_ar" required class="form-control" placeholder="مثال: محمد" value="<?php echo htmlspecialchars($_POST['nom_ar'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="form-group">
                            <label>اللقب بالعربية *</label>
                            <input type="text" name="prenom_ar" required class="form-control" placeholder="مثال: مسعودي" value="<?php echo htmlspecialchars($_POST['prenom_ar'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                           <label>البريد الإلكتروني  الشخصي *</label>
                            <input type="email" name="email" required class="form-control" value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                            <small style="color: #666;">سيتم إرسال كلمة المرور و البريد الجديد. إلى هذا البريد بعد القبول</small>
                        </div>
                        <div class="form-group">
                            <label>رقم الهاتف *</label>
                            <input type="tel" name="phone" required class="form-control" value="<?php echo htmlspecialchars($_POST['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                    </div>
                </div>
                
                <div class="form-section">
                    <h3>معلومات البكالوريا والدراسة</h3>
                    <div class="form-row">
                        <!-- تم تصحيح حقل سنة البكالوريا وإزالة التكرار -->
                        <div class="form-group">
                            <label>سنة البكالوريا (Année bac) *</label>
                            <input type="number" name="bac_year" required class="form-control" 
                                   placeholder="مثال: 2023" 
                                   min="1950" max="<?php echo (int)date('Y'); ?>" 
                                   value="<?php echo htmlspecialchars($_POST['bac_year'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="form-group">
                            <label>رقم تسجيل البكالوريا *</label>
                            <input type="text" name="bac_number" required class="form-control" placeholder="مثال:393600016" value="<?php echo htmlspecialchars($_POST['bac_number'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>الكلية (Faculté) *</label>
                        <select name="faculty_id" required class="form-control">
                            <option value="">اختر الكلية</option>
                            <?php foreach ($faculties as $faculty): ?>
                                <option value="<?php echo $faculty['id']; ?>" <?php echo (isset($_POST['faculty_id']) && $_POST['faculty_id'] == $faculty['id']) ? 'selected' : ''; ?>>
                                    <?php echo $faculty['name_ar']; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>نظام الدراسة (Système) *</label>
                            <select name="study_system" required class="form-control">
                                <option value="">اختر النظام</option>
                                <option value="licence" <?php echo (isset($_POST['study_system']) && $_POST['study_system']=='licence') ? 'selected' : ''; ?>>ليسانس</option>
                                <option value="master" <?php echo (isset($_POST['study_system']) && $_POST['study_system']=='master') ? 'selected' : ''; ?>>ماستر</option>
                                <option value="engineer" <?php echo (isset($_POST['study_system']) && $_POST['study_system']=='engineer') ? 'selected' : ''; ?>>مهندس</option>
                                <option value="doctorate" <?php echo (isset($_POST['study_system']) && $_POST['study_system']=='doctorate') ? 'selected' : ''; ?>>دكتوراه</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>السنة الدراسية (Année) *</label>
                            <select name="study_year" required class="form-control">
                                <option value="">السنة الدراسية</option>
                                <option value="first" <?php echo (isset($_POST['study_year']) && $_POST['study_year']=='first') ? 'selected' : ''; ?>>أولى</option>
                                <option value="second" <?php echo (isset($_POST['study_year']) && $_POST['study_year']=='second') ? 'selected' : ''; ?>>ثانية</option>
                                <option value="third" <?php echo (isset($_POST['study_year']) && $_POST['study_year']=='third') ? 'selected' : ''; ?>>ثالثة</option>
                                <option value="fourth" <?php echo (isset($_POST['study_year']) && $_POST['study_year']=='fourth') ? 'selected' : ''; ?>>رابعة</option>
                                <option value="fifth" <?php echo (isset($_POST['study_year']) && $_POST['study_year']=='fifth') ? 'selected' : ''; ?>>خامسة</option>
                            </select>
                        </div>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-block">إرسال الطلب</button>
                
                <div class="text-center mt-20">
                    <!-- رابط استعادة كلمة المرور   -->
					
                    <a href="forgot_password.php" class="link"><!-- استعادة كلمة المرور  --></a>
                </div>
                                                
            </form>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>