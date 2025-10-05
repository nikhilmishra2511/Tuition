let currentUser = null;
let teacherId = null;
let teacherCourseId = null;
let currentSubjectId = null;
let currentSubjectName = null;
let currentCourseId = null;
let currentAttendanceData = {};

document.addEventListener('DOMContentLoaded', function() {
    checkAuth();
    setupDateRestrictions();
    setupModalCloseHandlers();
    setupFormHandlers();
});

function checkAuth() {
    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=get_user_info'
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            currentUser = data.user;
            teacherId = data.teacher_id;
            teacherCourseId = data.course_id;
            
            document.getElementById('userName').textContent = currentUser.name;
            document.getElementById('userEmail').textContent = currentUser.email;
            document.getElementById('userAvatar').textContent = currentUser.name.charAt(0).toUpperCase();
            
            loadTeacherSubjects();
        } else {
            window.location.href = '../auth/index.html';
        }
    })
    .catch(err => {
        console.error('Auth error:', err);
        window.location.href = '../auth/index.html';
    });
}

function setupDateRestrictions() {
    const today = new Date();
    const yesterday = new Date(today);
    yesterday.setDate(yesterday.getDate() - 1);
    
    const attendanceDate = document.getElementById('attendanceDate');
    attendanceDate.value = today.toISOString().split('T')[0];
    attendanceDate.min = yesterday.toISOString().split('T')[0];
    attendanceDate.max = today.toISOString().split('T')[0];
}

function setupModalCloseHandlers() {
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('modal')) {
            closeModal(e.target.id);
        }
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const openModal = document.querySelector('.modal.show');
            if (openModal) {
                closeModal(openModal.id);
            }
        }
    });
}

function setupFormHandlers() {
    document.getElementById('addResultForm').addEventListener('submit', handleAddResult);
    document.getElementById('addAnnouncementForm').addEventListener('submit', handleAddAnnouncement);
    document.getElementById('newRequestForm').addEventListener('submit', handleNewRequest);
    
    document.getElementById('requestCourse').addEventListener('change', function() {
        const courseId = this.value;
        if (courseId) {
            loadSubjectsForRequest(courseId);
        } else {
            document.getElementById('requestSubject').innerHTML = '<option value="">First select a course</option>';
        }
    });
}

function openModal(modalId) {
    const modal = document.getElementById(modalId);
    modal.style.display = 'block';
    setTimeout(() => modal.classList.add('show'), 10);
}

function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    modal.classList.remove('show');
    setTimeout(() => modal.style.display = 'none', 300);
}

function loadTeacherSubjects() {
    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=get_teacher_subjects'
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            const select = document.getElementById('classSubjectSelector');
            select.innerHTML = '<option value="">Choose a subject...</option>';
            data.subjects.forEach(subject => {
                select.innerHTML += `<option value="${subject.id}" data-course-id="${subject.course_id}" data-subject-name="${subject.subject_name}" data-course-name="${subject.course_name}">${subject.subject_name} - ${subject.course_name}</option>`;
            });
        }
    })
    .catch(err => console.error('Load subjects error:', err));
}

function onSubjectChange() {
    const select = document.getElementById('classSubjectSelector');
    const selectedOption = select.options[select.selectedIndex];
    
    currentSubjectId = select.value;
    
    if (!currentSubjectId) {
        currentSubjectName = null;
        currentCourseId = null;
        document.getElementById('totalStudents').textContent = '-';
        document.getElementById('presentToday').textContent = '-';
        document.getElementById('unpaidFees').textContent = '-';
        return;
    }
    
    currentSubjectName = selectedOption.getAttribute('data-subject-name');
    currentCourseId = selectedOption.getAttribute('data-course-id');
    
    loadDashboardStats();
}

function loadDashboardStats() {
    if (!currentSubjectId) {
        showAlert('Please select a subject first', 'error');
        return;
    }

    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=get_dashboard_stats&subject_id=${currentSubjectId}&course_id=${currentCourseId}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            document.getElementById('totalStudents').textContent = data.stats.total_students;
            document.getElementById('presentToday').textContent = data.stats.present_today;
            document.getElementById('unpaidFees').textContent = data.stats.unpaid_fees;
        }
    })
    .catch(err => console.error('Stats error:', err));
}

