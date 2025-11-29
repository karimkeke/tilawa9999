<?php
require_once 'includes/config.php';
require_once 'includes/auth.php';

require_login();
$user = get_logged_in_user($pdo);

if (!$user || $user['user_type'] !== 'teacher') {
    redirect('dashboard.php');
}

// Check if user has active subscription or trial
if ($user['user_type'] !== 'admin') {
    $has_active_access = has_active_access($pdo, $user['id']);
    if (!$has_active_access) {
        $_SESSION['subscription_required'] = true;
        $_SESSION['subscription_message'] = 'انتهت فترة التجربة. يجب الاشتراك في إحدى الباقات للمتابعة.';
        redirect('subscription.php?required=1');
    }
}

$error = '';
$success = '';

// Handle success message from query string
if (isset($_GET['success'])) {
    $success = $_GET['success'];
}

// Handle create group
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create') {
    $group_name = sanitize_input($_POST['group_name'] ?? '');
    $description = sanitize_input($_POST['description'] ?? '');
    
    if (empty($group_name)) {
        $error = 'اسم المجموعة مطلوب';
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO groups (teacher_id, group_name, description) VALUES (?, ?, ?)");
            $stmt->execute([$user['id'], $group_name, $description]);
            $success = 'تم إنشاء المجموعة بنجاح';
        } catch (PDOException $e) {
            $error = 'حدث خطأ أثناء إنشاء المجموعة';
        }
    }
}

// Get all groups for this teacher
$stmt = $pdo->prepare("SELECT * FROM groups WHERE teacher_id = ? ORDER BY created_at DESC");
$stmt->execute([$user['id']]);
$groups = $stmt->fetchAll();

