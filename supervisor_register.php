<?php
// supervisor_register.php
include "db.php"; // your database connection
// Fetch departments and their courses from database
$departments = [];
$dept_query = $conn->query("SELECT id, name FROM departments ORDER BY name");
while ($dept = $dept_query->fetch_assoc()) {
    $dept_id = $dept['id'];
    $departments[$dept['name']] = [
        'id' => $dept_id,
        'courses' => []
    ];
    
    // Fetch courses for this department
    $course_query = $conn->prepare("SELECT name FROM courses WHERE department_id = ? ORDER BY name");
    $course_query->bind_param("i", $dept_id);
    $course_query->execute();
    $result = $course_query->get_result();
    
    while ($course = $result->fetch_assoc()) {
        $departments[$dept['name']]['courses'][] = $course['name'];
    }
}

// Convert departments to JSON for JavaScript
$departments_json = json_encode($departments);
include 'includes\loading-spinner.php';
$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name       = mysqli_real_escape_string($conn, $_POST["name"]);
    $email      = mysqli_real_escape_string($conn, $_POST["email"]);
    $password   = password_hash($_POST["password"], PASSWORD_DEFAULT);
    $department = mysqli_real_escape_string($conn, $_POST["department"]);
    $course     = mysqli_real_escape_string($conn, $_POST["course"]);

    // Insert into supervisors table using prepared statement
    $sql = "INSERT INTO supervisors (name, email, password, department, course) VALUES (?, ?, ?, ?, ?)";
    $stmt = mysqli_prepare($conn, $sql);
    
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'sssss', $name, $email, $password, $department, $course);
        
        if (mysqli_stmt_execute($stmt)) {
            $message = "<div class='alert alert-success'>Registration successful. <a href='supervisor_login.php'>Login here</a></div>";
        } else {
            $message = "<div class='alert alert-danger'>Error: " . mysqli_stmt_error($stmt) . "</div>";
        }
        mysqli_stmt_close($stmt);
    } else {
        $message = "<div class='alert alert-danger'>Error preparing statement: " . mysqli_error($conn) . "</div>";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Supervisor Registration - Sony Sugar Portal</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    body {
      background: 
          linear-gradient(135deg, rgba(9, 29, 31, 0.9) 0%, rgba(11, 79, 63, 0.9) 100%),
          url('sony back.jpg') no-repeat center center fixed;
      background-size: cover;
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
      min-height: 100vh;
      display: flex;
      justify-content: center;
      align-items: center;
      padding: 1rem;
      color: #222831;
    }

    .login-card {
      background: #ffffffdd;
      backdrop-filter: saturate(180%) blur(15px);
      max-width: 500px;
      width: 100%;
      padding: 3rem 2.5rem 2.5rem;
      border-radius: 1.25rem;
      box-shadow: 0 20px 45px rgba(0,0,0,0.15);
      border: 1px solid rgba(255,255,255,0.3);
      animation: slideUp 0.7s ease forwards;
      user-select: none;
    }

    .login-card h3 {
      font-weight: 700;
      color: #1e3c72;
      margin-bottom: 1.75rem;
      text-align: center;
      text-shadow: 0 1px 2px rgba(0,0,0,0.1);
    }

    .form-control {
      height: 48px;
      font-size: 1rem;
      border-radius: 0.625rem;
      border: 1.8px solid #ced4da;
      transition: border-color 0.3s ease, box-shadow 0.3s ease;
      width: 100%;
    }

    .form-control:focus {
      border-color: #4ea1ff;
      box-shadow: 0 0 8px #4ea1ff88;
      outline: none;
    }

    .btn-primary {
      width: 100%;
      height: 48px;
      font-weight: 700;
      font-size: 1.125rem;
      border-radius: 0.75rem;
      background: linear-gradient(90deg, #1e3c72, #4ea1ff);
      border: none;
      transition: background 0.3s ease, transform 0.2s ease;
      box-shadow: 0 8px 20px rgb(78 161 255 / 0.5);
    }

    .btn-primary:hover,
    .btn-primary:focus-visible {
      background: linear-gradient(90deg, #4ea1ff, #1e3c72);
      transform: scale(1.05);
      box-shadow: 0 12px 30px rgb(78 161 255 / 0.7);
      outline-offset: 3px;
      outline: 3px solid #1e3c72;
    }

    .text-center small {
      color: #495057;
    }

    .text-center small a {
      color: #4ea1ff;
      text-decoration: none;
      font-weight: 600;
      transition: color 0.25s ease;
    }

    .text-center small a:hover,
    .text-center small a:focus-visible {
      color: #1e3c72;
      text-decoration: underline;
      outline-offset: 2px;
      outline: 2px solid #1e3c72;
      border-radius: 4px;
    }

    .alert {
      border-radius: 0.625rem;
      padding: 0.9rem 1rem;
      margin-bottom: 1.5rem;
      text-align: center;
      font-weight: 600;
    }

    .alert-success {
      background-color: #d1e7dd;
      color: #0f5132;
      box-shadow: 0 0 8px #a3cfbb;
    }

    .alert-danger {
      background-color: #f8d7da;
      color: #842029;
      box-shadow: 0 0 8px #f5c2c7;
    }

    @keyframes slideUp {
      from {
        opacity: 0;
        transform: translateY(40px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    @media (max-width: 480px) {
      .login-card {
        padding: 2rem 1.5rem 2rem;
      }
      .btn-primary {
        font-size: 1rem;
        height: 44px;
      }
    }

    .logo-img {
      display: flex;
      justify-content: center;
      align-items: center;
      margin-bottom: 1.5rem;
    }

    .logo-img img {
      max-width: 120px;
      height: auto;
      filter: drop-shadow(0 0 6px rgba(0, 0, 0, 0.2));
    }

    .password-toggle {
      position: relative;
    }

    .password-toggle .toggle-password {
      position: absolute;
      right: 15px;
      top: 50%;
      transform: translateY(-50%);
      cursor: pointer;
      color: #888;
    }
  </style>
</head>
<body>
  <div class="login-card">
    <div class="logo-img">
      <img src="sony logo.png" alt="Sony Sugar Logo">
    </div>
    <h3>Supervisor Registration</h3>
    <?php if (!empty($message)): ?>
      <div class="alert <?= strpos($message, 'success') !== false ? 'alert-success' : 'alert-danger' ?>">
        <?= $message ?>
      </div>
    <?php endif; ?>
    <form method="POST">

      <div class="mb-3">
        <input type="text" name="name" class="form-control" placeholder="Full Name" required>
      </div>
      <div class="mb-3">
        <input type="email" name="email" class="form-control" placeholder="Email Address" required>
      </div>
      <div class="mb-3 password-toggle">
        <input type="password" id="password" name="password" class="form-control pe-5" placeholder="Password" required>
        <span class="toggle-password" onclick="togglePassword()">
          <i class="fa-solid fa-eye" id="eye-icon"></i>
        </span>
      </div>

      <div class="mb-3">
       <select class="form-select" id="department" name="department" required>
        <option value="">Select Department</option>
        <?php foreach (array_keys($departments) as $dept_name): ?>
            <option value="<?php echo htmlspecialchars($dept_name); ?>">
                <?php echo htmlspecialchars($dept_name); ?>
            </option>
        <?php endforeach; ?>
    </select>
      </div>

      <div class="mb-4">
        <select class="form-select" id="course" name="course" required>
        <option value="">Select Department First</option>
    </select>
      </div>

      <button type="submit" class="btn btn-primary mb-3">Register as Supervisor</button>
      <p class="text-center mt-3 small">
        Already have an account? <a href="supervisor_login.php">Login here</a>
      </p>

    </form>
  </div>
</div>

<script>
// Toggle password visibility
function togglePassword() {
  const passwordInput = document.getElementById("password");
  const eyeIcon = document.getElementById("eye-icon");

  if (passwordInput.type === "password") {
    passwordInput.type = "text";
    eyeIcon.classList.remove("fa-eye");
    eyeIcon.classList.add("fa-eye-slash");
  } else {
    passwordInput.type = "password";
    eyeIcon.classList.remove("fa-eye-slash");
    eyeIcon.classList.add("fa-eye");
  }
}

// Departments and courses data from PHP
const departments = <?php echo $departments_json; ?>;

// Initialize department-course mapping
document.addEventListener('DOMContentLoaded', function() {
  const departmentSelect = document.getElementById("department");
  const courseSelect = document.getElementById("course");

  // Update course dropdown when department changes
  departmentSelect.addEventListener("change", function() {
    const selectedDept = this.value;
    courseSelect.innerHTML = '<option value="">Select Course</option>';
    
    if (departments[selectedDept]) {
      departments[selectedDept].courses.forEach(course => {
        const option = document.createElement("option");
        option.value = course;
        option.textContent = course;
        courseSelect.appendChild(option);
      });
    }
  });
  
  // Trigger change event to populate courses if department is already selected
  if (departmentSelect.value) {
    departmentSelect.dispatchEvent(new Event('change'));
  }
});
</script>

</body>
</html>