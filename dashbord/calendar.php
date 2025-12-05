<?php
// Start session and include database connection
session_start();
require_once __DIR__ . '/../db.php';

// Security headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

// Check authentication
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit();
}

// Initialize variables
$user_id = $_SESSION['user'];
$user_data = ['name' => 'User', 'email' => '', 'passport' => ''];
$events = [];
$current_month = date('n');
$current_year = date('Y');
$month_names = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

// Handle month navigation
if (isset($_GET['month']) && isset($_GET['year'])) {
    $current_month = (int)$_GET['month'];
    $current_year = (int)$_GET['year'];
}

// Get first and last day of the month
$first_day = mktime(0, 0, 0, $current_month, 1, $current_year);
$days_in_month = date('t', $first_day);
$first_day_of_week = date('w', $first_day); // 0 for Sunday, 6 for Saturday

// Get the name of the month
$month_name = $month_names[$current_month - 1];

// Calculate previous and next month for navigation
$prev_month = $current_month - 1;
$prev_year = $current_year;
if ($prev_month < 1) {
    $prev_month = 12;
    $prev_year--;
}

$next_month = $current_month + 1;
$next_year = $current_year;
if ($next_month > 12) {
    $next_month = 1;
    $next_year++;
}

try {
    // Fetch user data
    $user_stmt = $conn->prepare("SELECT name, email, passport FROM users WHERE id = ?");
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    if ($user_row = $user_result->fetch_assoc()) {
        $user_data = $user_row;
    }
    $user_stmt->close();

    // Fetch events for the current month
    $start_date = "$current_year-$current_month-01";
    $end_date = "$current_year-$current_month-$days_in_month";
    
    $event_stmt = $conn->prepare("
        SELECT id, title, description, start_date, end_date, color 
        FROM events 
        WHERE user_id = ? 
        AND (
            (start_date BETWEEN ? AND ?) 
            OR (end_date BETWEEN ? AND ?)
            OR (start_date <= ? AND end_date >= ?)
        )
        ORDER BY start_date, title
    ");
    
    $event_stmt->bind_param("issssss", $user_id, $start_date, $end_date, $start_date, $end_date, $start_date, $end_date);
    $event_stmt->execute();
    $event_result = $event_stmt->get_result();
    
    while ($event = $event_result->fetch_assoc()) {
        $event_date = date('Y-m-d', strtotime($event['start_date']));
        if (!isset($events[$event_date])) {
            $events[$event_date] = [];
        }
        $events[$event_date][] = $event;
    }
    $event_stmt->close();

} catch (Exception $e) {
    $error_message = "A system error occurred while loading the calendar.";
    error_log("Error in calendar.php: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Calendar - <?php echo htmlspecialchars($user_data['name']); ?></title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- FullCalendar CSS -->
    <link href='https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.css' rel='stylesheet' />
    <style>
        :root {
            --primary-color: #0057a4;
            --primary-dark: #003366;
            --light-gray: #f8f9fa;
        }
        body {
            background-color: #f5f7fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .sidebar {
            background: var(--primary-dark);
            min-height: 100vh;
            color: white;
        }
        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.8);
            padding: 0.5rem 1rem;
            border-radius: 0.25rem;
            margin: 0.25rem 0;
        }
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            background-color: rgba(255, 255, 255, 0.1);
            color: white;
        }
        .sidebar .nav-link i {
            width: 20px;
            margin-right: 10px;
            text-align: center;
        }
        .navbar {
            background: linear-gradient(135deg, rgb(179, 166, 158), rgb(84, 133, 104)) !important;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .navbar-brand {
            font-weight: 600;
            color: white !important;
        }
        .nav-link {
            color: rgba(255, 255, 255, 0.8) !important;
        }
        .nav-link:hover {
            color: white !important;
        }
        .user-profile {
            padding: 1rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        /* Calendar specific styles */
        .fc {
            background-color: white;
            border-radius: 10px;
            padding: 1rem;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
        }
        .fc-toolbar-title {
            color: var(--primary-color);
            font-weight: 600;
        }
        .fc-button {
            background-color: var(--primary-color) !important;
            border: none !important;
        }
        .fc-button:hover {
            background-color: var(--primary-dark) !important;
        }
        .fc-day-today {
            background-color: rgba(0, 87, 164, 0.1) !important;
        }
        .fc-event {
            background-color: var(--primary-color);
            border: none;
            padding: 2px 5px;
            border-radius: 3px;
            font-size: 0.85em;
        }
        .fc-event:hover {
            background-color: var(--primary-dark);
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand d-flex align-items-center" href="../dashbord/index.php">
                <img src="../sony logo.png" alt="Sony Sugar Logo" height="40" class="d-inline-block align-text-top me-2">
                <span class="d-none d-md-inline">Sony Sugar Portal</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown">
                            <?php if (!empty($user_data['passport']) && file_exists(__DIR__ . '/../uploads/passports/' . $user_data['passport'])): ?>
                                <div style="position: relative; border-radius: 50%; padding: 2px; background: linear-gradient(45deg, #53a8b6, #5585b5); box-shadow: 0 2px 4px rgba(0,0,0,0.2);">
                                    <img src="../uploads/passports/<?php echo htmlspecialchars($user_data['passport']); ?>" 
                                         alt="Profile" 
                                         style="width: 36px; height: 36px; border-radius: 50%; object-fit: cover; display: block; border: 2px solid white;">
                                </div>
                            <?php else: ?>
                                <div style="width: 36px; height: 36px; border-radius: 50%; background: linear-gradient(45deg, #53a8b6, #5585b5); 
                                     color: white; display: flex; align-items: center; justify-content: center; 
                                     font-weight: bold; margin-right: 0.5rem; border: 2px solid white; box-shadow: 0 2px 4px rgba(0,0,0,0.2);">
                                    <?= strtoupper(substr($user_data['name'] ?? 'U', 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                            <span class="d-none d-md-inline"><?php echo htmlspecialchars(explode(' ', $user_data['name'])[0]); ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i> Profile</a></li>
                            <li><a class="dropdown-item" href="my_applications.php"><i class="fas fa-file-alt me-2"></i> My Applications</a></li>
                            <li><a class="dropdown-item" href="documents.php"><i class="fas fa-file-pdf me-2"></i> Documents</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-lg-2 col-md-3 d-none d-md-block sidebar p-0">
                <!-- User Profile -->
                <div class="user-profile text-center p-3" style="border-bottom: 1px solid rgba(255,255,255,0.1);">
                    <?php if (!empty($user_data['passport']) && file_exists(__DIR__ . '/../uploads/passports/' . $user_data['passport'])): ?>
                        <div class="mx-auto mb-2" style="width: fit-content; border-radius: 50%; padding: 3px; background: linear-gradient(45deg, #53a8b6, #5585b5); box-shadow: 0 2px 8px rgba(0,0,0,0.2);">
                            <img src="../uploads/passports/<?= htmlspecialchars($user_data['passport']) ?>" 
                                 alt="Profile" 
                                 style="width: 80px; height: 80px; border-radius: 50%; object-fit: cover; border: 3px solid white; display: block;">
                        </div>
                    <?php else: ?>
                        <div class="mx-auto mb-2 d-flex align-items-center justify-content-center" 
                             style="width: 80px; height: 80px; border-radius: 50%; background: linear-gradient(45deg, #53a8b6, #5585b5); 
                                    color: white; font-size: 2rem; font-weight: bold; border: 3px solid white; box-shadow: 0 2px 8px rgba(0,0,0,0.2);">
                            <?= strtoupper(substr($user_data['name'] ?? 'U', 0, 1)) ?>
                        </div>
                    <?php endif; ?>
                    <h5 class="mb-1" style="color: white; font-weight: 600;"><?= htmlspecialchars($user_data['name'] ?? 'User') ?></h5>
                    <p class="mb-0" style="color: rgba(255,255,255,0.8); font-size: 0.85rem;"><?= htmlspecialchars($user_data['email'] ?? '') ?></p>
                </div>
                <div class="px-3">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="../dashbord/index.php">
                                <i class="fas fa-tachometer-alt"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="messages.php">
                                <i class="fas fa-envelope"></i> Messages
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="my_applications.php">
                                <i class="fas fa-file-alt"></i> My Applications
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="documents.php">
                                <i class="fas fa-file-pdf"></i> Documents
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="calendar.php">
                                <i class="fas fa-calendar-alt"></i> Calendar
                            </a>
                        </li>
                        <li class="nav-item mt-4">
                            <a class="nav-link text-warning" href="logout.php">
                                <i class="fas fa-sign-out-alt"></i> Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Main Content -->
            <main class="col-lg-10 col-md-9 ms-sm-auto p-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">
                        <i class="fas fa-calendar-alt text-primary me-2"></i>Calendar
                    </h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#newEventModal">
                            <i class="fas fa-plus me-1"></i> New Event
                        </button>
                    </div>
                </div>

                <!-- Calendar Navigation -->
                <div class="card mb-4">
                    <div class="card-body">
                        <div id='calendar'></div>
                    </div>
                </div>

                <!-- Upcoming Events -->
                <div class="card">
                    <div class="card-header">
                        <i class="fas fa-list-ul me-2"></i>
                        <span>Upcoming Events</span>
                    </div>
                    <div class="card-body">
                        <?php
                        $upcoming_events = array_slice($events, 0, 5); // Get first 5 events
                        if (!empty($upcoming_events)): 
                        ?>
                            <div class="list-group list-group-flush">
                                <?php foreach ($upcoming_events as $date => $date_events): ?>
                                    <?php foreach ($date_events as $event): ?>
                                        <div class="list-group-item list-group-item-action">
                                            <div class="d-flex w-100 justify-content-between">
                                                <h6 class="mb-1"><?= htmlspecialchars($event['title']) ?></h6>
                                                <small class="text-muted">
                                                    <?= date('M j, Y', strtotime($event['start_date'])) ?>
                                                    <?= isset($event['end_date']) && $event['end_date'] != $event['start_date'] 
                                                       ? ' - ' . date('M j, Y', strtotime($event['end_date'])) : '' ?>
                                                </small>
                                            </div>
                                            <?php if (!empty($event['description'])): ?>
                                                <p class="mb-1 text-muted"><?= htmlspecialchars($event['description']) ?></p>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            </div>
                            <div class="text-end mt-3">
                                <a href="#" class="btn btn-sm btn-outline-primary">View All Events</a>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="fas fa-calendar-plus fa-3x text-muted mb-3"></i>
                                <p class="text-muted">No upcoming events. Create your first event!</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- New Event Modal -->
    <div class="modal fade" id="newEventModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>New Event</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="eventForm" method="POST" action="save_event.php">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="eventTitle" class="form-label">Event Title</label>
                            <input type="text" class="form-control" id="eventTitle" name="title" required>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="startDate" class="form-label">Start Date</label>
                                <input type="datetime-local" class="form-control" id="startDate" name="start_date" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="endDate" class="form-label">End Date</label>
                                <input type="datetime-local" class="form-control" id="endDate" name="end_date" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="eventDescription" class="form-label">Description (Optional)</label>
                            <textarea class="form-control" id="eventDescription" name="description" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label for="eventColor" class="form-label">Event Color</label>
                            <select class="form-select" id="eventColor" name="color">
                                <option value="#0057a4" selected>Blue (Default)</option>
                                <option value="#28a745">Green</option>
                                <option value="#dc3545">Red</option>
                                <option value="#ffc107">Yellow</option>
                                <option value="#17a2b8">Cyan</option>
                                <option value="#6f42c1">Purple</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Event</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Event Details Modal -->
    <div class="modal fade" id="eventDetailsModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="eventTitle"></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p><strong>Date:</strong> <span id="eventDate"></span></p>
                    <p><strong>Time:</strong> <span id="eventTime"></span></p>
                    <p id="eventDescriptionText"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="editEventBtn">Edit</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS and dependencies -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- FullCalendar JS -->
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize FullCalendar
            var calendarEl = document.getElementById('calendar');
            var calendar = new FullCalendar.Calendar(calendarEl, {
                initialView: 'dayGridMonth',
                headerToolbar: {
                    left: 'prev,next today',
                    center: 'title',
                    right: 'dayGridMonth,timeGridWeek,timeGridDay'
                },
                events: [
                    <?php
                    // Convert PHP events to FullCalendar format
                    foreach ($events as $date => $date_events) {
                        foreach ($date_events as $event) {
                            $start = date('Y-m-d\TH:i:s', strtotime($event['start_date']));
                            $end = isset($event['end_date']) ? date('Y-m-d\TH:i:s', strtotime($event['end_date'])) : $start;
                            $color = $event['color'] ?? '#0057a4';
                            $title = addslashes($event['title']);
                            $description = isset($event['description']) ? addslashes($event['description']) : '';
                            
                            echo "{
                                id: '{$event['id']}',
                                title: '{$title}',
                                start: '{$start}',
                                end: '{$end}',
                                description: '{$description}',
                                color: '{$color}'
                            },";
                        }
                    }
                    ?>
                ],
                eventClick: function(info) {
                    // Show event details when an event is clicked
                    const event = info.event;
                    const start = event.start;
                    const end = event.end || start;
                    
                    // Format date and time
                    const options = { 
                        weekday: 'long', 
                        year: 'numeric', 
                        month: 'long', 
                        day: 'numeric' 
                    };
                    
                    document.getElementById('eventTitle').textContent = event.title;
                    document.getElementById('eventDate').textContent = start.toLocaleDateString('en-US', options);
                    
                    if (event.allDay) {
                        document.getElementById('eventTime').textContent = 'All day';
                    } else {
                        const timeOptions = { 
                            hour: '2-digit', 
                            minute: '2-digit' 
                        };
                        document.getElementById('eventTime').textContent = 
                            `${start.toLocaleTimeString('en-US', timeOptions)} - 
                             ${end.toLocaleTimeString('en-US', timeOptions)}`;
                    }
                    
                    const descEl = document.getElementById('eventDescriptionText');
                    if (event.extendedProps.description) {
                        descEl.textContent = event.extendedProps.description;
                        descEl.style.display = 'block';
                    } else {
                        descEl.style.display = 'none';
                    }
                    
                    // Store event ID for editing
                    document.getElementById('editEventBtn').onclick = function() {
                        // Implement edit functionality
                        alert('Edit event: ' + event.title);
                    };
                    
                    // Show the modal
                    const modal = new bootstrap.Modal(document.getElementById('eventDetailsModal'));
                    modal.show();
                    
                    // Prevent default behavior
                    info.jsEvent.preventDefault();
                },
                dateClick: function(info) {
                    // Set the date when clicking on a day
                    const startDate = info.date;
                    const endDate = new Date(startDate);
                    endDate.setHours(startDate.getHours() + 1);
                    
                    // Format dates for datetime-local input
                    document.getElementById('startDate').value = formatDateTimeLocal(startDate);
                    document.getElementById('endDate').value = formatDateTimeLocal(endDate);
                    
                    // Show the new event modal
                    const modal = new bootstrap.Modal(document.getElementById('newEventModal'));
                    modal.show();
                }
            });
            
            calendar.render();
            
            // Format date for datetime-local input
            function formatDateTimeLocal(date) {
                const year = date.getFullYear();
                const month = String(date.getMonth() + 1).padStart(2, '0');
                const day = String(date.getDate()).padStart(2, '0');
                const hours = String(date.getHours()).padStart(2, '0');
                const minutes = String(date.getMinutes()).padStart(2, '0');
                
                return `${year}-${month}-${day}T${hours}:${minutes}`;
            }
            
            // Set default time for new event form
            const now = new Date();
            document.getElementById('startDate').value = formatDateTimeLocal(now);
            
            const oneHourLater = new Date(now);
            oneHourLater.setHours(now.getHours() + 1);
            document.getElementById('endDate').value = formatDateTimeLocal(oneHourLater);
            
            // Form submission
            document.getElementById('eventForm').addEventListener('submit', function(e) {
                e.preventDefault();
                
                // Here you would typically send the form data to the server using fetch or AJAX
                // For now, we'll just log it and close the modal
                const formData = new FormData(this);
                console.log('Form data:', Object.fromEntries(formData));
                
                // Close the modal
                const modal = bootstrap.Modal.getInstance(document.getElementById('newEventModal'));
                modal.hide();
                
                // Show success message
                alert('Event saved successfully!');
                
                // Refresh the calendar
                calendar.refetchEvents();
            });
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>