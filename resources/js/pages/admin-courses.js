const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
const tabs = $$('[data-course-tab]');
let activeSemesterCard = null;
let activeCourseButton = null;
let pendingConfirmation = null;
let activeCatalogRow = null;

function catalogCourses() {
    return $$('[data-catalog-row]').map((row) => ({code: row.dataset.code, name: row.dataset.name, professor: row.dataset.professor, tas: row.dataset.tas || '', enrollment: Number(row.dataset.enrollment || 0), capacity: Number(row.dataset.capacity), projects: Number(row.dataset.projects || 0), allowance: Number(row.dataset.allowance || 0)}));
}

function escapeHtml(value) {
    const node = document.createElement('span');
    node.textContent = String(value);
    return node.innerHTML;
}

function showToast(message, title = 'Saved') {
    $('#semesterToast strong').textContent = title;
    $('#semesterToast p').textContent = message;
    $('#semesterToast').hidden = false;
    clearTimeout(showToast.timer);
    showToast.timer = setTimeout(() => ($('#semesterToast').hidden = true), 3200);
}

function confirmChange(title, copy, acceptLabel, action) {
    $('#academicConfirmTitle').textContent = title;
    $('#academicConfirmCopy').textContent = copy;
    $('#academicConfirmAccept').textContent = acceptLabel;
    pendingConfirmation = action;
    $('#academicConfirm').hidden = false;
    $('#academicConfirmOverlay').hidden = false;
    $('#academicConfirmAccept').focus();
}

function closeConfirmation() {
    pendingConfirmation = null;
    $('#academicConfirm').hidden = true;
    $('#academicConfirmOverlay').hidden = true;
}

$('#academicConfirmCancel').onclick = $('#academicConfirmOverlay').onclick = closeConfirmation;
$('#academicConfirmAccept').onclick = () => {
    const action = pendingConfirmation;
    closeConfirmation();
    if (action) action();
};

function statusPresentation(status) {
    return {
        upcoming: ['Upcoming', 'review'],
        active: ['Active', 'success'],
        completed: ['Completed', 'review'],
        archived: ['Archived', ''],
    }[status] || ['Upcoming', 'review'];
}

function semesterStatusOf(card) {
    const allowed = ['upcoming', 'active', 'completed', 'archived'];
    const stored = String(card.dataset.status || '').trim().toLowerCase();
    if (allowed.includes(stored)) return stored;

    const badgeStatus = String($('.badge', card)?.textContent || '').trim().toLowerCase();
    return allowed.includes(badgeStatus) ? badgeStatus : 'upcoming';
}

function normalizeSemesterCard(card) {
    const status = semesterStatusOf(card);
    card.dataset.status = status;
    const [label, tone] = statusPresentation(status);
    const badge = $('.badge', card);
    if (badge) {
        badge.textContent = label;
        badge.className = `badge ${tone}`.trim();
    }
    return status;
}

function formatRange(start, end) {
    const format = (value, year) => new Date(`${value}T00:00:00`).toLocaleDateString('en-US', {month: 'short', day: 'numeric', ...(year ? {year: 'numeric'} : {})});
    return `${format(start, false)}–${format(end, true)}`;
}

async function persistAcademic(audit) {
    const courseButtons = $$('[data-manage-course]');
    const snapshot = {
        semestersHtml: $('#semestersPanel').innerHTML,
        coursesHtml: $('#coursesTable tbody').innerHTML,
        catalogHtml: $('#catalogTable tbody').innerHTML,
        courseCount: courseButtons.filter((button) => button.closest('tr').dataset.archived !== 'true').length,
        studentCount: courseButtons.reduce((sum, button) => sum + Number(button.dataset.students || 0), 0),
    };
    try {
        const response = await fetch(window.adminDemoStateUrl, {method: 'PUT', headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.adminCsrf, Accept: 'application/json'}, body: JSON.stringify({snapshot, audit})});
        if (!response.ok) throw new Error('Save failed');
    } catch (_) {
        showToast('The visible change could not be saved for refresh.', 'Not saved');
    }
}

function updateSemesterOptions() {
    const cards = $$('.semester-card');
    const allNames = cards.map((card) => $('h2', card).textContent);
    const assignableNames = cards.filter((card) => ['upcoming', 'active'].includes(semesterStatusOf(card))).map((card) => $('h2', card).textContent);
    const semesterSelect = $('#courseSemester');
    const filterSelect = $('#courseSemesterFilter');
    const selectedSemester = semesterSelect.value;
    const selectedFilter = filterSelect.value;
    semesterSelect.innerHTML = '';
    assignableNames.forEach((name) => semesterSelect.add(new Option(name, name)));
    filterSelect.innerHTML = '<option value="all">All semesters</option>';
    allNames.forEach((name) => filterSelect.add(new Option(name, name)));
    if ($$('option', semesterSelect).some((option) => option.value === selectedSemester)) semesterSelect.value = selectedSemester;
    if ($$('option', filterSelect).some((option) => option.value === selectedFilter)) filterSelect.value = selectedFilter;
}