function switchTab(tabName) {
    document.querySelectorAll('.tab').forEach(tab => tab.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
    
    event.target.classList.add('active');
    document.getElementById(tabName).classList.add('active');
    
    if (!currentSubjectId && tabName !== 'requests') {
        return;
    }
    
    switch(tabName) {
        case 'attendance':
            break;
        case 'results':
            loadResults();
            break;
        case 'announcements':
            loadAnnouncements();
            break;
        case 'fees':
            loadFeeStatus();
            break;
        case 'requests':
            loadRequests();
            break;
        case 'reports':
            break;
    }
}

function loadAttendance() {
    if (!currentSubjectId) {
        showAlert('Please select a subject first', 'error');
        return;
    }

    const date = document.getElementById('attendanceDate').value;
    
    if (!date) {
        showAlert('Please select a date', 'error');
        return;
    }

    document.getElementById('attendanceContent').innerHTML = '<div class="loading">Loading attendance...</div>';
    document.getElementById('saveAttendanceSection').style.display = 'none';

    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=get_attendance&date=${date}&subject_id=${currentSubjectId}&course_id=${currentCourseId}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            currentAttendanceData = {
                date: date,
                subjectId: currentSubjectId,
                courseId: currentCourseId,
                students: data.students
            };
            displayAttendance(data.students);
            document.getElementById('saveAttendanceSection').style.display = 'block';
        } else {
            document.getElementById('attendanceContent').innerHTML = `<div class="alert alert-error">${data.message}</div>`;
        }
    })
    .catch(err => {
        console.error('Attendance error:', err);
        document.getElementById('attendanceContent').innerHTML = '<div class="alert alert-error">Failed to load attendance</div>';
    });
}

function displayAttendance(students) {
    if (students.length === 0) {
        document.getElementById('attendanceContent').innerHTML = '<div class="alert alert-error">No students found for this subject</div>';
        return;
    }

    let html = '<div class="attendance-grid">';
    students.forEach(student => {
        const status = student.attendance_status || 'not_marked';
        html += `
            <div class="student-card ${status}" data-student-id="${student.id}">
                <h4>${student.name}</h4>
                <p>Roll: ${student.roll_no}</p>
                <div class="attendance-buttons">
                    <button class="attendance-btn btn-success" onclick="markAttendanceLocal(${student.id}, 'present')">Present</button>
                    <button class="attendance-btn btn-danger" onclick="markAttendanceLocal(${student.id}, 'absent')">Absent</button>
                    <button class="attendance-btn btn-warning" onclick="markAttendanceLocal(${student.id}, 'late')">Late</button>
                </div>
            </div>
        `;
    });
    html += '</div>';
    document.getElementById('attendanceContent').innerHTML = html;
}

function markAttendanceLocal(studentId, status) {
    const studentCard = document.querySelector(`[data-student-id="${studentId}"]`);
    studentCard.className = `student-card ${status}`;
    
    const student = currentAttendanceData.students.find(s => s.id == studentId);
    if (student) {
        student.attendance_status = status;
    }
}

function markAllPresent() {
    if (!currentAttendanceData.students || currentAttendanceData.students.length === 0) {
        showAlert('Please load attendance first', 'error');
        return;
    }

    currentAttendanceData.students.forEach(student => {
        markAttendanceLocal(student.id, 'present');
    });
    showAlert('All students marked as present! Remember to save attendance.', 'success');
}

function saveAttendance() {
    if (!currentAttendanceData.date || !currentAttendanceData.subjectId) {
        showAlert('No attendance data to save', 'error');
        return;
    }

    const attendanceRecords = currentAttendanceData.students.map(student => ({
        student_id: student.id,
        status: student.attendance_status || 'absent'
    }));

    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=save_bulk_attendance&date=${currentAttendanceData.date}&subject_id=${currentAttendanceData.subjectId}&course_id=${currentAttendanceData.courseId}&attendance=${encodeURIComponent(JSON.stringify(attendanceRecords))}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            showAlert('Attendance saved successfully!', 'success');
            loadDashboardStats();
        } else {
            showAlert(data.message, 'error');
        }
    })
    .catch(err => {
        console.error('Save attendance error:', err);
        showAlert('Failed to save attendance', 'error');
    });
}

