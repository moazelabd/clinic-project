<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/layout.php';
$isAdmin = is_admin();
$groupId = active_group_id();
layout_start('الدكاترة', 'doctors');
?>
<h1>الدكاترة</h1>
<?php if (!$groupId): ?>
  <div class="card empty">اختار جروب الأول من <a href="groups.php">صفحة الجروبات</a>.</div>
<?php else: ?>
<div class="md" id="md">
  <aside class="md-list card">
    <input class="input" id="doctorSearch" dir="auto" placeholder="ابحث باسم الدكتور…">
    <div class="sidebar-list" id="doctorList"></div>
    <?php if ($isAdmin): ?><button class="btn" id="btnAddDoctor">+ إضافة دكتور</button><?php endif; ?>
  </aside>
  <section class="md-detail">
    <div id="noDoctorSelected" class="card empty">اختار دكتور من القايمة</div>
    <div id="doctorContent" class="doctor-detail" style="display:none">
      <button class="btn md-back" id="btnBack">→ رجوع للقايمة</button>
      <div class="card doctor-head">
        <div id="doctorAvatarWrap"></div>
        <div style="flex:1;min-width:0">
          <div class="doctor-name" id="doctorNameDisplay"></div>
          <input class="input" id="doctorTitle" dir="auto" placeholder="العنوان" <?= $isAdmin ? '' : 'disabled' ?>>
        </div>
        <?php if ($isAdmin): ?><button class="btn btn-danger" id="btnDeleteDoctor">حذف</button><?php endif; ?>
      </div>
      <div class="card">
        <h2 class="sec">القائمة السوداء</h2>
        <div class="row" style="align-items:center">
          <span class="status-badge" id="blacklistBadge"></span>
          <?php if ($isAdmin): ?><button class="btn" id="btnToggleBlacklist"></button><?php endif; ?>
        </div>
        <textarea class="input textarea" id="blacklistReason" placeholder="سبب الإدراج في القائمة السوداء" style="margin-top:10px;display:none" <?= $isAdmin ? '' : 'disabled' ?>></textarea>
      </div>
      <div class="card">
        <h2 class="sec">الزيارات</h2>
        <div id="visitsList"></div>
        <?php if ($isAdmin): ?><button class="btn btn-primary" id="btnAddVisit" style="margin-top:10px">+ إضافة زيارة</button><?php endif; ?>
      </div>
      <div class="card">
        <h2 class="sec">ملاحظة عامة</h2>
        <textarea class="input textarea" id="generalNote" placeholder="اكتب ملاحظة…" <?= $isAdmin ? '' : 'disabled' ?>></textarea>
        <?php if ($isAdmin): ?><button class="btn btn-primary" id="btnSaveNote" style="margin-top:10px">حفظ الملاحظة</button><?php endif; ?>
      </div>
    </div>
  </section>
</div>
<?php endif; ?>

  <!-- Add doctor modal -->
  <div class="modal-overlay" id="modalAddDoctor">
    <div class="modal-box">
      <h3>إضافة دكتور</h3>
      <label class="muted">اسم الدكتور</label>
      <input type="text" class="input" id="newDoctorName" maxlength="150">
      <label class="muted">صورة (اختياري)</label>
      <input type="file" id="newDoctorImage" accept="image/png,image/jpeg,image/webp,image/gif">
      <div class="modal-actions">
        <button class="btn js-modal-cancel" data-modal="modalAddDoctor">إلغاء</button>
        <button class="btn btn-primary" id="confirmAddDoctor">إضافة</button>
      </div>
    </div>
  </div>

  <!-- Blacklist confirm modal -->
  <div class="modal-overlay" id="modalBlacklist">
    <div class="modal-box">
      <h3>إضافة للقائمة السوداء؟</h3>
      <p class="muted">متأكد إنك عايز تضيف الدكتور ده للقائمة السوداء؟</p>
      <textarea class="input textarea" id="blacklistReasonInput" placeholder="السبب (اختياري)"></textarea>
      <div class="modal-actions">
        <button class="btn js-modal-cancel" data-modal="modalBlacklist">إلغاء</button>
        <button class="btn btn-danger" id="confirmBlacklist">تأكيد</button>
      </div>
    </div>
  </div>

  <!-- Add visit modal -->
  <div class="modal-overlay" id="modalAddVisit">
    <div class="modal-box">
      <h3>إضافة زيارة</h3>
      <label class="muted">التاريخ</label>
      <input type="date" class="input" id="visitDate">
      <div class="modal-actions">
        <button class="btn js-modal-cancel" data-modal="modalAddVisit">إلغاء</button>
        <button class="btn btn-primary" id="confirmAddVisit">إضافة</button>
      </div>
    </div>
  </div>

  <!-- Visit note modal -->
  <div class="modal-overlay" id="modalVisitNote">
    <div class="modal-box">
      <h3>ملاحظة على الزيارة</h3>
      <input type="hidden" id="visitNoteId">
      <textarea class="input textarea" id="visitNoteText" placeholder="اكتب ملاحظة..."></textarea>
      <div class="modal-actions">
        <button class="btn js-modal-cancel" data-modal="modalVisitNote">إلغاء</button>
        <button class="btn btn-primary" id="confirmVisitNote">حفظ</button>
      </div>
    </div>
  </div>

<?php layout_end(['assets/js/doctors.js']); ?>