function updateSummary() {
    const cards = $$('.semester-card');
    const visibleCourses = $$('[data-course-row]').filter((row) => row.dataset.archived !== 'true');
    const activeName = $(' .semester-card[data-status="active"] h2')?.textContent;
    const activeCourses = activeName ? visibleCourses.filter((row) => row.dataset.semester === activeName) : visibleCourses;
    $('#summarySemesters').textContent = cards.length;
    $('#summaryCourses').textContent = activeCourses.length;
    $('#summaryStudents').textContent = activeCourses.reduce((sum, row) => sum + Number($('[data-manage-course]', row).dataset.students || 0), 0);
    $('#summaryProfessors').textContent = new Set(activeCourses.flatMap((row) => $('[data-manage-course]', row).dataset.professor.split(',').map((name) => name.trim()).filter(Boolean))).size;
    $('#summaryProjects').textContent = activeCourses.reduce((sum, row) => sum + Number($('[data-manage-course]', row).dataset.projects || 0), 0);
}

function syncSemesterStats(semesterName) {
    if (!semesterName) return;
    const card = $$('.semester-card').find((item) => $('h2', item).textContent === semesterName);
    if (!card) return;
    const rows = $$('[data-course-row]').filter((row) => row.dataset.semester === semesterName && row.dataset.archived !== 'true');
    const students = rows.reduce((total, row) => total + Number($('[data-manage-course]', row).dataset.students || 0), 0);
    card.dataset.courses = rows.length;
    card.dataset.students = students;
    $('footer strong', card).textContent = `${rows.length} course${rows.length === 1 ? '' : 's'}`;
    $('footer small', card).textContent = `${students} students`;
    if (card === activeSemesterCard && !$('#semesterCourseSummary').hidden) {
        $('#managedSemesterCourseCount').textContent = `${rows.length} course${rows.length === 1 ? '' : 's'}`;
        $('#managedSemesterStudentCount').textContent = `${students} enrolled students`;
    }
}

function filterSemesters() {
    const term = $('#semesterSearch').value.trim().toLowerCase();
    const status = $('#semesterStatusFilter').value;
    let count = 0;
    $$('.semester-card').forEach((card) => {
        const shown = (!term || $('h2', card).textContent.toLowerCase().includes(term)) && (status === 'all' || card.dataset.status === status);
        card.hidden = !shown;
        if (shown) count++;
    });
    $('#semestersEmptyState').hidden = count > 0;
    $('#semestersEmptyCopy').textContent = term || status !== 'all' ? 'No semesters match the current search and status filter.' : 'Create a semester before adding courses and academic projects.';
    $('#emptyAddSemester').hidden = Boolean(term || status !== 'all');
}

function filterCourses() {
    const term = $('#courseSearch').value.trim().toLowerCase();
    const semester = $('#courseSemesterFilter').value;
    let count = 0;
    $$('[data-course-row]').forEach((row) => {
        const searchable = `${row.textContent} ${$('[data-manage-course]', row).dataset.professor}`.toLowerCase();
        const shown = row.dataset.archived !== 'true' && (!term || searchable.includes(term)) && (semester === 'all' || row.dataset.semester === semester);
        row.hidden = !shown;
        if (shown) count++;
    });
    $('#coursesTable').hidden = count === 0;
    $('#coursesEmptyState').hidden = count > 0;
    $('#coursesEmptyCopy').textContent = term || semester !== 'all' ? 'No courses match the current search and semester filter.' : 'Add the first course to the selected semester.';
    $('#courseCountCopy').textContent = `${count} course${count === 1 ? '' : 's'} shown`;
}

function bindSemesterButton(button) {
    button.onclick = () => {
        activeSemesterCard = button.closest('.semester-card');
        const status = normalizeSemesterCard(activeSemesterCard);
        $('#semesterDrawerTitle').textContent = `Manage ${$('h2', activeSemesterCard).textContent}`;
        $('#semesterName').value = $('h2', activeSemesterCard).textContent;
        $('#semesterStart').value = activeSemesterCard.dataset.start;
        $('#semesterEnd').value = activeSemesterCard.dataset.end;
        $('#semesterStatus').value = status;
        $('#archiveSemester').hidden = status === 'archived';
        $('#semesterCourseSummary').hidden = false;
        $('#managedSemesterCourseCount').textContent = `${activeSemesterCard.dataset.courses || 0} course${Number(activeSemesterCard.dataset.courses || 0) === 1 ? '' : 's'}`;
        $('#managedSemesterStudentCount').textContent = `${activeSemesterCard.dataset.students || 0} enrolled students`;
        $('#addSemesterCourse').hidden = !['upcoming', 'active'].includes(status);
        openSemesterDrawer();
    };
}

