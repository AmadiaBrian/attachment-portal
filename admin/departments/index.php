<?php
session_start();
require_once '../../db.php';

if (!isset($_SESSION['admin_user'])) {
    app_log_event('admin', 'unauthorized_dashboard_access', [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ], 'WARN');
    header("Location: admin_login.php");
    exit();
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Add new department
    if (isset($_POST['add_department'])) {
        $name = $conn->real_escape_string(trim($_POST['dept_name']));
        $description = $conn->real_escape_string(trim($_POST['dept_description']));
        
        if (!empty($name)) {
            $sql = "INSERT INTO departments (name, description) VALUES (?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ss", $name, $description);
            $stmt->execute();
        }
    }
    // Add new course
    elseif (isset($_POST['add_course'])) {
        $name = $conn->real_escape_string(trim($_POST['course_name']));
        $code = $conn->real_escape_string(trim($_POST['course_code']));
        $dept_id = (int)$_POST['department_id'];
        $description = $conn->real_escape_string(trim($_POST['course_description']));
        
        if (!empty($name) && $dept_id > 0) {
            $sql = "INSERT INTO courses (department_id, name, code, description) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("isss", $dept_id, $name, $code, $description);
            $stmt->execute();
        }
    }
}

// Get all departments for dropdown
$departments = $conn->query("SELECT * FROM departments ORDER BY name");

