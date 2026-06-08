/**
 * OurPlants - Dynamic Planting Method Modal Module
 * نظام عرض خطوات الزراعة الديناميكي - يعتمد على مسار ملفات الـ SVG فقط
 * المهندس: عبود العامودي
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. إنشاء حاوية المودال ديناميكياً وإضافتها للـ Body
    const modalOverlay = document.createElement('div');
    modalOverlay.className = 'modal-overlay method-modal-overlay';
    modalOverlay.id = 'methodModal';

    modalOverlay.innerHTML = `
    <div class="modal-container">
        <button class="close-modal" id="closeMethodModal">&times;</button>
        <div class="modal-body">
            <h3 class="modal-title" id="methodModalTitle">طريقة زراعة النبتة</h3>
            
            <div class="planting-steps-container" id="stepsVisualContainer">
                </div>
        </div>
    </div>
`;
    document.body.appendChild(modalOverlay);

    // عناصر التحكم بالمودال
    const closeBtn = document.getElementById('closeMethodModal');
    const stepsContainer = document.getElementById('stepsVisualContainer');
    const modalTitle = document.getElementById('methodModalTitle');

    // 2. الاستماع لجميع أزرار "طريقة الزراعة" في الصفحة
    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.view-method-btn');
        if (!btn) return;

        // جلب البيانات من الزر
        const plantName = btn.getAttribute('data-plant-name') || 'النبتة';
        const methodCd = btn.getAttribute('data-method-cd');

        // تخصيص العنوان
        modalTitle.innerHTML = `طريقة زراعة <span>${plantName}</span>`;
        
        // إظهار المودال مباشرة
        modalOverlay.classList.add('active');

        // مؤشر التحميل المتناسق مع الثيم المظلم
        stepsContainer.innerHTML = `
            <div class="modal-loader">
                <div class="spinner"></div>
                <p>جاري جلب خطوات الزراعة الفنية...</p>
            </div>
        `;

        if (!methodCd) {
            stepsContainer.innerHTML = '<p class="no-results">خطأ: لم يتم تحديد رمز طريقة الزراعة لهذه النبتة.</p>';
            return;
        }

        try {
            // جلب البيانات من ملف الـ Backend (Native PHP)
            const response = await fetch(`get_steps.php?method_cd=${encodeURIComponent(methodCd)}`);
            
            if (!response.ok) throw new Error('Network response was not ok');
            
            const stepsArray = await response.json();
            stepsContainer.innerHTML = '';

            if (!stepsArray || stepsArray.length === 0) {
                stepsContainer.innerHTML = '<p class="no-results">لم يتم إضافة خطوات زراعة لهذه الطريقة بعد في قاعدة البيانات.</p>';
            } else {
                stepsArray.forEach((step, index) => {
                    const stepItem = document.createElement('div');
                    stepItem.className = 'step-timeline-item';
                    stepItem.style.animationDelay = `${index * 0.1}s`;

                    // جلب الصورة مباشرة من المسار المخزن في قاعدة البيانات
                    const svgRender = step.svg_path 
                        ? `<div class="step-svg-wrapper"><img src="${step.svg_path}" alt="Step ${step.step_num}" loading="lazy" /></div>` 
                        : '';

                    stepItem.innerHTML = `
                        <div class="step-visual-node">
                            <div class="step-circle">${step.step_num}</div>
                            ${index < stepsArray.length - 1 ? '<div class="step-line"></div>' : ''}
                        </div>
                        <div class="step-content-box">
                            <div class="step-header-flex">
                                <h4>${step.step_txt}</h4>
                                ${svgRender}
                            </div>
                        </div>
                    `;
                    stepsContainer.appendChild(stepItem);
                });
            }

        } catch (error) {
            console.error('Error fetching planting steps:', error);
            stepsContainer.innerHTML = '<p class="no-results">عذراً، حدث خطأ أثناء الاتصال بالخادم وجلب البيانات.</p>';
        }
    });

    // 3. إغلاق المودال
    const closeModalFunc = () => modalOverlay.classList.remove('active');
    closeBtn.addEventListener('click', closeModalFunc);
    modalOverlay.addEventListener('click', (e) => {
        if (e.target === modalOverlay) closeModalFunc();
    });
});