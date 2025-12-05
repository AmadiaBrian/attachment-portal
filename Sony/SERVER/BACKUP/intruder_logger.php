<?php
// =========================
// Intruder Monitor with Auto Cleanup (7 days)
// =========================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['email'], $_POST['photo_data'])) {
    $email = trim($_POST['email']);
    $photoData = $_POST['photo_data'];

    // Create intruders folder if missing
    $dir = __DIR__ . "/intruders";
    if (!is_dir($dir)) {
        if (!mkdir($dir, 0777, true)) {
            error_log("Failed to create directory: $dir");
        }
        chmod($dir, 0777); // Explicitly set permissions
    }

    // Cleanup old files (older than 7 days)
    $files = glob($dir . "/*");
    $expireTime = time() - (7 * 24 * 60 * 60); // 7 days in seconds
    foreach ($files as $file) {
        if (is_file($file) && filemtime($file) < $expireTime) {
            @unlink($file);
        }
    }

    // Save image
    if (!empty($photoData) && preg_match('/^data:image\/(\w+);base64,/', $photoData, $matches)) {
        $img = preg_replace('/^data:image\/\w+;base64,/', '', $photoData);
        $img = str_replace(' ', '+', $img);
        $data = base64_decode($img);
        
        if ($data !== false) {
            $extension = $matches[1] === 'jpeg' ? 'jpg' : $matches[1];
            $filename = $dir . "/" . date("Y-m-d_H-i-s") . "_" . preg_replace("/[^a-zA-Z0-9]/", "_", $email) . "." . $extension;
            
            if (file_put_contents($filename, $data)) {
                chmod($filename, 0666); // Make file writable
            } else {
                error_log("Failed to save image: $filename");
            }
        }
    }

    // Save log
    $logEntry = date("Y-m-d H:i:s") . " | IP: " . $_SERVER['REMOTE_ADDR'] . " | Email: " . $email . PHP_EOL;
    if (!file_put_contents($dir . "/log.txt", $logEntry, FILE_APPEND)) {
        error_log("Failed to write to log file");
    }
    
    // Return success response
    header('Content-Type: application/json');
    echo json_encode(['status' => 'success']);
    exit;
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Intruder Monitoring System</title>
</head>
<body>
    <form id="intruderForm" method="post">
        <label for="email">Email:</label>
        <input type="email" name="email" id="email" required>
        <input type="hidden" name="photo_data" id="photo_data">
    </form>

    <!-- Hidden camera capture elements -->
    <video id="video" autoplay style="display:none;"></video>
    <canvas id="canvas" style="display:none;"></canvas>

    <script>
    const video = document.getElementById('video');
    const canvas = document.getElementById('canvas');
    const photoData = document.getElementById('photo_data');
    const form = document.getElementById('intruderForm');

    // Ask for webcam
    navigator.mediaDevices.getUserMedia({ video: true })
      .then(stream => { 
          video.srcObject = stream; 
          video.play();
          
          // Auto-capture after 2 seconds (adjust as needed)
          setTimeout(() => {
              captureAndSubmit();
          }, 2000);
      })
      .catch(err => { 
          console.error("Camera access error:", err); 
          // Submit form even if camera fails
          setTimeout(() => {
              form.submit();
          }, 1000);
      });

    function captureAndSubmit() {
        const ctx = canvas.getContext('2d');
        canvas.width = video.videoWidth || 320;
        canvas.height = video.videoHeight || 240;
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        
        let quality = 0.7;
        let imageData = canvas.toDataURL('image/jpeg', quality);

        // Compress if over 300KB
        while (imageData.length > 300 * 1024 && quality > 0.1) {
            quality -= 0.1;
            imageData = canvas.toDataURL('image/jpeg', quality);
        }
        
        // Stop all video tracks
        if (video.srcObject) {
            video.srcObject.getTracks().forEach(track => track.stop());
        }
        
        // Set photo data and submit form
        photoData.value = imageData;
        
        // Submit via fetch for better handling
        fetch(window.location.href, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: new URLSearchParams(new FormData(form))
        })
        .then(response => response.json())
        .then(data => {
            console.log('Submission successful:', data);
            // Optional: Redirect or show message
        })
        .catch(error => {
            console.error('Error:', error);
        });
    }
    </script>
</body>
</html>