function bindCourseButton(button) {
    button.onclick = () => {
        activeCourseButton = button;
        $('#courseDrawerTitle').textContent = `Manage ${button.dataset.code}`;
        $('#courseCatalogField').hidden = true;
        $('#saveCourse').textContent = 'Save course';
        $('#courseCode').value = button.dataset.code;
        $('#courseCode').readOnly = true;
        $('#courseName').value = button.dataset.name;
        $('#courseSemester').value = button.dataset.semester;
        $('#courseStudents').value = button.dataset.students;
        $('#courseCapacity').value = button.dataset.capacity;
        $('#courseProjects').value = button.dataset.projects;
        $('#courseAllowance').value = button.dataset.allowance || 3;
        const professors = button.dataset.professor.split(',').map((value) => value.trim());
        $$('#courseProfessor option').forEach((option) => (option.selected = professors.includes(option.value)));
        const tas = (button.dataset.tas || '').split(',').map((value) => value.trim());
        $$('#courseTas option').forEach((option) => (option.selected = tas.includes(option.value)));
        $('#archiveCourse').hidden = button.closest('tr').dataset.archived === 'true';
        openCourseDrawer();
    };
}

function bindDynamicContent() {
    $$('.semester-card').forEach(normalizeSemesterCard);
    $$('[data-manage]').forEach(bindSemesterButton);
    $$('[data-manage-course]').forEach(bindCourseButton);
    $$('[data-manage-catalog]').forEach(bindCatalogButton);
    updateSemesterOptions();
    updateCatalogAssignmentCounts();
    updateSummary();
    filterSemesters();
    filterCourses();
}

async function restoreAcademic() {
    try {
        const response = await fetch(window.adminDemoStateUrl, {headers: {Accept: 'application/json'}});
        const payload = await response.json();
        if (payload.snapshot?.semestersHtml) $('#semestersPanel').innerHTML = payload.snapshot.semestersHtml;
        if (payload.snapshot?.coursesHtml) $('#coursesTable tbody').innerHTML = payload.snapshot.coursesHtml;
        if (payload.snapshot?.catalogHtml) $('#catalogTable tbody').innerHTML = payload.snapshot.catalogHtml;
    } catch (_) {}
    bindDynamicContent();
}

function openSemesterDrawer() {
    $('#semesterDrawer').classList.add('open');
    $('#semesterDrawer').setAttribute('aria-hidden', 'false');
    $('#semesterOverlay').hidden = false;
    $('#semesterName').focus();
}

function closeSemesterDrawer() {
    $('#semesterDrawer').classList.remove('open');
    $('#semesterDrawer').setAttribute('aria-hidden', 'true');
    $('#semesterOverlay').hidden = true;
    $('#semesterForm').reset();
    $$('.error', $('#semesterForm')).forEach((error) => (error.hidden = true));
}

function startAddingSemester() {
    activeSemesterCard = null;
    $('#semesterDrawerTitle').textContent = 'Add semester';
    $('#archiveSemester').hidden = true;
    $('#semesterCourseSummary').hidden = true;
    openSemesterDrawer();
}

function openCourseDrawer() {
    $('#courseDrawer').classList.add('open');
    $('#courseDrawer').setAttribute('aria-hidden', 'false');
    $('#courseOverlay').hidden = false;
    $('#courseName').focus();
}

function closeCourseDrawer() {
    $('#courseDrawer').classList.remove('open');
    $('#courseDrawer').setAttribute('aria-hidden', 'true');
    $('#courseOverlay').hidden = true;
    $('#courseForm').reset();
    $$('.error', $('#courseForm')).forEach((error) => (error.hidden = true));
}

function startAddingCourse(semesterName = '') {
    activeCourseButton = null;
    $('#courseForm').reset();
    $('#courseDrawerTitle').textContent = 'Assign existing course';
    $('#courseCatalogField').hidden = false;
    $('#saveCourse').textContent = 'Assign course';
    $('#courseCode').readOnly = true;
    $('#archiveCourse').hidden = true;
    $('#courseCapacity').value = 30;
    openCourseDrawer();
    if (semesterName && $$('option', $('#courseSemester')).some((option) => option.value === semesterName)) $('#courseSemester').value = semesterName;
    updateAvailableCatalog();
}

