<?php
// بدء الجلسة لتخزين الفلاتر بأمان بعيداً عن أعين المستخدم والرابط
session_start();

// 1. استدعاء ملف الاتصال بقاعدة البيانات والإعدادات
require_once 'config.php';

// --- معالجة تفريغ الفلاتر (Reset) بشكل نظيف ---
if (isset($_GET['clear'])) {
    unset($_SESSION['plant_filters']);
    header("Location: index.php");
    exit;
}

// --- معالجة استقبال الفلاتر عبر POST وتخزينها في الـ Session ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['plant_filters'] = [
        'search' => $_POST['search'] ?? '',
        'type' => $_POST['type'] ?? ['all'],
        'classification_cd' => $_POST['classification_cd'] ?? '',
        'growth_nature' => $_POST['growth_nature'] ?? [],
        'season' => $_POST['season'] ?? '',
        'planting_method_cd' => $_POST['planting_method_cd'] ?? '',
    ];
    // إعادة التوجيه لنفس الصفحة لتنظيف الرابط فوراً من أي بقايا للـ POST
    header("Location: index.php");
    exit;
}

// قراءة الفلاتر الحالية من الجلسة (إذا لم تكن موجودة نضع مصفوفة فارغة)
$filters = $_SESSION['plant_filters'] ?? [];