// Get students for each group
foreach ($groups as &$group) {
    $stmt = $pdo->prepare("
        SELECT u.id, u.full_name, u.email, gm.joined_at 
        FROM group_members gm
        JOIN users u ON gm.student_id = u.id
        WHERE gm.group_id = ?
        ORDER BY gm.joined_at DESC
    ");
    $stmt->execute([$group['id']]);
    $group['students'] = $stmt->fetchAll();
}

// Get all students with same gender as teacher (for adding to groups)
// المعلمات يدرسن الطالبات فقط، والمعلمون يدرسون الذكور فقط
$stmt = $pdo->prepare("SELECT id, full_name, email FROM users WHERE user_type = 'student' AND is_active = 1 AND gender = ? ORDER BY full_name");
$stmt->execute([$user['gender']]);
$all_students = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة المجموعات - رتل معي</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <style>
        .groups-page {
            padding: 2rem;
            max-width: 1200px;
            margin: 0 auto;
        }
        
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }
        
        .create-group-form {
            background: var(--white);
            padding: 2rem;
            border-radius: 15px;
            margin-bottom: 2rem;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        .groups-list {
            display: grid;
            gap: 1.5rem;
        }
        
        .group-card {
            background: var(--white);
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        .group-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid var(--light-blue);
        }
        
        .group-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--dark-blue);
        }
        
        .group-description {
            color: #666;
            margin-bottom: 1rem;
        }
        
        .students-list {
            margin-top: 1rem;
        }
        
        .student-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.75rem;
            background: var(--cream-bg);
            border-radius: 8px;
            margin-bottom: 0.5rem;
        }
        
        .add-student-form {
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid #ddd;
        }
        
        .btn-remove {
            background: #ff6b6b;
            color: white;
            border: none;
            padding: 0.4rem 0.8rem;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9rem;
        }
        
        .btn-remove:hover {
            background: #ff5252;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #999;
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <div class="dashboard-header">
            <div class="header-left">
                <a href="dashboard.php" class="brand">
                    <img src="assets/logo.svg" alt="رتل معي" class="brand-logo">
                    <span class="brand-name">إدارة المجموعات</span>
                </a>
            </div>
            <div class="header-center">
                <nav class="header-nav">
                    <a href="dashboard.php" class="nav-link">الرئيسية</a>
                    <a href="recitation.php?view=students" class="nav-link">الطلبة</a>
                    <a href="groups.php" class="nav-link">المجموعات</a>
                    <a href="progress.php?view=reports" class="nav-link">التقارير</a>
                </nav>
            </div>
            <div class="header-right">
                <div class="notifications-container" style="position: relative; z-index: 1002;">
                    <button class="icon-btn bell-icon" id="notificationsBtn" title="الإشعارات" aria-label="الإشعارات"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0v5l2 2H4l2-2V8"/><path d="M10 21h4"/></svg></button>
                    <div class="notifications-dropdown" id="notificationsDropdown">
                        <div class="notifications-header">الإشعارات</div>
                        <div class="notifications-list" id="notificationsList">
                            <div class="notification-item">لا توجد إشعارات جديدة</div>
                        </div>
                    </div>
                </div>
                <div class="user-menu-container">
                    <button class="icon-btn user-icon" id="userMenuBtn" title="الملف الشخصي" aria-label="الملف الشخصي"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M5 20c0-4 3-7 7-7s7 3 7 7"/></svg></button>
                    <div class="user-menu-dropdown" id="userMenuDropdown">
                        <a href="dashboard.php" class="dropdown-item">الملف الشخصي</a>
                        <a href="subscription.php" class="dropdown-item">الاشتراكات</a>
                        <a href="includes/auth.php?logout=1" class="dropdown-item logout-link">تسجيل الخروج</a>
                    </div>
                </div>
                <a href="includes/auth.php?logout=1" class="logout-btn" title="تسجيل الخروج" onclick="return confirm('هل أنت متأكد من تسجيل الخروج؟')" aria-label="تسجيل الخروج"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/><path d="M19 21V3"/></svg></a>
            </div>
        </div>
        
        <div class="groups-page">
            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>
            
            <!-- Create Group Form -->
            <div class="create-group-form">
                <h2 style="margin-bottom: 1rem; color: var(--dark-blue);">إنشاء مجموعة جديدة</h2>
                <?php if (!empty($user['gender'])): ?>
                    <p style="font-size: 0.95rem; color: var(--muted-blue); margin-bottom: 1rem; padding: 0.75rem; background: var(--light-blue); border-radius: 8px;">
                        <strong>ملاحظة:</strong> كمعلم <?php echo $user['gender'] === 'male' ? 'ذكر' : 'أنثى'; ?>، يمكنك إضافة <?php echo $user['gender'] === 'male' ? 'الطلاب الذكور فقط' : 'الطالبات الإناث فقط'; ?> إلى مجموعاتك.
                    </p>
                <?php endif; ?>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="create">
                    <div class="form-group">
                        <label class="form-label" for="group_name">اسم المجموعة *</label>
                        <input type="text" id="group_name" name="group_name" class="form-input" required 
                               placeholder="أدخل اسم المجموعة">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="description">الوصف</label>
                        <textarea id="description" name="description" class="form-input" rows="3" 
                                  placeholder="وصف المجموعة (اختياري)"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">إنشاء المجموعة</button>
                </form>
            </div>
            
            <!-- Groups List -->
            <div class="groups-list">
                <?php if (count($groups) > 0): ?>
                    <?php foreach ($groups as $group): ?>
                    <div class="group-card">
                        <div class="group-header">
                            <div>
                                <h3 class="group-title"><?php echo htmlspecialchars($group['group_name']); ?></h3>
                                <?php if ($group['description']): ?>
                                    <p class="group-description"><?php echo htmlspecialchars($group['description']); ?></p>
                                <?php endif; ?>
                            </div>
                            <span style="color: #999; font-size: 0.9rem;">
                                <?php echo count($group['students']); ?> طالب
                            </span>
                        </div>
                        
                        <!-- Students in this group -->
                        <div class="students-list">
                            <h4 style="margin-bottom: 0.75rem; color: var(--muted-blue);">الطلاب في هذه المجموعة:</h4>
                            <?php if (count($group['students']) > 0): ?>
                                <?php foreach ($group['students'] as $student): ?>
                                <div class="student-item">
                                    <div>
                                        <strong><?php echo htmlspecialchars($student['full_name']); ?></strong>
                                        <span style="color: #999; font-size: 0.9rem; margin-right: 0.5rem;">
                                            (<?php echo htmlspecialchars($student['email']); ?>)
                                        </span>
                                    </div>
                                    <button class="btn-remove" onclick="removeStudent(<?php echo $group['id']; ?>, <?php echo $student['id']; ?>)">
                                        إزالة
                                    </button>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p style="color: #999; text-align: center; padding: 1rem;">لا يوجد طلاب في هذه المجموعة</p>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Add Student Form -->
                        <div class="add-student-form">
                            <h4 style="margin-bottom: 0.75rem; color: var(--muted-blue);">إضافة طالب:</h4>
                            <?php if (!empty($user['gender'])): ?>
                                <p style="font-size: 0.9rem; color: #666; margin-bottom: 0.5rem;">
                                    <strong>ملاحظة:</strong> يمكنك إضافة <?php echo $user['gender'] === 'male' ? 'الطلاب الذكور فقط' : 'الطالبات الإناث فقط'; ?>
                                </p>
                            <?php endif; ?>
                            <form method="POST" action="api/manage_group.php" style="display: flex; gap: 0.5rem; align-items: flex-end;">
                                <input type="hidden" name="action" value="add_student">
                                <input type="hidden" name="group_id" value="<?php echo $group['id']; ?>">
                                <select name="student_id" class="form-input" required style="flex: 1;">
                                    <option value="">اختر طالب...</option>
                                    <?php foreach ($all_students as $student): ?>
                                        <?php 
                                        $is_in_group = false;
                                        foreach ($group['students'] as $group_student) {
                                            if ($group_student['id'] == $student['id']) {
                                                $is_in_group = true;
                                                break;
                                            }
                                        }
                                        if (!$is_in_group):
                                        ?>
                                        <option value="<?php echo $student['id']; ?>">
                                            <?php echo htmlspecialchars($student['full_name'] . ' (' . $student['email'] . ')'); ?>
                                        </option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-primary">إضافة</button>
                            </form>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <p>لا توجد مجموعات بعد. قم بإنشاء مجموعة جديدة أعلاه.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
        function removeStudent(groupId, studentId) {
            if (!confirm('هل أنت متأكد من إزالة هذا الطالب من المجموعة؟')) {
                return;
            }
            
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'api/manage_group.php';
            
            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'action';
            actionInput.value = 'remove_student';
            form.appendChild(actionInput);
            
            const groupInput = document.createElement('input');
            groupInput.type = 'hidden';
            groupInput.name = 'group_id';
            groupInput.value = groupId;
            form.appendChild(groupInput);
            
            const studentInput = document.createElement('input');
            studentInput.type = 'hidden';
            studentInput.name = 'student_id';
            studentInput.value = studentId;
            form.appendChild(studentInput);
            
            document.body.appendChild(form);
            form.submit();
        }
    </script>
    <script src="assets/js/dashboard.js"></script>
</body>
</html>