function updateAvailableCatalog() {
    const semester = $('#courseSemester').value;
    const assignedCodes = new Set($$('[data-manage-course]').filter((button) => button.closest('tr').dataset.archived !== 'true' && button.dataset.semester === semester).map((button) => button.dataset.code));
    const selected = $('#courseCatalog').value;
    $('#courseCatalog').innerHTML = '<option value="">Choose an existing course</option>';
    catalogCourses().filter((course) => !assignedCodes.has(course.code)).forEach((course) => $('#courseCatalog').add(new Option(`${course.code} — ${course.name}`, course.code)));
    if ($$('option', $('#courseCatalog')).some((option) => option.value === selected)) $('#courseCatalog').value = selected;
}

$('#courseCatalog').onchange = () => {
    const course = catalogCourses().find((item) => item.code === $('#courseCatalog').value);
    $('#courseCatalogError').hidden = Boolean(course);
    if (!course) { $('#courseCode').value = ''; $('#courseName').value = ''; $('#assignmentCourseSummary').textContent = 'Choose a catalog course to see all saved information.'; return; }
    $('#courseCode').value = course.code;
    $('#courseName').value = course.name;
    $('#courseStudents').value = course.enrollment;
    $('#courseCapacity').value = course.capacity;
    $('#courseProjects').value = course.projects;
    $('#courseAllowance').value = course.allowance;
    const professors = course.professor.split(',').map((value) => value.trim());
    $$('#courseProfessor option').forEach((option) => (option.selected = professors.includes(option.value)));
    const tas = course.tas.split(',').map((value) => value.trim()).filter(Boolean);
    $$('#courseTas option').forEach((option) => (option.selected = tas.includes(option.value)));
    $('#assignmentCourseSummary').textContent = `${course.code} · ${course.name} · ${course.professor} · ${course.tas || 'No TAs'} · ${course.enrollment}/${course.capacity} students · ${course.projects} projects · allowance ${course.allowance}`;
};

$('#courseSemester').onchange = () => {
    if (!activeCourseButton) {
        $('#courseCatalog').value = '';
        $('#courseCode').value = '';
        $('#courseName').value = '';
        updateAvailableCatalog();
    }
};

function updateCatalogAssignmentCounts() {
    $$('[data-catalog-row]').forEach((row) => {
        const count = $$('[data-manage-course]').filter((button) => button.dataset.code === row.dataset.code && button.closest('tr').dataset.archived !== 'true').length;
        $('[data-assignment-count]', row).textContent = `${count} semester${count === 1 ? '' : 's'}`;
    });
    $('#catalogCountCopy').textContent = `${$$('[data-catalog-row]').length} reusable course${$$('[data-catalog-row]').length === 1 ? '' : 's'}`;
}

function filterCatalog() {
    const term = $('#catalogSearch').value.trim().toLowerCase();
    let visible = 0;
    $$('[data-catalog-row]').forEach((row) => {
        const shown = !term || `${row.dataset.code} ${row.dataset.name}`.toLowerCase().includes(term);
        row.hidden = !shown;
        if (shown) visible++;
    });
    $('#catalogTable').hidden = visible === 0;
    $('#catalogEmptyState').hidden = visible > 0;
}

function openCatalogDrawer(row = null) {
    activeCatalogRow = row;
    $('#catalogForm').reset();
    $$('.error', $('#catalogForm')).forEach((error) => (error.hidden = true));
    $('#catalogDrawerTitle').textContent = row ? `Manage ${row.dataset.code}` : 'Add course to catalog';
    $('#saveCatalogCourse').textContent = row ? 'Save course' : 'Add course';
    $('#catalogCode').readOnly = Boolean(row);
    if (row) {
        $('#catalogCode').value = row.dataset.code;
        $('#catalogName').value = row.dataset.name;
        const professors = row.dataset.professor.split(',').map((value) => value.trim());
        $$('#catalogProfessor input[type="checkbox"]').forEach((option) => (option.checked = professors.includes(option.value)));
        const tas = (row.dataset.tas || '').split(',').map((value) => value.trim()).filter(Boolean);
        $$('#catalogTas option').forEach((option) => (option.selected = tas.includes(option.value)));
        $('#catalogEnrollment').value = row.dataset.enrollment || 0;
        $('#catalogCapacity').value = row.dataset.capacity;
        $('#catalogProjects').value = row.dataset.projects || 0;
        $('#catalogAllowance').value = row.dataset.allowance || 0;
    }
    window.refreshCatalogTaPicker?.();
    updateProfessorPicker();
    $('#catalogDrawer').classList.add('open');
    $('#catalogDrawer').setAttribute('aria-hidden', 'false');
    $('#catalogOverlay').hidden = false;
    (row ? $('#catalogName') : $('#catalogCode')).focus();
}

