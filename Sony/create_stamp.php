<?php
// Set the content type
header('Content-Type: image/png');

// Create a 400x400 image
$image = imagecreatetruecolor(400, 400);

// Define colors
$white = imagecolorallocate($image, 255, 255, 255);
$red = imagecolorallocate($image, 200, 0, 0);
$transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);

// Make background transparent
imagefill($image, 0, 0, $transparent);
imagecolortransparent($image, $transparent);

// Draw outer circle
imageellipse($image, 200, 200, 380, 380, $red);

// Add text (simplified for basic functionality)
$text1 = "SONY SUGAR COMPANY LIMITED";
$text2 = "HUMAN RESOURCE MANAGER";
$text3 = "APPROVED";

// Add text to image
imagestring($image, 5, 100, 180, $text1, $red);
imagestring($image, 5, 130, 200, $text2, $red);
imagestring($image, 5, 150, 220, $text3, $red);

// Output the image
imagepng($image);

// Free up memory
imagedestroy($image);
?>
