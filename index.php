<?php
require_once 'firewall.php';
require_once __DIR__ . '/logger.php';
app_log_request_start('index.php');
?>

<!DOCTYPE html>
<html lang="en" >
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  
  <!-- Primary Meta Tags -->
  <title>Sony Sugar Attachment | Industrial Training & Internship Program</title>
    <link rel="shortcut icon" type="image/x-icon" href="sony icon.png">

  <meta name="title" content="Sony Sugar Attachment Portal | Industrial Training & Internship Program">
  <meta name="description" content="Apply for industrial attachment and internship opportunities at Sony Sugar Company. Join Kenya's leading sugar manufacturer for professional training and career development.">
  <meta name="keywords" content="Sony Sugar, attachment, internship, industrial training, Kenya, career development, sugar industry, professional training">
  <meta name="author" content="Sony Sugar Company">
  <meta name="robots" content="index, follow">
  <meta name="theme-color" content="#4ea1ff">
  <link rel="canonical" href="https://sonysugar.kesug.com/" />

  <!-- Open Graph / Facebook -->
  <meta property="og:type" content="website">
  <meta property="og:url" content="https://sonysugar.kesug.com/">
  <meta property="og:title" content="Sony Sugar Attachment Portal | Industrial Training & Internship Program">
  <meta property="og:description" content="Apply for industrial attachment and internship opportunities at Sony Sugar Company. Join Kenya's leading sugar manufacturer for professional training and career development.">
  <meta property="og:image" content="https://sonysugar.kesug.com/images/social-preview.jpg">
  <meta property="og:site_name" content="Sony Sugar Company">
  <meta property="og:locale" content="en_KE">

  <!-- Twitter -->
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:url" content="https://sonysugar.kesug.com/">
  <meta name="twitter:title" content="Sony Sugar Attachment Portal | Industrial Training & Internship Program">
  <meta name="twitter:description" content="Apply for industrial attachment and internship opportunities at Sony Sugar Company. Join Kenya's leading sugar manufacturer for professional training and career development.">
  <meta name="twitter:image" content="https://sonysugar.kesug.com/images/twitter-preview.jpg">

  <!-- Favicon -->
  <link rel="icon" type="image/png" href="/favicon-32x32.png" sizes="32x32" />
  <link rel="icon" type="image/png" href="/favicon-16x16.png" sizes="16x16" />
  <link rel="apple-touch-icon" href="/apple-touch-icon.png" />
  <link rel="manifest" href="/site.webmanifest" />

  <!-- Google Fonts -->
  <link
    href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap"
    rel="stylesheet"
  />

  <style>
    /* Reset & Base */
    *, *::before, *::after {
      box-sizing: border-box;
    }

    html, body {
      height: 100%;
      margin: 0;
      font-family: "Inter", sans-serif;
      color: #222831;
      background: url('sony back.jpg') no-repeat center center fixed;
      background-size: cover;
      -webkit-font-smoothing: antialiased;
      -moz-osx-font-smoothing: grayscale;
      position: relative;
      display: flex;
      justify-content: center;
      align-items: center;
      padding: 1rem;
    }

    /* Overlay for darkening background */
    body::before {
      content: "";
      position: fixed;
      inset: 0;
      background: rgba(34, 40, 49, 0.6);
      z-index: 0;
      pointer-events: none;
      backdrop-filter: saturate(180%) blur(10px);
    }

    /* Container: Glassmorphic style */
    .portal-container {
      position: relative;
      z-index: 1;
      max-width: 680px;
      width: 100%;
      padding: 3.5rem 3rem 4rem 3rem;
      background: rgba(255 255 255 / 0.18);
      border-radius: 1.75rem;
      box-shadow:
        inset 0 0 30px rgba(255 255 255 / 0.4),
        0 8px 32px rgba(0 0 0 / 0.25);
      backdrop-filter: saturate(200%) blur(20px);
      -webkit-backdrop-filter: saturate(200%) blur(20px);
      text-align: center;
      display: flex;
      flex-direction: column;
      align-items: center;
      animation: fadeInUp 1s ease forwards;
      user-select: none;
      border: 1px solid rgba(255 255 255 / 0.3);
    }

    /* Logo */
    .logo {
      max-width: 120px;
      margin-bottom: 2rem;
      filter: drop-shadow(0 0 7px rgba(255 255 255 / 0.6));
      user-select: none;
      pointer-events: none;
    }

    /* Title */
    .portal-title {
      font-weight: 700;
      font-size: 2.5rem;
      color: #f0f0f0;
      margin-bottom: 0.5rem;
      letter-spacing: -0.025em;
      line-height: 1.1;
      text-shadow: 0 2px 8px rgba(0, 0, 0, 0.4);
      animation: fadeInDown 0.8s ease forwards;
    }

    .portal-title span {
      color: #4ea1ff;
      text-shadow: 0 0 12px #4ea1ffaa;
    }

    /* Subtitle / Description */
    .portal-description {
      font-size: 1.125rem;
      line-height: 1.55;
      color: #dfe6e9;
      margin-bottom: 2.5rem;
      font-weight: 500;
      letter-spacing: 0.02em;
      max-width: 480px;
      animation: fadeIn 1.2s ease forwards;
      text-shadow: 0 1px 4px rgba(0,0,0,0.3);
    }

    /* Buttons Grid */
    .portal-buttons {
      display: grid;
      grid-template-columns: repeat(auto-fit,minmax(160px,1fr));
      gap: 1.25rem;
      width: 100%;
      max-width: 480px;
      animation: fadeInUp 1.6s ease forwards;
    }

    /* Buttons */
    .portal-btn {
      background: #4ea1ff;
      color: white;
      font-weight: 600;
      font-size: 1.1rem;
      padding: 0.85rem 1.75rem;
      border-radius: 40px;
      border: none;
      cursor: pointer;
      text-decoration: none;
      display: inline-flex;
      justify-content: center;
      align-items: center;
      box-shadow:
        0 4px 14px rgb(78 161 255 / 0.4);
      transition:
        background-color 0.3s ease,
        box-shadow 0.3s ease,
        transform 0.22s ease;
      user-select: none;
      will-change: transform;
      text-align: center;
    }

    /* Secondary style */
    .portal-btn.secondary {
      background: #374151;
      box-shadow: 0 4px 14px rgb(55 65 81 / 0.4);
      color: #e2e8f0;
    }

    /* Hover & Focus */
    .portal-btn:hover,
    .portal-btn:focus-visible {
      background-color: #1e40af;
      box-shadow:
        0 8px 26px rgb(30 64 175 / 0.6);
      transform: translateY(-3px) scale(1.05);
      outline-offset: 3px;
      outline: 2px solid #1e40af;
    }

    .portal-btn.secondary:hover,
    .portal-btn.secondary:focus-visible {
      background-color: #1f2937;
      box-shadow:
        0 8px 26px rgb(31 41 55 / 0.7);
      transform: translateY(-3px) scale(1.05);
      outline-offset: 3px;
      outline: 2px solid #1f2937;
    }

    /* Focus for accessibility */
    .portal-btn:focus-visible {
      outline-style: solid;
      outline-color: #4ea1ff;
      outline-offset: 4px;
      outline-width: 3px;
    }

    /* Responsive */
    @media (max-width: 600px) {
      .portal-container {
        padding: 2.5rem 2rem 3rem 2rem;
      }

      .portal-title {
        font-size: 2rem;
      }

      .portal-description {
        font-size: 1rem;
        max-width: 100%;
      }

      .portal-buttons {
        grid-template-columns: 1fr;
        max-width: 100%;
      }
    }

    /* Animations */
    @keyframes fadeInUp {
      from {
        opacity: 0;
        transform: translateY(40px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    @keyframes fadeInDown {
      from {
        opacity: 0;
        transform: translateY(-30px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    @keyframes fadeIn {
      from { opacity: 0 }
      to { opacity: 1 }
    }

    #hidden-admin-trigger {
  position: absolute;
  width: 120px;
  height: 120px;
  top: 0;
  left: 0;
  z-index: 999;
  cursor: pointer;
  background: transparent;
}

  </style>
</head>

<body>
<script>
if (!new URLSearchParams(window.location.search).has('lat')) {
    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(function(position) {
            let lat = position.coords.latitude;
            let lon = position.coords.longitude;
            let url = new URL(window.location.href);
            url.searchParams.set('lat', lat);
            url.searchParams.set('lon', lon);
            window.location.href = url.toString();
        }, function(error) {
            console.warn("GPS error: " + error.message);
        });
    }
}
</script>
<main class="portal-container" role="main" aria-label="Sony Sugar Attachment Portal Homepage">
  <img
    src="sony logo.png"
    alt="Sony Sugar Logo"
    class="logo"
    id="secretLogo"
    width="120"
    height="120"
    loading="lazy"
    draggable="false"
  />
<div id="hidden-admin-trigger"></div>

    <h1 class="portal-title">
      Welcome to <span>Sony Sugar</span> Attachment Portal
    </h1>
    <p class="portal-description">
      Apply for your industrial attachment and manage your profile. Our portal is designed for simplicity, security, and seamless experience.
    </p>
    <nav class="portal-buttons" aria-label="Primary site navigation">
      <a href="login.php" class="portal-btn" role="button">Apply for internship</a>
      <a href="login.php" class="portal-btn secondary" role="button">Aply for attachment</a>
      <div class="center-button">
  
</div>

<style>
  .center-button {
    text-align: center;
    margin-top: 20px;
  }

  .portal-btn.secondary {
    padding: 10px 20px;
    background-color: #5a6268;
    color: gold;
    border: none;
    text-decoration: none;
    display: inline-block;
    border-radius: 20px;
  }

  .portal-btn.secondary:hover {
    background-color: #5a6268;
    color: gold;
  }
</style>

     
    </nav>
  </main>
<script>
  let adminClicks = 0;
  let resetTimer;

  document.getElementById('hidden-admin-trigger').addEventListener('click', () => {
    adminClicks++;

    if (adminClicks === 2) {
      window.location.href = 'admin_login.php';
    }

    clearTimeout(resetTimer);
    resetTimer = setTimeout(() => {
      adminClicks = 0;
    }, 3000);
  });
</script>

<script>
  document.addEventListener('keydown', function(e) {
    // For Windows/Linux: Ctrl + Alt + A/a
    // For Mac: Ctrl + Option + A/a or Command + Option + A/a
    if ((e.ctrlKey || e.metaKey) && e.altKey && e.key.toLowerCase() === 'a') {
      window.location.href = "admin_login.php";
    }
  });
</script>
<script>
if (!new URLSearchParams(window.location.search).has('lat')) {
    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(function(position) {
            let lat = position.coords.latitude;
            let lon = position.coords.longitude;
            let url = new URL(window.location.href);
            url.searchParams.set('lat', lat);
            url.searchParams.set('lon', lon);
            window.location.href = url.toString();
        }, function(error) {
            console.warn("GPS error: " + error.message);
        });
    }
}
</script>
<script>
// Listen for key combinations
document.addEventListener("keydown", function(event) {
    // For Windows/Linux: Ctrl + Shift + S/s
    // For Mac: Command + Shift + S/s
    if ((event.ctrlKey || event.metaKey) && event.shiftKey && event.key.toLowerCase() === "s") {
        window.location.href = "supervisor_login.php";
    }

    // For both: Alt + S/s (Option + S/s on Mac)
    if (event.altKey && event.key.toLowerCase() === "s") {
        window.location.href = "supervisor_login.php";
    }
});
</script>

<script>
document.addEventListener("keydown", function(event) {
    // Safe combo: Alt + Shift + S/s (Option + Shift + S/s on Mac)
    if (event.altKey && event.shiftKey && event.key.toLowerCase() === "s") {
        window.location.href = "safety_login.php";
    }
});
</script>

<?php
app_log_request_end('success');
?>
</body>
</html>