// --- جلب خيارات القوائم المنسدلة ديناميكياً من قاعدة البيانات (عدا الفصول) ---
try {
    $classifications = $pdo->query("SELECT DISTINCT p.classification_cd, c.name FROM plant_details p JOIN constant_children c ON p.classification_cd = c.id WHERE c.name IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
    $methods = $pdo->query("SELECT DISTINCT p.planting_method_cd, c.name FROM plant_details p JOIN constant_children c ON p.planting_method_cd = c.id WHERE c.name IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
    $growthNatures = $pdo->query("SELECT DISTINCT growth_nature FROM plant_details WHERE growth_nature IS NOT NULL AND growth_nature != ''")->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    die("خطأ في جلب خيارات الفلاتر: " . $e->getMessage());
}

// --- بناء استعلام الفلترة المترابط الآمن (Dynamic SQL Engine) ---
$whereClauses = [];
$params = [];

// 1. البحث بالاسم
if (!empty($filters['search'])) {
    $whereClauses[] = "p.name LIKE :search";
    $params[':search'] = '%' . trim($filters['search']) . '%';
}

// 2. نوع النبات (فاكهة / خضار)
if (isset($filters['type']) && is_array($filters['type'])) {
    if (!in_array('all', $filters['type'])) {
        $selectedTypes = array_intersect($filters['type'], ['F', 'V']);
        if (!empty($selectedTypes)) {
            $typePlaceholders = [];
            foreach ($selectedTypes as $idx => $t) {
                $key = ":type_" . $idx;
                $typePlaceholders[] = $key;
                $params[$key] = $t;
            }
            $whereClauses[] = "p.type IN (" . implode(',', $typePlaceholders) . ")";
        }
    }
}

// 3. التصنيف الفصيلي
if (!empty($filters['classification_cd'])) {
    $whereClauses[] = "p.classification_cd = :classification_cd";
    $params[':classification_cd'] = $filters['classification_cd'];
}

// 4. طبيعة النمو
if (isset($filters['growth_nature']) && is_array($filters['growth_nature'])) {
    $selectedNatures = array_filter($filters['growth_nature']);
    if (!empty($selectedNatures)) {
        $naturePlaceholders = [];
        foreach ($selectedNatures as $idx => $gn) {
            $key = ":gn_" . $idx;
            $naturePlaceholders[] = $key;
            $params[$key] = $gn;
        }
        $whereClauses[] = "p.growth_nature IN (" . implode(',', $naturePlaceholders) . ")";
    }
}

// 5. الفلترة الشمولية بالفصل المفضل باستخدام LIKE على الاسم النصي لجدول الثوابت
if (!empty($filters['season'])) {
    $whereClauses[] = "c2.name LIKE :season";
    $params[':season'] = '%' . trim($filters['season']) . '%';
}

// 6. طريقة الزراعة
if (!empty($filters['planting_method_cd'])) {
    $whereClauses[] = "p.planting_method_cd = :planting_method_cd";
    $params[':planting_method_cd'] = $filters['planting_method_cd'];
}

$whereSql = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";

// --- إعدادات الـ Pagination النظيف ---
$limit = 6;
$page = isset($_GET['page']) && (int)$_GET['page'] > 0 ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

try {
    // حساب الإجمالي بناءً على شروط الجلسة المخفية
    $countSql = "SELECT COUNT(*) FROM plant_details p LEFT JOIN constant_children c2 ON p.preferred_season_cd = c2.id $whereSql";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalRows = $countStmt->fetchColumn();
    $totalPages = ceil($totalRows / $limit);

    if ($page > $totalPages && $totalPages > 0) {
        $page = $totalPages;
        $offset = ($page - 1) * $limit;
    }

    // جلب البيانات المحددة (تم تبسيط جلب العمود main_pic لأنه أصبح نصاً للمسار)
    $sql = "SELECT p.*, 
                   c1.name AS classification_name,
                   c2.name AS season_name,
                   c3.name AS method_name,
                   c4.name AS climate_name,
                   c5.name AS temp_name,
                   c6.name AS humidity_name,
                   c7.name AS soil_name,
                   c8.name AS salinity_name
            FROM plant_details p
            LEFT JOIN constant_children c1 ON p.classification_cd = c1.id
            LEFT JOIN constant_children c2 ON p.preferred_season_cd = c2.id
            LEFT JOIN constant_children c3 ON p.planting_method_cd = c3.id
            LEFT JOIN constant_children c4 ON p.ideal_climate_cd = c4.id
            LEFT JOIN constant_children c5 ON p.ideal_temperature_cd = c5.id
            LEFT JOIN constant_children c6 ON p.air_humidity_cd = c6.id
            LEFT JOIN constant_children c7 ON p.soil_type_cd = c7.id
            LEFT JOIN constant_children c8 ON p.water_salinity_tolerance_cd = c8.id
            $whereSql
            ORDER BY p.id DESC
            LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $plants = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("خطأ في معالجة البيانات والصفحات: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OurPlants - دليل النباتات المثمرة العربي</title>
    <link rel="stylesheet" href="style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;900&display=swap" rel="stylesheet">
</head>

<body>

    <header>
        <div class="logo-area">
            <!-- أيقونة سعفة النخلة التراثية الهندسية مصنوعة بـ SVG خفيف وسريع جداً -->
            <svg class="logo-svg" width='35' height='35' viewBox='0 0 100 100' fill='none' xmlns='http://www.w3.org/2000/svg'>
                <path d='M50 90V10M50 40L20 20M50 50L15 35M50 60L20 50M50 40L80 20M50 50L85 35M50 60L80 50' stroke='#c5a059' stroke-width='6' stroke-linecap='round' stroke-linejoin='round' />
            </svg>
            <span class="site-name">Our<span>Plants</span></span>
        </div>
        <nav>
            <a href="#contact">تواصل معنا</a>
            <a href="login.php" class="login-btn">تسجيل الدخول</a>
        </nav>
    </header>

    <main>

        <section class="hero-section">
            <h1 class="hero-title">منصة <span>OurPlants (نباتاتنا)</span></h1>
            <p class="hero-desc">
                مرحباً بكم في الدليل الرقمي والتقني المتكامل والمطور خصيصاً لاستكشاف وتوثيق النباتات المثمرة (الفواكه والخضروات) التي تجود وتنتشر زراعتها تاريخياً وتجارياً في بيئتنا العربية الأصيلة. جاء هذا الموقع ليكون بمثابة مرجع زراعي وهيكلي شامل يربط شروط الطبيعة والمناخ بنوعية النبات والتربة، وذلك بهدف إثراء المحتوى المعرفي، تيسير فرز المحاصيل، ودعم استدامة وتعزيز حركة الزراعة في كافة أرجاء الوطن العربي.
            </p>
        </section>

        <section class="filter-section">
            <form method="POST" action="index.php">
                <div class="filter-grid">

                    <div class="filter-group">
                        <label for="search">البحث عن نبتة</label>
                        <input type="text" name="search" id="search" class="filter-input" placeholder="اكتب اسم النبتة..." value="<?= htmlspecialchars($filters['search'] ?? '') ?>">
                    </div>

                    <div class="filter-group">
                        <label>نوع المسقوف (Type)</label>
                        <div class="checkbox-container">
                            <?php $selectedTypes = $filters['type'] ?? ['all']; ?>
                            <label class="checkbox-label">
                                <input type="checkbox" name="type[]" value="all" class="type-cb" id="cb-all" <?= in_array('all', $selectedTypes) ? 'checked' : '' ?>> الكل
                            </label>
                            <label class="checkbox-label">
                                <input type="checkbox" name="type[]" value="F" class="type-cb single-type" <?= in_array('F', $selectedTypes) ? 'checked' : '' ?>> فاكهة
                            </label>
                            <label class="checkbox-label">
                                <input type="checkbox" name="type[]" value="V" class="type-cb single-type" <?= in_array('V', $selectedTypes) ? 'checked' : '' ?>> خضار
                            </label>
                        </div>
                    </div>

                    <div class="filter-group">
                        <label for="classification_cd">التصنيف الفصيلي</label>
                        <select name="classification_cd" id="classification_cd" class="filter-select">
                            <option value="">كل الفصائل والأنواع</option>
                            <?php foreach ($classifications as $opt): ?>
                                <option value="<?= $opt['classification_cd'] ?>" <?= (isset($filters['classification_cd']) && $filters['classification_cd'] == $opt['classification_cd']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($opt['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label>طبيعة النمو</label>
                        <div class="checkbox-container">
                            <?php $selectedNatures = $filters['growth_nature'] ?? []; ?>
                            <?php foreach ($growthNatures as $nature): ?>
                                <label class="checkbox-label">
                                    <input type="checkbox" name="growth_nature[]" value="<?= htmlspecialchars($nature) ?>" <?= in_array($nature, $selectedNatures) ? 'checked' : '' ?>>
                                    <?= htmlspecialchars($nature) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="filter-group">
                        <label for="season">الفصل المفضل</label>
                        <select name="season" id="season" class="filter-select">
                            <option value="">كل الفصول الأساسية</option>
                            <option value="الربيع" <?= (isset($filters['season']) && $filters['season'] === 'الربيع') ? 'selected' : '' ?>>الربيع</option>
                            <option value="الصيف" <?= (isset($filters['season']) && $filters['season'] === 'الصيف') ? 'selected' : '' ?>>الصيف</option>
                            <option value="الخريف" <?= (isset($filters['season']) && $filters['season'] === 'الخريف') ? 'selected' : '' ?>>الخريف</option>
                            <option value="الشتاء" <?= (isset($filters['season']) && $filters['season'] === 'الشتاء') ? 'selected' : '' ?>>الشتاء</option>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label for="planting_method_cd">طريقة الزراعة</label>
                        <select name="planting_method_cd" id="planting_method_cd" class="filter-select">
                            <option value="">كل الطرق والوسائل</option>
                            <?php foreach ($methods as $opt): ?>
                                <option value="<?= $opt['planting_method_cd'] ?>" <?= (isset($filters['planting_method_cd']) && $filters['planting_method_cd'] == $opt['planting_method_cd']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($opt['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="filter-actions">
                    <a href="index.php?clear=1" class="btn-filter btn-reset">تفريغ الفلاتر</a>
                    <button type="submit" class="btn-filter btn-submit">🔍 بدء البحث المترابط</button>
                </div>
            </form>
        </section>

        <div class="grid-container">
            <?php if (empty($plants)): ?>
                <div class="no-results">❌ لم يتم العثور على أي نباتات تطابق معايير الفرز والبحث الحالية.</div>
            <?php else: ?>
                <?php foreach ($plants as $plant): ?>
                    <?php
                    // تم تعديل هذا الجزء لقراءة مسار الملف مباشرة لسرعة فائقة وتحسين الكاش
                    $imageSrc = 'https://via.placeholder.com/300x200?text=No+Image'; // افتراضي
                    if (!empty($plant['main_pic'])) {
                        $imageSrc = htmlspecialchars($plant['main_pic']);
                    }
                    $isFruit = ($plant['type'] === 'F');
                    $badgeClass = $isFruit ? 'badge-fruit' : 'badge-veg';
                    $badgeText = $isFruit ? 'فاكهة' : 'خضار';
                    ?>
                    <div class="plant-card">
                        <div class="card-img-container">
                            <img src="<?= $imageSrc ?>" alt="<?= htmlspecialchars($plant['name']) ?>" class="card-img" loading="lazy">
                            <span class="type-badge <?= $badgeClass ?>"><?= $badgeText ?></span>
                        </div>
                        <div class="card-content">
                            <div class="plant-title"><?= htmlspecialchars($plant['name']) ?></div>
                            <div class="info-row"><span class="info-label">التصنيف الفصيلي</span><span class="info-value"><?= htmlspecialchars($plant['classification_name'] ?? 'غير محدد') ?></span></div>
                            <div class="info-row"><span class="info-label">طبيعة النمو</span><span class="info-value"><?= htmlspecialchars($plant['growth_nature']) ?></span></div>
                            <div class="info-row"><span class="info-label">أشهر الزراعة</span><span class="info-value"><?= htmlspecialchars($plant['planting_months']) ?></span></div>
                            <div class="info-row"><span class="info-label">الفصل المفضل</span><span class="info-value"><?= htmlspecialchars($plant['season_name'] ?? 'غير محدد') ?></span></div>
                            <div class="info-row"><span class="info-label">طريقة الزراعة</span><span class="info-value"><?= htmlspecialchars($plant['method_name'] ?? 'غير محدد') ?></span></div>
                        </div>
                        <div class="card-actions">
                            <button class="action-btn view-details-btn" data-plant='<?= htmlspecialchars(json_encode($plant), ENT_QUOTES, 'UTF-8') ?>'>🔍 عرض التفاصيل الكاملة</button>
                            <button class="action-btn view-method-btn" data-method-cd="<?php echo $plant['planting_method_cd']; ?>">🌱 عرض طريقة الزراعة</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="pagination-container">
                <a href="index.php?page=<?= max(1, $page - 1) ?>" class="page-link <?= ($page == 1) ? 'disabled' : '' ?>">السابق</a>
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="index.php?page=<?= $i ?>" class="page-link <?= ($page == $i) ? 'active' : '' ?>"><?= $i ?></a>
                <?php endfor; ?>
                <a href="index.php?page=<?= min($totalPages, $page + 1) ?>" class="page-link <?= ($page == $totalPages) ? 'disabled' : '' ?>">التالي</a>
            </div>
        <?php endif; ?>
    </main>

    <div class="modal-overlay" id="plantModalOverlay">
        <div class="modal-container">
            <button class="close-modal" id="closeModalBtn">&times;</button>
            <div class="modal-body">
                <img id="modalImg" src="" alt="" class="modal-img">
                <h3 id="modalTitle" class="modal-title"></h3>
                <div class="modal-grid">
                    <div class="info-row"><span class="info-label">طبيعة النمو:</span> <span class="info-value" id="mdGrowth"></span></div>
                    <div class="info-row"><span class="info-label">التصنيف الرئيسي:</span> <span class="info-value" id="mdClass"></span></div>
                    <div class="info-row"><span class="info-label">العمر الافتراضي:</span> <span class="info-value" id="mdLifespan"></span></div>
                    <div class="info-row"><span class="info-label">أشهر الزراعة:</span> <span class="info-value" id="mdMonths"></span></div>
                    <div class="info-row"><span class="info-label">الفصل المفضل:</span> <span class="info-value" id="mdSeason"></span></div>
                    <div class="info-row"><span class="info-label">المناخ المثالي:</span> <span class="info-value" id="mdClimate"></span></div>
                    <div class="info-row"><span class="info-label">درجة الحرارة المثالية:</span> <span class="info-value" id="mdTemp"></span></div>
                    <div class="info-row"><span class="info-label">رطوبة الجو المحددة:</span> <span class="info-value" id="mdHumidity"></span></div>
                    <div class="info-row"><span class="info-label">طريقة التكاثر والزراعة:</span> <span class="info-value" id="mdMethod"></span></div>
                    <div class="info-row"><span class="info-label">نوع التربة المفضل:</span> <span class="info-value" id="mdSoil"></span></div>
                    <div class="info-row"><span class="info-label">تحمل ملوحة المياه:</span> <span class="info-value" id="mdSalinity"></span></div>
                </div>
                <div class="modal-notes">
                    <strong>📝 ملاحظات إرشادية إضافية:</strong>
                    <p id="mdNotes" style="margin-top: 5px; color: var(--text-muted);"></p>
                </div>
            </div>
        </div>
    </div>

    <footer id="contact">
        <div class="footer-content">
            <p class="footer-desc">
                موقع نباتاتنا يعرض جميع النباتات المثمرة في بيئتنا العربية بهدف تعزيز الزراعة في الوطن العربي، لا تتردد بالتواصل معنا في حال وجود أفكار أو بحوث مماثلة تخدم الاستدامة الإقليمية.
            </p>
            <div class="contact-section">
                <h4>📬 أرسل لنا رسالة أو فكرة</h4>
                <form class="contact-form" onsubmit="event.preventDefault(); alert('شكراً لتواصلك معنا! تم استلام رسالتك بنجاح.');">
                    <input type="text" placeholder="الاسم الكامل" required>
                    <input type="email" placeholder="البريد الإلكتروني" required>
                    <textarea rows="4" placeholder="اكتب تفاصيل فكرتك أو اقتراحك هنا..." required></textarea>
                    <button type="submit" class="submit-btn">إرسال الآن</button>
                </form>
            </div>

            <div class="developer-signature">
                تم انجاز الموقع من قبل <span>Eng. Abood Elamoudi</span> © <?= date('Y') ?> جميع الحقوق محفوظة لـ OurPlants.
            </div>
        </div>
    </footer>

    <script>
        // ضبط سلوك الـ Checkboxes للنوع
        const cbAll = document.getElementById('cb-all');
        const singleTypes = document.querySelectorAll('.single-type');

        cbAll.addEventListener('change', function() {
            if (this.checked) singleTypes.forEach(cb => cb.checked = false);
        });
        singleTypes.forEach(cb => {
            cb.addEventListener('change', function() {
                if (this.checked) cbAll.checked = false;
            });
        });

        // تشغيل الـ Modal المنبثق بكفاءة تامة ومعاينة الصور والبيانات
        const overlay = document.getElementById('plantModalOverlay');
        const closeBtn = document.getElementById('closeModalBtn');

        document.querySelectorAll('.view-details-btn').forEach(button => {
            button.addEventListener('click', function() {
                const plant = JSON.parse(this.getAttribute('data-plant'));
                const cardImg = this.closest('.plant-card').querySelector('.card-img').src;

                document.getElementById('modalImg').src = cardImg;
                document.getElementById('modalTitle').innerText = plant.name;
                document.getElementById('mdGrowth').innerText = plant.growth_nature;
                document.getElementById('mdClass').innerText = plant.classification_name || 'غير محدد';

                const unitText = (plant.lifespan_unit === 'Y') ? 'سنة' : 'شهر';
                document.getElementById('mdLifespan').innerText = `${plant.lifespan_value} ${unitText}`;

                document.getElementById('mdMonths').innerText = plant.planting_months;
                document.getElementById('mdSeason').innerText = plant.season_name || 'غير محدد';
                document.getElementById('mdClimate').innerText = plant.climate_name || 'غير محدد';
                document.getElementById('mdTemp').innerText = plant.temp_name || 'غير محدد';
                document.getElementById('mdHumidity').innerText = plant.humidity_name || 'غير محدد';
                document.getElementById('mdMethod').innerText = plant.method_name || 'غير محدد';
                document.getElementById('mdSoil').innerText = plant.soil_name || 'غير محدد';
                document.getElementById('mdSalinity').innerText = plant.salinity_name || 'غير محدد';
                document.getElementById('mdNotes').innerText = plant.notes || 'لا توجد ملاحظات مسجلة لهذه النبتة حالياً.';

                overlay.classList.add('active');
            });
        });

        closeBtn.addEventListener('click', () => overlay.classList.remove('active'));
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) overlay.classList.remove('active');
        });
    </script>
    <script src="planting-method.js"></script>
</body>

</html>