function closeCatalogDrawer() {
    closeProfessorPicker();
    $('#catalogDrawer').classList.remove('open');
    $('#catalogDrawer').setAttribute('aria-hidden', 'true');
    $('#catalogOverlay').hidden = true;
    activeCatalogRow = null;
}

function bindCatalogButton(button) {
    button.onclick = () => openCatalogDrawer(button.closest('[data-catalog-row]'));
}

$('#catalogForm').onsubmit = (event) => {
    event.preventDefault();
    const code = $('#catalogCode').value.trim().toUpperCase().replace(/\s+/g, ' ');
    const name = $('#catalogName').value.trim();
    const professors = $$('#catalogProfessor input[type="checkbox"]:checked').map((option) => option.value);
    const professor = professors.join(', ');
    const tas = $$('#catalogTas option:checked').map((option) => option.value).join(', ');
    const enrollment = Number($('#catalogEnrollment').value || 0);
    const capacity = Number($('#catalogCapacity').value);
    const projects = Number($('#catalogProjects').value || 0);
    const allowance = Number($('#catalogAllowance').value);
    const duplicate = $$('[data-catalog-row]').some((row) => row !== activeCatalogRow && row.dataset.code.toLowerCase() === code.toLowerCase());
    const errors = [[!/^([A-Z]{2,4})\s\d{3}$/.test(code), $('#catalogCodeError'), 'Use a code such as CS 420.'], [duplicate, $('#catalogCodeError'), 'This course code already exists in the catalog.'], [!name, $('#catalogNameError'), 'Enter the course name.'], [professors.length < 1 || professors.length > 3, $('#catalogProfessorError'), professors.length > 3 ? 'Choose no more than three professors.' : 'Choose at least one professor.'], [!Number.isInteger(capacity) || capacity < 1 || enrollment > capacity, $('#catalogCapacityError'), enrollment > capacity ? 'Capacity cannot be less than enrollment.' : 'Enter a valid capacity.'], [!Number.isInteger(allowance) || allowance < 0 || allowance > 3, $('#catalogAllowanceError'), 'Project allowance must be between zero and three.']];
    $$('.error', $('#catalogForm')).forEach((error) => (error.hidden = true));
    errors.forEach(([bad, error, message]) => { if (bad) { error.textContent = message; error.hidden = false; } });
    if (errors.some(([bad]) => bad)) return;
    const adding = !activeCatalogRow;
    if (adding) {
        activeCatalogRow = document.createElement('tr');
        activeCatalogRow.dataset.catalogRow = '';
        activeCatalogRow.innerHTML = '<td><strong></strong><br><small></small></td><td></td><td></td><td data-assignment-count>0 semesters</td><td><button type="button" data-manage-catalog>Manage</button></td>';
        $('#catalogTable tbody').append(activeCatalogRow);
    }
    Object.assign(activeCatalogRow.dataset, {code, name, professor, tas, enrollment, capacity, projects, allowance});
    $('td:nth-child(1) strong', activeCatalogRow).textContent = code;
    $('td:nth-child(1) small', activeCatalogRow).textContent = name;
    activeCatalogRow.children[1].textContent = professor;
    activeCatalogRow.children[2].textContent = capacity;
    $$('[data-manage-course]').filter((button) => button.dataset.code === code).forEach((button) => { button.dataset.name = name; button.closest('tr').querySelector('td:first-child small').textContent = name; });
    bindCatalogButton($('[data-manage-catalog]', activeCatalogRow));
    updateCatalogAssignmentCounts();
    filterCatalog();
    closeCatalogDrawer();
    persistAcademic({action: adding ? 'Added catalog course' : 'Updated catalog course', target: code, result: 'Success', reason: 'Validated reusable course catalog', details: `${name}; ${professors.length} professor(s); ${tas || 'no TAs'}; capacity ${capacity}`});
    showToast(`${code} was ${adding ? 'added to the course catalog' : 'updated'} successfully.`);
};