function loadResults() {
    if (!currentSubjectId) {
        showAlert('Please select a subject first', 'error');
        return;
    }

    document.getElementById('resultsContent').innerHTML = '<div class="loading">Loading results...</div>';

    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=get_results&subject_id=${currentSubjectId}&course_id=${currentCourseId}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            displayResults(data.results);
        } else {
            document.getElementById('resultsContent').innerHTML = `<div class="alert alert-error">${data.message}</div>`;
        }
    })
    .catch(err => {
        console.error('Results error:', err);
        document.getElementById('resultsContent').innerHTML = '<div class="alert alert-error">Failed to load results</div>';
    });
}

function displayResults(results) {
    if (results.length === 0) {
        document.getElementById('resultsContent').innerHTML = '<div class="alert alert-error">No results found for this subject</div>';
        return;
    }

    let html = `
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Student Name</th>
                        <th>Roll No</th>
                        <th>Marks</th>
                        <th>Grade</th>
                        <th>Exam Type</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
    `;

    results.forEach(result => {
        html += `
            <tr>
                <td>${result.student_name}</td>
                <td>${result.roll_no}</td>
                <td>${result.marks}/100</td>
                <td>${result.grade}</td>
                <td>${result.exam_type}</td>
                <td>
                    <button class="btn btn-danger" onclick="deleteResult(${result.id})">Delete</button>
                </td>
            </tr>
        `;
    });

    html += `
                </tbody>
            </table>
        </div>
    `;

    document.getElementById('resultsContent').innerHTML = html;
}

function showAddResultModal() {
    if (!currentSubjectId) {
        showAlert('Please select a subject first', 'error');
        return;
    }
    loadStudentsForResults();
    openModal('addResultModal');
}

function loadStudentsForResults() {
    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=get_students&course_id=${currentCourseId}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            const select = document.getElementById('resultStudent');
            select.innerHTML = '<option value="">Select Student</option>';
            data.students.forEach(student => {
                select.innerHTML += `<option value="${student.id}">${student.name} (${student.roll_no})</option>`;
            });
        }
    })
    .catch(err => console.error('Load students error:', err));
}

function handleAddResult(e) {
    e.preventDefault();
    
    const formData = new FormData();
    formData.append('action', 'add_result');
    formData.append('student_id', document.getElementById('resultStudent').value);
    formData.append('subject_id', currentSubjectId);
    formData.append('course_id', currentCourseId);
    formData.append('marks', document.getElementById('resultMarks').value);
    formData.append('grade', document.getElementById('resultGrade').value);
    formData.append('exam_type', document.getElementById('resultExamType').value);

    fetch('index.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            showAlert('Result added successfully!', 'success');
            closeModal('addResultModal');
            loadResults();
            loadDashboardStats();
            document.getElementById('addResultForm').reset();
        } else {
            showAlert(data.message, 'error');
        }
    })
    .catch(err => {
        console.error('Add result error:', err);
        showAlert('Failed to add result', 'error');
    });
}

function deleteResult(resultId) {
    if (!confirm('Are you sure you want to delete this result?')) return;

    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=delete_result&result_id=${resultId}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            showAlert('Result deleted successfully!', 'success');
            loadResults();
            loadDashboardStats();
        } else {
            showAlert(data.message, 'error');
        }
    })
    .catch(err => {
        console.error('Delete result error:', err);
        showAlert('Failed to delete result', 'error');
    });
}

function loadAnnouncements() {
    if (!currentSubjectId) {
        showAlert('Please select a subject first', 'error');
        return;
    }

    document.getElementById('announcementsContent').innerHTML = '<div class="loading">Loading announcements...</div>';

    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=get_announcements&course_id=${currentCourseId}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            displayAnnouncements(data.announcements);
        } else {
            document.getElementById('announcementsContent').innerHTML = `<div class="alert alert-error">${data.message}</div>`;
        }
    })
    .catch(err => {
        console.error('Announcements error:', err);
        document.getElementById('announcementsContent').innerHTML = '<div class="alert alert-error">Failed to load announcements</div>';
    });
}