// Get all courses with department names
$courses = $conn->query("
    SELECT c.*, d.name as department_name 
    FROM courses c 
    JOIN departments d ON c.department_id = d.id 
    ORDER BY d.name, c.name
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Departments & Courses - Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body {
            font-size: 0.875rem;
            background-color: #f8f9fa;
        }
        .main-container {
            max-width: 1800px;
            margin: 0 auto;
            padding: 0 20px;
        }
        .card {
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            margin-bottom: 20px;
            border: none;
            border-radius: 0.5rem;
        }
        .card-header {
            font-weight: 500;
            border-bottom: 1px solid rgba(0,0,0,.125);
        }
        .table th {
            background-color: #f8f9fa;
            font-weight: 500;
        }
        .table-container {
            background: white;
            border-radius: 0.5rem;
            padding: 1.5rem;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            margin-bottom: 2rem;
        }
        .section-title {
            font-size: 1.25rem;
            font-weight: 500;
            margin-bottom: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid #e9ecef;
        }
    </style>
</head>

<body>
    <div class="main-container">
        <div class="row">
            <main class="col-12">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Manage Departments & Courses</h1>
                </div>

                <div class="row g-4">
                    <!-- Add Department Card -->
                    <div class="col-12 col-md-6">
                        <div class="card">
                            <div class="card-header bg-primary text-white">
                                <i class="bi bi-building me-2"></i> Add New Department
                            </div>
                            <div class="card-body">
                                <form method="POST">
                                    <div class="mb-3">
                                        <label class="form-label">Department Name <span class="text-danger">*</span></label>
                                        <input type="text" name="dept_name" class="form-control" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Description</label>
                                        <textarea name="dept_description" class="form-control" rows="2"></textarea>
                                    </div>
                                    <button type="submit" name="add_department" class="btn btn-primary">
                                        <i class="bi bi-plus-circle me-1"></i> Add Department
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Add Course Card -->
                    <div class="col-12 col-md-6">
                        <div class="card">
                            <div class="card-header bg-success text-white">
                                <i class="bi bi-book me-2"></i> Add New Course
                            </div>
                            <div class="card-body">
                                <form method="POST">
                                    <div class="mb-3">
                                        <label class="form-label">Department <span class="text-danger">*</span></label>
                                        <select name="department_id" class="form-select" required>
                                            <option value="">Select Department</option>
                                            <?php while($dept = $departments->fetch_assoc()): ?>
                                                <option value="<?= $dept['id'] ?>"><?= htmlspecialchars($dept['name']) ?></option>
                                            <?php endwhile; ?>
                                        </select>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Course Name <span class="text-danger">*</span></label>
                                            <input type="text" name="course_name" class="form-control" required>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Course Code</label>
                                            <input type="text" name="course_code" class="form-control">
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Description</label>
                                        <textarea name="course_description" class="form-control" rows="2"></textarea>
                                    </div>
                                    <button type="submit" name="add_course" class="btn btn-success">
                                        <i class="bi bi-plus-circle me-1"></i> Add Course
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Departments Table -->
                <div class="table-container mt-4">
                    <h3 class="section-title">
                        <i class="bi bi-building me-2"></i> Departments
                    </h3>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Name</th>
                                    <th>Description</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $departments->data_seek(0); // Reset pointer
                                while($dept = $departments->fetch_assoc()): 
                                ?>
                                <tr>
                                    <td><?= $dept['id'] ?></td>
                                    <td><?= htmlspecialchars($dept['name']) ?></td>
                                    <td><?= htmlspecialchars($dept['description']) ?></td>
                                    <td>
                                        <button class="btn btn-sm btn-warning" 
                                                onclick="editDepartment(<?= $dept['id'] ?>, '<?= addslashes($dept['name']) ?>', '<?= addslashes($dept['description']) ?>')">
                                            <i class="bi bi-pencil"></i> Edit
                                        </button>
                                        <button class="btn btn-sm btn-danger" 
                                                onclick="deleteDepartment(<?= $dept['id'] ?>)">
                                            <i class="bi bi-trash"></i> Delete
                                        </button>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Courses Table -->
                <div class="table-container mt-4">
                    <h3 class="section-title">
                        <i class="bi bi-book me-2"></i> Courses
                    </h3>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Name</th>
                                    <th>Department</th>
                                    <th>Description</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($course = $courses->fetch_assoc()): ?>
                                <tr>
                                    <td><?= htmlspecialchars($course['code']) ?></td>
                                    <td><?= htmlspecialchars($course['name']) ?></td>
                                    <td><?= htmlspecialchars($course['department_name']) ?></td>
                                    <td><?= htmlspecialchars($course['description']) ?></td>
                                    <td>
                                        <button class="btn btn-sm btn-warning" 
                                                onclick="editCourse(<?= $course['id'] ?>)">
                                            <i class="bi bi-pencil"></i> Edit
                                        </button>
                                        <button class="btn btn-sm btn-danger" 
                                                onclick="deleteCourse(<?= $course['id'] ?>, event)"
                                                title="Delete Course">
                                            <i class="bi bi-trash"></i> Delete
                                        </button>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Edit Department Modal -->
    <div class="modal fade" id="editDeptModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Department</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="editDeptForm" method="POST" action="update_department.php">
                    <div class="modal-body">
                        <input type="hidden" name="dept_id" id="editDeptId">
                        <div class="mb-3">
                            <label class="form-label">Department Name <span class="text-danger">*</span></label>
                            <input type="text" name="dept_name" id="editDeptName" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="dept_description" id="editDeptDesc" class="form-control" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary">Save changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Department functions
    function editDepartment(id, name, description) {
        document.getElementById('editDeptId').value = id;
        document.getElementById('editDeptName').value = name;
        document.getElementById('editDeptDesc').value = description || '';
        
        const modal = new bootstrap.Modal(document.getElementById('editDeptModal'));
        modal.show();
    }

    function deleteDepartment(id) {
        if (confirm('Are you sure you want to delete this department? This will also delete all associated courses!')) {
            fetch('delete_department.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'dept_id=' + id
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Error: ' + (data.message || 'Failed to delete department'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while deleting the department');
            });
        }
    }

    // Course functions
    function editCourse(id, e) {
        const event = e || window.event;
        // Show loading state
        const editBtn = event.target.closest('button');
        const originalBtnText = editBtn.innerHTML;
        editBtn.disabled = true;
        editBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Loading...';

        // Fetch course details via AJAX
        fetch('get_course.php?id=' + id)
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.json();
            })
            .then(response => {
                // Extract the course data from the response
                const course = response.course || response;
                if (!course) {
                    throw new Error('No course data received');
                }
                
                console.log('Course data received:', course); // Debug log
                // Get the edit form elements
                const editForm = document.getElementById('editCourseForm');
                if (!editForm) {
                    throw new Error('Edit course form not found');
                }

                // Reset form first to clear any previous values
                editForm.reset();

                // Populate the edit form
                const courseIdInput = editForm.querySelector('[name="course_id"]');
                const courseNameInput = editForm.querySelector('[name="course_name"]');
                const courseCodeInput = editForm.querySelector('[name="course_code"]');
                const courseDescInput = editForm.querySelector('[name="course_description"]');
                const deptSelect = editForm.querySelector('[name="department_id"]');

                if (!courseIdInput || !courseNameInput || !deptSelect) {
                    throw new Error('Required form fields not found');
                }

                // Debug: Log the values we're trying to set
                console.log('Setting values:', {
                    id: course.id,
                    name: course.name,
                    code: course.code,
                    department_id: course.department_id,
                    description: course.description
                });
                
                // Set the values - ensure we're using the correct property names
                courseIdInput.value = course.id || '';
                courseNameInput.value = course.name || '';
                
                // Set course code if the field exists and we have a value
                if (courseCodeInput) {
                    courseCodeInput.value = course.code || '';
                }
                
                // Set description if the field exists and we have a value
                if (courseDescInput) {
                    courseDescInput.value = course.description || '';
                }
                
                // Set the selected department
                if (deptSelect) {
                    // First, find the option that matches the course's department_id
                    const optionToSelect = Array.from(deptSelect.options).find(
                        option => option.value == course.department_id
                    );
                    
                    // If we found a matching option, select it
                    if (optionToSelect) {
                        optionToSelect.selected = true;
                    } else {
                        console.warn('Department ID', course.department_id, 'not found in select options');
                    }
                }
                
                // Show the modal
                const modal = new bootstrap.Modal(document.getElementById('editCourseModal'));
                modal.show();
                
                // Set focus to the course name field for better UX
                if (courseNameInput) {
                    setTimeout(() => {
                        courseNameInput.focus();
                    }, 500);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error loading course details: ' + error.message);
            })
            .finally(() => {
                // Restore button state
                editBtn.disabled = false;
                editBtn.innerHTML = originalBtnText;
            });
    }
    
    // Handle form submissions
    document.addEventListener('DOMContentLoaded', function() {
        // Handle department edit form submission
        const editDeptForm = document.getElementById('editDeptForm');
        if (editDeptForm) {
            editDeptForm.addEventListener('submit', function(e) {
                e.preventDefault();
                
                const form = e.target;
                const formData = new FormData(form);
                const submitBtn = form.querySelector('button[type="submit"]');
                const originalBtnText = submitBtn.innerHTML;
                
                // Show loading state
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Saving...';
                
                // Submit form via AJAX
                fetch('update_department.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => {
                    if (!response.ok) {
                        return response.text().then(text => {
                            throw new Error(text || 'Network response was not ok');
                        });
                    }
                    return response.json().catch(() => {
                        throw new Error('Invalid JSON response from server');
                    });
                })
                .then(data => {
                    if (data && data.success) {
                        // Show success message
                        alert(data.message || 'Department updated successfully!');
                        
                        // Close the modal
                        const modal = bootstrap.Modal.getInstance(document.getElementById('editDeptModal'));
                        if (modal) {
                            modal.hide();
                        }
                        
                        // Reload the page to show updated data
                        location.reload();
                    } else {
                        throw new Error(data && data.message ? data.message : 'Failed to update department');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    let errorMessage = 'An error occurred while updating the department.';
                    try {
                        const errorData = JSON.parse(error.message);
                        errorMessage = errorData.message || errorMessage;
                    } catch (e) {
                        errorMessage = error.message || errorMessage;
                    }
                    alert('Error: ' + errorMessage);
                })
                .finally(() => {
                    // Re-enable the submit button
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalBtnText;
                });
            });
        }
        
        // Handle course edit form submission
        function setupFormSubmit(form) {
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                
                const form = e.target;
                const formData = new FormData(form);
                const submitBtn = form.querySelector('button[type="submit"]');
                const originalBtnText = submitBtn.innerHTML;
                
                // Show loading state
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Saving...';
                
                // Submit form via AJAX
                fetch('update_course.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        // Close the modal and refresh the page
                        const modal = bootstrap.Modal.getInstance(document.getElementById('editCourseModal'));
                        modal.hide();
                        location.reload();
                    } else {
                        throw new Error(data.message || 'Failed to update course');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error: ' + error.message);
                })
                .finally(() => {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalBtnText;
                });
            });
        }
    });

    function deleteCourse(id, event) {
        if (!confirm('Are you sure you want to delete this course? This action cannot be undone.')) {
            return;
        }
        
        const deleteBtn = event ? event.target : window.event.target;
        const originalBtnText = deleteBtn.innerHTML;
        
        // Show loading state
        deleteBtn.disabled = true;
        deleteBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Deleting...';
        
        fetch('delete_course.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'course_id=' + id
        })
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                // Show success message
                const toast = document.createElement('div');
                toast.className = 'toast align-items-center text-white bg-success border-0 position-fixed bottom-0 end-0 m-3';
                toast.role = 'alert';
                toast.setAttribute('aria-live', 'assertive');
                toast.setAttribute('aria-atomic', 'true');
                toast.innerHTML = `
                    <div class="d-flex">
                        <div class="toast-body">
                            <i class="bi bi-check-circle me-2"></i> ${data.message || 'Course deleted successfully'}
                        </div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                    </div>
                `;
                document.body.appendChild(toast);
                
                // Initialize and show the toast
                const bsToast = new bootstrap.Toast(toast);
                bsToast.show();
                
                // Remove the toast after it's hidden
                toast.addEventListener('hidden.bs.toast', function () {
                    document.body.removeChild(toast);
                });
                
                // Remove the deleted row from the table
                const row = deleteBtn.closest('tr');
                if (row) {
                    row.style.transition = 'opacity 0.5s';
                    row.style.opacity = '0';
                    setTimeout(() => {
                        row.remove();
                        // If no more rows, reload the page
                        if (!document.querySelector('#coursesTable tbody tr')) {
                            location.reload();
                        }
                    }, 500);
                } else {
                    // If we can't find the row, just reload the page
                    setTimeout(() => location.reload(), 1000);
                }
            } else {
                throw new Error(data.message || 'Failed to delete course');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            // Show error message
            alert('Error: ' + (error.message || 'An error occurred while deleting the course'));
        })
        .finally(() => {
            // Restore button state
            if (deleteBtn) {
                deleteBtn.disabled = false;
                deleteBtn.innerHTML = originalBtnText;
            }
        });
    }
    </script>

    <!-- Edit Course Modal -->
    <div class="modal fade" id="editCourseModal" tabindex="-1" aria-labelledby="editCourseModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="editCourseModalLabel">
                        <i class="bi bi-pencil-square me-2"></i>Edit Course
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="editCourseForm" method="POST" action="update_course.php">
                    <input type="hidden" name="course_id">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Department <span class="text-danger">*</span></label>
                            <select class="form-select" name="department_id" required>
                                <option value="">Select Department</option>
                                <?php 
                                $depts = $conn->query("SELECT * FROM departments ORDER BY name");
                                while($dept = $depts->fetch_assoc()): 
                                ?>
                                <option value="<?= $dept['id'] ?>"><?= htmlspecialchars($dept['name']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Course Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="course_name" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Course Code</label>
                            <input type="text" class="form-control" name="course_code">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea class="form-control" name="course_description" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save me-1"></i> Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>