function updateProfessorPicker(changed = null) {
    const choices = $$('#catalogProfessor input[type="checkbox"]');
    let selected = choices.filter((choice) => choice.checked);
    if (selected.length > 3 && changed) {
        changed.checked = false;
        selected = choices.filter((choice) => choice.checked);
    }
    choices.forEach((choice) => (choice.disabled = !choice.checked && selected.length >= 3));
    $('#catalogProfessorCount').textContent = `${selected.length} of 3 selected`;
    $('#catalogProfessorSummary').textContent = selected.length ? `${selected.length} professor${selected.length === 1 ? '' : 's'} selected` : 'Choose up to three professors';
    $('#catalogProfessorChips').innerHTML = selected.map((choice) => `<button type="button" data-remove-professor="${choice.value}" aria-label="Remove ${choice.value}">${choice.value}<span aria-hidden="true">×</span></button>`).join('');
    $$('[data-remove-professor]', $('#catalogProfessorChips')).forEach((button) => {
        button.onclick = () => {
            const choice = choices.find((item) => item.value === button.dataset.removeProfessor);
            if (choice) choice.checked = false;
            updateProfessorPicker();
        };
    });
    $('#catalogProfessorError').hidden = true;
}

$$('#catalogProfessor input[type="checkbox"]').forEach((choice) => {
    choice.onchange = () => updateProfessorPicker(choice);
});

function closeProfessorPicker() {
    $('#catalogProfessorPopover').hidden = true;
    $('#catalogProfessorTrigger').setAttribute('aria-expanded', 'false');
}

$('#catalogProfessorTrigger').onclick = () => {
    const opening = $('#catalogProfessorPopover').hidden;
    $('#catalogProfessorPopover').hidden = !opening;
    $('#catalogProfessorTrigger').setAttribute('aria-expanded', String(opening));
    if (opening) {
        $('#catalogProfessorSearch').value = '';
        $$('.professor-options label', $('#catalogProfessor')).forEach((option) => (option.hidden = false));
        $('#catalogProfessorEmpty').hidden = true;
        $('#catalogProfessorSearch').focus();
    }
};

$('#catalogProfessorSearch').oninput = () => {
    const term = $('#catalogProfessorSearch').value.trim().toLowerCase();
    let visible = 0;
    $$('.professor-options label', $('#catalogProfessor')).forEach((option) => {
        option.hidden = term !== '' && !option.textContent.toLowerCase().includes(term);
        if (!option.hidden) visible++;
    });
    $('#catalogProfessorEmpty').hidden = visible > 0;
};

document.addEventListener('click', (event) => {
    if (!$('#catalogProfessor').contains(event.target)) closeProfessorPicker();
});

$('#catalogSearch').oninput = filterCatalog;
$('#closeCatalog').onclick = $('#cancelCatalog').onclick = $('#catalogOverlay').onclick = closeCatalogDrawer;

tabs.forEach((tab) => (tab.onclick = () => {
    tabs.forEach((item) => item.classList.toggle('active', item === tab));
    const coursesActive = tab.dataset.courseTab === 'courses';
    $('#semestersPanel').hidden = coursesActive;
    $('#semesterToolbar').hidden = coursesActive;
    $('#semestersEmptyState').hidden = true;
    $('#catalogPanel').hidden = !coursesActive;
    $('#coursesPanel').hidden = true;
    $('#addAcademic').textContent = coursesActive ? '+ Add course' : '+ Add semester';
    coursesActive ? filterCatalog() : filterSemesters();
}));

$('#addAcademic').onclick = () => tabs.find((tab) => tab.classList.contains('active')).dataset.courseTab === 'courses' ? openCatalogDrawer() : startAddingSemester();
$('#emptyAddSemester').onclick = startAddingSemester;
$('#viewSemesterCourses').onclick = () => {
    const semesterName = $('h2', activeSemesterCard).textContent;
    closeSemesterDrawer();
    tabs.find((tab) => tab.dataset.courseTab === 'courses').click();
    $('#catalogPanel').hidden = true;
    $('#coursesPanel').hidden = false;
    $('#courseSemesterFilter').value = semesterName;
    filterCourses();
};
$('#addSemesterCourse').onclick = () => {
    const semesterName = $('h2', activeSemesterCard).textContent;
    closeSemesterDrawer();
    startAddingCourse(semesterName);
};
$('#closeSemester').onclick = $('#cancelSemester').onclick = $('#semesterOverlay').onclick = closeSemesterDrawer;
$('#closeCourse').onclick = $('#cancelCourse').onclick = $('#courseOverlay').onclick = closeCourseDrawer;
$('#semesterSearch').oninput = $('#semesterStatusFilter').onchange = filterSemesters;
$('#courseSearch').oninput = $('#courseSemesterFilter').onchange = filterCourses;
$('#semesterToast button').onclick = () => ($('#semesterToast').hidden = true);