function displayAnnouncements(announcements) {
    if (announcements.length === 0) {
        document.getElementById('announcementsContent').innerHTML = '<div class="alert alert-error">No announcements found</div>';
        return;
    }

    let html = '';
    announcements.forEach(announcement => {
        const date = new Date(announcement.created_at).toLocaleDateString();
        const isOwnAnnouncement = announcement.teacher_id == teacherId;
        
        html += `
            <div style="background: rgba(255,255,255,0.1); border-radius: 10px; padding: 1.5rem; margin-bottom: 1rem; border-left: 4px solid #667eea;">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 1rem;">
                    <h4 style="color: #667eea; margin: 0;">${announcement.title}</h4>
                    <div style="text-align: right;">
                        <div style="font-size: 0.9rem; color: #b3c6d8;">By: ${announcement.teacher_name}</div>
                        <div style="font-size: 0.8rem; color: #b3c6d8;">${date}</div>
                        ${isOwnAnnouncement ? `<button class="btn btn-danger" style="padding: 4px 8px; font-size: 0.8rem; margin-top: 0.5rem;" onclick="deleteAnnouncement(${announcement.id})">Delete</button>` : ''}
                    </div>
                </div>
                <p style="margin: 0; line-height: 1.6;">${announcement.content}</p>
            </div>
        `;
    });

    document.getElementById('announcementsContent').innerHTML = html;
}

function showAddAnnouncementModal() {
    if (!currentSubjectId) {
        showAlert('Please select a subject first', 'error');
        return;
    }
    openModal('addAnnouncementModal');
}

function handleAddAnnouncement(e) {
    e.preventDefault();
    
    const title = document.getElementById('announcementTitle').value;
    const content = document.getElementById('announcementContent').value;

    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=add_announcement&title=${encodeURIComponent(title)}&content=${encodeURIComponent(content)}&course_id=${currentCourseId}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            showAlert('Announcement posted successfully!', 'success');
            closeModal('addAnnouncementModal');
            loadAnnouncements();
            document.getElementById('addAnnouncementForm').reset();
        } else {
            showAlert(data.message, 'error');
        }
    })
    .catch(err => {
        console.error('Add announcement error:', err);
        showAlert('Failed to post announcement', 'error');
    });
}

function deleteAnnouncement(announcementId) {
    if (!confirm('Are you sure you want to delete this announcement?')) return;

    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=delete_announcement&announcement_id=${announcementId}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            showAlert('Announcement deleted successfully!', 'success');
            loadAnnouncements();
        } else {
            showAlert(data.message, 'error');
        }
    })
    .catch(err => {
        console.error('Delete announcement error:', err);
        showAlert('Failed to delete announcement', 'error');
    });
}

function loadFeeStatus() {
    if (!currentSubjectId) {
        showAlert('Please select a subject first', 'error');
        return;
    }

    document.getElementById('feesContent').innerHTML = '<div class="loading">Loading fee status...</div>';

    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=get_fee_status&course_id=${currentCourseId}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            displayFeeStatus(data.fees);
        } else {
            document.getElementById('feesContent').innerHTML = `<div class="alert alert-error">${data.message}</div>`;
        }
    })
    .catch(err => {
        console.error('Fee status error:', err);
        document.getElementById('feesContent').innerHTML = '<div class="alert alert-error">Failed to load fee status</div>';
    });
}

function displayFeeStatus(fees) {
    if (fees.length === 0) {
        document.getElementById('feesContent').innerHTML = '<div class="alert alert-error">No fee records found for this course</div>';
        return;
    }

    let html = `
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Roll No</th>
                        <th>Amount</th>
                        <th>Due Date</th>
                        <th>Status</th>
                        <th>Payment Date</th>
                    </tr>
                </thead>
                <tbody>
    `;

    fees.forEach(fee => {
        const dueDate = new Date(fee.due_date).toLocaleDateString();
        const paymentDate = fee.payment_date ? new Date(fee.payment_date).toLocaleDateString() : '-';
        
        html += `
            <tr>
                <td>${fee.student_name}</td>
                <td>${fee.roll_no}</td>
                <td>₹${fee.amount}</td>
                <td>${dueDate}</td>
                <td>
                    <select class="fee-status-select" onchange="updateFeeStatus(${fee.id}, this.value)">
                        <option value="paid" ${fee.status === 'paid' ? 'selected' : ''}>PAID</option>
                        <option value="unpaid" ${fee.status === 'unpaid' ? 'selected' : ''}>UNPAID</option>
                        <option value="partial" ${fee.status === 'partial' ? 'selected' : ''}>PARTIAL</option>
                    </select>
                </td>
                <td>${paymentDate}</td>
            </tr>
        `;
    });

    html += `
                </tbody>
            </table>
        </div>
    `;

    document.getElementById('feesContent').innerHTML = html;
}