function applySemesterSave() {
    const adding = !activeSemesterCard;
    const previousName = adding ? '' : $('h2', activeSemesterCard).textContent;
    const name = $('#semesterName').value.trim();
    const status = $('#semesterStatus').value;
    if (status === 'active') {
        $$('.semester-card[data-status="active"]').filter((card) => card !== activeSemesterCard).forEach((card) => {
            card.dataset.status = 'completed';
            const [label, tone] = statusPresentation('completed');
            $('.badge', card).textContent = label;
            $('.badge', card).className = `badge ${tone}`.trim();
        });
    }
    if (adding) {
        activeSemesterCard = document.createElement('article');
        activeSemesterCard.className = 'card semester-card';
        activeSemesterCard.innerHTML = '<span class="badge"></span><h2></h2><p></p><footer><div><strong>0 courses</strong><small>0 students</small></div><button type="button" data-manage>Manage</button></footer>';
        $('#semestersPanel').prepend(activeSemesterCard);
    }
    Object.assign(activeSemesterCard.dataset, {status, start: $('#semesterStart').value, end: $('#semesterEnd').value, courses: activeSemesterCard.dataset.courses || 0, students: activeSemesterCard.dataset.students || 0});
    $('h2', activeSemesterCard).textContent = name;
    $('p', activeSemesterCard).textContent = formatRange(activeSemesterCard.dataset.start, activeSemesterCard.dataset.end);
    const [label, tone] = statusPresentation(status);
    $('.badge', activeSemesterCard).textContent = label;
    $('.badge', activeSemesterCard).className = `badge ${tone}`.trim();
    $('[data-manage]', activeSemesterCard).dataset.manage = name;
    if (previousName && previousName !== name) $$('[data-course-row]').filter((row) => row.dataset.semester === previousName).forEach((row) => { row.dataset.semester = name; row.children[2].textContent = name; $('[data-manage-course]', row).dataset.semester = name; });
    bindDynamicContent();
    closeSemesterDrawer();
    persistAcademic({action: adding ? 'Added semester' : 'Updated semester', target: name, result: 'Success', reason: 'Validated semester lifecycle', details: `Status: ${label}`});
    showToast(`${name} was ${adding ? 'added' : 'updated'} successfully.`);
}

$('#semesterForm').onsubmit = (event) => {
    event.preventDefault();
    const name = $('#semesterName').value.trim();
    const start = $('#semesterStart').value;
    const end = $('#semesterEnd').value;
    const duplicate = $$('.semester-card').some((card) => card !== activeSemesterCard && $('h2', card).textContent.trim().toLowerCase() === name.toLowerCase());
    const checks = [[!name, $('#semesterNameError'), 'Enter a semester name.'], [duplicate, $('#semesterNameError'), 'A semester with this name already exists.'], [!start, $('#semesterStartError'), 'Choose a start date.'], [!end, $('#semesterEndError'), 'Choose an end date.'], [start && end && end <= start, $('#semesterEndError'), 'End date must be after the start date.']];
    $$('.error', $('#semesterForm')).forEach((error) => (error.hidden = true));
    checks.forEach(([bad, error, message]) => { if (bad) { error.textContent = message; error.hidden = false; } });
    if (checks.some(([bad]) => bad)) return;
    const status = $('#semesterStatus').value;
    if (status !== (activeSemesterCard?.dataset.status || 'upcoming') && ['active', 'completed', 'archived'].includes(status)) {
        const copy = status === 'active' ? `Activate ${name}? The current active semester will be marked completed.` : `${status === 'archived' ? 'Archive' : 'Complete'} ${name}? Its historical records will remain available.`;
        confirmChange(`${statusPresentation(status)[0]} semester`, copy, statusPresentation(status)[0], applySemesterSave);
    } else applySemesterSave();
};

$('#archiveSemester').onclick = () => {
    const name = $('h2', activeSemesterCard).textContent;
    confirmChange('Archive semester', `Archive ${name}? Courses and historical records will remain available.`, 'Archive', () => { $('#semesterStatus').value = 'archived'; applySemesterSave(); });
};