function updateFeeStatus(feeId, newStatus) {
    if (!confirm(`Are you sure you want to mark this fee as ${newStatus.toUpperCase()}?`)) {
        loadFeeStatus();
        return;
    }

    const paymentDate = newStatus === 'paid' ? new Date().toISOString().split('T')[0] : '';

    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=update_fee_status&fee_id=${feeId}&status=${newStatus}&payment_date=${paymentDate}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            showAlert('Fee status updated successfully!', 'success');
            loadFeeStatus();
            loadDashboardStats();
        } else {
            showAlert(data.message, 'error');
            loadFeeStatus();
        }
    })
    .catch(err => {
        console.error('Update fee status error:', err);
        showAlert('Failed to update fee status', 'error');
        loadFeeStatus();
    });
}

function loadRequests() {
    document.getElementById('requestsContent').innerHTML = '<div class="loading">Loading requests...</div>';

    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=get_subject_requests'
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            displayRequests(data.requests);
        } else {
            document.getElementById('requestsContent').innerHTML = `<div class="alert alert-error">${data.message}</div>`;
        }
    })
    .catch(err => {
        console.error('Requests error:', err);
        document.getElementById('requestsContent').innerHTML = '<div class="alert alert-error">Failed to load requests</div>';
    });
}

function displayRequests(requests) {
    if (requests.length === 0) {
        document.getElementById('requestsContent').innerHTML = '<div class="alert alert-error">No subject requests found</div>';
        return;
    }

    let html = `
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Course</th>
                        <th>Subject</th>
                        <th>Request Date</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
    `;

    requests.forEach(request => {
        const requestDate = new Date(request.requested_at).toLocaleDateString();
        
        html += `
            <tr>
                <td>${request.course_name}</td>
                <td>${request.subject_name}</td>
                <td>${requestDate}</td>
                <td><span class="status-badge status-${request.status}">${request.status.toUpperCase()}</span></td>
                <td>
                    ${request.status === 'pending' ? `<button class="btn btn-danger" onclick="cancelRequest(${request.id})">Cancel</button>` : '-'}
                </td>
            </tr>
        `;
    });

    html += `
                </tbody>
            </table>
        </div>
    `;

    document.getElementById('requestsContent').innerHTML = html;
}

function showNewRequestModal() {
    loadCoursesForRequest();
    openModal('newRequestModal');
}

function loadCoursesForRequest() {
    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=get_courses'
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            const select = document.getElementById('requestCourse');
            select.innerHTML = '<option value="">Select Course</option>';
            data.courses.forEach(course => {
                select.innerHTML += `<option value="${course.id}">${course.course_name}</option>`;
            });
        }
    })
    .catch(err => console.error('Load courses error:', err));
}

function loadSubjectsForRequest(courseId) {
    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=get_subjects_by_course&course_id=${courseId}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            const select = document.getElementById('requestSubject');
            select.innerHTML = '<option value="">Select Subject</option>';
            data.subjects.forEach(subject => {
                select.innerHTML += `<option value="${subject.id}">${subject.subject_name}</option>`;
            });
        }
    })
    .catch(err => console.error('Load subjects error:', err));
}

function handleNewRequest(e) {
    e.preventDefault();
    
    const courseId = document.getElementById('requestCourse').value;
    const subjectId = document.getElementById('requestSubject').value;

    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=submit_subject_request&course_id=${courseId}&subject_id=${subjectId}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            showAlert('Subject request submitted successfully!', 'success');
            closeModal('newRequestModal');
            loadRequests();
            document.getElementById('newRequestForm').reset();
        } else {
            showAlert(data.message, 'error');
        }
    })
    .catch(err => {
        console.error('Submit request error:', err);
        showAlert('Failed to submit request', 'error');
    });
}

function cancelRequest(requestId) {
    if (!confirm('Are you sure you want to cancel this request?')) return;

    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=cancel_request&request_id=${requestId}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            showAlert('Request cancelled successfully!', 'success');
            loadRequests();
        } else {
            showAlert(data.message, 'error');
        }
    })
    .catch(err => {
        console.error('Cancel request error:', err);
        showAlert('Failed to cancel request', 'error');
    });
}

function generateAttendanceReport() {
    if (!currentSubjectId) {
        showAlert('Please select a subject first', 'error');
        return;
    }

    document.getElementById('reportsContent').innerHTML = '<div class="loading">Generating attendance report...</div>';

    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=generate_attendance_report&subject_id=${currentSubjectId}&course_id=${currentCourseId}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            displayAttendanceReport(data.report);
        } else {
            document.getElementById('reportsContent').innerHTML = `<div class="alert alert-error">${data.message}</div>`;
        }
    })
    .catch(err => {
        console.error('Report error:', err);
        document.getElementById('reportsContent').innerHTML = '<div class="alert alert-error">Failed to generate report</div>';
    });
}

function displayAttendanceReport(report) {
    let html = `
        <h4>Attendance Report - ${currentSubjectName}</h4>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Roll No</th>
                        <th>Total Classes</th>
                        <th>Present</th>
                        <th>Absent</th>
                        <th>Late</th>
                        <th>Attendance %</th>
                    </tr>
                </thead>
                <tbody>
    `;

    report.forEach(record => {
        const percentage = record.total_classes > 0 ? 
            ((record.present_count / record.total_classes) * 100).toFixed(1) : '0.0';
        
        html += `
            <tr>
                <td>${record.student_name}</td>
                <td>${record.roll_no}</td>
                <td>${record.total_classes}</td>
                <td>${record.present_count}</td>
                <td>${record.absent_count}</td>
                <td>${record.late_count}</td>
                <td>${percentage}%</td>
            </tr>
        `;
    });

    html += `
                </tbody>
            </table>
        </div>
    `;

    document.getElementById('reportsContent').innerHTML = html;
}

function generateResultsReport() {
    if (!currentSubjectId) {
        showAlert('Please select a subject first', 'error');
        return;
    }

    document.getElementById('reportsContent').innerHTML = '<div class="loading">Generating results report...</div>';

    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=generate_results_report&subject_id=${currentSubjectId}&course_id=${currentCourseId}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            displayResultsReport(data.report);
        } else {
            document.getElementById('reportsContent').innerHTML = `<div class="alert alert-error">${data.message}</div>`;
        }
    })
    .catch(err => {
        console.error('Report error:', err);
        document.getElementById('reportsContent').innerHTML = '<div class="alert alert-error">Failed to generate report</div>';
    });
}

function displayResultsReport(report) {
    let html = `
        <h4>Results Report - ${currentSubjectName}</h4>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Roll No</th>
                        <th>Average Marks</th>
                        <th>Best Grade</th>
                        <th>Total Exams</th>
                    </tr>
                </thead>
                <tbody>
    `;

    report.forEach(record => {
        html += `
            <tr>
                <td>${record.student_name}</td>
                <td>${record.roll_no}</td>
                <td>${record.avg_marks}</td>
                <td>${record.best_grade}</td>
                <td>${record.total_exams}</td>
            </tr>
        `;
    });

    html += `
                </tbody>
            </table>
        </div>
    `;

    document.getElementById('reportsContent').innerHTML = html;
}

function showAlert(message, type) {
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type}`;
    alertDiv.textContent = message;
    alertDiv.style.position = 'fixed';
    alertDiv.style.top = '20px';
    alertDiv.style.right = '20px';
    alertDiv.style.zIndex = '9999';
    alertDiv.style.minWidth = '300px';
    alertDiv.style.animation = 'slideIn 0.3s ease';
    
    document.body.appendChild(alertDiv);
    
    setTimeout(() => {
        alertDiv.style.animation = 'slideOut 0.3s ease';
        setTimeout(() => alertDiv.remove(), 300);
    }, 4000);
}

function logout() {
    if (confirm('Are you sure you want to logout?')) {
        fetch('index.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=logout'
        })
        .then(() => {
            window.location.href = '../../auth/index.html';
        })
        .catch(() => {
            window.location.href = '../../auth/index.html';
        });
    }
}