$('#courseForm').onsubmit = (event) => {
    event.preventDefault();
    const code = $('#courseCode').value.trim().toUpperCase();
    const name = $('#courseName').value.trim();
    const professors = $$('#courseProfessor option:checked').map((option) => option.value);
    const students = Number($('#courseStudents').value || 0);
    const capacity = Number($('#courseCapacity').value || 0);
    const allowance = Number($('#courseAllowance').value);
    const missingCatalogCourse = !activeCourseButton && !$('#courseCatalog').value;
    const duplicate = $$('[data-manage-course]').some((button) => button !== activeCourseButton && button.dataset.code.toLowerCase() === code.toLowerCase() && button.dataset.semester === $('#courseSemester').value && button.closest('tr').dataset.archived !== 'true');
    const errors = [[missingCatalogCourse, $('#courseCatalogError'), 'Choose an available course.'], [!code, $('#courseCodeError'), 'Choose an available course.'], [duplicate, $('#courseCodeError'), 'This course is already assigned to the selected semester.'], [!name, $('#courseNameError'), 'Choose an available course.'], [professors.length < 1 || professors.length > 3, $('#courseProfessorError'), professors.length > 3 ? 'Choose no more than three professors.' : 'Choose at least one eligible professor.'], [capacity < 1 || students > capacity, $('#courseCapacityError'), students > capacity ? 'Capacity cannot be less than current enrollment.' : 'Enter a valid capacity.'], [!Number.isInteger(allowance) || allowance < 0 || allowance > 3, $('#courseAllowanceError'), 'Academic Project allowance must be between zero and three.']];
    $$('.error', $('#courseForm')).forEach((error) => (error.hidden = true));
    errors.forEach(([bad, error, message]) => { if (bad) { error.textContent = message; error.hidden = false; } });
    if (errors.some(([bad]) => bad)) return;
    const adding = !activeCourseButton;
    const previousSemester = activeCourseButton?.dataset.semester || '';
    if (adding) {
        const row = document.createElement('tr');
        row.dataset.courseRow = '';
        row.dataset.archived = 'false';
        row.innerHTML = `<td><strong>${escapeHtml(code)}</strong><br><small></small></td><td></td><td></td><td></td><td></td><td><button type="button" hidden data-manage-course>Assigned</button></td>`;
        $('#coursesTable tbody').append(row);
        activeCourseButton = $('[data-manage-course]', row);
    }
    const row = activeCourseButton.closest('tr');
    const semester = $('#courseSemester').value;
    const projects = Number($('#courseProjects').value || 0);
    const tas = $$('#courseTas option:checked').map((option) => option.value).join(', ');
    row.dataset.semester = semester;
    row.dataset.archived = 'false';
    row.children[0].querySelector('strong').textContent = code;
    row.children[0].querySelector('small').textContent = name;
    row.children[1].textContent = professors.join(', ');
    row.children[2].textContent = semester;
    row.children[3].textContent = `${students} / ${capacity}`;
    row.children[4].innerHTML = `<strong>${projects} of ${allowance} used</strong><br><small>${projects >= allowance ? 'Project limit reached' : `${allowance - projects} available`}</small>`;
    Object.assign(activeCourseButton.dataset, {code, name, professor: professors.join(', '), semester, students, capacity, projects, tas, allowance});
    syncSemesterStats(previousSemester);
    syncSemesterStats(semester);
    bindDynamicContent();
    closeCourseDrawer();
    persistAcademic({action: adding ? 'Added course' : 'Updated course', target: code, result: 'Success', reason: 'Validated course assignment and capacity', details: `${students} of ${capacity} seats; ${professors.length} professor(s)`});
    showToast(`${code} was ${adding ? 'assigned to the semester' : 'updated'} successfully.`);
};

$('#archiveCourse').onclick = () => {
    const code = activeCourseButton.dataset.code;
    confirmChange('Archive course', `Archive ${code}? It will leave the active list, while historical records remain available.`, 'Archive course', () => {
        const semester = activeCourseButton.dataset.semester;
        activeCourseButton.closest('tr').dataset.archived = 'true';
        syncSemesterStats(semester);
        closeCourseDrawer();
        bindDynamicContent();
        persistAcademic({action: 'Archived course', target: code, result: 'Success', reason: 'Administrator confirmed archival', details: 'Historical records retained'});
        showToast(`${code} was archived.`);
    });
};

const requestedState = new URLSearchParams(location.search).get('state');
restoreAcademic().then(() => {
    if (requestedState === 'empty-semesters') { $('#semestersPanel').innerHTML = ''; bindDynamicContent(); }
    if (requestedState === 'empty-courses') { tabs[1].click(); $('#catalogPanel').hidden = true; $('#coursesPanel').hidden = false; $$('[data-course-row]').forEach((row) => (row.hidden = true)); $('#coursesTable').hidden = true; $('#coursesEmptyState').hidden = false; }
    if (requestedState === 'error') { $('#semestersPanel').hidden = true; $('#semesterToolbar').hidden = true; $('#catalogPanel').hidden = true; $('#coursesPanel').hidden = true; $('#academicSummary')?.setAttribute('hidden', ''); $('#academicErrorState').hidden = false; }
});
